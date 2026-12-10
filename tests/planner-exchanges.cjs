const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'planner.php'), 'utf8');
const viewSource = source.slice(source.indexOf('    async function viewPlanner()'));
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];
const h = (tag, attrs = {}, ...children) => ({
    tag, ...attrs, children: children.flat().filter(Boolean),
    dataset: { plannerKinds: attrs['data-planner-kinds'] || '' },
    setAttribute(name, value) { this[name] = value; },
    classList: { toggle(name, active) { this[name] = active; } },
    querySelectorAll() { return nodes(this).filter((node) => node.tag === 'td'); },
});

async function main() {
    const position = { id: 1, team_id: 1, name: 'Guitar', slots: 5 };
    const otherPosition = { id: 2, team_id: 2, name: 'Greeter', slots: 1 };
    const service = { id: 1, title: 'Sunday', service_date: '2030-01-01', service_time: '09:00',
        assignments: [
            { id: 101, person_id: 1, position_id: 1, person: 'Alice', status: 'accepted', date_conflict: true, pending_exchanges: [
                { id: 10, kind: 'substitute', person: 'Bob' },
                { id: 11, kind: 'swap', person: 'Charlie', service: 'Next Sunday', date: '2030-02-01', time: '10:00' },
            ] },
            { id: 102, person_id: 2, position_id: 1, person: 'Dana', status: 'accepted', pending_exchanges: [
                { id: 11, kind: 'swap', person: 'Alice', service: 'Sunday', date: '2030-01-01', time: '09:00' },
            ] },
            { id: 103, person_id: 3, position_id: 1, person: 'Eli', status: 'pending', leader_conflict: true, pending_exchanges: [] },
            { id: 104, person_id: 4, position_id: 1, person: 'Frank', status: 'declined', pending_exchanges: [] },
            { id: 105, person_id: 5, position_id: 1, person: 'Grace', status: 'accepted', pending_exchanges: [] },
            { id: 106, person_id: 6, position_id: 2, person: 'Helen', status: 'accepted', pending_exchanges: [],
                schedule_conflicts: [{ position: 'Sound', team: 'Production', service: 'Rehearsal', date: '2030-01-01', time: '09:00' }],
                limit_conflicts: { total: { count: 3, limit: 2 }, team: { count: 2, limit: 1 } } },
        ], unavailable_person_ids: [2, 4] };
    const posts = [];
    let confirmed = false;
    const context = {
        h, leaseActive: true, plannerDraft: null, plannerMonth: null, plannerTeam: '', plannerHighlights: new Set(), lang: 'en',
        data: { teams: [{ id: 1, name: 'Worship' }, { id: 2, name: 'Welcome' }], positions: [position, otherPosition], position_pair_groups: [] },
        get: async () => ({ services: [service], month: '2030-01', previous_month: null, next_month: '2030-02', database_now: '2030-01-01' }),
        t: (key) => ({ pendingSwap: 'Pending swap', pendingSubstitute: 'Pending substitute',
            plannerSwapWith: 'With {name}: {service}', plannerSubstituteWith: 'Waiting for {name} to cover',
            plannerTimeConflict: 'Also scheduled: {assignment}', plannerTotalLimit: 'Total: {count}/{limit}', plannerTeamLimit: 'Team: {count}/{limit}' }[key] || key),
        teamPositions: (team) => team.id === 1 ? [position] : [otherPosition], disabledTeamLeader: () => false, atLeast: () => true,
        pairState: () => null, canPlanTeam: () => true, statusBadge: (status) => h('span', { text: status }),
        assignmentPicker: () => h('select', { text: 'Person selector' }),
        scheduleDateParts: (date, time) => [date, time],
        fmtDate: (date, time) => [date, time].filter(Boolean).join(' '),
        act: (fn) => fn, confirm: () => confirmed,
        post: async (action, body) => posts.push({ action, ...body }),
        render: async () => {}, say: () => {},
    };
    const viewPlanner = vm.runInNewContext(`${viewSource}\nviewPlanner`, context);
    const view = await viewPlanner();
    const rendered = nodes(view).map((node) => node.text).filter(Boolean);
    assert(rendered.includes('Pending substitute'));
    assert(rendered.includes('Waiting for Bob to cover'));
    assert(rendered.includes('Pending swap'));
    assert(rendered.includes('With Charlie: Next Sunday · 2030-02-01 10:00'));
    assert(rendered.includes('Alice'));
    assert(rendered.includes('Dana'));
    assert.equal(rendered.filter((text) => text === 'accepted').length, 2);
    assert(rendered.includes('pending'));
    assert(rendered.includes('Worship'));
    assert(rendered.includes('Welcome'));
    assert(!rendered.includes('unassigned'));
    assert(rendered.includes('+ addPerson'));
    assert(rendered.includes('pendingResponses: 3'));
    const disclosures = nodes(view).filter((node) => node.tag === 'details' && node.class?.includes('planner-assign'));
    assert.equal(new Set(disclosures.map((node) => node['data-disclosure-key'])).size, disclosures.length);
    const table = nodes(view).find((node) => node.tag === 'table');
    const cells = nodes(table).filter((node) => node.tag === 'td');
    assert.equal(cells[0].dataset.plannerKinds, 'openSlots pendingResponses conflicts');
    assert.equal(cells[1].dataset.plannerKinds, 'conflicts');
    const assignmentNodes = nodes(cells[0]).filter((node) => node.class === 'item planner-assignment');
    assert(nodes(assignmentNodes[0]).some((node) => node.class === 'planner-conflict' && node.text === 'dateUnavailable'));
    assert(nodes(assignmentNodes[1]).some((node) => node.class === 'planner-conflict' && node.text === 'availabilityConflict'));
    assert(nodes(assignmentNodes[2]).some((node) => node.class === 'planner-conflict' && node.text === 'leaderPositionConflict'));
    assert(!nodes(assignmentNodes[3]).some((node) => node.class === 'planner-conflict'));
    assert(!nodes(assignmentNodes[4]).some((node) => node.class === 'planner-conflict'));
    assert(nodes(cells[1]).some((node) => node.text === 'Also scheduled: Sound · Production · Rehearsal · 2030-01-01 09:00'));
    assert(nodes(cells[1]).some((node) => node.text === 'Total: 3/2'));
    assert(nodes(cells[1]).some((node) => node.text === 'Team: 2/1'));
    assert(!nodes(cells[0]).some((node) => node.class === 'message error'));
    assert.deepEqual(nodes(assignmentNodes[0]).filter((node) => node.text === 'Pending substitute').length, 1);
    assert(!nodes(assignmentNodes[0]).some((node) => node.text === 'accepted'));
    const remove = nodes(assignmentNodes[0]).find((node) => node.class === 'planner-remove');
    await remove.onclick({ currentTarget: remove });
    assert.equal(posts.length, 0);
    confirmed = true;
    await remove.onclick({ currentTarget: remove });
    assert.deepEqual(posts.pop(), { action: 'unassign', id: 101 });
    const pending = nodes(view).find((node) => node.tag === 'button' && node.text === 'pendingResponses: 3');
    pending.onclick({ currentTarget: pending });
    assert.equal(pending['aria-pressed'], 'true');
    assert.equal(cells[0].classList['planner-highlight'], true);
    assert.equal(cells[1].classList['planner-highlight'], false);
    const open = nodes(view).find((node) => node.tag === 'button' && node.text === 'openSlots: 1');
    open.onclick({ currentTarget: open });
    assert.equal(cells[1].classList['planner-highlight'], false);
    pending.onclick({ currentTarget: pending });
    assert.equal(cells[0].classList['planner-highlight'], true);
    context.canPlanTeam = () => false;
    const readOnly = await viewPlanner();
    assert.equal(nodes(readOnly).filter((node) => node.tag === 'details' && node.class?.includes('planner-assign')).length, 0);
    assert.equal(nodes(readOnly).filter((node) => node.class === 'planner-remove').length, 0);
    context.pairState = () => ({ conflict: true, active: [], group: { team_id: 1, pairs: [[1, 2], [3, 4]] } });
    const conflictView = await viewPlanner();
    assert(nodes(conflictView).some((node) => node.class === 'planner-conflict' && node.text === 'pairConflict'));
    assert(nodes(conflictView).some((node) => node.text === 'conflicts: 5'));
    assert(nodes(conflictView).filter((node) => node.tag === 'td').every((node) => node.dataset.plannerKinds.includes('conflicts')));
    assert(!nodes(conflictView).some((node) => node.class === 'message error'));
    context.pairState = () => ({ conflict: false, incomplete: true, active: [0], group: { team_id: 1, pairs: [[1, 2], [3, 4]] } });
    const incompleteView = await viewPlanner();
    assert(nodes(incompleteView).some((node) => node.class === 'planner-conflict' && node.text === 'pairIncomplete'));
    assert(nodes(incompleteView).some((node) => node.text === 'conflicts: 5'));
    assert(!nodes(incompleteView).some((node) => node.class === 'message error'));
    context.pairState = () => null;
    context.plannerDraft = { additions: [], removals: [] };
    context.post = async () => ({ eligible: {}, conflicts: {
        '1:1:1': { date_conflict: false },
        '1:2:6': { schedule_conflicts: [], limit_conflicts: {} },
    } });
    const draftView = await viewPlanner();
    assert(!nodes(draftView).some((node) => node.class === 'planner-conflict' && node.text === 'dateUnavailable'));
    assert(!nodes(draftView).some((node) => node.class === 'planner-conflict' && node.text === 'Total: 3/2'));
    console.log('Planner exchange rendering tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
