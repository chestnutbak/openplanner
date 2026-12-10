    async function viewServices() {
        if (editId !== null) return viewServiceEdit();
        const { services, database_now: databaseNow } = await get('schedule', '&scope=month');
        const isPast = (service) => !!service.service_date && (service.service_date < databaseNow.slice(0, 10) || service.service_date === databaseNow.slice(0, 10) && !!service.service_time && `${service.service_date} ${service.service_time}` < databaseNow);
        const nodes = services.map((s) => {
            const card = h('div', { class: 'card stack service-card' + (isPast(s) ? ' is-past' : ''), 'data-service-id': s.id }, h('div', { class: 'row between service-card-header' }, h('h2', { text: s.title }), h('span', { class: 'muted', text: fmtDate(s.service_date, s.service_time) || t('undated') })));
            if (isPast(s)) card.append(h('span', { class: 'badge', text: t('pastServices') }));
            const ownAssignments = s.assignments.filter((a) => data.people.some((person) => person.id === a.person_id && person.user_id === auth.user.id));
            card.append(h('div', { class: 'row' },
                ownAssignments.length ? ownAssignments.map((a) => h('span', {}, h('span', { text: `${t('yourPositions')}: ${a.position} ` }), statusBadge(a.status))) : h('span', { class: 'muted', text: t('noOwnPosition') }),
                atLeast('admin') && s.attendance ? h('span', { class: 'muted', text: `${t('attendance')}: ${s.attendance.count}` }) : null,
                data.can_view_songs ? h('span', { class: 'muted', text: `${s.songs.length} ${t('songCount')}` }) : null));
            const details = h('details', { class: 'section-details' }, h('summary', { text: t('serviceSummary') }));
            const expanded = h('div', { class: 'stack' });
            details.append(expanded);
            if (!s.assignments.length) expanded.append(h('p', { class: 'muted', text: t('nobodyScheduled') }));
            for (const team of data.teams) {
                const positionIds = new Set(teamPositions(team).map((position) => position.id));
                const assignments = s.assignments.filter((assignment) => positionIds.has(assignment.position_id));
                if (!assignments.length) continue;
                expanded.append(h('section', { class: 'stack service-section' }, h('h3', { text: team.name }),
                    h('ul', { class: 'service-team-list' }, assignments.map((a) => h('li', {},
                        h('span', { text: `${a.position}: ${a.person}` }), statusBadge(a.status),
                        a.decline_note ? h('div', { class: 'muted', text: a.decline_note }) : null)))));
            }
            let songIndex = 0;
            const order = s.items?.length ? s.items : (s.songs || []).map((song) => ({ item_type: 'song', title: song.title }));
            expanded.append(h('section', { class: 'stack service-section' }, h('h3', { text: t('serviceOrder') }),
                order.length ? h('ol', { class: 'service-song-list' }, order.map((item) => {
                    const song = item.item_type === 'song' ? (s.songs || [])[songIndex++] : null;
                    const label = { song: 'orderSong', sermon: 'orderSermon', announcement: 'orderAnnouncement', prayer: 'orderPrayer', other: 'orderOther' }[item.item_type] || 'orderOther';
                    return h('li', {},
                        song ? h('div', { class: 'row between' },
                            h('a', { href: `song?id=${song.song_id}&key=${encodeURIComponent(song.song_key || song.original_key || '')}&org=${orgId}&service=${s.id}`, text: `#${song.display_number} ${[lang, ...WL.content].map((code) => song.titles?.[code]).find(Boolean) || song.title}` }),
                            h('span', { class: 'name', text: `${t('songKey')}: ${song.song_key || song.original_key || '–'}` }))
                            : h('strong', { text: `${t(label)}: ${item.title}` }),
                        item.notes ? h('div', { class: 'muted', text: item.notes }) : null,
                        item.responsible ? h('div', { class: 'muted', text: `${t('orderResponsible')}: ${item.responsible}` }) : null,
                        (s.order_people?.[item.item_type] || []).map((assignment) => h('div', { class: 'row' },
                            h('span', { text: `${assignment.position}: ${assignment.person}` }), statusBadge(assignment.status))),
                        item.duration_seconds !== null && item.duration_seconds !== undefined ? h('div', { class: 'muted', text: `${item.duration_seconds} ${t('orderDuration')}` }) : null);
                })) : h('p', { class: 'muted', text: t('noServiceItems') })));
            card.append(details, h('div', { class: 'row service-card-actions' },
                data.can_view_songs ? h('a', { class: 'button button-primary', href: `plan?org=${orgId}&id=${s.id}` }, WLIcons.create('clipboard-list'), t('serviceOrder')) : null,
                atLeast('scheduler') ? h('button', { class: 'button', type: 'button', text: t('editSchedule'), onclick: () => openEdit(s.id) }) : null));
            return card;
        });
        const search = h('input', { type: 'search', value: serviceQuery, 'aria-label': t('searchServices'), oninput: () => { serviceQuery = search.value; filter(); } });
        const period = h('select', { 'aria-label': t('services'), onchange: () => { servicePeriod = period.value; filter(); } },
            ...[['', 'allServices'], ['upcoming', 'upcomingServices'], ['past', 'pastServices']].map(([value, label]) => h('option', { value, text: t(label), selected: value === servicePeriod })));
        const empty = h('p', { class: 'muted', text: services.length ? t('noServiceMatch') : t('noServicesHelp'), role: 'status' });
        const groups = new Map();
        services.forEach((service, index) => {
            const month = service.service_date?.slice(0, 7) || '';
            if (!groups.has(month)) groups.set(month, { heading: h('h2', { class: 'service-month', text: month ? new Date(`${month}-01T00:00:00Z`).toLocaleDateString(lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' }) : t('undated') }), items: [] });
            groups.get(month).items.push({ service, node: nodes[index] });
        });
        function filter() {
            let count = 0;
            for (const group of groups.values()) {
                let visible = 0;
                for (const { service, node } of group.items) {
                    node.hidden = !`${service.title} ${service.service_date || ''} ${fmtDate(service.service_date, service.service_time)}`.toLocaleLowerCase(lang).includes(serviceQuery.trim().toLocaleLowerCase(lang))
                        || servicePeriod === 'past' && !isPast(service) || servicePeriod === 'upcoming' && isPast(service);
                    if (!node.hidden) visible++;
                }
                group.heading.hidden = !visible; count += visible;
            }
            empty.hidden = count > 0;
        }
        filter();
        const content = [...groups.values()].flatMap((group) => [group.heading, ...group.items.map((item) => item.node)]);
        if (atLeast('admin')) {
            content.unshift(h('div', {}, h('button', { class: 'button button-primary', type: 'button', onclick: () => openEdit('new') }, WLIcons.create('plus'), t('newService'))));
        }
        return h('div', {}, services.length ? h('div', { class: 'row filterbar' }, field(t('searchServices'), search), field(t('services'), period)) : null, content, empty);
    }

    function openEdit(id) { if (!canLeave()) return; editId = id; writeRoute(); render().catch((error) => say(error.message)); }
    function closeEdit() { if (!canLeave()) return; editId = null; writeRoute(); render().catch((error) => WLSaveToast.error(error.message)); }

