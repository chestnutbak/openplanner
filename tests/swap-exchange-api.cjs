// Run only with disposable, isolated fixtures and a loopback test URL.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const crypto = require('node:crypto');
const base = new URL(process.env.OPENPLANNER_TEST_URL || 'http://127.0.0.1:18084/');
if (process.env.OPENPLANNER_TEST_DISPOSABLE !== '1' || !['127.0.0.1', 'localhost', '::1'].includes(base.hostname)
    || !process.env.OPENPLANNER_EXCHANGE_FIXTURE) {
    throw new Error('Provide disposable confirmation, a loopback test URL and a fixture JSON file.');
}
const fixture = JSON.parse(fs.readFileSync(process.env.OPENPLANNER_EXCHANGE_FIXTURE, 'utf8'));
const { org, password, people, services, position, dates } = fixture;

class Client {
    cookie = '';
    csrf = '';
    token = '';
    async request(path, method = 'GET', body = null) {
        const headers = {};
        if (this.cookie) headers.Cookie = this.cookie;
        if (this.token) headers['X-Planner-Token'] = this.token;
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
    async login(name) {
        this.csrf = (await this.request('auth.php?action=me')).data.csrf;
        const login = await this.request('auth.php?action=login', 'POST', { username: `exchange_test_${name}`, password, website: '' });
        assert.equal(login.data.step, 'done');
        this.csrf = (await this.request('auth.php?action=me')).data.csrf;
    }
    get(action, suffix = '') { return this.request(`org.php?action=${action}&org=${org}${suffix}`); }
    post(action, body) { return this.request(`org.php?action=${action}`, 'POST', { org, ...body }); }
}

async function main() {
    const [owner, requester, sub, swap1, swap2] = Array.from({ length: 5 }, () => new Client());
    await Promise.all([[owner, 'owner'], [requester, 'requester'], [sub, 'sub'], [swap1, 'swap1'], [swap2, 'swap2']]
        .map(([client, name]) => client.login(name)));
    const swap = (source, recipient = people.swap2) => ({
        kind: 'swap', requester_service_id: source, requester_position_id: position,
        target_service_id: services.three, target_position_id: position, target_person_id: recipient,
    });
    const substitute = (source, recipient = people.sub) => ({
        kind: 'substitute', requester_service_id: source, requester_position_id: position, target_person_id: recipient,
    });
    const exchange = async (client) => (await client.get('swap_exchange')).data;
    const myServices = async (client) => (await client.get('my')).data.assignments.map((a) => Number(a.service_id));
    const outgoing = async (kind) => (await exchange(requester)).outgoing.find((r) => r.request_kind === kind);
    const review = (client, id, decision) => client.post('swap_review', { request_id: id, decision });
    const month = dates.this_date.slice(0, 7), nextMonth = dates.next_date.slice(0, 7);
    const planner = async (selectedMonth) => {
        const result = await owner.get('schedule', `&scope=planner&month=${selectedMonth}`);
        assert.equal(result.status, 200, JSON.stringify(result.data));
        return result.data.services;
    };
    const assignment = (rows, service, person) => rows.find((s) => Number(s.id) === service).assignments
        .find((a) => Number(a.person_id) === person && Number(a.position_id) === position);

    let options = await exchange(requester);
    const eligibleSub = (service, person) => options.substitute_people.some((p) => Number(p.requester_service_id) === service && Number(p.person_id) === person && Number(p.position_id) === position);
    assert(eligibleSub(services.one, people.sub), 'Assignments at other services must not exclude a substitute');
    assert(!eligibleSub(services.two, people.sub), 'A person already at this service cannot substitute');
    assert(!eligibleSub(services.one, people.viewer));
    assert(!eligibleSub(services.one, people.unlinked));
    const eligibleSwap = (service, person) => options.options.some((p) => Number(p.requester_service_id) === service && Number(p.person_id) === person);
    assert(eligibleSwap(services.one, people.swap1));
    assert(!eligibleSwap(services.two, people.swap1));
    assert(eligibleSwap(services.two, people.swap2));
    const ambiguous = swap(services.two);
    delete ambiguous.target_person_id;
    assert.equal((await requester.post('swap_request', ambiguous)).status, 422);
    assert.equal((await requester.post('swap_request', substitute(services.one, people.unlinked))).status, 422);
    assert.equal((await requester.post('swap_request', swap(services.two))).status, 201);
    assert.equal((await exchange(swap1)).incoming.length, 0, 'A request must not target another assignee in a multi-slot position');
    let incoming = (await exchange(swap2)).incoming;
    assert.equal(incoming.length, 1);
    assert.equal((await review(swap2, incoming[0].id, 'rejected')).status, 200);
    assert((await myServices(requester)).includes(services.two));
    assert((await myServices(swap2)).includes(services.three));
    assert.equal((await requester.post('swap_request', swap(services.two))).status, 201);
    assert.equal((await requester.post('swap_withdraw', { request_id: (await outgoing('swap')).id })).status, 200);
    assert.equal((await exchange(swap2)).incoming.length, 0);

    assert.equal((await requester.post('swap_request', swap(services.two))).status, 201);
    assert.equal((await requester.post('swap_request', substitute(services.one))).status, 201);
    owner.token = crypto.randomBytes(32).toString('hex');
    assert.equal((await owner.post('planner_lease', { token: owner.token })).status, 200);
    try {
        const current = await planner(month), next = await planner(nextMonth);
        const ownSub = assignment(current, services.one, people.requester);
        const ownSwap = assignment(current, services.two, people.requester);
        const theirSwap = assignment(next, services.three, people.swap2);
        assert.equal(ownSub.status, 'accepted');
        assert.deepEqual(ownSub.pending_exchanges.map((e) => [e.kind, e.person]), [['substitute', 'Exchange test sub']]);
        assert.deepEqual(ownSwap.pending_exchanges.map((e) => [e.kind, e.person, e.service]), [['swap', 'Exchange test swap2', 'Exchange test three']]);
        assert.deepEqual(theirSwap.pending_exchanges.map((e) => [e.kind, e.person, e.service]), [['swap', 'Exchange test requester', 'Exchange test two']]);
        assert(Number.isInteger(ownSwap.pending_exchanges[0].id));
        assert.equal(ownSwap.pending_exchanges[0].id, theirSwap.pending_exchanges[0].id);
        assert.notEqual(ownSub.pending_exchanges[0].id, ownSwap.pending_exchanges[0].id);
        assert.deepEqual(assignment(next, services.three, people.swap1).pending_exchanges, []);
        const normal = await owner.get('schedule', '&scope=month');
        assert(!('pending_exchanges' in assignment(normal.data.services, services.one, people.requester)));
        assert.equal((await requester.get('schedule', `&scope=planner&month=${month}`)).status, 403);
    } finally {
        assert.equal((await owner.post('planner_lease', { token: owner.token, release: true })).status, 200);
        owner.token = '';
    }
    assert.equal((await review(swap2, (await exchange(swap2)).incoming[0].id, 'accepted')).status, 200);
    assert((await myServices(requester)).includes(services.three));
    assert(!(await myServices(requester)).includes(services.two));
    assert((await myServices(swap2)).includes(services.two));
    assert(!(await myServices(swap2)).includes(services.three));
    assert((await myServices(swap1)).includes(services.three), 'Other assignees must not change');
    assert.equal((await review(sub, (await exchange(sub)).incoming[0].id, 'accepted')).status, 200,
        'Manual substitute acceptance must ignore blockouts and serving limits');
    assert(!(await myServices(requester)).includes(services.one));
    assert((await myServices(sub)).includes(services.one));
    assert((await myServices(sub)).includes(services.two), 'A substitute does not exchange another assignment');

    owner.token = crypto.randomBytes(32).toString('hex');
    assert.equal((await owner.post('planner_lease', { token: owner.token })).status, 200);
    try {
        assert.deepEqual(assignment(await planner(month), services.one, people.sub).pending_exchanges, []);
        assert.deepEqual(assignment(await planner(month), services.two, people.swap2).pending_exchanges, []);
        assert.deepEqual(assignment(await planner(nextMonth), services.three, people.requester).pending_exchanges, []);
    } finally {
        assert.equal((await owner.post('planner_lease', { token: owner.token, release: true })).status, 200);
        owner.token = '';
    }

    assert.equal((await requester.post('swap_request', substitute(services.three))).status, 201);
    const stale = (await outgoing('substitute')).id;
    const reverse = { ...swap(services.three), target_service_id: services.two };
    assert.equal((await requester.post('swap_request', reverse)).status, 201);
    assert.equal((await review(swap2, (await exchange(swap2)).incoming[0].id, 'accepted')).status, 200);
    assert.equal((await review(sub, stale, 'accepted')).status, 409, 'Changed assignments must be revalidated');
    assert.equal((await requester.post('swap_withdraw', { request_id: stale })).status, 200);
    console.log('Swap/substitute API and planner tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
