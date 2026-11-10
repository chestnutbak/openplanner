    async function viewMy() {
        const me = await get('my');
        if (!me.person) return h('div', { class: 'card stack' }, h('p', { text: t('noPerson') }), h('p', { text: t('rosterHelp') }),
            h('a', { class: 'button', href: `organization_services.php?org=${orgId}`, text: t('viewServices') }));
        const limits = await get('serving_limits');
        const serviceAvailability = await get('service_availability');
        const items = me.assignments.map((a) => h('div', { class: 'item' },
            h('div', { class: 'row between' }, h('span', { class: 'name', text: a.title }), statusBadge(a.status)),
            h('div', { class: 'muted', text: `${fmtDate(a.service_date, a.service_time)} · ${a.team} – ${a.position}` }),
            a.status === 'pending' ? assignmentResponse(a) : null));
        return h('div', {},
            h('div', { class: 'card' }, items.length ? items : h('p', { class: 'muted', text: t('nothing') })),
            schedulingSettings('servingLimits', servingLimitsEditor(limits)),
            schedulingSettings('availability', availabilityEditor(me.blockouts, undefined, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[me.person.id] || [] })));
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
