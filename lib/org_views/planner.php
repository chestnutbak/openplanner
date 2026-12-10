    Object.assign(messages.en, { draftLoad: 'Load into planner', draftTitle: 'Draft schedule — not saved or notified', draftHelp: 'Review and edit assignments below. Nothing is saved or sent until you confirm.', draftSave: 'Confirm, save and notify', draftDiscard: 'Discard draft', draftRemove: 'Remove from draft', draftRestore: 'Undo removal', draftRemoved: 'Removal pending', draftAssignment: 'Draft', draftConfirm: 'Save these changes and notify newly scheduled people?' });
    Object.assign(messages.th, { draftLoad: 'โหลดลงตาราง', draftTitle: 'ตารางฉบับร่าง — ยังไม่บันทึกหรือแจ้งเตือน', draftHelp: 'ตรวจสอบและแก้ไขผู้รับใช้ด้านล่าง ระบบจะไม่บันทึกหรือส่งการแจ้งเตือนจนกว่าจะยืนยัน', draftSave: 'ยืนยัน บันทึก และแจ้งเตือน', draftDiscard: 'ละทิ้งฉบับร่าง', draftRemove: 'นำออกจากฉบับร่าง', draftRestore: 'ยกเลิกการนำออก', draftRemoved: 'รอการนำออก', draftAssignment: 'ฉบับร่าง', draftConfirm: 'บันทึกการเปลี่ยนแปลงและแจ้งผู้ที่ได้รับมอบหมายใหม่หรือไม่?' });
    Object.assign(messages.en, { plannerLocked: 'The master planner is open in another session, or your connection to the planner was lost. Close the other session or wait for its lock to expire, then try again.', plannerRetry: 'Try again' });
    Object.assign(messages.th, { plannerLocked: 'ตารางหลักเปิดอยู่ในเซสชันอื่น หรือการเชื่อมต่อขาดหาย กรุณาปิดเซสชันอื่นหรือรอให้การล็อกหมดอายุ แล้วลองอีกครั้ง', plannerRetry: 'ลองอีกครั้ง' });
    plannerLeaseToken = Array.from(crypto.getRandomValues(new Uint8Array(32)), (byte) => byte.toString(16).padStart(2, '0')).join('');
    let leaseActive = false;
    let leasePending = null;
    let leaseTimer = null;
    let leaseNotice = null;
    let leaseLeaving = false;
    let leaseResuming = null;

    function pausePlannerLease() {
        leaseActive = false;
        clearTimeout(leaseTimer);
        root.inert = true;
        root.querySelectorAll('dialog').forEach((dialog) => { dialog.inert = true; });
    }

    function enablePlannerLease() {
        root.inert = false;
        root.querySelectorAll('dialog').forEach((dialog) => { dialog.inert = false; });
    }

    async function acquirePlannerLease() {
        if (leasePending) return leasePending;
        leasePending = post('planner_lease', { token: plannerLeaseToken }).then(() => {
            if (leaseLeaving || document.hidden) { pausePlannerLease(); return; }
            leaseActive = true;
            if (!leaseResuming) enablePlannerLease();
            leaseNotice?.remove(); leaseNotice = null;
            clearTimeout(leaseTimer);
            leaseTimer = setTimeout(renewPlannerLease, 30000);
        }).finally(() => { leasePending = null; });
        return leasePending;
    }
    function showPlannerLeaseError(error) {
        pausePlannerLease();
        if (!leaseNotice) {
            leaseNotice = h('div', { class: 'card stack', style: 'position:fixed;z-index:10000;top:1rem;left:1rem;right:1rem;max-width:40rem;margin:auto' });
            document.body.append(leaseNotice);
        }
        leaseNotice.replaceChildren(h('p', { class: 'message error', role: 'alert', text: `${t('plannerLocked')} ${error.message}` }),
            h('button', { type: 'button', class: 'button button-primary', text: t('plannerRetry'), onclick: async (event) => {
                event.currentTarget.disabled = true;
                try { await resumePlannerLease(); }
                catch (nextError) { showPlannerLeaseError(nextError); }
            } }));
    }
    async function renewPlannerLease() {
        if (leaseLeaving || document.hidden) return;
        try { await acquirePlannerLease(); }
        catch (error) { showPlannerLeaseError(error); }
    }
    async function resumePlannerLease() {
        if (leaseResuming || leaseLeaving || document.hidden || !orgId || !auth.user) return leaseResuming;
        pausePlannerLease();
        leaseResuming = (async () => {
            if (leasePending) await leasePending;
            await acquirePlannerLease();
            if (!leaseActive) return;
            await render();
            if (leaseActive && !leaseLeaving && !document.hidden) enablePlannerLease();
        })().catch(showPlannerLeaseError).finally(() => { leaseResuming = null; });
        return leaseResuming;
    }
    beforeOrgNavigation = async () => {
        leaseLeaving = true;
        pausePlannerLease();
        try {
            if (leasePending) await leasePending;
            await post('planner_lease', { token: plannerLeaseToken, release: true });
        } catch (error) {
            leaseLeaving = false;
            showPlannerLeaseError(error);
            throw error;
        }
    };
    window.addEventListener('pagehide', () => {
        leaseLeaving = true;
        pausePlannerLease();
        const release = () => fetch('org.php?action=planner_lease', {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf },
            body: JSON.stringify({ org: orgId, token: plannerLeaseToken, release: true }),
        }).then((response) => {
            if (!response.ok) throw new Error(`Planner lease release failed (${response.status}).`);
        }).catch((error) => console.warn('Planner lease release failed.', error));
        if (leasePending) leasePending.finally(release).catch(() => {});
        else release();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) { leaseLeaving = false; void resumePlannerLease(); }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) pausePlannerLease();
        else void resumePlannerLease();
    });
    window.addEventListener('focus', () => { void resumePlannerLease(); });
    window.addEventListener('online', () => { void resumePlannerLease(); });

    let draftBusy = false;
    async function updatePlannerDraft(next, commit = false) {
        if (draftBusy) throw new Error(t('saving'));
        draftBusy = true;
        try {
            await post('schedule_draft', { month: next.month, additions: next.additions, removals: next.removals, commit });
            plannerDraft = commit ? null : next;
            if (commit) say(t('autoDone'), true);
            await render();
        } finally { draftBusy = false; }
    }
    function autoScheduler(month) {
        const out = h('div', { class: 'stack' });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const perform = async (event) => {
            const button = event.currentTarget;
            button.disabled = true; errorBox.textContent = '';
            try { await run(); }
            catch (error) { errorBox.textContent = error.message; }
            finally { button.disabled = false; }
        };
        const run = async () => {
            const r = await post('autoschedule', { month });
            out.replaceChildren();
            if (!r.assignments.length && !r.unfilled.length) out.append(h('p', { class: 'muted', text: t('autoNone') }));
            out.append(...r.assignments.map((a) => h('div', { class: 'item' }, h('span', { class: 'name', text: `${a.person} → ${a.team} – ${a.position}` }), h('div', { class: 'muted', text: `${a.service} · ${fmtDate(a.date, a.time)}` }))));
            if (r.unfilled.length) out.append(h('p', { class: 'muted', text: `${t('autoUnfilled')}: ` + r.unfilled.map((u) => `${u.service} (${u.team} – ${u.reason ? t(u.reason === 'pair_conflict' ? 'pairConflict' : 'pairUnavailable') : `${u.position} ×${u.missing}`})`).join('; ') }));
            out.append(h('button', { class: 'button button-primary', type: 'button', text: t('draftLoad'), onclick: async (event) => {
                const button = event.currentTarget;
                button.disabled = true; errorBox.textContent = '';
                try {
                    const additions = r.assignments.map(({ service_id, position_id, person_id }) => ({ service_id, position_id, person_id }));
                    const draft = { month, additions, removals: [] };
                    await post('schedule_draft', { ...draft, commit: false });
                    plannerDraft = draft;
                    button.closest('dialog').close();
                    await render();
                } catch (error) { errorBox.textContent = error.message; }
                finally { button.disabled = false; }
            } }));
        };
        return h('div', { class: 'stack' }, h('p', { class: 'muted', text: t('autoHelp') }), h('button', { class: 'button button-primary', type: 'button', text: t('autoSchedule'), onclick: perform }), errorBox, out);
    }

    const plannerHighlights = new Set();
    async function viewPlanner() {
        if (!leaseActive) {
            try { await acquirePlannerLease(); }
            catch (error) {
                return h('div', { class: 'stack' }, h('p', { class: 'message error', role: 'alert', text: `${t('plannerLocked')} ${error.message}` }),
                    h('button', { type: 'button', class: 'button', text: t('plannerRetry'), onclick: () => render().catch((nextError) => say(nextError.message)) }));
            }
        }
        const { services, month, previous_month, next_month, database_now } = await get('schedule', `&scope=planner${plannerMonth ? `&month=${encodeURIComponent(plannerMonth)}` : ''}`);
        if (plannerDraft) {
            const projected = await post('schedule_draft', { ...plannerDraft, commit: false });
            const removed = new Set(plannerDraft.removals.map((entry) => entry.id));
            for (const service of services) {
                service.removed_assignments = service.assignments.filter((a) => removed.has(a.id));
                service.assignments = service.assignments.filter((a) => !removed.has(a.id));
                if (projected.eligible[service.id]) service.eligible_people_by_position = projected.eligible[service.id];
                for (const addition of plannerDraft.additions.filter((a) => a.service_id === service.id)) {
                    const person = data.people.find((p) => p.id === addition.person_id);
                    const position = data.positions.find((p) => p.id === addition.position_id);
                    service.assignments.push({ ...addition, person: person.name, position: position.name, status: 'draft', draft: true });
                }
                for (const assignment of service.assignments) {
                    Object.assign(assignment, projected.conflicts[`${service.id}:${assignment.position_id}:${assignment.person_id}`]);
                }
            }
        }
        const monthLabel = new Date(`${month}-01T00:00:00Z`).toLocaleDateString(lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        plannerMonth = month;
        const changeMonth = (value) => act(async () => { if (!canLeave()) return; plannerDraft = null; plannerMonth = value; writeRoute(); await render(); });
        const teamFilter = h('select', { 'aria-label': t('teams'), onchange: () => {
            plannerTeam = teamFilter.value;
            if (document.documentElement.dataset.inputMethod === 'touch') teamFilter.blur();
            render().catch((error) => say(error.message));
        } },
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
            h('button', { class: 'button button-primary', type: 'button', text: t('autoSchedule'), disabled: !!plannerDraft, onclick: () => showDialog(t('autoSchedule'), autoScheduler(month)) }),
            h('details', { class: 'section-details planner-help' }, h('summary', { text: t('help') }),
                h('p', { class: 'muted', text: t('plannerHelp') }), h('p', { class: 'muted', text: t('schedulingHelp') }), h('p', { class: 'muted', text: t('plannerFilterHelp') })));
        if (!services.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noServices') }));
        if (!data.positions.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noPositionsHelp') }),
            atLeast('admin') ? h('a', { class: 'button', href: `teams.php?org=${orgId}`, text: t('teams') }) : null);
        const positionIds = new Set(visiblePositions.map((position) => position.id));
        const unavailableForService = (service, assignment) => service.unavailable_person_ids?.includes(assignment.person_id);
        const hasConflict = (service, assignment) => {
            const pair = pairState(service, assignment.position_id);
            return assignment.status !== 'declined' && (assignment.leader_conflict || unavailableForService(service, assignment) || assignment.date_conflict
                || assignment.schedule_conflicts?.length || Object.keys(assignment.limit_conflicts || {}).length || pair?.conflict || pair?.incomplete);
        };
        let openSlots = 0, pending = 0, conflicts = 0;
        const pendingRequests = new Set();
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
            for (const assignment of assignments) {
                for (const exchange of assignment.pending_exchanges || []) pendingRequests.add(exchange.id);
            }
            conflicts += assignments.filter((assignment) => hasConflict(service, assignment)).length;
        }
        pending += pendingRequests.size;
        const summary = h('div', { class: 'planner-summary', role: 'group', 'aria-label': t('plannerHighlights') },
            ...[[openSlots, 'openSlots'], [pending, 'pendingResponses'], [conflicts, 'conflicts']].map(([count, label]) => h('button', {
                type: 'button', text: `${t(label)}: ${count}`, 'aria-pressed': String(plannerHighlights.has(label)),
                onclick: (event) => {
                    if (plannerHighlights.has(label)) plannerHighlights.delete(label); else plannerHighlights.add(label);
                    event.currentTarget.setAttribute('aria-pressed', String(plannerHighlights.has(label)));
                    for (const cell of table.querySelectorAll('td[data-planner-kinds]')) {
                        cell.classList.toggle('planner-highlight', cell.dataset.plannerKinds.split(' ').some((kind) => plannerHighlights.has(kind)));
                    }
                },
            })));
        const draftControls = plannerDraft ? h('div', { class: 'card stack' },
            h('strong', { text: t('draftTitle') }), h('p', { class: 'muted', text: t('draftHelp') }),
            h('div', { class: 'row' },
                h('button', { class: 'button button-primary', type: 'button', text: t('draftSave'), disabled: !plannerDraft.additions.length && !plannerDraft.removals.length, onclick: act(async (event) => {
                    if (!confirm(t('draftConfirm'))) return;
                    const button = event.currentTarget;
                    button.disabled = true;
                    try { await updatePlannerDraft(plannerDraft, true); } finally { button.disabled = false; }
                }) }),
                h('button', { class: 'button', type: 'button', text: t('draftDiscard'), onclick: act(async () => { if (!confirm(t('discardChanges'))) return; plannerDraft = null; await render(); }) }))) : null;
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
        let lastTeamId = null;
        const rowGroups = [];
        for (const { positions, name } of rowsForPositions) {
            const position = positions[0];
            const ids = new Set(positions.map((p) => p.id));
            if (lastTeamId !== position.team_id) {
                rowGroups.push([h('tr', { class: 'planner-team' }, h('th', { scope: 'rowgroup', colspan: services.length + 1 },
                    h('span', { text: data.teams.find((team) => team.id === position.team_id)?.name || '' })))]);
            }
            lastTeamId = position.team_id;
            const row = h('tr', {},
            h('th', { scope: 'row' }, h('div', { class: 'name', text: name })),
            services.map((service) => {
                const assignments = service.assignments.filter((assignment) => ids.has(assignment.position_id));
                const removedAssignments = (service.removed_assignments || []).filter((assignment) => ids.has(assignment.position_id));
                const filledSlots = assignments.filter((assignment) => assignment.status !== 'declined').length;
                const pair = pairState(service, position.id);
                const incomplete = pair?.active.length === 1 && pairState(service, pair.group.pairs[pair.active[0]][0])?.incomplete;
                const hasOpenSlot = !pair?.conflict && (positions.length > 1 || !pair?.blocked) && filledSlots < position.slots;
                const kinds = [
                    hasOpenSlot ? 'openSlots' : '',
                    assignments.some((assignment) => assignment.status === 'pending' || assignment.pending_exchanges?.length) ? 'pendingResponses' : '',
                    (assignments.some((assignment) => hasConflict(service, assignment)) || pair?.conflict || (incomplete && (positions.length > 1 || !pair.blocked))) ? 'conflicts' : '',
                ].filter(Boolean);
                const editable = assignments.length && canPlanTeam(position.team_id);
                return h('td', { 'data-planner-kinds': kinds.join(' '), class: [kinds.some((kind) => plannerHighlights.has(kind)) ? 'planner-highlight' : '', editable ? 'planner-editable' : ''].filter(Boolean).join(' ') }, assignments.map((assignment) => h('div', { class: 'item planner-assignment' },
                    h('div', { class: 'name', text: assignment.person }),
                    assignment.draft ? h('span', { class: 'badge', text: t('draftAssignment') })
                        : assignment.pending_exchanges?.length
                            ? [...new Set(assignment.pending_exchanges.map((exchange) => exchange.kind))].map((kind) => h('span', { class: 'badge schedule-exchange-badge', text: t(kind === 'swap' ? 'pendingSwap' : 'pendingSubstitute') }))
                            : statusBadge(assignment.status),
                    ...(assignment.pending_exchanges || []).map((exchange) => h('div', { class: 'planner-exchange muted', text: exchange.kind === 'swap'
                        ? t('plannerSwapWith').replace('{name}', exchange.person).replace('{service}', [exchange.service, fmtDate(exchange.date, exchange.time)].filter(Boolean).join(' · '))
                        : t('plannerSubstituteWith').replace('{name}', exchange.person) })),
                    positions.length > 1 ? h('div', { class: 'muted', text: data.positions.find((p) => p.id === assignment.position_id)?.name || '' }) : null,
                    assignment.status !== 'declined' && assignment.leader_conflict ? h('div', { class: 'planner-conflict', text: t('leaderPositionConflict') }) : null,
                    assignment.status !== 'declined' && unavailableForService(service, assignment) ? h('div', { class: 'planner-conflict', text: t('availabilityConflict') }) : null,
                    assignment.status !== 'declined' && assignment.date_conflict ? h('div', { class: 'planner-conflict', text: t('dateUnavailable') }) : null,
                    ...(assignment.status !== 'declined' ? (assignment.schedule_conflicts || []).map((other) => h('div', { class: 'planner-conflict', text: t('plannerTimeConflict').replace('{assignment}', [other.position, other.team, other.service, fmtDate(other.date, other.time)].filter(Boolean).join(' · ')) })) : []),
                    ...(assignment.status !== 'declined' ? Object.entries(assignment.limit_conflicts || {}).map(([kind, limit]) => h('div', { class: 'planner-conflict', text: t(kind === 'total' ? 'plannerTotalLimit' : 'plannerTeamLimit').replace('{count}', limit.count).replace('{limit}', limit.limit) })) : []),
                    canPlanTeam(position.team_id) && (!plannerDraft || service.service_date >= database_now.slice(0, 10)) ? h('button', { class: 'planner-remove', type: 'button', text: '×', 'aria-label': `${t(plannerDraft ? 'draftRemove' : 'unassign')}: ${assignment.person} · ${service.title}`, onclick: act(async (event) => {
                        const button = event.currentTarget;
                        if (!plannerDraft && !confirm([t('plannerRemoveConfirm').replace('{name}', assignment.person), assignment.pending_exchanges?.length ? t('plannerRemovePending') : ''].filter(Boolean).join('\n\n'))) return;
                        button.disabled = true;
                        try {
                            if (plannerDraft) {
                                const next = { ...plannerDraft, additions: [...plannerDraft.additions], removals: [...plannerDraft.removals] };
                                if (assignment.draft) next.additions = next.additions.filter((a) => !(a.service_id === service.id && a.position_id === assignment.position_id && a.person_id === assignment.person_id));
                                else next.removals.push({ id: assignment.id, status: assignment.status });
                                await updatePlannerDraft(next);
                            } else {
                                await post('unassign', { id: assignment.id });
                                await render();
                                say(t('saved'), true);
                            }
                        } finally { button.disabled = false; }
                    }) }) : null)),
                    removedAssignments.map((assignment) => h('div', { class: 'item' },
                        h('div', { class: 'name', text: assignment.person }), h('span', { class: 'badge', text: t('draftRemoved') }),
                        positions.length > 1 ? h('div', { class: 'muted', text: assignment.position }) : null,
                        h('button', { class: 'button small', type: 'button', text: t('draftRestore'), onclick: act(async (event) => {
                            const button = event.currentTarget; button.disabled = true;
                            try { await updatePlannerDraft({ ...plannerDraft, removals: plannerDraft.removals.filter((entry) => entry.id !== assignment.id) }); }
                            finally { button.disabled = false; }
                        }) }))),
                    pair?.conflict ? h('p', { class: 'planner-conflict', text: t('pairConflict') }) : incomplete && (positions.length > 1 || !pair.blocked) ? h('p', { class: 'planner-conflict', text: t('pairIncomplete') }) : positions.length === 1 && pair?.blocked ? h('p', { class: 'muted', text: t('pairInactive') }) : null,
                    hasOpenSlot && canPlanTeam(position.team_id) && (!plannerDraft || service.service_date >= database_now.slice(0, 10))
                        ? h('details', { class: `planner-assign${filledSlots ? ' planner-add' : ''}`, 'data-disclosure-key': `planner-${service.id}-${positions.map((p) => p.id).join('-')}` },
                            h('summary', { text: `+ ${t(filledSlots ? 'addPerson' : 'plannerAssign')}` }),
                            assignmentPicker(service, position, positions.length > 1 ? positions : null, name, plannerDraft ? async (addition) => {
                                await updatePlannerDraft({ ...plannerDraft, additions: [...plannerDraft.additions, addition] });
                            } : null)) : null);
            }));
            rowGroups[rowGroups.length - 1].push(row);
        }
        const table = h('table', { class: 'planner-table', 'aria-label': t('masterPlanner') },
            h('thead', {}, h('tr', {}, h('th', { scope: 'col', text: t('positions') }), services.map((service) => h('th', { scope: 'col' },
                h('div', { class: 'name', text: service.title }), h('div', { class: 'muted', text: scheduleDateParts(service.service_date, service.service_time).join(' · ') }))))),
            rowGroups.map((rows) => h('tbody', {}, rows)));
        return h('div', { class: 'stack' }, navigation, draftControls, summary,
            h('div', { class: 'planner-scroll', tabindex: '0', role: 'region', 'aria-label': t('masterPlanner') }, table));
    }
