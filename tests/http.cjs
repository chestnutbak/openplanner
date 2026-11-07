'use strict';
const assert = require('node:assert/strict');
const base = (process.env.TEST_BASE_URL || '').replace(/\/$/, '');
if (!base) throw new Error('Set TEST_BASE_URL to the test deployment (read-only checks).');
async function get(path, status = 200) {
    const response = await fetch(base + path, { signal: AbortSignal.timeout(20000), redirect: 'follow' });
    assert.equal(response.status, status, `${path} status`);
    return response;
}
(async () => {
    await (await get('/')).arrayBuffer();
    await (await get('/songs.php')).arrayBuffer();
    const team = await (await get('/team.php')).text();
    assert.ok(!team.includes('&mode=play'), 'Services list does not offer a direct Play mode shortcut');
    assert.ok(team.includes("t('planSongs')"), 'Services retain the song plan entry point');
    const plan = await (await get('/plan.php')).text();
    assert.ok(plan.includes("text: `▶ ${t('play')}`") && plan.includes('onclick: () => showPlay('), 'Play mode remains available inside the song plan');
    for (const page of ['admin.php']) {
        const html = await (await get(`/${page}`)).text();
        assert.ok(html.includes('href="assets/admin-buttons.css"'), `${page} shares admin button styles`);
    }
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
    const list = await (await get('/api.php?limit=1')).json();
    assert.ok(Array.isArray(list.songs));
    if (list.songs.length) {
        const id = list.songs[0].id;
        const song = await (await get(`/api.php?id=${id}`)).json();
        assert.equal(Number(song.song.id), Number(id));
        assert.ok(Array.isArray(song.song.lyric_line_groups), 'Chart API identifies logical lyric lines for spacing');
        const html = await (await get(`/song.php?id=${id}`)).text();
        assert.ok(html.includes('family=Sarabun:wght@400;600;700'), 'Song display loads readable Thai typography');
        assert.match(html, /\.lyrics\s*\{[^}]*font-family:\s*"Open Sans", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar"/, 'Thai song text prefers Sarabun without replacing English or Burmese fonts');
        assert.ok(html.includes('id="serverSong"'), 'Server-rendered song');
        assert.ok(html.includes('MusicComposition'), 'Structured data');
        assert.ok(!html.includes('assets/musician.js'), 'Removed chord-style module is not loaded');
        assert.ok(!html.includes('favouritesLink'), 'Removed favourites navigation is absent');
        assert.ok(html.includes('id="songPlay"') && html.includes('id="exitSongPlay"'), 'Public song includes Play mode and exit controls');
        assert.match(html, /class="toolbar-actions song-toolbar-actions">[\s\S]*?id="songPlay"[\s\S]*?id="toolbarActions"/, 'Play mode shares the right-hand editor action group');
        assert.ok(html.includes('assets/song-layout.js'), 'Song charts load adaptive column measurement');
        assert.ok(html.includes("zoomSelect.id = 'textZoom'") && html.includes('[75, 100, 125, 150, 175, 200]'), 'Song charts offer text zoom presets');
        assert.ok(html.includes("chordSwitch.setAttribute('role', 'switch')") && html.includes('chordSwitch.checked = !chordsHidden'), 'Chord visibility uses a labelled switch with on meaning visible');
        assert.ok(!html.includes("buttons.className = 'transpose-controls'"), 'Key changes no longer use step or reset buttons');
        const embed = await (await get(`/song.php?id=${id}&embed=1&play=1`)).text();
        assert.ok(!embed.includes('id="songPlay"'), 'Service embeds do not offer nested song Play mode');
        assert.ok(embed.includes('assets/song-layout.js'), 'Service embeds use the same adaptive column layout');
        assert.ok(embed.includes("zoomSelect.id = 'textZoom'"), 'Service embeds offer text zoom');
    }
    await (await get('/song.php?id=999999999', 404)).arrayBuffer();
    await (await get('/osd_import.php?action=search&q=grace', 401)).arrayBuffer();
    console.log('Anonymous HTTP regression checks passed');
})().catch((error) => { console.error(error); process.exitCode = 1; });
