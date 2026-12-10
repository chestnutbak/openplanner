    async function viewMy() {
        const me = await get('my');
        if (!me.person) return h('div', { class: 'card stack' }, h('p', { text: t('noPerson') }), h('p', { text: t('rosterHelp') }),
            h('a', { class: 'button', href: `organization_services.php?org=${orgId}`, text: t('viewServices') }));
        const limits = await get('serving_limits');
        const serviceAvailability = await get('service_availability');
        const signup = await get('signup');
        const exchanges = await get('swap_exchange');
        const assignmentDetails = (position, date, time, title) => [position, fmtDate(date, time), title].filter(Boolean).join(' · ');
        const scheduleDate = (dateValue, time) => {
            const [dateText, dayTime] = scheduleDateParts(dateValue, time);
            return h('div', { class: 'schedule-assignment-date' }, h('span', { class: 'name', text: dateText }), dayTime ? h('span', { class: 'muted', text: dayTime }) : null);
        };
        const openUnavailable = (assignment) => {
            const swapOptions = (exchanges.options || []).filter((option) => Number(option.requester_service_id) === Number(assignment.service_id) && Number(option.requester_position_id) === Number(assignment.position_id));
            const substituteOptions = (exchanges.substitute_people || []).filter((person) => Number(person.requester_service_id) === Number(assignment.service_id) && Number(person.position_id) === Number(assignment.position_id));
            const substituteSelect = h('select', { required: true, 'aria-label': t('substituteVolunteer') },
                h('option', { value: '', text: t('selectVolunteer') }),
                ...substituteOptions.map((person) => h('option', { value: person.person_id, text: person.name })));
            const swapSelect = h('select', { required: true, 'aria-label': t('chooseAssignment') },
                h('option', { value: '', text: t('chooseAssignment') }),
                ...swapOptions.map((option) => h('option', {
                    value: `${option.service_id}:${option.position_id}:${option.person_id}`,
                    text: `${assignmentDetails(option.position, option.service_date, option.service_time, option.title)} — ${option.person}`,
                })));
            const error = h('p', { class: 'message error', role: 'alert' });
            const substitute = h('button', { class: 'button button-primary', type: 'button', text: t('requestSubstitute'), disabled: !substituteOptions.length, onclick: act(async () => {
                if (!substituteSelect.value) { WLFieldErrors.show(substituteSelect, t('selectVolunteerError')); return; }
                await post('swap_request', {
                    kind: 'substitute',
                    target_service_id: assignment.service_id,
                    target_position_id: assignment.position_id,
                    target_person_id: Number(substituteSelect.value),
                    requester_service_id: assignment.service_id,
                    requester_position_id: assignment.position_id,
                });
                modal.close();
                await render();
            }) });
            const swap = h('button', { class: 'button button-primary', type: 'button', text: t('requestSwap'), disabled: !swapOptions.length, onclick: act(async () => {
                if (!swapSelect.value) { WLFieldErrors.show(swapSelect, t('chooseAssignmentError')); return; }
                const [targetServiceId, targetPositionId, targetPersonId] = swapSelect.value.split(':').map(Number);
                await post('swap_request', {
                    kind: 'swap',
                    target_service_id: targetServiceId,
                    target_position_id: targetPositionId,
                    target_person_id: targetPersonId,
                    requester_service_id: assignment.service_id,
                    requester_position_id: assignment.position_id,
                });
                modal.close();
                await render();
            }) });
            const tabs = {};
            const panels = {};
            const selectTab = (name) => {
                for (const key of ['substitute', 'swap']) {
                    tabs[key].setAttribute('aria-selected', String(key === name));
                    tabs[key].tabIndex = key === name ? 0 : -1;
                    panels[key].hidden = key !== name;
                }
                error.textContent = '';
            };
            for (const key of ['substitute', 'swap']) {
                tabs[key] = h('button', { type: 'button', role: 'tab', id: `exchange-tab-${key}`,
                    'aria-controls': `exchange-panel-${key}`, text: t(key === 'substitute' ? 'findSubstitute' : 'swapShifts'), onclick: () => selectTab(key) });
            }
            panels.substitute = h('div', { class: 'exchange-panel', id: 'exchange-panel-substitute', role: 'tabpanel', 'aria-labelledby': 'exchange-tab-substitute' },
                h('p', { class: 'muted', text: t('substituteHelp') }),
                substituteOptions.length ? field(t('substituteVolunteer'), substituteSelect) : h('p', { class: 'muted', text: t('noSubstituteOptions') }),
                substituteOptions.length ? substitute : null);
            panels.swap = h('div', { class: 'exchange-panel', id: 'exchange-panel-swap', role: 'tabpanel', 'aria-labelledby': 'exchange-tab-swap' },
                h('p', { class: 'muted', text: t('swapHelp') }),
                swapOptions.length ? field(t('chooseAssignment'), swapSelect) : h('p', { class: 'muted', text: t('noExchangeOptions') }),
                swapOptions.length ? swap : null);
            selectTab('substitute');
            const content = h('form', { class: 'exchange-form', onsubmit: (event) => event.preventDefault() },
                h('div', { class: 'exchange-summary' },
                    h('div', {}, h('strong', { text: assignment.position }), ` · ${[assignment.title, assignment.team].filter(Boolean).join(' · ')}`),
                    h('div', { class: 'muted', text: scheduleDateParts(assignment.service_date, assignment.service_time).join(' · ') })),
                h('div', { class: 'exchange-tabs', role: 'tablist', 'aria-label': t('iAmUnavailable') }, tabs.substitute, tabs.swap),
                panels.substitute, panels.swap, error);
            const modal = showDialog(t('iAmUnavailable'), content, 'unavailable-dialog');
            (substituteOptions.length ? substituteSelect : tabs.substitute).focus();
        };
        const outgoing = exchanges.outgoing || [];
        const assignmentRequests = (serviceId, positionId) => outgoing.filter((request) =>
            Number(request.requester_service_id) === Number(serviceId) &&
            Number(request.requester_position_id) === Number(positionId));
        const swapSideDetails = (request, side) => [
            request[`${side}_position`],
            ...scheduleDateParts(request[`${side}_date`], request[`${side}_time`]),
            request[`${side}_service`],
            request[`${side}_team`],
        ].filter(Boolean).join(' · ');
        const withdraw = (request, showName = false) => h('button', {
            class: 'schedule-action schedule-withdraw', type: 'button', text: showName ? `${t('withdrawRequest')}: ${request.target_person}` : t('withdrawRequest'),
            'aria-label': `${t('withdrawRequest')}: ${request.target_person}`,
            onclick: act(async () => { await post('swap_withdraw', { request_id: request.id }); await render(); }),
        });
        const outgoingDetails = (requests) => requests.map((request) => h('div', {},
            h('div', { class: 'muted schedule-exchange-note', text: t(request.request_kind === 'swap' ? 'exchangeOutgoingSwap' : 'exchangeOutgoingSub').replace('{name}', request.target_person) }),
            request.request_kind === 'swap' ? h('div', { class: 'muted', text: `${t('exchangeYouTake')}: ${swapSideDetails(request, 'target')}` }) : null));
        const outgoingBadge = (requests) => {
            const kinds = new Set(requests.map((request) => request.request_kind));
            return t(kinds.size > 1 ? 'pendingExchanges' : kinds.has('substitute') ? 'pendingSubstitute' : 'pendingSwap');
        };
        const entries = me.assignments.map((assignment) => ({
            date: assignment.service_date, time: assignment.service_time,
            row: () => {
                const requests = assignment.status === 'accepted' ? assignmentRequests(assignment.service_id, assignment.position_id) : [];
                return h('div', { class: 'item schedule-assignment' },
                    scheduleDate(assignment.service_date, assignment.service_time),
                    h('div', { class: 'schedule-assignment-details' },
                        h('div', { class: 'row' }, h('span', { class: 'name', text: assignment.position }),
                            requests.length ? h('span', { class: 'badge schedule-exchange-badge', text: outgoingBadge(requests) }) : statusBadge(assignment.status)),
                        h('div', { class: 'muted', text: [assignment.title, assignment.team].filter(Boolean).join(' · ') }),
                        ...outgoingDetails(requests)),
                    assignment.status === 'accepted'
                        ? h('div', { class: 'schedule-actions' }, ...(requests.length ? requests.map((request) => withdraw(request, requests.length > 1))
                            : [h('button', { class: 'schedule-action schedule-unavailable', type: 'button', text: t('iAmUnavailable'), onclick: () => openUnavailable(assignment) })]))
                        : assignment.status === 'pending' ? h('div', { class: 'schedule-actions' }, assignmentResponse(assignment)) : null);
            },
        }));
        const unmatchedOutgoing = outgoing.filter((request) => !me.assignments.some((assignment) =>
            assignment.status === 'accepted' &&
            Number(request.requester_service_id) === Number(assignment.service_id) &&
            Number(request.requester_position_id) === Number(assignment.position_id)));
        for (const request of unmatchedOutgoing) {
            entries.push({
                date: request.requester_date, time: request.requester_time,
                row: () => h('div', { class: 'item schedule-assignment' },
                    scheduleDate(request.requester_date, request.requester_time),
                    h('div', { class: 'schedule-assignment-details' },
                        h('div', { class: 'row' }, h('span', { class: 'name', text: request.requester_position }),
                            h('span', { class: 'badge schedule-exchange-badge', text: outgoingBadge([request]) })),
                        h('div', { class: 'muted', text: [request.requester_service, request.requester_team].filter(Boolean).join(' · ') }),
                        ...outgoingDetails([request])),
                    h('div', { class: 'schedule-actions' }, withdraw(request))),
            });
        }
        for (const request of exchanges.incoming || []) {
            const side = request.request_kind === 'swap' ? 'requester' : 'target';
            entries.push({
                date: request[`${side}_date`], time: request[`${side}_time`],
                row: () => h('div', { class: 'item schedule-assignment schedule-incoming' },
                    scheduleDate(request[`${side}_date`], request[`${side}_time`]),
                    h('div', { class: 'schedule-assignment-details' },
                        h('div', { class: 'row' }, h('span', { class: 'name', text: request[`${side}_position`] }),
                            h('span', { class: 'badge schedule-exchange-badge', text: t(request.request_kind === 'swap' ? 'swapRequestBadge' : 'substituteRequestBadge') })),
                        h('div', { class: 'muted', text: [request[`${side}_service`], request[`${side}_team`]].filter(Boolean).join(' · ') }),
                        h('div', { class: 'muted schedule-exchange-note', text: t(request.request_kind === 'swap' ? 'exchangeIncomingSwap' : 'exchangeIncomingSub').replace('{name}', request.requester_person) }),
                        request.request_kind === 'swap' ? h('div', { class: 'muted', text: `${t('exchangeTheyTake')}: ${swapSideDetails(request, 'target')}` }) : null),
                    h('div', { class: 'schedule-actions' },
                        h('button', { class: 'schedule-action schedule-accept', type: 'button', text: t('accept'), onclick: act(async () => { await post('swap_review', { request_id: request.id, decision: 'accepted' }); await render(); }) }),
                        h('button', { class: 'schedule-action schedule-decline', type: 'button', text: t('decline'), onclick: act(async () => { await post('swap_review', { request_id: request.id, decision: 'rejected' }); await render(); }) }))),
            });
        }
        entries.sort((a, b) => {
            if (!a.date || !b.date) return a.date ? -1 : b.date ? 1 : 0;
            return a.date.localeCompare(b.date) || (a.time || '99:99:99').localeCompare(b.time || '99:99:99');
        });
        const items = entries.map((entry) => entry.row());
        let opener;
        const closeSettings = () => {
            const forms = [...dialog.querySelectorAll('form')];
            if (forms.some(isDirty) && !confirm(t('discardChanges'))) return;
            for (const form of forms.filter(isDirty)) {
                form.querySelector('[data-action="cancel-blockout"]')?.click();
                const values = JSON.parse(form.dataset.baseline);
                formControls(form).forEach((input, index) => {
                    if (input.type === 'checkbox' || input.type === 'radio') input.checked = values[index];
                    else input.value = values[index];
                });
                delete form.dataset.edited;
                form.querySelector(':scope > .save-state').textContent = '';
            }
            mySettingsOpen = false; mySettingsTab = 'availability'; dialog.close(); opener.focus();
        };
        const settingsTabs = {};
        const settingsPanels = {};
        const selectSettingsTab = (key) => {
            mySettingsTab = key;
            for (const name of ['availability', 'servingLimits']) {
                settingsTabs[name].setAttribute('aria-selected', String(name === key));
                settingsTabs[name].tabIndex = name === key ? 0 : -1;
                settingsPanels[name].hidden = name !== key;
            }
        };
        for (const name of ['availability', 'servingLimits']) {
            settingsTabs[name] = h('button', { type: 'button', role: 'tab', id: `scheduling-tab-${name}`,
                'aria-controls': `scheduling-panel-${name}`, text: t(name === 'servingLimits' ? 'servingLimitsTab' : name), onclick: () => selectSettingsTab(name) });
            settingsPanels[name] = h('div', { id: `scheduling-panel-${name}`, role: 'tabpanel', 'aria-labelledby': `scheduling-tab-${name}` },
                name === 'availability'
                    ? availabilityEditor(me.blockouts, undefined, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[me.person.id] || [] })
                    : servingLimitsEditor(limits));
        }
        selectSettingsTab(mySettingsTab);
        const dialog = h('dialog', { class: 'ui-dialog scheduling-dialog', 'aria-labelledby': 'schedulingSettingsTitle',
            oncancel: (event) => { event.preventDefault(); closeSettings(); },
            onkeydown: (event) => { if (event.key === 'Escape') { event.preventDefault(); closeSettings(); } } },
            h('div', { class: 'row between dialog-heading' }, h('h2', { id: 'schedulingSettingsTitle', text: t('mySchedulingSettings') }),
                h('button', { class: 'wl-dialog-close', type: 'button', 'aria-label': t('close'), text: '×', onclick: closeSettings })),
            h('div', { class: 'scheduling-tabs', role: 'tablist', 'aria-label': t('mySchedulingSettings') },
                settingsTabs.availability, settingsTabs.servingLimits),
            settingsPanels.availability, settingsPanels.servingLimits);
        opener = h('button', { class: 'button small', type: 'button', text: t('mySchedulingSettings'), onclick: () => { selectSettingsTab('availability'); mySettingsOpen = true; dialog.showModal(); } });
        const signupServices = signup.ready ? signup.open_services.filter((service) => service.positions.length > 0) : [];
        const signupCard = signupServices.length ? h('div', { class: 'card stack' }, h('h2', { text: t('volunteerSignup') })) : null;
        if (signupCard) {
            for (const service of signupServices) {
                const section = h('section', { class: 'stack' }, h('h3', { text: `${service.title} · ${fmtDate(service.service_date, service.service_time)}` }));
                for (const position of service.positions) {
                    const status = position.request?.status;
                    const error = h('p', { class: 'message error', role: 'alert' });
                    const action = status === 'pending'
                        ? h('button', { class: 'button small', type: 'button', text: t('withdrawRequest'), onclick: act(async () => { await post('signup_withdraw', { request_id: position.request.id }); await render(); }) })
                        : h('button', { class: 'button small button-primary', type: 'button', text: t('requestPosition'), onclick: act(async () => { await post('signup_request', { service_id: service.id, position_id: position.id }); await render(); }) });
                    section.append(h('div', { class: 'row item' }, h('span', { class: 'grow', text: position.name }), status ? h('span', { class: 'badge', text: t(status === 'approved' ? 'signupApproved' : status === 'rejected' ? 'signupRejected' : 'signupPending') }) : null, status !== 'approved' ? action : null, error));
                }
                signupCard.append(section);
            }
        }
        return h('div', {},
            h('div', { class: 'card' }, items.length ? items : h('p', { class: 'muted', text: t('nothing') })),
            signupCard,
            opener, dialog);
    }
    function assignmentResponse(assignment) {
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const accept = h('button', { class: 'schedule-action schedule-accept', type: 'button', text: t('accept'), onclick: async () => {
            accept.disabled = true; errorBox.textContent = '';
            try { await post('respond', { id: assignment.id, status: 'accepted' }); await render(); say(t('saved'), true); }
            catch (error) { errorBox.textContent = error.message; }
            finally { accept.disabled = false; }
        } });
        const decline = h('button', { class: 'schedule-action schedule-decline', type: 'button', text: t('decline'), onclick: () => {
            const note = h('textarea', { maxlength: 500, 'aria-label': t('declineNote') });
            const error = h('p', { class: 'message error', role: 'alert' });
            let dialog;
            const form = h('form', { class: 'stack', onsubmit: async (event) => {
                event.preventDefault(); error.textContent = '';
                try {
                    await post('respond', { id: assignment.id, status: 'declined', note: note.value }, event.currentTarget);
                    dialog.close(); await render(); say(t('saved'), true);
                } catch (failure) { error.textContent = failure.message; return false; }
            } }, h('p', { text: t('declineHelp') }), field(t('declineNote'), note), h('div', { class: 'row' },
                h('button', { class: 'button button-danger', type: 'submit', text: t('decline') }),
                h('button', { class: 'button', type: 'button', text: t('cancel'), onclick: () => dialog.close() })), error);
            dialog = showDialog(`${t('decline')}: ${assignment.title}`, form);
            note.focus();
        } });
        return h('div', { class: 'stack schedule-response' }, h('div', { class: 'row' }, accept, decline), errorBox);
    }
