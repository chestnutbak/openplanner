// Run only against an isolated disposable instance; see AGENTS.md.
const assert = require('node:assert/strict');

const base = new URL(process.env.OPENPLANNER_TEST_URL || 'http://127.0.0.1:18082/');
const org = Number(process.env.OPENPLANNER_TEST_ORG);
const songIds = (process.env.OPENPLANNER_TEST_SONG_IDS || '').split(',').map(Number);
const username = process.env.OPENPLANNER_TEST_OWNER;
const password = process.env.OPENPLANNER_TEST_PASSWORD;
if (process.env.OPENPLANNER_TEST_DISPOSABLE !== '1' || !['127.0.0.1', 'localhost', '::1'].includes(base.hostname)
    || !Number.isInteger(org) || org < 1 || songIds.length !== 2 || songIds.some((id) => !Number.isInteger(id) || id < 1)
    || !username || !password) {
    throw new Error('Provide a loopback test URL, disposable confirmation, organization, two song IDs, owner and password.');
}

class Client {
    cookie = '';
    csrf = '';
    async request(path, method = 'GET', body = null) {
        const headers = {};
        if (this.cookie) headers.Cookie = this.cookie;
        if (body !== null) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = this.csrf;
        }
        const response = await fetch(new URL(path, base), { method, headers, body: body === null ? undefined : JSON.stringify(body), redirect: 'manual' });
        const cookie = response.headers.get('set-cookie');
        if (cookie) this.cookie = cookie.split(';')[0];
        const text = await response.text();
        let data;
        try { data = JSON.parse(text); } catch { data = text; }
        return { status: response.status, data };
    }
    async login(name, secret) {
        let response = await this.request('auth.php?action=me');
        this.csrf = response.data.csrf;
        response = await this.request('auth.php?action=login', 'POST', { username: name, password: secret, website: '' });
        assert.equal(response.data.step, 'done', 'Test account could not sign in');
        this.csrf = (await this.request('auth.php?action=me')).data.csrf;
    }
}

const item = (type, options = {}) => ({
    id: null, item_type: type, title: '', notes: '', duration_seconds: null,
    bpm: null, beats_per_bar: null, responsible: '', song_id: null, key: '', ...options,
});
const clean = (row) => item(row.item_type, {
    id: Number(row.id), title: row.item_title ?? row.title, notes: row.notes,
    duration_seconds: row.duration_seconds, bpm: row.bpm, beats_per_bar: row.beats_per_bar,
    responsible: row.responsible, song_id: row.song_id ? Number(row.song_id) : null, key: row.key || '',
});
const songsFor = (items) => items.filter((row) => row.item_type === 'song').map((row) => ({ song_id: row.song_id, key: row.key }));

