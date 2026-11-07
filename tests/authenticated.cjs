'use strict';
const assert = require('node:assert/strict');
const base = (process.env.TEST_BASE_URL || '').replace(/\/$/, '');
const password = process.env.TEST_AUTH_PASSWORD;
if (!base || !password) throw new Error('Set TEST_BASE_URL and TEST_AUTH_PASSWORD for disposable test accounts.');

function client() {
    const cookies = new Map();
    let csrf = '';
    async function raw(path, method = 'GET', body, withCsrf = true) {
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
        return response;
    }
    async function request(path, method = 'GET', body, status = 200, withCsrf = true) {
        const response = await raw(path, method, body, withCsrf);
        const text = await response.text();
        assert.equal(response.status, status, `${method} ${path}: ${text.slice(0, 400)}`);
        const data = JSON.parse(text);
        if (data.csrf) csrf = data.csrf;
        return data;
    }
    // Signed-in HTML pages, for checks that used to run anonymously before the members-only lockdown.
    request.page = async function page(path, status = 200) {
        const response = await raw(path, 'GET', undefined, false);
        const text = await response.text();
        assert.equal(response.status, status, `GET ${path}: ${text.slice(0, 200)}`);
        return text;
    };
    return request;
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
        // Site admins may import without organization membership; an unconfigured source reports unavailable.
        await admin('/osd_import.php?action=search&q=grace', 'GET', undefined, 502);
        await admin('/osd_import.php?action=preview&id=x', 'GET', undefined, 422);
        await admin('/osd_import.php?action=preview&id=1', 'GET', undefined, 502);
        const osdStatus = await admin('/auth.php?action=osd_status', 'POST', {});
        assert.equal(osdStatus.source, 'config', 'Source URL follows server configuration by default');
        await admin('/auth.php?action=osd_save', 'POST', { base_url: 'http://songs.example.org' }, 422);
        const osdSaved = await admin('/auth.php?action=osd_save', 'POST', { base_url: 'https://songs.example.org/' });
        assert.ok(osdSaved.source === 'admin' && osdSaved.base_url === 'https://songs.example.org', 'Administrators can override the source URL');
        const osdRestored = await admin('/auth.php?action=osd_save', 'POST', { use_config: true });
        assert.equal(osdRestored.source, 'config', 'Removing the override returns to server configuration');
        await viewer('/auth.php?action=osd_status', 'POST', {}, 403);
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
        // Page checks that ran anonymously before the members-only lockdown.
        const teamHtml = await viewer.page('/team.php');
        assert.ok(!teamHtml.includes('&mode=play'), 'Services list does not offer a direct Play mode shortcut');
        assert.ok(teamHtml.includes("t('planSongs')"), 'Services retain the song plan entry point');
        const planHtml = await viewer.page('/plan.php');
        assert.ok(planHtml.includes("text: `▶ ${t('play')}`") && planHtml.includes('onclick: () => showPlay('), 'Play mode remains available inside the song plan');
        assert.ok(planHtml.includes("brand: 'OpenPlanner'"), 'Plans carry the OpenPlanner brand');
        const adminHtml = await admin.page('/admin.php');
        assert.ok(adminHtml.includes('href="assets/admin-buttons.css"'), 'admin.php shares admin button styles');
        const list = await viewer('/api.php?limit=1');
        assert.ok(Array.isArray(list.songs) && list.songs.length > 0, 'Signed-in members can list the library');
        const songId = list.songs[0].id;
        const song = await viewer(`/api.php?id=${songId}`);
        assert.equal(Number(song.song.id), Number(songId));
        assert.ok(Array.isArray(song.song.lyric_line_groups), 'Chart API identifies logical lyric lines for spacing');
        const songHtml = await viewer.page(`/song.php?id=${songId}`);
        assert.ok(songHtml.includes('family=Sarabun:wght@400;600;700'), 'Song display loads readable Thai typography');
        assert.match(songHtml, /\.lyrics\s*\{[^}]*font-family:\s*"Open Sans", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar"/, 'Thai song text prefers Sarabun without replacing English or Burmese fonts');
        assert.ok(songHtml.includes('id="serverSong"'), 'Server-rendered song');
        assert.ok(songHtml.includes('MusicComposition'), 'Structured data');
        assert.ok(!songHtml.includes('assets/musician.js'), 'Removed chord-style module is not loaded');
        assert.ok(!songHtml.includes('favouritesLink'), 'Removed favourites navigation is absent');
        assert.ok(songHtml.includes('id="songPlay"') && songHtml.includes('id="exitSongPlay"'), 'Song includes Play mode and exit controls');
        assert.match(songHtml, /class="toolbar-actions song-toolbar-actions">[\s\S]*?id="songPlay"[\s\S]*?id="toolbarActions"/, 'Play mode shares the right-hand editor action group');
        assert.ok(songHtml.includes('assets/song-layout.js'), 'Song charts load adaptive column measurement');
        assert.ok(songHtml.includes("zoomSelect.id = 'textZoom'") && songHtml.includes('[75, 100, 125, 150, 175, 200]'), 'Song charts offer text zoom presets');
        assert.ok(songHtml.includes("chordSwitch.setAttribute('role', 'switch')") && songHtml.includes('chordSwitch.checked = !chordsHidden'), 'Chord visibility uses a labelled switch with on meaning visible');
        assert.ok(!songHtml.includes("buttons.className = 'transpose-controls'"), 'Key changes no longer use step or reset buttons');
        const embedHtml = await viewer.page(`/song.php?id=${songId}&embed=1&play=1`);
        assert.ok(!embedHtml.includes('id="songPlay"'), 'Service embeds do not offer nested song Play mode');
        assert.ok(embedHtml.includes('assets/song-layout.js'), 'Service embeds use the same adaptive column layout');
        assert.ok(embedHtml.includes("zoomSelect.id = 'textZoom'"), 'Service embeds offer text zoom');
        await viewer.page('/song.php?id=999999999', 404);
        console.log('Authenticated HTTP regression checks passed');
    } finally {
        for (const id of orgIds) await admin('/org.php?action=org_delete', 'POST', { id });
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
