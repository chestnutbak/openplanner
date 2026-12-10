'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'assignment_picker.php'), 'utf8');
const h = (tag, attrs = {}, ...children) => ({
    tag, ...attrs, children: children.flat().filter(Boolean), listeners: {},
    addEventListener(name, callback) { this.listeners[name] = callback; },
    replaceChildren(...items) { this.children = items; },
});
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];

async function main() {
    const position = { id: 2, team_id: 1, name: 'Guitar' };
    const service = { id: 1, title: 'Disposable service', assignments: [], eligible_people_by_position: { 2: [3] } };
    const posts = [], errors = [], saved = [];
    let fail = false;
    const context = {
        h, t: (key) => key,
        data: { teams: [{ id: 1, name: 'Team' }], positions: [position],
            people: [{ id: 3, name: 'Eligible', active: true, position_ids: [2] }] },
        canPlanTeam: () => true, teamPositions: () => [position], disabledTeamLeader: () => false,
        pairState: () => null, post: async (action, body) => {
            if (fail) throw new Error('Assignment failed');
            posts.push({ action, ...body });
        },
        say: (message) => saved.push(message), render: async () => {},
        WLSaveToast: { error: (message) => errors.push(message) },
    };
    const picker = vm.runInNewContext(`${source}\nassignmentPicker`, context)(service, null, null, null, null, true);
    const [positions, people] = nodes(picker).filter((node) => node.tag === 'select');
    assert.equal(people.hidden, true);
    assert.equal(people.disabled, true);
    positions.value = '2';
    positions.listeners.change();
    assert.equal(people.hidden, false);
    assert.equal(people.disabled, false);
    assert.equal(people.children[1].text, 'Eligible');
    people.value = '2:3';
    await people.listeners.change();
    assert.deepEqual(posts[0], { action: 'assign', service_id: 1, person_id: 3, position_id: 2 });
    assert.equal(saved[0], 'saved');
    fail = true;
    people.value = '2:3';
    await people.listeners.change();
    assert.equal(errors[0], 'Assignment failed');
    assert.equal(people.disabled, false);
    positions.value = '';
    positions.listeners.change();
    assert.equal(people.hidden, true);
    assert.equal(people.disabled, true);
    console.log('Service assignment picker tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