async function main() {
    const client = new Client();
    await client.login(username, password);
    const title = `Disposable service order test ${Date.now()}`;
    let serviceId = null;
    try {
        const created = await client.request('services.php', 'POST', { org, title, service_date: '', notes: '', songs: [] });
        assert.equal(created.status, 201, 'Could not create disposable service');
        serviceId = Number(created.data.id);
        let service = (await client.request(`services.php?id=${serviceId}`)).data.service;
        const rows = [
            item('song', { song_id: songIds[0], key: 'D', notes: 'Disposable note', bpm: 105 }),
            item('prayer', { title: 'Disposable prayer', responsible: 'Test leader', duration_seconds: 45 }),
            item('song', { song_id: songIds[1], key: 'E' }),
        ];
        const payload = (revision, items) => ({
            id: serviceId, org, title, service_date: '', notes: '', plan_revision: revision,
            items, songs: songsFor(items),
        });
        let result = await client.request('services.php', 'PUT', payload(service.plan_revision, rows));
        assert.equal(result.status, 200);
        assert.equal(result.data.item_ids.length, 3);
        service = (await client.request(`services.php?id=${serviceId}`)).data.service;
        assert.deepEqual(service.items.map((row) => row.item_type), ['song', 'prayer', 'song']);
        const ids = service.items.map((row) => Number(row.id));
        const reordered = [clean(service.items[1]), clean(service.items[0]),
            item('song', { song_id: songIds[0], key: 'G' }), clean(service.items[2])];
        const oldRevision = service.plan_revision;
        result = await client.request('services.php', 'PUT', payload(oldRevision, reordered));
        assert.equal(result.status, 200);
        service = (await client.request(`services.php?id=${serviceId}`)).data.service;
        assert.deepEqual(service.songs.map((row) => [Number(row.song_id), row.key]),
            [[songIds[0], 'D'], [songIds[0], 'G'], [songIds[1], 'E']]);
        assert.equal(service.songs[0].display_number, service.songs[1].display_number);
        assert.deepEqual([Number(service.items[0].id), Number(service.items[1].id), Number(service.items[3].id)], [ids[1], ids[0], ids[2]]);
        assert.equal(service.items[1].notes, 'Disposable note');
        assert.equal(service.items[1].bpm, 105);
        assert.equal((await client.request('services.php', 'PUT', payload(oldRevision, reordered))).status, 409);
        const invalid = service.items.map(clean);
        invalid[1].id = invalid[0].id;
        assert.equal((await client.request('services.php', 'PUT', payload(service.plan_revision, invalid))).status, 422);

        const legacy = { id: serviceId, org, title, service_date: '', notes: '', plan_revision: service.plan_revision,
            songs: [{ song_id: songIds[1], key: 'E' }, { song_id: songIds[0], key: 'G' }, { song_id: songIds[0], key: 'D' }] };
        assert.equal((await client.request('services.php', 'PUT', legacy)).status, 200);
        service = (await client.request(`services.php?id=${serviceId}`)).data.service;
        assert.equal(Number(service.items[3].id), ids[0]);
        assert.equal(service.items[3].notes, 'Disposable note');
        if (process.env.OPENPLANNER_TEST_LINKED_USER && process.env.OPENPLANNER_TEST_PLANNER && process.env.OPENPLANNER_TEST_NONTEAM) {
            const linkedName = process.env.OPENPLANNER_TEST_LINKED_USER;
            const overview = (await client.request(`org.php?action=overview&org=${org}`)).data;
            assert.equal(overview.service_order_positions_ready, true);
            const user = overview.members.find((member) => member.username === linkedName);
            const person = overview.people.find((row) => Number(row.user_id) === Number(user?.id));
            const position = overview.positions.find((row) => person?.position_ids.includes(Number(row.id)));
            assert.ok(position, 'Linked test user needs a disposable roster position');
            const linked = new Client(), planner = new Client(), member = new Client();
            await linked.login(linkedName, password);
            await planner.login(process.env.OPENPLANNER_TEST_PLANNER, password);
            await member.login(process.env.OPENPLANNER_TEST_NONTEAM, password);
            const setPosition = (who, type, enabled) => who.request('org.php?action=position_service_order', 'POST',
                { org, id: Number(position.id), item_type: type, enabled });
            try {
                assert.equal((await setPosition(planner, 'sermon', true)).status, 403);
                assert.equal((await setPosition(client, 'prayer', true)).status, 422);
                assert.equal((await setPosition(client, 'sermon', true)).status, 200);
                assert.equal((await setPosition(client, 'announcement', true)).status, 200);
                assert.equal((await client.request('org.php?action=assign', 'POST', {
                    org, service_id: serviceId, person_id: Number(person.id), position_id: Number(position.id),
                })).status, 201);
                const schedule = (await client.request(`org.php?action=schedule&org=${org}&scope=month`)).data;
                const assignment = schedule.services.find((row) => Number(row.id) === serviceId).assignments
                    .find((row) => Number(row.person_id) === Number(person.id));
                assert.ok(assignment);
                const readOrder = async (who) => (await who.request(`services.php?id=${serviceId}`)).data.service.order_people;
                assert.deepEqual((await readOrder(client)).sermon.map((row) => [row.person, row.status]), [[person.name, 'pending']]);
                assert.deepEqual((await readOrder(linked)).announcement.map((row) => [row.person, row.status]), [[person.name, 'pending']]);
                assert.deepEqual((await readOrder(planner)).sermon, [], 'Other members must not see pending assignments');
                let summary = (await member.request(`org.php?action=schedule&org=${org}&scope=month`)).data.services
                    .find((row) => Number(row.id) === serviceId);
                assert.deepEqual(summary.order_people.sermon, []);
                assert.equal((await linked.request('org.php?action=respond', 'POST', { org, id: Number(assignment.id), status: 'accepted' })).status, 200);
                assert.deepEqual((await readOrder(planner)).sermon.map((row) => [row.person, row.status]), [[person.name, 'accepted']]);
                summary = (await member.request(`org.php?action=schedule&org=${org}&scope=month`)).data.services
                    .find((row) => Number(row.id) === serviceId);
                assert.deepEqual(summary.order_people.announcement.map((row) => row.person), [person.name]);
                assert.equal((await setPosition(client, 'announcement', false)).status, 200);
                assert.deepEqual((await readOrder(planner)).announcement, []);
                assert.equal((await linked.request('org.php?action=respond', 'POST', { org, id: Number(assignment.id), status: 'declined' })).status, 200);
                assert.deepEqual((await readOrder(client)).sermon, [], 'Declined assignments must not appear in the order');
                assert.deepEqual((await readOrder(linked)).sermon, []);
                assert.equal((await client.request('org.php?action=unassign', 'POST', { org, id: Number(assignment.id) })).status, 200);
                assert.deepEqual((await readOrder(client)).sermon, []);
                assert.equal((await client.request('org.php?action=assign', 'POST', {
                    org, service_id: serviceId, person_id: Number(person.id), position_id: Number(position.id),
                })).status, 201);
                assert.deepEqual((await readOrder(client)).sermon.map((row) => [row.person, row.status]), [[person.name, 'pending']]);
            } finally {
                for (const type of ['sermon', 'announcement']) {
                    const restored = await setPosition(client, type, !!Number(position[`order_${type}`]));
                    if (restored.status !== 200) throw new Error('Could not restore disposable position designation');
                }
            }
        }
        for (const name of (process.env.OPENPLANNER_TEST_MODE_USERS || '').split(',').filter(Boolean)) {
            const member = new Client();
            await member.login(name, password);
            const plan = await member.request(`services.php?id=${serviceId}`);
            assert.equal(plan.status, 200);
            assert.equal(plan.data.service.can_use_worship_mode, true, `${name} cannot use worship mode`);
            assert.equal((await member.request(`song?embed=1&play=1&id=${songIds[0]}&service=${serviceId}`)).status, 200);
            if (name === process.env.OPENPLANNER_TEST_MODE_USERS.split(',')[0] && process.env.OPENPLANNER_TEST_OTHER_SERVICE) {
                const other = Number(process.env.OPENPLANNER_TEST_OTHER_SERVICE);
                assert.equal((await member.request(`song?embed=1&play=1&id=${songIds[0]}&service=${other}`)).status, 403);
            }
        }
        if (process.env.OPENPLANNER_TEST_MODE_TEAM && process.env.OPENPLANNER_TEST_MODE_USERS) {
            const teamId = Number(process.env.OPENPLANNER_TEST_MODE_TEAM);
            const overview = await client.request(`org.php?action=overview&org=${org}`);
            const team = overview.data.teams.find((row) => Number(row.id) === teamId);
            assert.ok(team && Number(team.worship_mode_access) === 1, 'Expected a designated disposable team');
            try {
                assert.equal((await client.request('org.php?action=team_worship_mode_access', 'POST', { org, id: teamId, enabled: false })).status, 200);
                const member = new Client();
                await member.login(process.env.OPENPLANNER_TEST_MODE_USERS.split(',')[0], password);
                const plan = await member.request(`services.php?id=${serviceId}`);
                assert.equal(plan.status, 200);
                assert.equal(plan.data.service.can_use_worship_mode, false);
            } finally {
                const restored = await client.request('org.php?action=team_worship_mode_access', 'POST', { org, id: teamId, enabled: true });
                if (restored.status !== 200) throw new Error('Could not restore disposable team designation');
            }
        }
        if (process.env.OPENPLANNER_TEST_PLANNER) {
            const planner = new Client();
            await planner.login(process.env.OPENPLANNER_TEST_PLANNER, password);
            const plan = await planner.request(`services.php?id=${serviceId}`);
            assert.equal(plan.status, 200);
            assert.equal(plan.data.service.can_use_worship_mode, false);
            assert.equal((await planner.request(`song?embed=1&play=1&id=${songIds[0]}&service=${serviceId}`)).status, 403);
            const protectedRows = plan.data.service.items.map(clean);
            protectedRows.find((row) => row.item_type === 'prayer').title = 'Not permitted';
            assert.equal((await planner.request('services.php', 'PUT', payload(plan.data.service.plan_revision, protectedRows))).status, 403);
        }
        if (process.env.OPENPLANNER_TEST_NONTEAM) {
            const member = new Client();
            await member.login(process.env.OPENPLANNER_TEST_NONTEAM, password);
            assert.equal((await member.request(`services.php?id=${serviceId}`)).status, 403);
            const schedule = await member.request(`org.php?action=schedule&org=${org}&scope=month`);
            const visible = schedule.data.services.find((row) => Number(row.id) === serviceId);
            assert.ok(visible);
            assert.ok(visible.items.some((row) => row.title === 'Disposable prayer'));
            assert.ok(!('songs' in visible));
        }
        console.log('PASS: service order, stable IDs, duplicate songs, metadata, concurrent saves and configured role/assignment checks');
    } finally {
        if (serviceId) {
            const removed = await client.request('services.php', 'DELETE', { id: serviceId, org });
            if (removed.status !== 200) throw new Error(`Could not remove disposable service ${serviceId}`);
        }
    }
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
