    function autoScheduler(month) {
        const out = h('div', { class: 'stack' });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const perform = (commit) => async (event) => {
            const button = event.currentTarget;
            button.disabled = true; errorBox.textContent = '';
            try { await run(commit); }
            catch (error) { errorBox.textContent = error.message; }
            finally { button.disabled = false; }
        };
        const run = async (commit) => {
            const r = await post('autoschedule', { commit, month });
            out.replaceChildren();
            if (commit) { say(t('autoDone'), true); await render(); return; }
            if (!r.assignments.length && !r.unfilled.length) { out.append(h('p', { class: 'muted', text: t('autoNone') })); return; }
            out.append(...r.assignments.map((a) => h('div', { class: 'item' }, h('span', { class: 'name', text: `${a.person} → ${a.team} – ${a.position}` }), h('div', { class: 'muted', text: `${a.service} · ${fmtDate(a.date, a.time)}` }))));
            if (r.unfilled.length) out.append(h('p', { class: 'muted', text: `${t('autoUnfilled')}: ` + r.unfilled.map((u) => `${u.service} (${u.team} – ${u.reason ? t(u.reason === 'pair_conflict' ? 'pairConflict' : 'pairUnavailable') : `${u.position} ×${u.missing}`})`).join('; ') }));
            if (r.assignments.length) out.append(h('button', { class: 'button button-primary', type: 'button', text: t('autoConfirm'), onclick: perform(true) }));
        };
        return h('div', { class: 'stack' }, h('p', { class: 'muted', text: t('autoHelp') }), h('button', { class: 'button button-primary', type: 'button', text: t('autoSchedule'), onclick: perform(false) }), errorBox, out);
    }

    async function viewPlanner() {
        const { services, month, previous_month, next_month } = await get('schedule', `&scope=planner${plannerMonth ? `&month=${encodeURIComponent(plannerMonth)}` : ''}`);
        const monthLabel = new Date(`${month}-01T00:00:00Z`).toLocaleDateString(lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        plannerMonth = month;
        const changeMonth = (value) => act(async () => { if (!canLeave()) return; plannerMonth = value; writeRoute(); await render(); });
        const teamFilter = h('select', { 'aria-label': t('teams'), onchange: () => { plannerTeam = teamFilter.value; render().catch((error) => say(error.message)); } },
            h('option', { value: '', text: t('allTeams') }),
            data.teams.map((team) => h('option', { value: team.id, text: team.name, selected: String(team.id) === plannerTeam })));
        const visibleTeams = data.teams.filter((team) => !plannerTeam || String(team.id) === plannerTeam);
        const visiblePositions = visibleTeams.flatMap((team) => teamPositions(team, true)).filter((position) => !disabledTeamLeader(position));
        const navigation = h('div', { class: 'planner-toolbar' },
            h('strong', { text: monthLabel }),
            h('div', { class: 'row' },
                h('button', { class: 'button', type: 'button', text: t('previousMonth'), disabled: !previous_month, onclick: changeMonth(previous_month) }),
                h('button', { class: 'button', type: 'button', text: t('currentMonth'), onclick: changeMonth(null) }),
                h('button', { class: 'button', type: 'button', text: t('nextMonth'), onclick: changeMonth(next_month) })),
            h('div', { class: 'field' }, teamFilter),
            h('button', { class: 'button', type: 'button', text: t('autoSchedule'), onclick: () => showDialog(t('autoSchedule'), autoScheduler(month)) }),
            h('details', { class: 'section-details planner-help' }, h('summary', { text: t('help') }),
                h('p', { class: 'muted', text: t('plannerHelp') }), h('p', { class: 'muted', text: t('schedulingHelp') }), h('p', { class: 'muted', text: t('plannerFilterHelp') })));
        const { blockouts } = atLeast('admin') ? await get('availability') : { blockouts: [] };
        if (!services.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noServices') }));
        if (!data.positions.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noPositionsHelp') }),
            atLeast('admin') ? h('a', { class: 'button', href: `teams.php?org=${orgId}`, text: t('teams') }) : null);
        const positionIds = new Set(visiblePositions.map((position) => position.id));
        const hasConflict = (service, assignment) => assignment.status !== 'declined' && (assignment.leader_conflict || service.unavailable_person_ids?.includes(assignment.person_id) || blockouts.some((block) => block.person_id === assignment.person_id && service.service_date && block.start_date <= service.service_date && block.end_date >= service.service_date));
        let openSlots = 0, pending = 0, conflicts = 0;
        for (const service of services) {
            const assignments = service.assignments.filter((assignment) => positionIds.has(assignment.position_id));
            const countedGroups = new Set();
            for (const position of visiblePositions) {
                const state = pairState(service, position.id);
                if (state) {
                    if (countedGroups.has(state.group.team_id)) continue;
                    countedGroups.add(state.group.team_id);
                    if (!state.conflict) openSlots += state.active.length ? state.group.pairs[state.active[0]].filter((id) => !assignments.some((a) => a.position_id === id && a.status !== 'declined')).length : 2;
                } else openSlots += Math.max(0, position.slots - assignments.filter((assignment) => assignment.position_id === position.id && assignment.status !== 'declined').length);
            }
            pending += assignments.filter((assignment) => assignment.status === 'pending').length;
            conflicts += assignments.filter((assignment) => hasConflict(service, assignment)).length;
        }
        const summary = h('p', { class: 'planner-summary', role: 'status' },
            ...[[openSlots, 'openSlots'], [pending, 'pendingResponses'], [conflicts, 'conflicts']].map(([count, label]) => h('span', { text: `${t(label)}: ${count}` })));
        const rowsForPositions = [];
        const mergedIds = new Set();
        for (const position of visiblePositions) {
            if (mergedIds.has(position.id)) continue;
            const group = (data.position_pair_groups || []).find((g) => g.pairs.some((pair) => pair.includes(position.id)));
            const index = group?.pairs[0].includes(position.id) ? group.pairs[0].indexOf(position.id) : group?.pairs[1].indexOf(position.id);
            const other = group && visiblePositions.find((p) => p.id !== position.id && (p.id === group.pairs[0][index] || p.id === group.pairs[1][index]));
            const positions = other ? [position, other] : [position];
            positions.forEach((p) => mergedIds.add(p.id));
            const bases = positions.map((p) => p.name.replace(/\s*(?:\([^()]+\)|\[[^\[\]]+\])\s*$/, '').trim());
            const name = positions.length === 2 && bases[0] && bases[0].toLocaleLowerCase() === bases[1].toLocaleLowerCase()
                ? bases[0] : positions.map((p) => p.name).join(' / ');
            rowsForPositions.push({ positions, name });
        }
        const rows = rowsForPositions.map(({ positions, name }) => {
            const position = positions[0];
            const ids = new Set(positions.map((p) => p.id));
            return h('tr', {},
            h('th', { scope: 'row' }, h('div', { class: 'name', text: name }), h('div', { class: 'muted', text: data.teams.find((team) => team.id === position.team_id)?.name || '' })),
            services.map((service) => {
                const assignments = service.assignments.filter((assignment) => ids.has(assignment.position_id));
                const filledSlots = assignments.filter((assignment) => assignment.status !== 'declined').length;
                const pair = pairState(service, position.id);
                const incomplete = pair?.active.length === 1 && pairState(service, pair.group.pairs[pair.active[0]][0])?.incomplete;
                return h('td', {}, assignments.length ? assignments.map((assignment) => h('div', { class: 'item' },
                    h('div', { class: 'name', text: assignment.person }), statusBadge(assignment.status),
                    positions.length > 1 ? h('div', { class: 'muted', text: data.positions.find((p) => p.id === assignment.position_id)?.name || '' }) : null,
                    assignment.leader_conflict ? h('div', { class: 'message error', text: t('leaderPositionConflict') }) : null,
                    (service.unavailable_person_ids?.includes(assignment.person_id) || blockouts.some((block) => block.person_id === assignment.person_id && service.service_date && block.start_date <= service.service_date && block.end_date >= service.service_date))
                        ? h('div', { class: 'message error', text: t('availabilityConflict') }) : null)) : h('p', { class: 'muted', text: t('unassigned') }),
                    pair?.conflict ? h('p', { class: 'message error', text: t('pairConflict') }) : incomplete && (positions.length > 1 || !pair.blocked) ? h('p', { class: 'message error', text: t('pairIncomplete') }) : positions.length === 1 && pair?.blocked ? h('p', { class: 'muted', text: t('pairInactive') }) : null,
                    !pair?.conflict && (positions.length > 1 || !pair?.blocked) && filledSlots < position.slots && canPlanTeam(position.team_id)
                        ? assignmentPicker(service, position, positions.length > 1 ? positions : null, name) : null);
            }));
        });
        const table = h('table', { class: 'planner-table', 'aria-label': t('masterPlanner') },
            h('thead', {}, h('tr', {}, h('th', { scope: 'col', text: t('positions') }), services.map((service) => h('th', { scope: 'col' },
                h('div', { class: 'name', text: service.title }), h('div', { class: 'muted', text: fmtDate(service.service_date, service.service_time) || t('undated') }))))),
            h('tbody', {}, rows));
        return h('div', { class: 'stack' }, navigation, summary,
            h('div', { class: 'planner-scroll', tabindex: '0', role: 'region', 'aria-label': t('masterPlanner') }, table));
    }
