    async function viewServiceEdit() {
        if (!atLeast('scheduler')) { editId = null; return viewServices(); }
        const isNew = editId === 'new';
        if (isNew && !atLeast('admin')) { editId = null; return viewServices(); }
        const { services } = await get('schedule', '&scope=month');
        const s = isNew ? { title: '', service_date: '', service_time: '', assignments: [] } : services.find((x) => x.id === editId);
        if (!s) { editId = null; return viewServices(); }
        const title = h('input', { maxlength: 200, required: true, value: s.title }), date = dateInput({ value: fmtDate(s.service_date) }), time = h('input', { type: 'time', value: String(s.service_time || '').slice(0, 5) });
        let templateSelect = null;
        if (isNew && atLeast('admin')) {
            const templatesResult = await get('templates');
            templateSelect = h('select', { 'aria-label': t('template') },
                h('option', { value: '', text: t('noTemplates') }),
                ...(templatesResult.templates || []).map((template) => h('option', { value: template.id, text: `${template.name} (${template.item_count})` })));
            if ((templatesResult.templates || []).length) templateSelect.firstElementChild.textContent = t('template');
        }
        const details = h('form', { class: 'card stack', 'data-form-key': `service-${editId}`, onsubmit: act(async (e) => {
            e.preventDefault();
            if (date.value.trim() && !dmyToIso(date.value)) { WLFieldErrors.show(date, t('invalidDates')); return false; }
            const r = templateSelect?.value
                ? await post('template_create', { template_id: templateSelect.value, title: title.value, service_date: date.value.trim() ? dmyToIso(date.value) : '', service_time: time.value }, e.currentTarget)
                : await post('service_save', { id: isNew ? undefined : s.id, title: title.value, service_date: date.value.trim() ? dmyToIso(date.value) : '', service_time: time.value }, e.currentTarget);
            if (isNew) { editId = r.id; history.replaceState(null, '', `#service-${r.id}`); }
            say(t('saved'), true); await render();
        }) }, h('h2', { text: t('serviceDetails') }), templateSelect ? field(t('template'), templateSelect) : null, field(t('title'), title), h('div', { class: 'row' }, field(t('date'), date), field(t('time'), time)), h('div', { class: 'row' }, h('button', { class: 'button button-primary', text: templateSelect?.value ? t('createFromTemplate') : t('save') })));
        const nodes = [h('div', {}, h('button', { class: 'button', type: 'button', onclick: closeEdit }, WLIcons.create('arrow-left'), t('backToServices'))),
            atLeast('admin') ? details : h('div', { class: 'card' }, h('h2', { text: s.title }), h('p', { class: 'muted', text: fmtDate(s.service_date, s.service_time) }))];
        if (!isNew) {
            if (atLeast('admin')) {
                const templateCard = h('div', { class: 'card stack' }, h('h2', { text: t('templates') }),
                    h('form', { class: 'row', onsubmit: act(async (e) => {
                        e.preventDefault();
                        const nameInput = e.currentTarget.querySelector('[name="template_name"]');
                        await post('template_save', { service_id: s.id, name: nameInput.value }, e.currentTarget);
                        say(t('templateSaved'), true);
                        await render();
                    }) }, field(t('templateName'), h('input', { name: 'template_name', required: true, maxlength: 200, value: s.title })),
                        h('button', { class: 'button button-primary', text: t('saveAsTemplate') })));
                const templateList = await get('templates');
                if (templateList.ready) {
                    templateCard.append(h('div', { class: 'stack' }, ...(templateList.templates || []).map((template) =>
                        h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${template.name} · ${template.item_count}` }),
                            h('button', { class: 'button small button-danger', type: 'button', text: t('remove'), onclick: act(async () => {
                                if (!confirm(`${t('confirm')} ${template.name}?`)) return;
                                await post('template_delete', { template_id: template.id });
                                await render();
                            }) })))));
                }
                nodes.push(templateCard);
            }
            if (atLeast('scheduler')) {
                const signupCard = h('div', { class: 'card stack' }, h('h2', { text: t('volunteerSignup') }),
                    h('div', { class: 'row' },
                        atLeast('admin') ? h('button', { class: 'button button-primary', type: 'button', text: t('openSignup'), onclick: act(async () => { await post('signup_open_save', { service_id: s.id, open: true }); await render(); }) }) : null,
                        atLeast('admin') ? h('button', { class: 'button', type: 'button', text: t('closeSignup'), onclick: act(async () => { await post('signup_open_save', { service_id: s.id, open: false }); await render(); }) }) : null));
                if (atLeast('scheduler')) {
                    const review = await get('signup_review_list');
                    const mine = (review.requests || []).filter((request) => Number(request.service_id) === Number(s.id));
                    signupCard.append(h('h3', { text: t('signupRequests') }));
                    if (!mine.length) signupCard.append(h('p', { class: 'muted', text: t('noSignupOpen') }));
                    for (const request of mine) {
                        signupCard.append(h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${request.person} · ${request.position}` }),
                            h('button', { class: 'button small button-primary', type: 'button', text: t('approve'), onclick: act(async () => { await post('signup_review', { request_id: request.id, decision: 'approved' }); await render(); }) }),
                            h('button', { class: 'button small button-danger', type: 'button', text: t('reject'), onclick: act(async () => { await post('signup_review', { request_id: request.id, decision: 'rejected' }); await render(); }) })));
                    }
                }
                nodes.push(signupCard);
            }
            if (atLeast('admin')) {
                let attendance = s.attendance;
                let attendanceHistory = [];
                if (typeof get === 'function') {
                    try {
                        const result = await get('attendance', `&service=${encodeURIComponent(s.id)}`);
                        if (result.ready) {
                            attendance = result.attendance;
                            attendanceHistory = result.history || [];
                        }
                    } catch (error) {
                        if (error.code !== 'forbidden') throw error;
                    }
                }
                const count = h('input', { type: 'number', min: 0, max: 10000000, step: 1, value: attendance ? String(attendance.count) : '' });
                const attendanceCard = h('div', { class: 'card stack' });
                attendanceCard.append(h('h2', { text: t('attendance') }));
                attendanceCard.append(h('form', { class: 'stack', onsubmit: act(async (e) => {
                    e.preventDefault();
                    const result = await post('attendance_save', { service_id: s.id, count: count.value, revision: attendance ? attendance.revision : 0 }, e.currentTarget);
                    attendance = result.attendance;
                    s.attendance = attendance;
                    say(t('attendanceSaved'), true);
                    await render();
                }) }, field(t('attendanceCount'), count), h('div', { class: 'row' }, h('button', { class: 'button button-primary', text: t('saveAttendance') }))));
                const historySection = h('section', { class: 'stack' });
                historySection.append(h('h3', { text: t('attendanceHistory') }));
                const historyList = h('div', { class: 'stack' });
                const renderHistory = () => {
                    historyList.replaceChildren();
                    if (!attendanceHistory.length) {
                        historyList.append(h('p', { class: 'muted', text: t('noAttendanceHistory') }));
                    } else {
                        historyList.append(...attendanceHistory.map((row) => h('div', { class: 'item' },
                            h('div', { text: `${row.old_count === null ? t('attendanceUnrecorded') : row.old_count} → ${row.new_count}` }),
                            h('div', { class: 'muted', text: `${row.changed_at || ''}${row.display_name || row.username ? ` · ${row.display_name || row.username}` : ''}` }))));
                    }
                };
                const from = h('input', { type: 'date', value: '' });
                const to = h('input', { type: 'date', value: '' });
                historySection.append(h('div', { class: 'row' }, field(t('from'), from), field(t('to'), to),
                    h('button', { class: 'button', type: 'button', text: t('filter'), onclick: act(async () => {
                        const result = await get('attendance', `&service=${encodeURIComponent(s.id)}&from=${encodeURIComponent(from.value)}&to=${encodeURIComponent(to.value)}`);
                        attendanceHistory = result.history || [];
                        renderHistory();
                    }) })));
                historySection.append(historyList);
                renderHistory();
                attendanceCard.append(historySection);
                nodes.push(attendanceCard);
            }
            const card = h('div', { class: 'card stack' }, h('h2', { text: t('whoServes') }));
            if (!s.assignments.length) card.append(h('p', { class: 'muted', text: t('nobodyScheduled') }));
            for (const group of data.position_pair_groups || []) {
                const state = pairState(s, group.pairs[0][0]);
                if (state?.conflict || (state?.active.length === 1 && pairState(s, group.pairs[state.active[0]][0])?.incomplete)) {
                    const team = data.teams.find((item) => item.id === group.team_id);
                    card.append(h('p', { class: 'message error', text: `${team?.name || ''}: ${t(state.conflict ? 'pairConflict' : 'pairIncomplete')}` }));
                }
            }
            for (const a of s.assignments) {
                card.append(h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${a.team} – ${a.position}: ${a.person}` }), statusBadge(a.status),
                    a.decline_note ? h('span', { class: 'muted', text: a.decline_note }) : null,
                    canPlanTeam(data.positions.find((position) => position.id === a.position_id)?.team_id) ? h('button', { class: 'button small', type: 'button', text: t('unassign'), onclick: act(async () => { await post('unassign', { id: a.id }); render(); }) }) : null));
            }
            card.append(h('strong', { text: t('addPerson') }), h('p', { class: 'muted', text: t('schedulingHelp') }), assignmentPicker(s));
            nodes.push(card);
            nodes.push(h('div', { class: 'row' }, data.can_view_songs ? h('a', { class: 'button', href: `plan?org=${orgId}&id=${s.id}` }, WLIcons.create('clipboard-list'), t('serviceOrder')) : null,
                atLeast('admin') ? h('button', { class: 'button button-danger', type: 'button', text: t('del'), onclick: act(async () => { if (!confirm(`${t('confirmDeleteService')}\n\n${s.title}`)) return; await post('service_delete', { id: s.id }); closeEdit(); }) }) : null));
        }
        return h('div', { class: 'stack' }, nodes);
    }
