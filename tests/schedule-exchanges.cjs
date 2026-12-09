const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'schedule.php'), 'utf8');
const viewSource = source.slice(0, source.indexOf('    function assignmentResponse('));
const h = (tag, attrs = {}, ...children) => ({
    tag, ...attrs, children: children.flat().filter(Boolean),
    setAttribute(name, value) { this[name] = value; },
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
        serving_limits: {}, service_availability: {}, signup: { ready: false },
        swap_exchange: { ready: true, incoming, outgoing, options: [], substitute_people: [] },
    };
    const posts = [];
    const context = {
        h, lang: 'en', orgId: 1, mySettingsOpen: false, mySettingsTab: 'availability',
        scheduleDateParts: (date, time) => [date || 'No date', time].filter(Boolean),
        t: (key) => ({
            pendingSwap: 'Pending swap', swapRequestBadge: 'Swap request', withdrawRequest: 'Withdraw request',
            exchangeOutgoingSwap: 'Waiting for {name} to swap', exchangeOutgoingSub: 'Waiting for {name} to cover',
            exchangeIncomingSwap: '{name} asks to swap', exchangeIncomingSub: '{name} asks for cover',
            exchangeYouTake: 'You would take', exchangeTheyTake: 'They would take',
            iAmUnavailable: 'I am Unavailable', accept: 'Accept', decline: 'Decline', undated: 'No date',
        }[key] || key),
        get: async (key) => data[key], post: async (action, body) => posts.push({ action, ...body }),
        act: (fn) => fn, render: async () => {}, statusBadge: (status) => h('span', { text: status }),
        assignmentResponse: () => h('div'), schedulingSettings: () => h('div'),
        servingLimitsEditor: () => h('div'), availabilityEditor: () => h('div'),
    };
    const viewMy = vm.runInNewContext(`${viewSource}\nviewMy`, context);
    const rows = (view) => view.children[0].children.filter((child) => child.class?.includes('schedule-assignment'));
    let view = await viewMy();
    let list = rows(view);
    assert.deepEqual(list.map((row) => row.children[1].children[0].children[0].text),
        ['Guitar', 'Vocals', 'Drums', 'Guitar', 'Orphan', 'Undated']);
    assert.equal(descendants(view).some((node) => node.text === 'Swap / substitute'), false);
    assert(texts(list[0]).some((text) => text.includes('They would take: Guitar')));
    assert(texts(list[3]).some((text) => text.includes('You would take: Guitar')));
    assert(texts(list[3]).includes('Pending swap'));
    assert.equal(descendants(list[3]).filter((node) => node.tag === 'button').length, 2);
    assert(texts(list[4]).includes('Pending swap'));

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
    assert(texts(list[1]).includes('I am Unavailable'));
    console.log('Schedule exchange tests passed');
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
