    function assignmentPicker(service, position) {
        const pos = position ? null : h('select', { 'aria-label': t('positions') }, h('option', { value: '', text: t('pickPosition') }),
            data.teams.filter((team) => canPlanTeam(team.id)).map((team) => {
                const positions = teamPositions(team).filter((p) => !disabledTeamLeader(p));
                return positions.length ? h('optgroup', { label: team.name }, positions.map((p) => {
                    const state = pairState(service, p.id);
                    return h('option', { value: p.id, text: p.name, disabled: !!(state?.blocked || state?.conflict) });
                })) : null;
            }));
        const who = h('select', { 'aria-label': position ? `${service.title} – ${position.name}: ${t('people')}` : t('people') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        who.addEventListener('change', async () => {
            if (!who.value) return;
            const positionId = position?.id || +pos.value;
            if (!positionId) { errorBox.textContent = t('pickBoth'); who.value = ''; return; }
            errorBox.textContent = '';
            who.disabled = true;
            errorBox.className = 'message';
            errorBox.textContent = t('saving');
            if (pos) pos.disabled = true;
            try {
                const body = { service_id: service.id, person_id: +who.value, position_id: positionId };
                for (;;) {
                    try { await post('assign', body); break; }
                    catch (error) {
                        if (error.code === 'blocked' && !body.force) {
                            if (!confirm(t('blocked'))) return;
                            body.force = true;
                        } else if (error.code === 'schedule_conflict' && !body.force_conflict) {
                            if (!confirm(t('scheduleConflict'))) return;
                            body.force_conflict = true;
                        } else { throw error; }
                    }
                }
                say(t('saved'), true);
                await render();
            } catch (error) { errorBox.className = 'message error'; errorBox.textContent = error.message; }
            finally { if (errorBox.textContent === t('saving')) errorBox.textContent = ''; who.value = ''; who.disabled = false; if (pos) pos.disabled = false; }
        });
        const fill = () => {
            const positionId = position?.id || +pos.value;
            const eligible = new Set(service.eligible_people_by_position?.[positionId] || []);
            const partnerPeople = new Set(pairState(service, positionId)?.partnerPeople || []);
            const people = data.people.filter((p) => p.active && eligible.has(p.id) && !partnerPeople.has(p.id) && (!positionId || p.position_ids.includes(positionId)));
            who.replaceChildren(h('option', { value: '', text: people.length ? t('pickPerson') : t('noAvailablePeople') }),
                ...people.map((p) => h('option', { value: p.id, text: data.position_skill_levels_ready
                    ? `${p.name} (${t({ 1: 'skillBeginner', 2: 'skillIntermediate', 3: 'skillAdvanced' }[p.position_levels?.[positionId] ?? 2])})` : p.name })));
            who.disabled = !people.length || !positionId;
        };
        pos?.addEventListener('change', fill); fill();
        return h('div', { class: 'stack item' }, pos, who, errorBox);
    }
