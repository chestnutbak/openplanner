const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'planner.php'), 'utf8');
const viewSource = source.slice(source.indexOf('    async function viewPlanner()'));
const h = (tag, attrs = {}, ...children) => ({ tag, ...attrs, children: children.flat().filter(Boolean) });
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];

async function main() {
    const position = { id: 1, team_id: 1, name: 'Guitar', slots: 2 };
    const service = { id: 1, title: 'Sunday', service_date: '2030-01-01', service_time: '09:00',
        assignments: [
            { person_id: 1, position_id: 1, person: 'Alice', status: 'accepted', pending_exchanges: [
                { kind: 'substitute', person: 'Bob' },
                { kind: 'swap', person: 'Charlie', service: 'Next Sunday', date: '2030-02-01', time: '10:00' },
            ] },
            { person_id: 2, position_id: 1, person: 'Dana', status: 'accepted', pending_exchanges: [] },
        ], unavailable_person_ids: [] };
    const context = {
        h, leaseActive: true, plannerDraft: null, plannerMonth: null, plannerTeam: '', lang: 'en',
        data: { teams: [{ id: 1, name: 'Worship' }], positions: [position], position_pair_groups: [] },
        get: async () => ({ services: [service], month: '2030-01', previous_month: null, next_month: '2030-02', database_now: '2030-01-01' }),
        t: (key) => ({ pendingSwap: 'Pending swap', pendingSubstitute: 'Pending substitute',
            plannerSwapWith: 'With {name}: {service}', plannerSubstituteWith: 'Waiting for {name} to cover' }[key] || key),
        teamPositions: () => [position], disabledTeamLeader: () => false, atLeast: () => false,
        pairState: () => null, canPlanTeam: () => false, statusBadge: (status) => h('span', { text: status }),
        fmtDate: (date, time) => [date, time].filter(Boolean).join(' '),
        act: (fn) => fn,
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
    console.log('Planner exchange rendering tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
