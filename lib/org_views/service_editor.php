    async function viewServiceEdit() {
        if (!atLeast('scheduler')) { editId = null; return viewServices(); }
        const isNew = editId === 'new';
        if (isNew && !atLeast('admin')) { editId = null; return viewServices(); }
        const { services } = await get('schedule', '&scope=month');
        const s = isNew ? { title: '', service_date: '', service_time: '', assignments: [] } : services.find((x) => x.id === editId);
        if (!s) { editId = null; return viewServices(); }
        const serviceAction = (fn) => async (event) => {
            try { return await fn(event); }
            catch (error) { WLSaveToast.error(error.message); return false; }
        };
        const locale = lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-US';
        const formattedTime = (value) => {
            if (!value) return '';
            const [hours, minutes] = value.split(':').map(Number);
            return new Date(Date.UTC(2000, 0, 1, hours, minutes)).toLocaleTimeString(locale, { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' });
        };
        const serviceDate = s.service_date ? new Date(`${s.service_date}T00:00:00Z`) : null;
        const dateLabel = serviceDate ? [
            serviceDate.toLocaleDateString(locale, { month: 'short', day: 'numeric', year: serviceDate.getUTCFullYear() !== new Date().getFullYear() ? 'numeric' : undefined, timeZone: 'UTC' }),
            serviceDate.toLocaleDateString(locale, { weekday: 'short', timeZone: 'UTC' }),
        ].join(' · ') : t('undated');
        const title = h('input', { maxlength: 200, required: true, value: s.title });
        const date = dateInput({ value: fmtDate(s.service_date) });
        const time = h('input', { type: 'time', value: String(s.service_time || '').slice(0, 5) });
        let templateSelect = null;
        if (isNew) {
            const templatesResult = await get('templates');
            templateSelect = h('select', { 'aria-label': t('template') },
                h('option', { value: '', text: t('noTemplates') }),
                ...(templatesResult.templates || []).map((template) => h('option', { value: template.id, text: `${template.name} (${template.item_count})` })));
            if ((templatesResult.templates || []).length) templateSelect.firstElementChild.textContent = t('template');
        }
        let editor;
        const resetDetails = () => {
            title.value = s.title; date.value = fmtDate(s.service_date); time.value = String(s.service_time || '').slice(0, 5);
            for (const control of [title, date, time]) WLFieldErrors.clear(control);
            delete form.dataset.edited; delete form.dataset.saveFailed;
            const state = form.querySelector(':scope > .save-state');
            if (state) state.textContent = '';
        };
        const form = h('form', { class: 'stack', 'data-form-key': `service-${editId}`, onsubmit: serviceAction(async (e) => {
            e.preventDefault();
            if (date.value.trim() && !dmyToIso(date.value)) { WLFieldErrors.show(date, t('invalidDates')); return false; }
            const r = templateSelect?.value
                ? await post('template_create', { template_id: templateSelect.value, title: title.value, service_date: date.value.trim() ? dmyToIso(date.value) : '', service_time: time.value }, e.currentTarget)
                : await post('service_save', { id: isNew ? undefined : s.id, title: title.value, service_date: date.value.trim() ? dmyToIso(date.value) : '', service_time: time.value }, e.currentTarget);
            if (isNew) { editId = r.id; history.replaceState(null, '', `#service-${r.id}`); }
            if (editor) editor.open = false;
            WLSaveToast.show(t('saved'));
            await render();
        }) }, templateSelect ? field(t('template'), templateSelect) : null, field(t('title'), title),
            h('div', { class: 'row service-detail-fields' }, field(t('date'), date), field(t('time'), time)),
            h('div', { class: 'row' }, h('button', { class: 'button button-primary', text: t('save') }),
                !isNew ? h('button', { class: 'button', type: 'button', text: t('cancel'), onclick: () => {
                    resetDetails();
                    editor.open = false;
                } }) : null));
        if (isNew) {
            return h('div', { class: 'stack' },
                h('div', {}, h('button', { class: 'button', type: 'button', onclick: closeEdit }, WLIcons.create('arrow-left'), t('backToServices'))),
                h('div', { class: 'card stack' }, h('h2', { text: t('serviceDetailHeading') }), form));
        }

        const summary = h('dl', { class: 'service-detail-summary' },
            ...[[t('title'), s.title], [t('date'), dateLabel], [t('time'), formattedTime(s.service_time) || '–']].map(([label, value]) =>
                h('div', {}, h('dt', { text: label }), h('dd', { text: value }))));
        const detailsCard = h('section', { class: 'card service-details-card' }, h('h2', { text: t('serviceDetailHeading') }), summary);
        if (atLeast('admin')) {
            editor = h('details', { class: 'service-details-edit', 'data-disclosure-key': `service-details-${s.id}`,
                ontoggle: () => { summary.hidden = editor.open; } },
                h('summary', { class: 'button service-edit-toggle', 'aria-label': t('edit'), onclick: (event) => {
                    if (editor.open && isDirty(form)) {
                        if (!confirm(t('discardChanges'))) { event.preventDefault(); return; }
                        resetDetails();
                    }
                } }, WLIcons.create('pencil'), h('span', { text: t('edit') })), form);
            detailsCard.append(editor);
        }
        const serving = h('section', { class: 'card stack' }, h('h2', { text: t('whoServes') }));
        if (!s.assignments.length) serving.append(h('p', { class: 'muted', text: t('nobodyScheduled') }));
        for (const group of data.position_pair_groups || []) {
            const state = pairState(s, group.pairs[0][0]);
            if (state?.conflict || (state?.active.length === 1 && pairState(s, group.pairs[state.active[0]][0])?.incomplete)) {
                const team = data.teams.find((item) => item.id === group.team_id);
                serving.append(h('p', { class: 'message error', text: `${team?.name || ''}: ${t(state.conflict ? 'pairConflict' : 'pairIncomplete')}` }));
            }
        }
        for (const a of s.assignments) {
            serving.append(h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${a.team} – ${a.position}: ${a.person}` }), statusBadge(a.status),
                a.decline_note ? h('span', { class: 'muted', text: a.decline_note }) : null,
                canPlanTeam(data.positions.find((position) => position.id === a.position_id)?.team_id) ? h('button', { class: 'button small', type: 'button', text: t('unassign'), onclick: serviceAction(async () => {
                    await post('unassign', { id: a.id }); WLSaveToast.show(t('saved')); await render();
                }) }) : null));
        }
        serving.append(h('strong', { text: t('addPerson') }), h('p', { class: 'muted service-add-help', text: t('serviceSchedulingHelp') }), assignmentPicker(s, null, null, null, null, true));

        const secondary = [];
        if (atLeast('admin')) {
            const result = await get('attendance', `&service=${encodeURIComponent(s.id)}`);
            let attendance = result.ready ? result.attendance : s.attendance;
            let attendanceHistory = result.history || [];
            const count = h('input', { type: 'number', min: 0, max: 10000000, step: 1, value: attendance ? String(attendance.count) : '' });
            const attendanceCard = h('section', { class: 'card stack' }, h('h2', { text: t('attendance') }),
                h('form', { class: 'stack', 'data-form-key': `attendance-${s.id}`, onsubmit: serviceAction(async (e) => {
                    e.preventDefault();
                    const saved = await post('attendance_save', { service_id: s.id, count: count.value, revision: attendance ? attendance.revision : 0 }, e.currentTarget);
                    attendance = saved.attendance;
                    WLSaveToast.show(t('saved')); await render();
                }) }, field(t('attendanceCount'), count), h('div', {}, h('button', { class: 'button button-primary', text: t('saveAttendance') }))));
            const historyList = h('div', { class: 'stack' });
            const renderHistory = () => {
                historyList.replaceChildren(...(!attendanceHistory.length ? [h('p', { class: 'muted', text: t('noAttendanceHistory') })] :
                    attendanceHistory.map((row) => h('div', { class: 'item' },
                        h('div', { text: `${row.old_count === null ? t('attendanceUnrecorded') : row.old_count} → ${row.new_count}` }),
                        h('div', { class: 'muted', text: `${row.changed_at || ''}${row.display_name || row.username ? ` · ${row.display_name || row.username}` : ''}` })))));
            };
            const from = h('input', { type: 'date', value: '' }), to = h('input', { type: 'date', value: '' });
            renderHistory();
            attendanceCard.append(h('details', { class: 'section-details', 'data-disclosure-key': `attendance-history-${s.id}` },
                h('summary', { text: t('attendanceHistory') }),
                h('div', { class: 'stack' }, h('div', { class: 'row service-history-filter' }, field(t('from'), from), field(t('to'), to),
                    h('button', { class: 'button', type: 'button', text: t('filter'), onclick: serviceAction(async () => {
                        const filtered = await get('attendance', `&service=${encodeURIComponent(s.id)}&from=${encodeURIComponent(from.value)}&to=${encodeURIComponent(to.value)}`);
                        attendanceHistory = filtered.history || []; renderHistory();
                    }) })), historyList)));
            secondary.push(attendanceCard);

            const nameInput = h('input', { name: 'template_name', required: true, maxlength: 200, value: s.title });
            const templateCard = h('section', { class: 'card stack' }, h('h2', { text: t('templates') }),
                h('form', { class: 'service-template-form', 'data-form-key': `template-${s.id}`, onsubmit: serviceAction(async (e) => {
                    e.preventDefault();
                    await post('template_save', { service_id: s.id, name: nameInput.value }, e.currentTarget);
                    WLSaveToast.show(t('saved')); await render();
                }) }, field(t('templateName'), nameInput), h('button', { class: 'button button-primary', text: t('saveAsTemplate') })));
            const templateList = await get('templates');
            if (templateList.ready) {
                templateCard.append(h('div', { class: 'stack' }, ...(templateList.templates || []).map((template) =>
                    h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${template.name} · ${template.item_count}` }),
                        h('button', { class: 'button small button-danger', type: 'button', text: t('remove'), onclick: serviceAction(async () => {
                            if (!confirm(`${t('confirm')} ${template.name}?`)) return;
                            await post('template_delete', { template_id: template.id }); WLSaveToast.show(t('saved')); await render();
                        }) })))));
            }
            secondary.push(templateCard);
        }
        return h('div', { class: 'stack service-workspace' },
            h('div', {}, h('button', { class: 'service-back', type: 'button', onclick: closeEdit }, WLIcons.create('arrow-left'), t('backToServices'))),
            h('header', { class: 'service-workspace-header' }, h('div', {}, h('h1', { text: s.title }),
                h('p', { class: 'muted', text: [dateLabel, formattedTime(s.service_time)].filter(Boolean).join(' · ') })),
                data.can_view_songs ? h('a', { class: 'button button-primary', href: `plan?org=${orgId}&id=${s.id}` }, WLIcons.create('clipboard-list'), t('serviceOrder')) : null),
            h('div', { class: 'service-workspace-columns' },
                h('div', {}, serving, detailsCard),
                h('aside', {}, secondary)),
            atLeast('admin') ? h('div', {}, h('button', { class: 'service-delete', type: 'button', text: t('del'), onclick: serviceAction(async () => {
                if (!confirm(`${t('confirmDeleteService')}\n\n${s.title}`)) return;
                if (!canLeave()) return;
                await post('service_delete', { id: s.id }); WLSaveToast.show(t('saved'));
                editId = null; writeRoute(); await render();
            }) })) : null);
    }
