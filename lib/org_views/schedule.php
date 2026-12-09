    async function viewMy() {
        const me = await get('my');
        if (!me.person) return h('div', { class: 'card stack' }, h('p', { text: t('noPerson') }), h('p', { text: t('rosterHelp') }),
            h('a', { class: 'button', href: `organization_services.php?org=${orgId}`, text: t('viewServices') }));
        const limits = await get('serving_limits');
        const serviceAvailability = await get('service_availability');
        const signup = await get('signup');
        const items = me.assignments.map((a) => h('div', { class: 'item' },
            h('div', { class: 'row between' }, h('span', { class: 'name', text: a.title }), statusBadge(a.status)),
            h('div', { class: 'muted', text: `${fmtDate(a.service_date, a.service_time)} · ${a.team} – ${a.position}` }),
            a.status === 'pending' ? assignmentResponse(a) : null));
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
        const signupCard = h('div', { class: 'card stack' }, h('h2', { text: t('volunteerSignup') }));
        if (!signup.ready || !signup.open_services.length) {
            signupCard.append(h('p', { class: 'muted', text: t('noSignupOpen') }));
        } else {
            for (const service of signup.open_services) {
                const section = h('section', { class: 'stack' }, h('h3', { text: `${service.title} · ${fmtDate(service.service_date, service.service_time)}` }));
                if (!service.positions.length) section.append(h('p', { class: 'muted', text: t('noPositionsHelp') }));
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
