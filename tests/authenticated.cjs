'use strict';
const assert = require('node:assert/strict');
const base = (process.env.TEST_BASE_URL || '').replace(/\/$/, '');
const password = process.env.TEST_AUTH_PASSWORD;
if (!base || !password) throw new Error('Set TEST_BASE_URL and TEST_AUTH_PASSWORD for disposable test accounts.');

function client() {
    const cookies = new Map();
    let csrf = '';
    return async function request(path, method = 'GET', body, status = 200, withCsrf = true) {
        const headers = { Cookie: [...cookies].map(([k, v]) => `${k}=${v}`).join('; ') };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (withCsrf) headers['X-CSRF-Token'] = csrf;
        const response = await fetch(base + path, {
            method, headers, body: body === undefined ? undefined : JSON.stringify(body),
            signal: AbortSignal.timeout(30000)
        });
        for (const cookie of response.headers.getSetCookie()) {
            const pair = cookie.split(';')[0];
            const at = pair.indexOf('=');
            cookies.set(pair.slice(0, at), pair.slice(at + 1));
        }
        const text = await response.text();
        assert.equal(response.status, status, `${method} ${path}: ${text.slice(0, 400)}`);
        const data = JSON.parse(text);
        if (data.csrf) csrf = data.csrf;
        return data;
    };
}
async function login(username) {
    const request = client();
    await request('/auth.php?action=me');
    await request('/auth.php?action=login', 'POST', { username, password });
    await request('/auth.php?action=me');
    return request;
}
(async () => {
    const admin = await login('regression_admin');
    const viewer = await login('regression_viewer');
    const orgIds = [];
    try {
        await viewer('/osd_import.php?action=search&q=grace', 'GET', undefined, 403);
        await viewer('/api.php', 'POST', {}, 405);
        const viewerMe = (await viewer('/auth.php?action=me')).user;
        await viewer('/org.php?action=org_create_self', 'POST', { name: 'No CSRF' }, 403, false);
        for (const name of ['', ['bad'], 'x'.repeat(151)]) {
            await viewer('/org.php?action=org_create_self', 'POST', { name }, 422);
        }
        for (let i = 0; i < 3; i++) {
            orgIds.push((await viewer('/org.php?action=org_create_self', 'POST', { name: `Multi-org fixture ${i}`, owner_id: 999999 }, 201)).id);
        }
        await viewer('/org.php?action=org_create_self', 'POST', { name: 'Over daily limit' }, 429);
        const unavailable = await viewer('/osd_import.php?action=search&q=grace', 'GET', undefined, 502);
        assert.equal(unavailable.code, 'source_unavailable', 'Owners can search the source; an unconfigured source reports unavailable');
        await viewer('/osd_import.php?action=import', 'POST', { source_song_id: 1 }, 403, false);
        await viewer('/osd_import.php?action=import', 'POST', { source_song_id: 'x' }, 422);
        const owned = (await viewer('/org.php?action=orgs')).orgs;
        assert.ok(orgIds.every(id => owned.some(org => Number(org.id) === Number(id) && org.level === 'owner')));
        for (const id of orgIds) {
            const overview = await viewer(`/org.php?action=overview&org=${id}`);
            assert.equal(overview.level, 'owner');
            assert.ok(overview.people.some(person => Number(person.user_id) === Number(viewerMe.id)), 'One account has its own roster entry in each organization');
            await admin(`/org.php?action=overview&org=${id}`, 'GET', undefined, 403);
        }
        const invitedOrg = (await admin('/org.php?action=org_create', 'POST', { name: 'Multi-org invitation fixture' }, 201)).id;
        orgIds.push(invitedOrg);
        const invite = await admin('/org.php?action=invite_create', 'POST', { org: invitedOrg, level: 'member' }, 201);
        const token = new URL(invite.url).searchParams.get('invite');
        await viewer('/org.php?action=invite_accept', 'POST', { token });
        assert.equal((await viewer(`/org.php?action=overview&org=${invitedOrg}`)).level, 'member');
        await viewer('/org.php?action=invite_create', 'POST', { org: invitedOrg, level: 'owner' }, 403);
        assert.equal((await viewer(`/org.php?action=overview&org=${orgIds[0]}`)).level, 'owner', 'Joining does not replace existing roles');
        const org = orgIds[0];
        const team = (await viewer('/org.php?action=team_save', 'POST', { org, name: 'Priority team' }, 201)).id;
        const position = (await viewer('/org.php?action=position_save', 'POST', { org, team_id: team, name: 'Priority position' }, 201)).id;
        for (const priority of [-1, 3, '2', null, [], 1.5]) {
            await viewer('/org.php?action=position_priority', 'POST', { org, id: position, priority }, 422);
        }
        await viewer('/org.php?action=position_priority', 'POST', { org, id: position, priority: 2 }, 403, false);
        await viewer('/org.php?action=position_priority', 'POST', { org, id: position, priority: 2 });
        assert.equal(Number((await viewer(`/org.php?action=overview&org=${org}`)).positions.find(p => Number(p.id) === position).priority), 2);
        await admin('/org.php?action=position_priority', 'POST', { org, id: position, priority: 0 }, 403);
        await viewer('/org.php?action=position_priority', 'POST', { org: invitedOrg, id: position, priority: 0 }, 403);
        console.log('Authenticated HTTP regression checks passed');
    } finally {
        for (const id of orgIds) await admin('/org.php?action=org_delete', 'POST', { id });
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
