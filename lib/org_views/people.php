    async function viewPeople() {
        if (peopleTeam && !data.teams.some((team) => String(team.id) === peopleTeam)) peopleTeam = '';
        const { blockouts } = atLeast('admin') ? await get('availability') : { blockouts: [] };
        const limits = atLeast('admin') ? await get('serving_limits', '&all=1') : null;
        const serviceAvailability = atLeast('admin') ? await get('service_availability', '&all=1') : null;
        const sortedPositions = [...data.teams].sort((a, b) => a.name.localeCompare(b.name, lang) || a.id - b.id)
            .flatMap((team) => teamPositions(team)).filter((position) => !disabledTeamLeader(position));
        const nodes = data.people.map((p) => {
            const name = h('input', { value: p.name, maxlength: 120, required: true }), phone = h('input', { value: p.phone, maxlength: 40, inputmode: 'tel' }), email = h('input', { value: p.email, maxlength: 190, type: 'email' });
            const checks = sortedPositions.map((pos) => {
                const label = `${data.teams.find((x) => x.id === pos.team_id)?.name || ''} – ${pos.name}`;
                const selected = p.position_ids.includes(pos.id);
                const level = h('select', { 'aria-label': `${label}: ${t('skillLevel')}`, disabled: !selected },
                    [[1, 'skillBeginner'], [2, 'skillIntermediate'], [3, 'skillAdvanced']].map(([value, key]) => h('option', { value, text: t(key), selected: value === (p.position_levels?.[pos.id] ?? 2) })));
                const levelField = field(t('skillLevel'), level);
                levelField.hidden = !selected;
                const checkbox = h('input', { type: 'checkbox', value: pos.id, checked: selected, onchange: () => { level.disabled = !checkbox.checked; levelField.hidden = !checkbox.checked; } });
                return { id: pos.id, checkbox, level, node: h('div', { class: 'stack' }, h('label', { class: 'check' }, checkbox, label), data.position_skill_levels_ready ? levelField : null) };
            });
            const personName = h('span', { class: 'name', text: p.name });
            const personTeams = h('span', { class: 'muted' });
            const updateSummary = () => {
                const teams = data.teams.filter((team) => data.positions.some((pos) => pos.team_id === team.id && p.position_ids.includes(pos.id))).map((team) => team.name);
                personName.textContent = p.name;
                personTeams.textContent = [...teams, p.user_id ? t('accountLinked') : t('invite')].join(' · ');
            };
            updateSummary();
            const errorBox = h('p', { class: 'message error', role: 'alert' });
            const form = h('form', { class: 'stack', 'data-form-key': `person-${p.id}`, style: 'margin-top:10px' },
                    h('details', { class: 'section-details', open: true }, h('summary', { text: t('details') }), h('div', { class: 'stack' }, field(t('name'), name), field(t('phone'), phone), field(t('email'), email))),
                    h('details', { class: 'section-details' }, h('summary', { text: t('positionsSkills') }),
                        h('p', { class: 'muted', text: t(data.position_skill_levels_ready ? 'skillHelp' : 'skillMigration') }),
                        h('div', { class: 'stack' }, checks.map((control) => control.node))),
                    h('div', { class: 'row' }, atLeast('admin') ? p.user_id ? h('span', { class: 'muted', text: t('accountLinked') }) : h('button', { type: 'button', class: 'button', text: t('invite'), onclick: () => inviteDialog(p) }) : null,
                        h('details', { class: 'section-details' }, h('summary', { text: t('moreActions') }),
                            h('button', { type: 'button', class: 'button button-danger', text: t('del'), onclick: act(async () => { if (confirm(t('confirm'))) { await post('person_delete', { id: p.id }); render(); } }) }))), errorBox);
            autoSavePersonForm(form, errorBox, 'person_save', () => {
                const selected = checks.filter((control) => control.checkbox.checked);
                const hiddenLeaderIds = data.positions.filter((pos) => disabledTeamLeader(pos) && p.position_ids.includes(pos.id)).map((pos) => pos.id);
                return { id: p.id, name: name.value, phone: phone.value, email: email.value, position_ids: [...selected.map((control) => control.id), ...hiddenLeaderIds],
                    ...(data.position_skill_levels_ready ? { position_levels: Object.fromEntries(selected.map((control) => [control.id, +control.level.value])) } : {}) };
            }, () => !!name.value.trim(), 'personInvalid', (body) => {
                p.name = body.name.trim(); p.phone = body.phone.trim(); p.email = body.email.trim(); p.position_ids = body.position_ids;
                if (body.position_levels) p.position_levels = { ...p.position_levels, ...body.position_levels };
                updateSummary(); filter();
            });
            return h('details', { class: 'card', 'data-person-id': p.id }, h('summary', { class: 'compact-summary' }, personName, personTeams), form,
                atLeast('admin') ? schedulingSettings('servingLimits', servingLimitsEditor({ ready: limits.ready, total: limits.total?.[p.id], teams: limits.teams?.[p.id] || {} }, p.id), p.id) : null,
                atLeast('admin') ? schedulingSettings('availability', availabilityEditor(blockouts.filter((block) => block.person_id === p.id), p.id, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[p.id] || [] }), p.id) : null);
        });
        const search = h('input', { type: 'search', value: peopleQuery, 'aria-label': t('searchPeople'), oninput: () => { peopleQuery = search.value; filter(); } });
        const teamFilter = h('select', { 'aria-label': t('teams'), onchange: () => { peopleTeam = teamFilter.value; filter(); } },
            h('option', { value: '', text: t('allTeams') }),
            data.teams.map((team) => h('option', { value: team.id, text: team.name, selected: String(team.id) === peopleTeam })));
        const empty = h('p', { class: 'muted empty-results', text: t('noPeopleMatch'), role: 'status' });
        function filter() {
            let visible = 0;
            nodes.forEach((node, index) => {
                const person = data.people[index];
                const matchesTeam = !peopleTeam || data.positions.some((pos) => pos.team_id === +peopleTeam && person.position_ids.includes(pos.id));
                node.hidden = !person.name.toLocaleLowerCase(lang).includes(peopleQuery.trim().toLocaleLowerCase(lang)) || !matchesTeam;
                if (!node.hidden) visible++;
            });
            empty.hidden = visible > 0;
        }
        filter();
        const name = h('input', { maxlength: 120, required: true });
        const add = h('details', { class: 'card section-details' }, h('summary', { text: t('addPerson') }),
            h('form', { class: 'stack', 'data-form-key': 'add-person', onsubmit: act(async (e) => {
                e.preventDefault();
                const person = await post('person_save', { name: name.value }, e.currentTarget);
                peopleQuery = ''; peopleTeam = '';
                await render();
                const card = root.querySelector(`details[data-person-id="${person.id}"]`);
                if (!card) throw new Error(t('requestFailed'));
                card.open = true;
                card.querySelector('summary').focus({ preventScroll: true });
                card.scrollIntoView({ block: 'start' });
            }) }, field(t('name'), name), h('button', { class: 'button button-primary', text: t('add') })));
        return h('div', {}, h('p', { class: 'muted', text: t('peopleAutoSaveHelp') }), h('div', { class: 'row filterbar' }, field(t('searchPeople'), search), field(t('teams'), teamFilter)), nodes, empty, add);
    }
