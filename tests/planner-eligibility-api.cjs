'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const crypto = require('node:crypto');
const base = new URL(process.env.OPENPLANNER_TEST_URL || 'http://127.0.0.1:18084/');
if (process.env.OPENPLANNER_TEST_DISPOSABLE !== '1' || !['127.0.0.1', 'localhost', '::1'].includes(base.hostname)
    || !process.env.OPENPLANNER_PLANNER_FIXTURE) throw new Error('Provide disposable confirmation, loopback URL and planner fixture.');
const { org, password, people, services, position, date } = JSON.parse(fs.readFileSync(process.env.OPENPLANNER_PLANNER_FIXTURE, 'utf8'));
let cookie = '', csrf = '', token = '';
async function request(path, method = 'GET', body = null) {
    const headers = {};
    if (cookie) headers.Cookie = cookie;
    if (token) headers['X-Planner-Token'] = token;
    if (body !== null) { headers['Content-Type'] = 'application/json'; headers['X-CSRF-Token'] = csrf; }
    const response = await fetch(new URL(path, base), { method, headers, body: body === null ? undefined : JSON.stringify(body), redirect: 'manual' });
    const setCookie = response.headers.get('set-cookie');
    if (setCookie) cookie = setCookie.split(';')[0];
    return { status: response.status, data: await response.json() };
}
const get = (action, suffix = '') => request(`org.php?action=${action}&org=${org}${suffix}`);
const post = (action, body) => request(`org.php?action=${action}`, 'POST', { org, ...body });
const addition = (person) => ({ service_id: services.one, position_id: position, person_id: people[person] });
async function main() {
    csrf = (await request('auth.php?action=me')).data.csrf;
    assert.equal((await request('auth.php?action=login', 'POST', { username: 'planner_fixture_owner', password, website: '' })).data.step, 'done');
    csrf = (await request('auth.php?action=me')).data.csrf;
    for (const action of ['signup', 'signup_review_list']) {
        assert.equal((await get(action)).status, 404, `${action} must no longer exist`);
    }
    for (const action of ['signup_open_save', 'signup_request', 'signup_withdraw', 'signup_review']) {
        assert.equal((await post(action, {})).status, 404, `${action} must no longer exist`);
    }
    token = crypto.randomBytes(32).toString('hex');
    assert.equal((await post('planner_lease', { token })).status, 200);
    try {
        const result = await get('schedule', `&scope=planner&month=${date.slice(0, 7)}`);
        assert.equal(result.status, 200, JSON.stringify(result.data));
        const service = result.data.services.find((s) => Number(s.id) === services.one);
        const eligible = service.eligible_people_by_position[position];
        for (const name of ['available', 'at_limit']) assert(eligible.includes(people[name]), `${name} should be selectable`);
        for (const name of ['date_blocked', 'service_blocked', 'time_conflict', 'total_limit', 'team_limit', 'zero_limit', 'over_limit', 'declined']) {
            assert(!eligible.includes(people[name]), `${name} should not be selectable`);
        }
        const timed = service.assignments.find((a) => Number(a.person_id) === people.time_conflict);
        assert(timed.schedule_conflicts.some((conflict) => conflict.service === 'Disposable two'));
        const exceeded = service.assignments.find((a) => Number(a.person_id) === people.over_limit);
        assert.deepEqual(exceeded.limit_conflicts.total, { count: 2, limit: 1 });
        const findAssignment = (serviceId, personId) => result.data.services.find((s) => Number(s.id) === serviceId).assignments.find((a) => Number(a.person_id) === personId);
        const removedLimit = findAssignment(services.three, people.over_limit);
        const removedTime = findAssignment(services.two, people.time_conflict);
        const projected = await post('schedule_draft', { month: date.slice(0, 7), additions: [], removals: [
            { id: Number(removedLimit.id), status: removedLimit.status }, { id: Number(removedTime.id), status: removedTime.status },
        ], commit: false });
        assert.equal(projected.status, 200, JSON.stringify(projected.data));
        assert.equal(Object.keys(projected.data.conflicts[`${services.one}:${position}:${people.over_limit}`].limit_conflicts).length, 0);
        assert.deepEqual(projected.data.conflicts[`${services.one}:${position}:${people.time_conflict}`].schedule_conflicts, []);
        for (const name of ['date_blocked', 'service_blocked', 'time_conflict', 'total_limit', 'team_limit', 'zero_limit', 'over_limit', 'declined']) {
            const response = await post('assign', { ...addition(name), force: true, force_conflict: true });
            assert.equal(response.status, 409, `${name}: ${JSON.stringify(response.data)}`);
            if (['total_limit', 'team_limit', 'zero_limit'].includes(name)) assert.equal(response.data.code, 'serving_limit');
            const draft = await post('schedule_draft', { month: date.slice(0, 7), additions: [addition(name)], removals: [], commit: false });
            assert.equal(draft.status, 409, `draft ${name}: ${JSON.stringify(draft.data)}`);
        }
        const preview = await post('autoschedule', { month: date.slice(0, 7) });
        assert.equal(preview.status, 200, JSON.stringify(preview.data));
        assert(!preview.data.assignments.some((a) => Number(a.service_id) === services.one
            && ['date_blocked', 'service_blocked', 'time_conflict', 'total_limit', 'team_limit', 'zero_limit', 'over_limit', 'declined'].some((name) => Number(a.person_id) === people[name])));
        assert.equal((await post('serving_limits_save', { person_id: people.available, total: 0, teams: {} })).status, 200);
        assert.equal((await post('assign', addition('available'))).status, 409, 'A limit changed after the picker loaded must be enforced');
        assert.equal((await post('serving_limits_save', { person_id: people.available, total: null, teams: {} })).status, 200);
        assert.equal((await post('assign', addition('at_limit'))).status, 201, 'Allowed leader combination must not count the service twice');
        assert.equal((await post('assign', addition('available'))).status, 201);
    } finally {
        assert.equal((await post('planner_lease', { token, release: true })).status, 200);
    }
    console.log('Planner eligibility API tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
