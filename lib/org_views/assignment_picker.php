    function assignmentPicker(service, position, alternatives = null, displayName = null, draftAdd = null) {
        const pos = position ? null : h('select', { 'aria-label': t('positions') }, h('option', { value: '', text: t('pickPosition') }),
            data.teams.filter((team) => canPlanTeam(team.id)).map((team) => {
                const positions = teamPositions(team).filter((p) => !disabledTeamLeader(p));
                return positions.length ? h('optgroup', { label: team.name }, positions.map((p) => {
                    const state = pairState(service, p.id);
                    return h('option', { value: p.id, text: p.name, disabled: !!(state?.blocked || state?.conflict) });
                })) : null;
            }));
        const who = h('select', { 'aria-label': position ? `${service.title} – ${displayName || position.name}: ${t('people')}` : t('people') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        who.addEventListener('change', async () => {
            if (!who.value) return;
            const [selectedPosition, selectedPerson] = who.value.split(':').map(Number);
            const positionId = selectedPosition;
            if (!positionId) { errorBox.textContent = t('pickBoth'); who.value = ''; return; }
            errorBox.textContent = '';
            who.disabled = true;
            errorBox.className = 'message';
            errorBox.textContent = t('saving');
            if (pos) pos.disabled = true;
            try {
                const body = { service_id: service.id, person_id: selectedPerson, position_id: positionId };
                if (draftAdd) {
                    await draftAdd(body);
                    return;
                }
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
            const positions = alternatives || (position ? [position] : data.positions.filter((p) => p.id === +pos.value));
            const choices = positions.flatMap((p) => {
                const state = pairState(service, p.id);
                if (alternatives && (state?.blocked || state?.conflict || service.assignments.some((a) => a.position_id === p.id && a.status !== 'declined'))) return [];
                const eligible = new Set(service.eligible_people_by_position?.[p.id] || []);
                const partnerPeople = new Set(state?.partnerPeople || []);
                return data.people.filter((person) => person.active && eligible.has(person.id) && !partnerPeople.has(person.id) && person.position_ids.includes(p.id))
                    .map((person) => {
                        const skill = data.position_skill_levels_ready ? ` (${t({ 1: 'skillBeginner', 2: 'skillIntermediate', 3: 'skillAdvanced' }[person.position_levels?.[p.id] ?? 2])})` : '';
                        return h('option', { value: `${p.id}:${person.id}`, text: `${person.name}${alternatives ? ` – ${p.name}` : ''}${skill}` });
                    });
            });
            who.replaceChildren(h('option', { value: '', text: choices.length ? t('pickPerson') : t('noAvailablePeople') }), ...choices);
            who.disabled = !choices.length;
        };
        pos?.addEventListener('change', fill); fill();
        return h('div', { class: 'stack item' }, pos, who, errorBox);
    }
