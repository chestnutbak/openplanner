// Shared header behaviour: translated labels, sign-in state, visible links and the account disclosure.
(() => {
    const labels = {
        en: { songs: 'Songs', plans: 'Service plans', team: 'Team', admin: 'Admin', suggestions: 'Suggestions', signIn: 'Sign in', tagline: 'Worship planning', account: 'Account', menu: 'Account and language' },
        th: { songs: 'เพลง', plans: 'แผนนมัสการ', team: 'ทีม', admin: 'ผู้ดูแล', suggestions: 'ข้อเสนอแก้ไข', signIn: 'เข้าสู่ระบบ', tagline: 'วางแผนนมัสการ', account: 'บัญชี', menu: 'บัญชีและภาษา' },
        my: { songs: 'သီချင်းများ', plans: 'ဝတ်ပြုမှုအစီအစဉ်', team: 'အဖွဲ့', admin: 'စီမံခန့်ခွဲမှု', suggestions: 'အကြံပြုချက်များ', signIn: 'ဝင်ရောက်ရန်', tagline: 'ဝတ်ပြုမှုအစီအစဉ်', account: 'အကောင့်', menu: 'အကောင့်နှင့် ဘာသာစကား' },
    };
    let user = null;
    let offlineIdentity = false;
    let canAccessSongs = false;
    Object.assign(labels.en, { support: 'Help / Report a problem', privacy: 'Privacy', terms: 'Terms', storage: 'Cookies & storage', copyright: 'Copyright' });
    Object.assign(labels.th, { support: 'ช่วยเหลือ / แจ้งปัญหา', privacy: 'ความเป็นส่วนตัว', terms: 'ข้อกำหนด', storage: 'คุกกี้และที่เก็บข้อมูล', copyright: 'ลิขสิทธิ์' });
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
    let pendingCount = null;
    let alertCount = null;
    Object.assign(labels.en, { alertUnavailable: 'Operational alerts unavailable', operationalAlerts: 'Operational alerts' });
    Object.assign(labels.th, { alertUnavailable: 'ไม่สามารถโหลดการแจ้งเตือนระบบ', operationalAlerts: 'การแจ้งเตือนระบบ' });
    labels.en.skipContent = 'Skip to content';
    labels.th.skipContent = 'ข้ามไปยังเนื้อหา';
    const text = (key) => ((labels[window.WL?.ui] || labels.en)[key]) ?? labels.en[key];
    const button = document.getElementById('menuBtn');
    const tools = document.getElementById('topTools');
    const personIcon = button?.querySelector('svg')?.outerHTML || '';

    function paint() {
        window.WLTheme?.refresh();
        for (const node of document.querySelectorAll('[data-wl-nav]')) {
            const key = node.dataset.wlNav;
            if (key === 'signIn' && user) continue;
            node.textContent = text(key);
        }
        const pill = document.getElementById('accountLink');
        const avatar = document.getElementById('menuAvatar');
        if (user) {
            const name = user.display_name || user.username;
            const initial = Array.from(name)[0] || '';
            if (pill) { pill.textContent = name; pill.dataset.initial = initial; pill.title = text('account'); }
            if (avatar) avatar.textContent = initial;
        } else {
            if (pill) { delete pill.dataset.initial; pill.removeAttribute('title'); }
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
            admin.href = alertCount ? 'admin#system' : 'admin';
            if (alertCount === 'error') {
                admin.textContent += ' (!)';
                admin.title = text('alertUnavailable');
            } else {
                admin.textContent += alertCount ? ` (${alertCount})` : '';
                admin.title = text('operationalAlerts');
            }
        }
        const reviewer = !offlineIdentity && !!user && ['admin', 'editor'].includes(user.role);
        document.getElementById('suggestLink')?.classList.toggle('hidden', !reviewer);
        if (reviewer && pendingCount === null) { pendingCount = 0; fetch('suggest.php?action=count', { credentials: 'same-origin' }).then((r) => r.json()).then((c) => { pendingCount = c.pending || 0; paint(); }).catch(() => {}); }
        const link = document.getElementById('suggestLink');
        if (link && pendingCount) link.textContent += ` (${pendingCount})`;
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
        const settings = document.getElementById('orgSettingsMenu');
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
            alertCount = (await response.json()).pending;
        } catch (error) {
            alertCount = 'error';
            console.error('Operational alerts unavailable:', error);
        }
        paint();
    }
    function loadUser() {
        const session = window.WL?.sessionInfo ? WL.sessionInfo() : fetch('auth.php?action=me', { credentials: 'same-origin' }).then(r => r.json());
        session.then(async (me) => {
            user = me.user || null; offlineIdentity = me.offline === true; canAccessSongs = me.can_access_songs === true; pendingCount = null; alertCount = null;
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
        const settings = document.getElementById('orgSettingsMenu');
        if (settings?.open && !settings.contains(event.target)) settings.open = false;
    });
    window.addEventListener('wl-alerts', loadAlerts);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadAlerts(); });
    setInterval(loadAlerts, 60000);
})();
