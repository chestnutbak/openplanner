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
            const date = dateValue ? new Date(`${dateValue}T00:00:00Z`) : null;
            const locale = lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-US';
            const dateText = date ? date.toLocaleDateString(locale, {
                month: 'short', day: 'numeric', ...(date.getUTCFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}), timeZone: 'UTC',
            }) : t('undated');
            const dayTime = [date ? date.toLocaleDateString(locale, { weekday: 'short', timeZone: 'UTC' }) : '', String(time || '').slice(0, 5)].filter(Boolean).join(' · ');
            return h('div', { class: 'schedule-assignment-date' }, h('span', { class: 'name', text: dateText }), dayTime ? h('span', { class: 'muted', text: dayTime }) : null);
        };
        const openUnavailable = (assignment) => {
            const swapOptions = (exchanges.options || []).filter((option) => Number(option.position_id) === Number(assignment.position_id));
            const substituteOptions = (exchanges.substitute_people || []).filter((person) => Number(person.position_id) === Number(assignment.position_id));
            const substituteSelect = h('select', { required: true, 'aria-label': t('chooseSubstitute') },
                h('option', { value: '', text: t('chooseSubstitute') }),
                ...substituteOptions.map((person) => h('option', { value: person.person_id, text: person.name })));
            const swapSelect = h('select', { required: true, 'aria-label': t('chooseAssignment') },
                h('option', { value: '', text: t('chooseAssignment') }),
                ...swapOptions.map((option) => h('option', {
                    value: `${option.service_id}:${option.position_id}`,
                    text: `${assignmentDetails(option.position, option.service_date, option.service_time, option.title)} — ${option.person}`,
                })));
            const error = h('p', { class: 'message error', role: 'alert' });
            const substitute = h('button', { class: 'button button-primary', type: 'button', text: t('requestSubstitute'), disabled: !substituteOptions.length, onclick: act(async () => {
                if (!substituteSelect.value) { error.textContent = t('chooseSubstitute'); return; }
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
            const swap = h('button', { class: 'button', type: 'button', text: t('requestSwap'), disabled: !swapOptions.length, onclick: act(async () => {
                if (!swapSelect.value) { error.textContent = t('chooseAssignment'); return; }
                const [targetServiceId, targetPositionId] = swapSelect.value.split(':').map(Number);
                await post('swap_request', {
                    kind: 'swap',
                    target_service_id: targetServiceId,
                    target_position_id: targetPositionId,
                    requester_service_id: assignment.service_id,
                    requester_position_id: assignment.position_id,
                });
                modal.close();
                await render();
            }) });
            const content = h('form', { class: 'stack', onsubmit: (event) => event.preventDefault() },
                h('p', { class: 'muted', text: t('unavailableHelp') }),
                h('div', { class: 'item', text: `${assignmentDetails(assignment.position, assignment.service_date, assignment.service_time, assignment.title)} · ${assignment.team}` }),
                h('div', { class: 'item stack' }, h('h3', { text: t('requestSubstitute') }),
                    h('p', { class: 'muted', text: t('substituteHelp') }),
                    substituteOptions.length ? field(t('chooseSubstitute'), substituteSelect) : h('p', { class: 'muted', text: t('noSubstituteOptions') }),
                    substitute),
                h('div', { class: 'item stack' }, h('h3', { text: t('requestSwap') }),
                    h('p', { class: 'muted', text: t('swapHelp') }),
                    swapOptions.length ? field(t('chooseAssignment'), swapSelect) : h('p', { class: 'muted', text: t('noExchangeOptions') }),
                    swap),
                error);
            const modal = showDialog(t('unavailable'), content);
            (substituteOptions.length ? substituteSelect : swapOptions.length ? swapSelect : modal.querySelector('button')).focus();
        };
        const items = me.assignments.map((a) => {
            const pendingExchange = (exchanges.outgoing || []).some((request) =>
                Number(request.requester_service_id) === Number(a.service_id) &&
                Number(request.requester_position_id) === Number(a.position_id));
            return h('div', { class: 'item schedule-assignment' },
                scheduleDate(a.service_date, a.service_time),
                h('div', { class: 'schedule-assignment-details' },
                    h('div', { class: 'row' }, h('span', { class: 'name', text: a.position }), statusBadge(a.status)),
                    h('div', { class: 'muted', text: [a.title, a.team].filter(Boolean).join(' · ') }),
                    a.status === 'pending' ? assignmentResponse(a) : null),
                a.status === 'accepted'
                    ? pendingExchange
                        ? h('a', { class: 'schedule-unavailable', href: '#exchange-requests', text: t('exchangeRequested') })
                        : h('button', { class: 'schedule-unavailable', type: 'button', text: t('iAmUnavailable'), onclick: () => openUnavailable(a) })
                    : null);
        });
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
            mySettingsOpen = false; dialog.close(); opener.focus();
        };
        const dialog = h('dialog', { class: 'ui-dialog scheduling-dialog', 'aria-labelledby': 'schedulingSettingsTitle',
            oncancel: (event) => { event.preventDefault(); closeSettings(); },
            onkeydown: (event) => { if (event.key === 'Escape') { event.preventDefault(); closeSettings(); } } },
            h('div', { class: 'row between dialog-heading' }, h('h2', { id: 'schedulingSettingsTitle', text: t('mySchedulingSettings') }),
                h('button', { class: 'button small', type: 'button', text: t('close'), onclick: closeSettings })),
            h('div', { class: 'stack' }, schedulingSettings('servingLimits', servingLimitsEditor(limits)),
                schedulingSettings('availability', availabilityEditor(me.blockouts, undefined, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[me.person.id] || [] }))));
        opener = h('button', { class: 'button small', type: 'button', text: t('mySchedulingSettings'), onclick: () => { mySettingsOpen = true; dialog.showModal(); } });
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
        const exchangeCard = h('div', { class: 'card stack', id: 'exchange-requests' }, h('h2', { text: t('swapSubstitute') }),
            h('p', { class: 'muted', text: t('exchangeHelp') }));
        if (exchanges.ready) {
            const requests = [
                ...exchanges.incoming.map((request) => ({ request, incoming: true })),
                ...exchanges.outgoing.map((request) => ({ request, incoming: false })),
            ].sort((a, b) => b.request.requested_at.localeCompare(a.request.requested_at) || Number(b.request.id) - Number(a.request.id));
            if (!requests.length) exchangeCard.append(h('p', { class: 'muted', text: t('exchangeEmpty') }));
            for (const { request, incoming } of requests) {
                const swap = request.request_kind === 'swap';
                const heading = incoming ? (swap ? 'exchangeIncomingSwap' : 'exchangeIncomingSub') : (swap ? 'exchangeOutgoingSwap' : 'exchangeOutgoingSub');
                const person = incoming ? request.requester_person : request.target_person;
                const assignment = (side, label, first) => h('div', { class: 'schedule-assignment schedule-exchange-assignment' },
                    scheduleDate(request[`${side}_date`], request[`${side}_time`]),
                    h('div', { class: 'schedule-assignment-details' },
                        h('div', { class: 'row' }, h('span', { class: 'name', text: request[`${side}_position`] }), first ? statusBadge('pending') : null),
                        h('div', { class: 'muted', text: [request[`${side}_service`], request[`${side}_team`]].filter(Boolean).join(' · ') }),
                        first ? h('div', { text: t(heading).replace('{name}', person) }) : null,
                        swap ? h('div', { class: 'muted', text: t(label) }) : null));
                const details = swap
                    ? [assignment(incoming ? 'requester' : 'target', 'exchangeYouTake', true),
                        assignment(incoming ? 'target' : 'requester', 'exchangeTheyTake', false)]
                    : [assignment('target', 'exchangeCover', true)];
                if (incoming) {
                    const actions = [
                        h('button', { class: 'button small button-primary', type: 'button', text: t('acceptRequest'), onclick: act(async () => { await post('swap_review', { request_id: request.id, decision: 'accepted' }); await render(); }) }),
                        h('button', { class: 'button small button-danger', type: 'button', text: t('declineRequest'), onclick: act(async () => { await post('swap_review', { request_id: request.id, decision: 'rejected' }); await render(); }) }),
                    ];
                    exchangeCard.append(h('div', { class: 'item stack' },
                        ...details, h('div', { class: 'schedule-exchange-actions' }, h('div', { class: 'row' }, ...actions))));
                } else {
                    exchangeCard.append(h('div', { class: 'item schedule-exchange-outgoing' },
                        h('div', { class: 'stack schedule-exchange-details' }, ...details),
                        h('button', { class: 'schedule-unavailable', type: 'button', text: t('withdrawRequest'), onclick: act(async () => { await post('swap_withdraw', { request_id: request.id }); await render(); }) })));
                }
            }
        }
        return h('div', {},
            h('div', { class: 'card' }, items.length ? items : h('p', { class: 'muted', text: t('nothing') })),
            signupCard,
            exchangeCard,
            opener, dialog);
    }
    function assignmentResponse(assignment) {
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const accept = h('button', { class: 'button small button-primary', text: t('accept'), onclick: async () => {
            accept.disabled = true; errorBox.textContent = '';
            try { await post('respond', { id: assignment.id, status: 'accepted' }); await render(); say(t('saved'), true); }
            catch (error) { errorBox.textContent = error.message; }
            finally { accept.disabled = false; }
        } });
        const decline = h('button', { class: 'button small button-danger', text: t('decline'), onclick: () => {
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
        return h('div', { class: 'stack', style: 'margin-top:8px' }, h('div', { class: 'row' }, accept, decline), errorBox);
    }
