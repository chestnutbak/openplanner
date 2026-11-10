    async function viewMembers() {
        const levels = [...(data.viewers_ready ? ['viewer'] : []), 'member', ...(data.song_planners_ready ? ['song_plan'] : []), 'scheduler', 'admin', 'owner'];
        const nodes = data.members.map((m) => {
            const editable = m.level !== 'owner' || data.level === 'owner';
            const checks = data.teams.map((team) => h('label', {}, h('input', { type: 'checkbox', value: team.id, checked: m.team_ids.includes(team.id), disabled: !data.planner_teams_ready }), team.name));
            const scope = h('fieldset', { hidden: m.level !== 'scheduler' }, h('legend', { text: t('plannerTeams') }), h('div', { class: 'chips' }, checks));
            const role = h('select', { 'aria-label': `${m.display_name || m.username}: ${t('level')}`, disabled: !editable, onchange: () => { scope.hidden = role.value !== 'scheduler'; } },
                levels.filter((l) => l !== 'owner' || data.level === 'owner' || m.level === 'owner').map((l) => h('option', { value: l, text: t(l), selected: l === m.level })),
                h('option', { value: 'remove', text: t('remove') }));
            const errorBox = h('p', { class: 'message error', role: 'alert' });
            const save = h('button', { class: 'button button-primary', text: t('save'), disabled: !editable });
            let dialog;
            const form = h('form', { class: 'stack', onsubmit: async (event) => {
                event.preventDefault(); save.disabled = true; errorBox.textContent = '';
                try {
                    if (role.value === 'remove' && !confirm(t('confirm'))) return false;
                    await post('member_set', { user_id: m.id, level: role.value, team_ids: checks.filter((check) => check.firstChild.checked).map((check) => +check.firstChild.value) }, event.currentTarget);
                    dialog.close();
                    await render(); say(t('saved'), true);
                    root.querySelector(`button[data-member-id="${m.id}"]`)?.focus();
                } catch (error) { errorBox.textContent = error.message; }
                finally { save.disabled = !editable; }
            } }, field(t('level'), role), scope, save, errorBox);
            return h('div', { class: 'row between item' }, h('div', { class: 'grow' },
                h('span', { class: 'name', text: m.display_name || m.username }), h('div', { class: 'muted', text: m.username })),
                h('span', { class: 'badge', text: t(m.level) }),
                h('button', { class: 'button small', text: t('editAccess'), disabled: !editable, 'data-member-id': m.id, 'aria-label': `${m.display_name || m.username}: ${t('editAccess')}`, onclick: () => {
                    role.value = m.level; scope.hidden = m.level !== 'scheduler'; errorBox.textContent = '';
                    checks.forEach((check) => { check.firstChild.checked = m.team_ids.includes(+check.firstChild.value); });
                    dialog = showDialog(`${t('editAccess')}: ${m.display_name || m.username}`, form);
                } }));
        });
        return h('div', {},
            h('div', { class: 'row', style: 'margin-bottom:14px' }, h('button', { class: 'button button-primary', text: t('invite'), onclick: () => inviteDialog() })),
            h('div', { class: 'card' }, nodes),
            h('details', { class: 'section-details' }, h('summary', { text: t('aboutAccess') }),
            h('p', { class: 'muted', text: t('accessHelp') }),
            h('p', { class: 'muted', text: t(data.viewers_ready ? 'viewerHelp' : 'viewerMigration') }),
            h('p', { class: 'muted', text: t(data.song_planners_ready ? 'songPlannerHelp' : 'songPlannerMigration') }),
            h('p', { class: 'muted', text: t('plannerTeamsHelp') }),
            !data.planner_teams_ready ? h('p', { class: 'message error', text: t('plannerTeamsMigration') }) : null,
            h('p', { class: 'muted', text: t('plannerInviteHelp') })));
    }
