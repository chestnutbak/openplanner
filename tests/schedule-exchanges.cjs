const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'schedule.php'), 'utf8');
const viewSource = source.slice(0, source.indexOf('    function assignmentResponse('));
const h = (tag, attrs = {}, ...children) => ({
    tag, ...attrs, children: children.flat().filter(Boolean),
    setAttribute(name, value) { this[name] = value; },
    focus() {},
});
const assignment = (id, date, time, position) => ({
    id, service_id: id, position_id: id, service_date: date, service_time: time,
    position, status: 'accepted', title: `Service ${id}`, team: 'Team',
});
const exchange = (id, kind, requester, target) => ({
    id, request_kind: kind, requester_person: 'Requester', target_person: `Volunteer ${id}`,
    requester_service_id: requester.id, requester_position_id: requester.id,
    requester_date: requester.service_date, requester_time: requester.service_time,
    requester_position: requester.position, requester_service: requester.title, requester_team: requester.team,
    target_date: target.service_date, target_time: target.service_time,
    target_position: target.position, target_service: target.title, target_team: target.team,
});
const descendants = (node) => [node, ...(node.children || []).flatMap(descendants)];
const texts = (node) => descendants(node).map((child) => child.text).filter(Boolean);

async function main() {
    const own = assignment(1, '2026-12-13', '09:00:00', 'Guitar');
    const earlier = assignment(2, '2026-12-10', '08:00:00', 'Vocals');
    const undated = assignment(3, null, null, 'Undated');
    const incomingShift = assignment(4, '2026-12-11', '10:00:00', 'Drums');
    const otherShift = assignment(5, '2026-12-20', '09:00:00', 'Guitar');
    const orphanShift = assignment(6, '2026-12-15', null, 'Orphan');
    const outgoing = [exchange(11, 'swap', own, otherShift), exchange(12, 'substitute', own, own),
        exchange(13, 'substitute', orphanShift, orphanShift)];
    const incoming = [exchange(21, 'substitute', incomingShift, incomingShift),
        exchange(22, 'swap', assignment(7, '2026-12-09', '09:00:00', 'Guitar'), own)];
    const data = {
        my: { person: { id: 1 }, assignments: [own, undated, earlier], blockouts: [] },
        serving_limits: {}, service_availability: {},
        swap_exchange: { ready: true, incoming, outgoing, options: [], substitute_people: [] },
    };
    const posts = [], errors = [];
    const context = {
        h, lang: 'en', orgId: 1, mySettingsOpen: false, mySettingsTab: 'availability',
        scheduleDateParts: (date, time) => [date || 'No date', time].filter(Boolean),
        fmtDate: (date, time) => [date, time].filter(Boolean).join(' '),
        t: (key) => ({
            pendingSwap: 'Pending swap', pendingSubstitute: 'Pending substitute', pendingExchanges: 'Pending requests',
            swapRequestBadge: 'Swap request', substituteRequestBadge: 'Substitute request', withdrawRequest: 'Withdraw request',
            exchangeOutgoingSwap: 'Waiting for {name} to swap', exchangeOutgoingSub: 'Waiting for {name} to cover',
            exchangeIncomingSwap: '{name} asks to swap', exchangeIncomingSub: '{name} asks for cover',
            exchangeYouTake: 'You would take', exchangeTheyTake: 'They would take',
            iAmUnavailable: "Can't make it?", accept: 'Accept', decline: 'Decline', undated: 'No date',
        }[key] || key),
        get: async (key) => {
            assert(Object.hasOwn(data, key), `Unexpected schedule request: ${key}`);
            return data[key];
        }, post: async (action, body) => posts.push({ action, ...body }),
        WLFieldErrors: { show: (field, message) => errors.push({ field, message }) },
        act: (fn) => fn, render: async () => {}, statusBadge: (status) => h('span', { text: status }),
        assignmentResponse: () => h('div'), schedulingSettings: () => h('div'),
        servingLimitsEditor: () => h('div'), availabilityEditor: () => h('div'),
        field: (label, input) => h('div', { label }, input),
    };
    let modalContent, modalTitle;
    context.showDialog = (title, content) => { modalTitle = title; modalContent = content; return { close() {} }; };
    const viewMy = vm.runInNewContext(`${viewSource}\nviewMy`, context);
    const rows = (view) => view.children[0].children.filter((child) => child.class?.includes('schedule-assignment'));
    let view = await viewMy();
    let list = rows(view);
    assert.deepEqual(list.map((row) => row.children[1].children[0].children[0].text),
        ['Guitar', 'Vocals', 'Drums', 'Guitar', 'Orphan', 'Undated']);
    assert.equal(descendants(view).some((node) => node.text === 'Swap / substitute'), false);
    assert(texts(list[0]).some((text) => text.includes('They would take: Guitar')));
    assert(texts(list[3]).some((text) => text.includes('You would take: Guitar')));
    assert(texts(list[3]).includes('Pending requests'));
    assert.equal(descendants(list[3]).filter((node) => node.tag === 'button').length, 2);
    assert(texts(list[4]).includes('Pending substitute'));
    assert(texts(list[2]).includes('Substitute request'));
    assert(texts(list[0]).includes('Swap request'));

    await descendants(list[3]).find((node) => node['aria-label'] === 'Withdraw request: Volunteer 11').onclick();
    assert.deepEqual(posts.pop(), { action: 'swap_withdraw', request_id: 11 });
    await descendants(list[2]).find((node) => node.text === 'Decline').onclick();
    assert.deepEqual(posts.pop(), { action: 'swap_review', request_id: 21, decision: 'rejected' });
    await descendants(list[0]).find((node) => node.text === 'Accept').onclick();
    assert.deepEqual(posts.pop(), { action: 'swap_review', request_id: 22, decision: 'accepted' });

    data.swap_exchange.outgoing = [];
    data.swap_exchange.incoming = [];
    view = await viewMy();
    list = rows(view);
    assert(texts(list[1]).includes('accepted'));
    assert(texts(list[1]).includes("Can't make it?"));

    data.swap_exchange.options = [
        { requester_service_id: 2, requester_position_id: 2, service_id: 10, position_id: 2, person_id: 20, person: 'Eligible swap', position: 'Vocals', title: 'Other service' },
        { requester_service_id: 1, requester_position_id: 2, service_id: 11, position_id: 2, person_id: 21, person: 'Other assignment', position: 'Vocals', title: 'Different service' },
    ];
    data.swap_exchange.substitute_people = [
        { requester_service_id: 2, position_id: 2, person_id: 30, name: 'Eligible substitute' },
        { requester_service_id: 1, position_id: 2, person_id: 31, name: 'Other substitute' },
    ];
    view = await viewMy();
    list = rows(view);
    descendants(list[0]).find((node) => node.text === "Can't make it?").onclick();
    assert.equal(modalTitle, "Can't make it?");
    const tabs = descendants(modalContent).filter((node) => node.role === 'tab');
    const panels = descendants(modalContent).filter((node) => node.role === 'tabpanel');
    assert.equal(tabs[0]['aria-selected'], 'true');
    assert.equal(panels[0].hidden, false);
    assert.equal(panels[1].hidden, true);
    tabs[1].onclick();
    assert.equal(tabs[1]['aria-selected'], 'true');
    assert.equal(panels[0].hidden, true);
    assert.equal(panels[1].hidden, false);
    assert(texts(modalContent).includes('2026-12-10 · 08:00:00'));
    let selects = descendants(modalContent).filter((node) => node.tag === 'select');
    assert(texts(selects[0]).includes('Eligible substitute'));
    assert(!texts(selects[0]).includes('Other substitute'));
    assert(texts(selects[1]).some((text) => text.includes('Eligible swap')));
    assert(!texts(selects[1]).some((text) => text.includes('Other assignment')));
    await descendants(modalContent).find((node) => node.tag === 'button' && node.text === 'requestSubstitute').onclick();
    assert.equal(errors[0].field, selects[0]);
    assert.equal(errors[0].message, 'selectVolunteerError');
    assert.equal(posts.length, 0);
    selects[0].value = '30';
    await descendants(modalContent).find((node) => node.tag === 'button' && node.text === 'requestSubstitute').onclick();
    assert.deepEqual(posts.pop(), { action: 'swap_request', kind: 'substitute', target_service_id: 2,
        target_position_id: 2, target_person_id: 30, requester_service_id: 2, requester_position_id: 2 });
    descendants(list[0]).find((node) => node.text === "Can't make it?").onclick();
    selects = descendants(modalContent).filter((node) => node.tag === 'select');
    selects[1].value = '10:2:20';
    await descendants(modalContent).find((node) => node.tag === 'button' && node.text === 'requestSwap').onclick();
    assert.deepEqual(posts.pop(), { action: 'swap_request', kind: 'swap', target_service_id: 10,
        target_position_id: 2, target_person_id: 20, requester_service_id: 2, requester_position_id: 2 });
    data.swap_exchange.options = [];
    view = await viewMy();
    descendants(rows(view)[0]).find((node) => node.text === "Can't make it?").onclick();
    const emptySwap = descendants(modalContent).find((node) => node.id === 'exchange-panel-swap');
    assert(texts(emptySwap).includes('noExchangeOptions'));
    assert(!descendants(emptySwap).some((node) => node.tag === 'button'));
    console.log('Schedule exchange tests passed');
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
