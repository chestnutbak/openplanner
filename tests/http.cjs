'use strict';
const assert = require('node:assert/strict');
const base = (process.env.TEST_BASE_URL || '').replace(/\/$/, '');
if (!base) throw new Error('Set TEST_BASE_URL to the test deployment (read-only checks).');
async function get(path, status = 200) {
    const response = await fetch(base + path, { signal: AbortSignal.timeout(20000), redirect: 'follow' });
    assert.equal(response.status, status, `${path} status`);
    return response;
}
// Every application page is members-only; anonymous visitors are sent to the sign-in page.
// Hosts may first 301 to pretty URLs, so follow the redirect chain until it targets login.
async function privatePage(path) {
    let current = path;
    for (let hop = 0; hop < 5; hop++) {
        const response = await fetch(base + current, { signal: AbortSignal.timeout(20000), redirect: 'manual' });
        assert.ok([301, 302, 303, 307, 308].includes(response.status), `${path} redirects anonymous visitors (got ${response.status} at ${current})`);
        const location = new URL(response.headers.get('location') || '', base + current);
        if (/\/login\/?$/.test(location.pathname)) return;
        current = location.pathname + location.search;
    }
    assert.fail(`${path} did not reach the sign-in page`);
}
(async () => {
    for (const page of ['/', '/index.php', '/songs.php', '/song.php?id=1', '/team.php', '/plan.php', '/admin.php']) {
        await privatePage(page);
    }
    const login = await (await get('/login.php')).text();
    assert.ok(login.includes("brand: 'OpenPlanner'"), 'Sign-in page carries the OpenPlanner brand');
    const signup = await (await get('/signup.php')).text();
    assert.ok(signup.includes("brand: 'OpenPlanner'"), 'Signup stays public with the OpenPlanner brand');
    const buttons = await (await get('/assets/admin-buttons.css')).text();
    assert.ok(buttons.includes('main .button-primary') && buttons.includes('main .button-danger'), 'Shared admin button variants are served');
    for (const policy of ['privacy', 'terms', 'storage', 'copyright']) {
        for (const lang of ['en', 'th']) {
            const html = await (await get(`/policies.php?page=${policy}&lang=${lang}`)).text();
            assert.ok(html.includes(`<html lang="${lang}">`), 'Policy language is server-rendered');
            assert.ok(html.includes('name="robots" content="noindex"'), 'Unreviewed policy stays noindex');
            assert.ok(html.includes('class="notice"'), 'Policy draft status is visible');
            assert.ok(!html.includes('aria-label="Policy language"'), 'No separate policy language selector');
            assert.ok(html.includes('data-policy-lang="th"') && html.includes('data-policy-lang="en"'), 'Global language changes have both policy translations');
            assert.ok(html.includes('WL.onChange(renderPolicyLanguage)'), 'Policies follow global language changes');
            assert.ok(!html.includes('mailto:public-contact@example.com'), 'No invented policy contact');
        }
    }
    await (await get('/policies.php?page=missing', 404)).arrayBuffer();
    await (await get('/api.php?limit=1', 401)).arrayBuffer();
    await (await get('/api.php?id=1', 401)).arrayBuffer();
    await (await get('/osd_import.php?action=search&q=grace', 401)).arrayBuffer();
    const robots = await (await get('/robots.php')).text();
    assert.ok(robots.includes('Disallow: /'), 'Crawlers are disallowed everywhere');
    console.log('Anonymous HTTP regression checks passed');
})().catch((error) => { console.error(error); process.exitCode = 1; });
