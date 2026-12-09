    function schedulingSettings(key, editor, personId) {
        const description = key === 'servingLimits'
            ? (lang === 'th' ? 'จำนวนครั้งรับใช้รวมและต่อทีมในแต่ละเดือน' : 'Monthly totals and limits for each team')
            : (lang === 'th' ? 'ความพร้อมแต่ละการนมัสการและช่วงวันที่ไม่ว่าง' : 'Service availability and unavailable date ranges');
        return h('details', { class: personId === undefined ? 'card' : 'person-settings', 'data-settings': `${key}-${personId ?? 'self'}` },
            h('summary', { class: 'name' }, t(key), personId === undefined ? null : h('span', { class: 'muted', text: description })), editor);
    }

    function servingLimitsEditor(limits, personId) {
        if (!limits.ready) return h('p', { class: 'message error', text: t('limitsMigration') });
        const makeInput = (value, label) => h('input', { type: 'number', min: 0, max: 100, step: 1, value: value ?? '', placeholder: t('noLimit'), 'aria-label': label });
        const total = makeInput(limits.total, t('totalServing'));
        const teams = data.teams.map((team) => ({ team, input: makeInput(limits.teams?.[team.id], team.name) }));
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        if (personId !== undefined) {
            const form = h('form', { class: 'stack availability-editor', 'data-form-key': `limits-${personId}` },
                h('p', { class: 'muted', text: t('servingLimitsHelp') }),
                field(t('totalServing'), total), teams.map(({ team, input }) => field(team.name, input)), errorBox);
            autoSavePersonForm(form, errorBox, 'serving_limits_save', () => ({ person_id: personId,
                total: total.value === '' ? null : Number(total.value),
                teams: Object.fromEntries(teams.map(({ team, input }) => [team.id, input.value === '' ? null : Number(input.value)])) }),
                () => true, 'limitsInvalid');
            return form;
        }
        const save = h('button', { class: 'button button-primary', type: 'submit', text: t('save') });
        return h('form', { class: 'stack availability-editor', 'data-form-key': `limits-${personId ?? 'self'}`, onsubmit: async (event) => {
            event.preventDefault(); save.disabled = true; errorBox.textContent = '';
            try {
                await post('serving_limits_save', { ...(personId === undefined ? {} : { person_id: personId }),
                    total: total.value === '' ? null : Number(total.value),
                    teams: Object.fromEntries(teams.map(({ team, input }) => [team.id, input.value === '' ? null : Number(input.value)])) }, event.currentTarget);
                say(t('saved'), true);
            } catch (error) { errorBox.textContent = error.message; }
            finally { save.disabled = false; }
        } }, h('div', { class: 'scheduling-help' },
            h('p', { class: 'muted', text: t('limitsCompactHelp') }),
            h('details', { class: 'scheduling-info' }, h('summary', { 'aria-label': t('settingsInfo') }, h('span', { class: 'scheduling-info-mark', text: '?' })),
                h('p', { class: 'muted', text: t('servingLimitsHelp') }))),
            h('div', { class: 'scheduling-limits-grid' }, field(t('totalServing'), total),
                teams.map(({ team, input }) => field(team.name, input))),
            h('div', { class: 'scheduling-save' }, save), errorBox);
    }

    function serviceAvailabilityEditor(availability, blockouts, personId) {
        if (!availability.ready) return h('p', { class: 'message error', text: t('serviceAvailabilityMigration') });
        const unavailable = new Set(availability.unavailable);
        const compact = personId === undefined;
        return h('div', { class: 'stack' }, h('h3', { text: t('serviceAvailability') }),
            compact ? null : h('p', { class: 'muted', text: t('serviceAvailabilityHelp') }),
            compact ? null : h('p', { class: 'muted', text: t('serviceAvailabilityWindowHelp') }),
            availability.services.length ? h('div', { class: 'service-availability-grid' }, availability.services.map((service) => {
                let saved = unavailable.has(service.id) ? '0' : '1';
                const errorBox = h('p', { class: 'message error', role: 'alert' });
                const label = `${service.title} · ${fmtDate(service.service_date, service.service_time) || t('undated')}`;
                const blocked = blockouts.some((block) => service.service_date && block.start_date <= service.service_date && block.end_date >= service.service_date);
                if (compact) {
                    const buttons = ['1', '0'].map((value) => h('button', {
                        type: 'button', text: t(value === '1' ? 'available' : 'unavailable'), 'aria-pressed': String(saved === value),
                        onclick: async () => {
                            if (value === saved) return;
                            buttons.forEach((button) => { button.disabled = true; });
                            errorBox.className = 'message'; errorBox.textContent = t('saving');
                            try {
                                await post('service_availability_save', { service_id: service.id, available: value === '1' });
                                saved = value;
                                buttons.forEach((button, index) => button.setAttribute('aria-pressed', String((index === 0 ? '1' : '0') === saved)));
                                errorBox.className = 'message ok'; errorBox.textContent = t('saved');
                            } catch (error) { errorBox.className = 'message error'; errorBox.textContent = error.message; }
                            finally { buttons.forEach((button) => { button.disabled = false; }); }
                        },
                    }));
                    const date = scheduleDateParts(service.service_date, service.service_time).join(' · ');
                    return h('div', { class: 'service-availability-row' },
                        h('div', { class: 'service-availability-label' }, h('div', { class: 'name', text: service.title }),
                            h('div', { class: 'muted', text: date }), blocked ? h('div', { class: 'muted', text: t('dateUnavailable') }) : null),
                        h('div', { class: 'service-availability-toggle', role: 'group', 'aria-label': `${service.title} · ${date}` }, ...buttons),
                        errorBox);
                }
                const select = h('select', { 'aria-label': label, onchange: async () => {
                    select.disabled = true; errorBox.className = 'message'; errorBox.textContent = t('saving');
                    try {
                        await post('service_availability_save', { ...(personId === undefined ? {} : { person_id: personId }), service_id: service.id, available: select.value === '1' });
                        saved = select.value; errorBox.className = 'message ok'; errorBox.textContent = t('saved');
                    } catch (error) { select.value = saved; errorBox.className = 'message error'; errorBox.textContent = error.message; }
                    finally { select.disabled = false; }
                } }, h('option', { value: '1', text: t('available'), selected: saved === '1' }), h('option', { value: '0', text: t('unavailable'), selected: saved === '0' }));
                return h('div', { class: 'stack' }, field(label, select), blocked ? h('p', { class: 'muted', text: t('dateUnavailable') }) : null, errorBox);
            })) : h('p', { class: 'muted', text: t('noServices') }));
    }

    function availabilityEditor(blockouts, personId, serviceAvailability) {
        const scope = personId === undefined ? {} : { person_id: personId };
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const compact = personId === undefined;
        const start = compact ? h('input', { type: 'date', required: true, 'aria-label': t('from') }) : dateInput({ required: true, 'aria-label': t('from') });
        const end = compact ? h('input', { type: 'date', 'aria-label': t('to') }) : dateInput({ 'aria-label': t('to') });
        const refreshAvailability = async () => {
            await render();
            if (personId !== undefined) {
                const card = root.querySelector(`details[data-person-id="${personId}"]`);
                if (card) card.open = true;
            }
            const settings = root.querySelector(`details[data-settings="availability-${personId ?? 'self'}"]`);
            if (settings) settings.open = true;
            say(t('saved'), true);
        };
        let editingId = null;
        const save = h('button', { class: 'button button-primary', type: 'submit', text: t('add') });
        const cancel = h('button', { class: 'button', type: 'button', 'data-action': 'cancel-blockout', text: t('cancel'), hidden: true, onclick: () => {
            editingId = null; start.value = ''; end.value = ''; save.textContent = t('add'); cancel.hidden = true; errorBox.textContent = '';
        } });
        const form = h('form', { class: 'stack', 'data-form-key': `blockouts-${personId ?? 'self'}`, onsubmit: async (event) => {
            event.preventDefault();
            const from = compact ? start.value : dmyToIso(start.value);
            const to = end.value.trim() ? (compact ? end.value : dmyToIso(end.value)) : from;
            errorBox.textContent = '';
            if (!from || !to || to < from) { errorBox.textContent = t('invalidDates'); return; }
            save.disabled = true;
            try {
                await post('blockout_save', { ...scope, ...(editingId === null ? {} : { id: editingId }), start_date: from, end_date: to }, event.currentTarget);
                await refreshAvailability();
            } catch (error) { errorBox.textContent = error.message; }
            finally { save.disabled = false; }
        } }, compact
            ? h('div', { class: 'blockout-fields' }, field(t('from'), start), field(t('to'), end), h('div', { class: 'row' }, save, cancel))
            : [field(t('from'), start), field(t('to'), end), h('div', { class: 'row' }, save, cancel)], errorBox);
        return h('section', { class: 'stack availability-editor' }, compact
            ? h('div', { class: 'scheduling-help' },
                h('p', { class: 'muted', text: t('availabilityCompactHelp') }),
                h('details', { class: 'scheduling-info' }, h('summary', { 'aria-label': t('settingsInfo') }, h('span', { class: 'scheduling-info-mark', text: '?' })),
                    h('p', { class: 'muted', text: `${t('serviceAvailabilityHelp')} ${t('serviceAvailabilityWindowHelp')}` })))
            : h('p', { class: 'muted', text: t('availabilityHelp') }),
            personId === undefined ? null : h('p', { class: 'muted', text: t('availabilityConflictHelp') }),
            serviceAvailabilityEditor(serviceAvailability, blockouts, personId),
            h('h3', { text: t('blockouts') }),
            blockouts.length ? blockouts.map((block) => h('div', { class: 'row between item' }, h('span', { class: 'grow', text: `${fmtDate(block.start_date)} – ${fmtDate(block.end_date)}` }),
                h('button', { class: 'button small', type: 'button', text: t('edit'), 'aria-label': `${t('editBlockout')}: ${fmtDate(block.start_date)} – ${fmtDate(block.end_date)}`, onclick: () => {
                    editingId = block.id; start.value = compact ? block.start_date : fmtDate(block.start_date); end.value = compact ? block.end_date : fmtDate(block.end_date); save.textContent = t('save'); cancel.hidden = false; errorBox.textContent = ''; start.dispatchEvent(new Event('input', { bubbles: true })); start.focus();
                } }),
                h('button', { class: 'button small button-danger', type: 'button', text: t('remove'), onclick: async (event) => {
                    const button = event.currentTarget;
                    button.disabled = true; errorBox.textContent = '';
                    try { await post('blockout_delete', { ...scope, id: block.id }); await refreshAvailability(); }
                    catch (error) { errorBox.textContent = error.message; }
                    finally { button.disabled = false; }
                } }))) : h('p', { class: 'muted', text: t('noBlockouts') }), form);
    }
