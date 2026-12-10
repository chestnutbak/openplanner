// Shared header behaviour: translated labels, sign-in state, visible links and the account disclosure.
(() => {
    let backdropPointer = null;
    const outsideDialog = (dialog, event) => {
        const rect = dialog.getBoundingClientRect();
        return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
    };
    document.addEventListener('pointerdown', (event) => {
        const dialog = event.target;
        backdropPointer = dialog instanceof HTMLDialogElement && dialog.matches(':modal') && outsideDialog(dialog, event) ? dialog : null;
    }, true);
    document.addEventListener('click', (event) => {
        const dialog = event.target;
        if (dialog !== backdropPointer || !dialog?.matches(':modal') || !outsideDialog(dialog, event)) return;
        backdropPointer = null;
        if (dialog.dispatchEvent(new Event('cancel', { cancelable: true }))) dialog.close();
    });
    document.addEventListener('pointerdown', (event) => {
        document.documentElement.dataset.inputMethod = event.pointerType === 'touch' || event.pointerType === 'pen' ? 'touch' : 'pointer';
    }, true);
    document.addEventListener('keydown', (event) => {
        if (!event.metaKey && !event.ctrlKey && !event.altKey) document.documentElement.dataset.inputMethod = 'keyboard';
    }, true);
    const labels = {
        en: { songs: 'Songs', plans: 'Service plans', team: 'Team', admin: 'Administration', signIn: 'Sign in', tagline: 'Worship planning', account: 'My Account', menu: 'Account and language' },
        th: { songs: 'เพลง', plans: 'แผนนมัสการ', team: 'ทีม', admin: 'การจัดการระบบ', signIn: 'เข้าสู่ระบบ', tagline: 'วางแผนนมัสการ', account: 'บัญชีของฉัน', menu: 'บัญชีและภาษา' },
        my: { songs: 'သီချင်းများ', plans: 'ဝတ်ပြုမှုအစီအစဉ်', team: 'အဖွဲ့', admin: 'စီမံခန့်ခွဲမှု', signIn: 'ဝင်ရောက်ရန်', tagline: 'ဝတ်ပြုမှုအစီအစဉ်', account: 'ကျွန်ုပ်၏အကောင့်', menu: 'အကောင့်နှင့် ဘာသာစကား' },
    };
    let user = null;
    let offlineIdentity = false;
    let canAccessSongs = false;
    Object.assign(labels.en, { home: 'Home', schedule: 'My schedule', services: 'Services', planner: 'Master planner', settings: 'Settings', people: 'People', teams: 'Teams', access: 'Access' });
    Object.assign(labels.th, { home: 'หน้าหลัก', schedule: 'ตารางของฉัน', services: 'การนมัสการ', planner: 'ตารางวางแผนรวม', settings: 'การตั้งค่า', people: 'บุคคล', teams: 'ทีม', access: 'สิทธิ์' });
    let organizations = JSON.parse(document.getElementById('orgNavigation')?.textContent || '[]');
    function paintOrganizationLinks() {
        let stored = 0;
        try { stored = +(localStorage.getItem('wl_org') || 0); }
        catch (error) { console.warn('Organization selection cannot be read.', error); }
        const requested = +(new URLSearchParams(location.search).get('org') || 0);
        const org = organizations.find((item) => +item.id === requested) || organizations.find((item) => +item.id === stored) || organizations[0];
        const level = org?.level;
        const admin = ['admin', 'owner'].includes(level);
        for (const [id, file, visible] of [
            ['scheduleLink', 'schedule.php', !!user && level !== 'viewer'],
            ['servicesLink', 'organization_services.php', !!org],
            ['plannerLink', 'planner.php', ['scheduler', 'admin', 'owner'].includes(level)],
            ['peopleLink', 'people.php', admin], ['teamsLink', 'teams.php', admin], ['accessLink', 'access.php', admin],
        ]) {
            const link = document.getElementById(id);
            if (link) { link.href = file + (org ? `?org=${org.id}` : ''); link.classList.toggle('hidden', !visible); }
        }
        document.getElementById('orgSettingsMenu')?.classList.toggle('hidden', !admin);
        if (!admin) document.getElementById('orgSettingsMenu')?.removeAttribute('open');
    }
    let alertCount = null;
    let updateAvailable = null;
    Object.assign(labels.en, { alertUnavailable: 'Operational alerts unavailable', operationalAlerts: 'Operational alerts' });
    Object.assign(labels.th, { alertUnavailable: 'ไม่สามารถโหลดการแจ้งเตือนระบบ', operationalAlerts: 'การแจ้งเตือนระบบ' });
    Object.assign(labels.en, { updateAvailable: 'OpenPlanner update available' });
    Object.assign(labels.th, { updateAvailable: 'มี OpenPlanner เวอร์ชันใหม่' });
    labels.en.skipContent = 'Skip to content';
    labels.th.skipContent = 'ข้ามไปยังเนื้อหา';
    const text = (key) => ((labels[window.WL?.ui] || labels.en)[key]) ?? labels.en[key];
    const button = document.getElementById('menuBtn');
    const tools = document.getElementById('topTools');
    const personIcon = button?.querySelector('svg')?.outerHTML || '';
    const settings = document.getElementById('orgSettingsMenu');
    const desktopHover = window.matchMedia('(min-width: 1251px) and (hover: hover) and (pointer: fine)');

    settings?.addEventListener('pointerenter', (event) => {
        if (desktopHover.matches && event.pointerType === 'mouse') settings.open = true;
    });
    settings?.addEventListener('pointerleave', (event) => {
        if (desktopHover.matches && event.pointerType === 'mouse' &&
            (document.documentElement.dataset.inputMethod !== 'keyboard' || !settings.contains(document.activeElement))) {
            settings.open = false;
        }
    });
    settings?.querySelector('summary')?.addEventListener('click', (event) => {
        if (desktopHover.matches && event.detail > 0 && document.documentElement.dataset.inputMethod === 'pointer') event.preventDefault();
    });
    settings?.addEventListener('focusout', (event) => {
        if (desktopHover.matches && !settings.contains(event.relatedTarget)) settings.open = false;
    });
    desktopHover.addEventListener('change', () => { if (settings) settings.open = false; });

    function paint() {
        window.WLTheme?.refresh();
        for (const node of document.querySelectorAll('[data-wl-nav]')) {
            const key = node.dataset.wlNav;
            node.textContent = text(key);
        }
        const accountLink = document.getElementById('accountLink');
        const accountName = document.getElementById('accountName');
        const avatar = document.getElementById('menuAvatar');
        if (accountLink) accountLink.textContent = text(user ? 'account' : 'signIn');
        if (accountName) {
            accountName.textContent = user ? (user.display_name || user.username) : '';
            accountName.classList.toggle('hidden', !user);
        }
        if (user) {
            const name = user.display_name || user.username;
            const initial = Array.from(name)[0] || '';
            if (avatar) avatar.textContent = initial;
        } else {
            if (avatar) avatar.innerHTML = personIcon;
        }
        button?.classList.toggle('signed-in', !!user);
        button?.setAttribute('aria-label', text('menu'));
        const nav = document.querySelector('.top-nav');
        const mobileNavigation = !!user && nav?.dataset.embedded !== 'true';
        nav?.classList.toggle('mobile-ready', mobileNavigation);
        document.body.classList.toggle('has-bottom-nav', mobileNavigation);
        document.getElementById('homeLink')?.classList.toggle('hidden', !user);
        paintOrganizationLinks();
        
        document.getElementById('adminLink')?.classList.toggle('hidden', !user || user.role !== 'admin');
        document.getElementById('songsLink')?.classList.toggle('hidden', !canAccessSongs);
        const contentPicker = document.getElementById('contentLangPicker');
        contentPicker?.classList.toggle('hidden', !canAccessSongs || contentPicker.dataset.context !== 'songs');
        const admin = document.getElementById('adminLink');
        if (admin && user?.role === 'admin') {
            admin.href = alertCount || updateAvailable ? 'admin#system' : 'admin';
            if (alertCount === 'error') {
                admin.textContent += ' (!)';
                admin.title = text('alertUnavailable');
            } else {
                admin.textContent += alertCount ? ` (${alertCount})` : '';
                admin.title = text('operationalAlerts');
            }
            if (updateAvailable) {
                admin.append(' ', WLIcons.create('arrow-up', 16));
                admin.title = `${text('updateAvailable')}: ${updateAvailable}`;
            }
        }
    }

    function setOpen(open) {
        if (tools) tools.hidden = !open;
        tools?.classList.toggle('open', open);
        if (!open) document.dispatchEvent(new Event('wl-close'));
        button?.setAttribute('aria-expanded', String(open));
    }
    button?.addEventListener('click', (event) => { event.stopPropagation(); setOpen(!tools.classList.contains('open')); });
    document.addEventListener('click', (event) => { if (tools?.classList.contains('open') && !tools.contains(event.target)) setOpen(false); });
    document.addEventListener('focusin', (event) => {
        if (tools?.classList.contains('open') && !tools.contains(event.target) && !button?.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && settings?.open) { settings.open = false; settings.querySelector('summary').focus(); }
        if (event.key === 'Escape' && tools?.classList.contains('open')) { setOpen(false); button?.focus(); }
        const tab = event.target.closest?.('[role="tab"]');
        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        const list = tab.closest('[role="tablist"]');
        if (!list) return;
        const groupIndex = [...document.querySelectorAll('[role="tablist"]')].indexOf(list);
        const tabs = [...list.querySelectorAll('[role="tab"]')];
        const at = tabs.indexOf(tab);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 :
            (at + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        event.preventDefault();
        tabs[next].click();
        document.querySelectorAll('[role="tablist"]')[groupIndex]?.querySelectorAll('[role="tab"]')[next]?.focus();
    });
    document.querySelector('.skip-link')?.addEventListener('click', (event) => {
        const main = document.querySelector('main');
        if (!main) return;
        event.preventDefault(); main.tabIndex = -1; main.focus(); main.scrollIntoView({ block: 'start' });
    });

    paint();
    if (window.WL) WL.onChange(paint);
    async function loadAlerts() {
        if (offlineIdentity || user?.role !== 'admin' || document.hidden) return;
        try {
            const response = await fetch('monitoring.php?action=count', { credentials: 'same-origin' });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            alertCount = data.pending;
            updateAvailable = data.update_available || null;
        } catch (error) {
            alertCount = 'error';
            console.error('Operational alerts unavailable:', error);
        }
        paint();
    }
    function loadUser() {
        const session = window.WL?.sessionInfo ? WL.sessionInfo() : fetch('auth.php?action=me', { credentials: 'same-origin' }).then(r => r.json());
        session.then(async (me) => {
            user = me.user || null; offlineIdentity = me.offline === true; canAccessSongs = me.can_access_songs === true; alertCount = null; updateAvailable = null;
            if (!user || offlineIdentity) organizations = [];
            paint(); loadAlerts();
            if (user && !offlineIdentity) {
                try {
                    const response = await fetch('org.php?action=orgs', { credentials: 'same-origin' });
                    if (!response.ok) throw new Error(`Organization navigation unavailable (HTTP ${response.status})`);
                    organizations = (await response.json()).orgs;
                    paintOrganizationLinks();
                } catch (error) { console.error('Organization navigation unavailable:', error); }
            }
        }).catch((error) => console.error('Account navigation unavailable:', error));
    }
    loadUser();
    // Pages that sign in or out without reloading fire this so the menu updates at once.
    window.addEventListener('wl-auth', loadUser);
    window.addEventListener('wl-org', paintOrganizationLinks);
    document.addEventListener('click', (event) => {
        if (settings?.open && !settings.contains(event.target)) settings.open = false;
    });
    window.addEventListener('wl-alerts', loadAlerts);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadAlerts(); });
    setInterval(loadAlerts, 60000);
})();
