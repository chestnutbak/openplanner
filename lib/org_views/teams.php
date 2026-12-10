    async function viewTeams() {
        const priorities = data.five_level_priority_ready
            ? [[4, 'priorityHighest'], [3, 'priorityHigh'], [2, 'priorityNormal'], [1, 'priorityLow'], [0, 'priorityLowest']]
            : [[2, 'priorityHigh'], [1, 'priorityNormal'], [0, 'priorityLow']];
        const nodes = data.teams.map((team) => {
            const pos = h('input', { id: `new-position-${team.id}`, maxlength: 100, placeholder: t('position1'), required: true });
            const addPosition = h('button', { class: 'button small button-primary', text: t('add') });
            const group = (data.position_pair_groups || []).find((g) => g.team_id === team.id);
            const pairValues = group ? group.pairs.flat() : [];
            const leader = data.positions.find((p) => p.id === team.leader_position_id);
            const leaderName = leader ? h('input', { value: leader.name, maxlength: 100, required: true }) : null;
            const pairSelects = ['pairFirstA', 'pairFirstB', 'pairSecondA', 'pairSecondB'].map((key, index) =>
                field(t(key), h('select', { required: true }, h('option', { value: '', text: t('pairChoose') }),
                    teamPositions(team).map((p) => h('option', { value: p.id, text: p.name, selected: p.id === pairValues[index] })))));
            return h('details', { class: 'card section-details', 'data-team-id': team.id },
                h('summary', { class: 'compact-summary' }, h('span', { class: 'name', text: team.name }),
                    h('span', { class: 'muted', text: `${teamPositions(team).length} ${t('positionsCount')}` })),
                data.team_auto_schedule_ready ? h('div', { class: 'stack' },
                    h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.auto_schedule_enabled, onchange: inlineAction(async (event) => {
                        const toggle = event.currentTarget; toggle.disabled = true;
                        try { await post('team_auto_schedule', { id: team.id, enabled: toggle.checked }); team.auto_schedule_enabled = toggle.checked ? 1 : 0; }
                        catch (error) { toggle.checked = !!team.auto_schedule_enabled; throw error; }
                        finally { toggle.disabled = false; }
                    }) }), t('teamAutoSchedule')),
                    h('p', { class: 'muted', text: t('teamAutoScheduleHelp') })) : null,
                data.team_song_access_ready ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.song_access, onchange: inlineAction(async (event) => {
                    const toggle = event.currentTarget; toggle.disabled = true;
                    try { await post('team_song_access', { id: team.id, enabled: toggle.checked }); team.song_access = toggle.checked ? 1 : 0; }
                    catch (error) { toggle.checked = !!team.song_access; throw error; }
                    finally { toggle.disabled = false; }
                }) }), t('songAccess')) : null,
                data.worship_mode_ready ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.worship_mode_access, onchange: inlineAction(async (event) => {
                    const toggle = event.currentTarget; toggle.disabled = true;
                    try { await post('team_worship_mode_access', { id: team.id, enabled: toggle.checked }); team.worship_mode_access = toggle.checked ? 1 : 0; }
                    catch (error) { toggle.checked = !!team.worship_mode_access; throw error; }
                    finally { toggle.disabled = false; }
                }) }), t('worshipModeAccess')) : null,
                data.optional_team_leaders_ready && team.leader_position_id ? h('div', { class: 'stack' },
                    h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.leader_enabled, onchange: inlineAction(async (event) => {
                        const toggle = event.currentTarget;
                        toggle.disabled = true;
                        try {
                            await post('team_leader_enabled', { id: team.id, enabled: toggle.checked });
                            team.leader_enabled = toggle.checked ? 1 : 0;
                            await render();
                        } catch (error) { toggle.checked = !!team.leader_enabled; throw error; }
                        finally { toggle.disabled = false; }
                    }) }), t('teamLeaderEnabled')),
                    h('p', { class: 'muted', text: t('teamLeaderEnabledHelp') })) : null,
                leader ? h('form', { class: 'stack', 'data-form-key': `leader-name-${team.id}`, 'data-team-draft-label': `${team.name} – ${t('leaderName')}`, onsubmit: act(async (event) => {
                    event.preventDefault();
                    await post('team_leader_name', { id: team.id, name: leaderName.value }, event.currentTarget);
                    await render();
                }) }, field(t('leaderName'), leaderName), h('p', { class: 'muted', text: t('leaderNameHelp') }),
                    h('button', { class: 'button', text: t('save') })) : null,
                !data.position_leader_booking_ready && data.team_leaders_ready && team.leader_position_id ? h('div', { class: 'stack' },
                    h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.allow_leader_double_booking, onchange: inlineAction(async (event) => {
                        const toggle = event.currentTarget;
                        toggle.disabled = true;
                        try { await post('team_leader_double_booking', { id: team.id, enabled: toggle.checked }); team.allow_leader_double_booking = toggle.checked ? 1 : 0; }
                        catch (error) { toggle.checked = !!team.allow_leader_double_booking; throw error; }
                        finally { toggle.disabled = false; }
                    }) }), t('leaderDoubleBooking')), h('p', { class: 'muted', text: t('leaderHelp') })) : null,
                h('details', { class: 'section-details' }, h('summary', { text: t('help') }),
                    h('p', { class: 'muted', text: t('priorityHelp') }),
                    data.position_leader_restrictions_ready && team.leader_position_id ? h('p', { class: 'muted', text: t(data.position_leader_booking_ready ? 'allowTeamLeadHelp' : 'noTeamLeadHelp') }) : null),
                h('div', { class: 'team-positions-scroll', tabindex: '0', role: 'region', 'aria-label': `${team.name}: ${t('positions')}` },
                    h('table', { class: 'team-positions' },
                        h('colgroup', {}, h('col'), h('col'), h('col')),
                        h('thead', {}, h('tr', {}, ['positionHeader', 'peopleNeeded', 'settings'].map((key) => h('th', { scope: 'col', text: t(key) })))),
                        h('tbody', {}, teamPositions(team).map((p) => h('tr', {}, h('th', { scope: 'row' },
                    h('div', { text: p.name }),
                    p.id === team.leader_position_id ? h('div', { class: 'muted', text: t('teamLeader') }) : null,
                    disabledTeamLeader(p) ? h('div', { class: 'muted', text: t('teamLeaderDisabled') }) : null),
                    h('td', {}, h('input', { type: 'number', min: 0, max: 20, value: p.slots, 'aria-label': `${p.name}: ${t('slots')}`, title: t('slots'), style: 'width:80px', onchange: inlineAction(async (e) => {
                        const input = e.target; input.disabled = true;
                        try { await post('position_slots', { id: p.id, slots: +input.value }); p.slots = +input.value; }
                        catch (error) { input.value = p.slots; throw error; }
                        finally { input.disabled = false; }
                    }) })),
                    h('td', {}, h('details', { class: 'section-details position-options' }, h('summary', { text: t('positionOptions'), 'aria-label': `${p.name}: ${t('positionOptions')}` }),
                    h('div', { class: 'position-options-body' },
                    data.service_order_positions_ready ? h('div', {},
                        h('p', { class: 'muted', text: t('orderPositionHelp') }),
                        ...[['sermon', 'orderPositionSermon'], ['announcement', 'orderPositionAnnouncement']].map(([type, label]) =>
                            h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!Number(p[`order_${type}`]), 'aria-label': `${p.name}: ${t(label)}`, onchange: inlineAction(async (event) => {
                                const toggle = event.currentTarget;
                                const key = `order_${type}`;
                                toggle.disabled = true;
                                try { await post('position_service_order', { id: p.id, item_type: type, enabled: toggle.checked }); p[key] = toggle.checked ? 1 : 0; }
                                catch (error) { toggle.checked = !!Number(p[key]); throw error; }
                                finally { toggle.disabled = false; }
                            }) }), t(label)))) : null,
                    data.position_leader_restrictions_ready && team.leader_position_id && p.id !== team.leader_position_id
                        ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!(data.position_leader_booking_ready ? p.allow_team_lead : p.disallow_team_lead), 'aria-label': `${p.name}: ${t(data.position_leader_booking_ready ? 'allowTeamLead' : 'noTeamLead')}`, onchange: inlineAction(async (event) => {
                            const toggle = event.currentTarget; toggle.disabled = true;
                            const key = data.position_leader_booking_ready ? 'allow_team_lead' : 'disallow_team_lead';
                            try { await post(data.position_leader_booking_ready ? 'position_leader_booking' : 'position_leader_restriction', { id: p.id, enabled: toggle.checked }); p[key] = toggle.checked ? 1 : 0; }
                            catch (error) { toggle.checked = !!p[key]; throw error; }
                            finally { toggle.disabled = false; }
                        }) }), t(data.position_leader_booking_ready ? 'allowTeamLead' : 'noTeamLead')) : null,
                    field(t('priority'), h('select', { 'aria-label': `${p.name}: ${t('priority')}`, onchange: inlineAction(async (e) => {
                        const select = e.target;
                        select.disabled = true;
                        try { await post('position_priority', { id: p.id, priority: +select.value }); p.priority = +select.value; }
                        catch (error) { select.value = String(p.priority); throw error; }
                        finally { select.disabled = false; }
                    }) }, priorities.map(([value, label]) => h('option', { value, text: t(label), selected: +p.priority === value })))),
                    h('button', { class: 'button small button-danger', text: t('remove'), 'aria-label': `${t('remove')}: ${p.name}`, onclick: act(async () => {
                        if (!confirm(t('confirm'))) return;
                        await post('position_delete', { id: p.id }); render();
                    }) }))))))))),
                h('form', { class: 'row', 'data-form-key': `add-position-${team.id}`, 'data-team-draft-label': `${team.name} – ${t('position1')}`, style: 'margin-top:10px', onsubmit: act(async (e) => {
                    e.preventDefault();
                    const savedOrg = orgId;
                    addPosition.disabled = true; pos.disabled = true;
                    try {
                        await post('position_save', { team_id: team.id, name: pos.value }, e.currentTarget);
                        await render();
                        if (orgId === savedOrg && tab === 'teams') {
                            const card = root.querySelector(`details[data-team-id="${team.id}"]`);
                            if (card) card.open = true;
                            root.querySelector(`#new-position-${team.id}`)?.focus();
                        }
                    } finally { addPosition.disabled = false; pos.disabled = false; }
                }) }, h('div', { class: 'grow' }, pos), addPosition),
                data.position_pair_groups_ready ? h('details', { class: 'section-details' }, h('summary', { text: t('pairGroups') }),
                    h('p', { class: 'muted', text: t('pairHelp') }),
                    h('form', { class: 'stack', 'data-form-key': `pairs-${team.id}`, 'data-team-draft-label': `${team.name} – ${t('pairGroups')}`, onsubmit: act(async (event) => {
                        event.preventDefault();
                        const ids = pairSelects.map((node) => +node.querySelector('select').value);
                        await post('position_pair_group', { team_id: team.id, positions: ids }, event.currentTarget);
                        await render();
                    }) }, ...pairSelects, h('button', { class: 'button button-primary', text: t('pairSave') })),
                    group ? h('button', { class: 'button button-danger', type: 'button', text: t('pairRemove'), onclick: act(async () => {
                        if (!confirm(t('confirm'))) return;
                        await post('position_pair_group', { team_id: team.id, positions: [] }); await render();
                    }) }) : null) : null,
                h('details', { class: 'section-details' }, h('summary', { text: t('moreActions') }),
                    h('button', { class: 'button small button-danger', text: t('del'), onclick: act(async () => { if (confirm(t('confirm'))) { await post('team_delete', { id: team.id }); render(); } }) })));
        });
        const name = h('input', { maxlength: 100, required: true });
        nodes.push(h('details', { class: 'card section-details' }, h('summary', { text: t('addTeam') }), h('form', { class: 'stack', 'data-form-key': 'add-team', 'data-team-draft-label': t('addTeam'), onsubmit: act(async (e) => { e.preventDefault(); await post('team_save', { name: name.value }, e.currentTarget); await render(); }) },
            !data.team_leaders_ready ? h('p', { class: 'message error', text: t('leaderMigration') }) : null,
            field(t('team1'), name), h('button', { class: 'button button-primary', text: t('addTeam'), disabled: !data.team_leaders_ready }))));
        return h('div', {}, h('div', { class: 'team-drafts stack', 'data-team-drafts': '', hidden: true, role: 'region', 'aria-label': t('unsaved') },
                h('h2', { text: t('unsaved') }), h('div', { class: 'stack', 'data-team-draft-list': '' })),
            h('p', { class: 'muted', text: t('autoSaved') }), !data.five_level_priority_ready ? h('p', { class: 'message error', text: t('priorityMigration') }) : null,
            !data.position_leader_booking_ready ? h('p', { class: 'message error', text: t('leaderBookingMigration') }) : null,
            !data.position_leader_restrictions_ready ? h('p', { class: 'message error', text: t('leaderRestrictionMigration') }) : null,
            !data.team_song_access_ready ? h('p', { class: 'message error', text: t('songAccessMigration') }) : null,
            !data.optional_team_leaders_ready ? h('p', { class: 'message error', text: t('optionalLeaderMigration') }) : null,
            !data.team_auto_schedule_ready ? h('p', { class: 'message error', text: t('teamAutoScheduleMigration') }) : null,
            !data.service_order_positions_ready ? h('p', { class: 'message error', text: t('orderPositionMigration') }) : null,
            !data.position_pair_groups_ready ? h('p', { class: 'message error', text: t('pairMigration') }) : null, nodes);
    }
