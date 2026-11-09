// Shared language handling: the interface language (many allowed) and the song languages (up to two shown together).
(() => {
    // Interface languages. Add a row here and a messages block on the pages to support another one.
    const UI_LANGUAGES = [
        { code: 'en', name: 'English', native: 'English' },
        { code: 'th', name: 'Thai', native: 'ไทย' },
        { code: 'my', name: 'Burmese', native: 'မြန်မာ' },
    ];
    // The shared header supplies site-managed phonetics variants before preferences are read.
    const SONG_LANGUAGES = JSON.parse(document.getElementById('songLanguageCatalog')?.textContent || 'null') || [
        { code: 'en', name: 'English', native: 'English', short: 'EN' },
        { code: 'th', name: 'Thai', native: 'ไทย', short: 'TH' },
        { code: 'my', name: 'Burmese', native: 'မြန်မာ', short: 'MY' },
    ];
    const MAX_SONG_LANGS = 2;
    const labels = {
        en: { uiLanguage: 'Site language', uiHelp: 'Changes menus and buttons, not your selected song languages.', songLanguages: 'Song languages', pickTwo: 'Choose up to two languages for song titles and lyrics, where available. This does not change menus and buttons.', search: 'Search languages', first: 'Primary', none: 'No match' },
        th: { uiLanguage: 'ภาษาเว็บไซต์', uiHelp: 'เปลี่ยนภาษาของเมนูและปุ่ม ไม่เปลี่ยนภาษาเพลงที่เลือกไว้', songLanguages: 'ภาษาเพลง', pickTwo: 'เลือกได้สูงสุดสองภาษาสำหรับชื่อเพลงและเนื้อเพลงที่มีคำแปล ไม่เปลี่ยนภาษาของเมนูและปุ่ม', search: 'ค้นหาภาษา', first: 'หลัก', none: 'ไม่พบ' },
        my: { uiLanguage: 'ဝဘ်ဆိုက်ဘာသာစကား', uiHelp: 'မီနူးနှင့် ခလုတ်များ၏ ဘာသာစကားကို ပြောင်းလဲသည်။ ရွေးထားသော သီချင်းဘာသာစကားများကို မပြောင်းလဲပါ။', songLanguages: 'သီချင်းဘာသာစကားများ', pickTwo: 'သီချင်းခေါင်းစဉ်နှင့် စာသားအတွက် ရရှိနိုင်သော ဘာသာစကားနှစ်မျိုးအထိ ရွေးပါ။ မီနူးနှင့် ခလုတ်များကို မပြောင်းလဲပါ။', search: 'ဘာသာစကားရှာရန်', first: 'ပင်မ', none: 'မတွေ့ပါ' },
    };

    const store = {
        get(key) { try { return localStorage.getItem(key); } catch (error) { return null; } },
        set(key, value) { try { localStorage.setItem(key, value); } catch (error) {} },
    };
    const isUi = (code) => UI_LANGUAGES.some((l) => l.code === code);
    const isSong = (code) => SONG_LANGUAGES.some((l) => l.code === code);
    const listeners = [];
    let csrf = null;
    let signedIn = false;

    function defaultContent(ui) {
        if (ui === 'th') return ['th', 'en'];
        if (ui === 'my') return ['my', 'en'];
        return ['en', 'th'];
    }
    function cleanContent(list) {
        const out = [];
        for (const code of Array.isArray(list) ? list : String(list || '').split(',')) {
            if (isSong(code) && !out.includes(code)) out.push(code);
        }
        return out.slice(0, MAX_SONG_LANGS);
    }

    const query = new URLSearchParams(location.search).get('lang');
    let ui = [query, store.get('lang')].find(isUi) || 'th';
    if (isUi(query)) store.set('lang', query);
    let content = cleanContent(store.get('contentLangs'));
    if (!content.length) content = defaultContent(ui);

    function lbl(key) { return (labels[ui] || labels.en)[key] ?? labels.en[key]; }
    function emit() { for (const fn of listeners) fn({ ui, content }); }

    function saveRemote() {
        if (!signedIn || !csrf) return;
        fetch('auth.php?action=save_prefs', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ ui_lang: ui, content_langs: content }),
        }).catch(() => {});
    }

    function setUi(code) {
        if (!isUi(code) || code === ui) return;
        const hadDefault = JSON.stringify(content) === JSON.stringify(defaultContent(ui)) && !store.get('contentLangs');
        ui = code;
        store.set('lang', ui);
        if (hadDefault) content = defaultContent(ui);
        saveRemote();
        emit();
    }
    function setContent(list) {
        const next = cleanContent(list);
        if (!next.length) return;
        content = next;
        store.set('contentLangs', content.join(','));
        saveRemote();
        emit();
    }
    // Adopts the signed-in user's saved choices, or uploads this browser's choices when none are saved yet.
    function init(me) {
        signedIn = !!me?.user;
        csrf = me?.csrf || null;
        const prefs = me?.prefs;
        if (!signedIn || !prefs) return;
        let changed = false;
        if (isUi(prefs.ui_lang) && !isUi(query) && prefs.ui_lang !== ui) { ui = prefs.ui_lang; store.set('lang', ui); changed = true; }
        const saved = cleanContent(prefs.content_langs);
        if (saved.length && saved.join() !== content.join()) { content = saved; store.set('contentLangs', content.join(',')); changed = true; }
        if (changed) emit();
        else if (!prefs.ui_lang || !saved.length) saveRemote();
    }

    const css = document.createElement('style');
    css.textContent = `
        .wl-picker { position: relative; display: inline-block; font-family: inherit; }
        .wl-btn { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 10px; border: 1px solid rgb(255 255 255 / 55%); border-radius: 5px; color: white; background: transparent; font: inherit; font-size: 14px; cursor: pointer; }
        .wl-btn:hover { background: rgb(255 255 255 / 12%); }
        .wl-btn-icon { display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .wl-btn svg { display: block; flex: none; pointer-events: none; }
        .wl-btn.inline { color: var(--navy, #1b2b4b); border-color: var(--line, #d5d8de); background: white; }
        .wl-pop { position: absolute; z-index: 60; top: calc(100% + 6px); right: 0; width: 260px; max-width: 86vw; padding: 10px; border: 1px solid var(--line, #d5d8de); border-radius: 8px; color: var(--text, #222); background: white; box-shadow: 0 8px 28px rgb(0 0 0 / 22%); text-align: left; }
        .wl-pop[hidden] { display: none; }
        .wl-pop input[type=search] { width: 100%; box-sizing: border-box; height: 36px; margin-bottom: 8px; padding: 0 10px; border: 1px solid var(--line, #d5d8de); border-radius: 5px; font: inherit; }
        .wl-list { max-height: 260px; margin: 0; padding: 0; overflow-y: auto; list-style: none; }
        .wl-list button, .wl-list label { display: flex; align-items: center; gap: 8px; width: 100%; box-sizing: border-box; min-height: 38px; padding: 6px 8px; border: 0; border-radius: 5px; color: inherit; background: transparent; font: inherit; text-align: left; cursor: pointer; }
        .wl-list button:hover, .wl-list label:hover { background: #eef1f6; }
        .wl-list [aria-current=true] { font-weight: 700; background: #e3e9f3; }
        .wl-note { margin: 0 0 8px; color: #5c6270; font-size: 13px; }
        .wl-order { margin-left: auto; padding: 1px 6px; border-radius: 4px; color: white; background: var(--navy, #1b2b4b); font-size: 11px; }
    `;
    document.head.append(css);

    function popover(button, build) {
        const wrap = button.parentElement;
        const pop = document.createElement('div');
        pop.className = 'wl-pop';
        pop.hidden = true;
        wrap.append(pop);
        const close = () => { pop.hidden = true; button.setAttribute('aria-expanded', 'false'); };
        button.setAttribute('aria-haspopup', 'true');
        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const open = pop.hidden;
            document.dispatchEvent(new Event('wl-close'));
            if (open) { build(pop); pop.hidden = false; button.setAttribute('aria-expanded', 'true'); pop.querySelector('input')?.focus(); }
        });
        document.addEventListener('wl-close', close);
        document.addEventListener('click', (event) => { if (!wrap.contains(event.target)) close(); });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
        return { pop, close };
    }

    function paintPickerButton(button, key, value, help) {
        const icon = document.createElement('span');
        icon.className = 'wl-btn-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = key === 'songLanguages'
            ? '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13M9 9l12-2"/><ellipse cx="6" cy="18" rx="3" ry="3"/><ellipse cx="18" cy="16" rx="3" ry="3"/></svg>'
            : '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>';
        const selection = document.createElement('span');
        selection.textContent = value;
        button.replaceChildren(icon, selection);
        button.setAttribute('aria-label', `${lbl(key)}: ${value}`);
        button.title = `${lbl(key)}: ${help}`;
    }

    function mountUiPicker(container, options = {}) {
        container.textContent = '';
        container.classList.add('wl-picker');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `wl-btn${options.inline ? ' inline' : ''}`;
        container.append(button);
        const paint = () => {
            const current = UI_LANGUAGES.find((l) => l.code === ui) || UI_LANGUAGES[0];
            paintPickerButton(button, 'uiLanguage', current.native, lbl('uiHelp'));
        };
        const { close } = popover(button, (pop) => {
            pop.textContent = '';
            const search = document.createElement('input');
            search.type = 'search';
            search.placeholder = lbl('search');
            search.setAttribute('aria-label', lbl('search'));
            const list = document.createElement('ul');
            list.className = 'wl-list';
            const note = document.createElement('p');
            note.className = 'wl-note';
            note.textContent = lbl('uiHelp');
            const fill = () => {
                list.textContent = '';
                const needle = search.value.trim().toLowerCase();
                const matches = UI_LANGUAGES.filter((l) => !needle || `${l.name} ${l.native} ${l.code}`.toLowerCase().includes(needle));
                for (const l of matches) {
                    const item = document.createElement('li');
                    const choose = document.createElement('button');
                    choose.type = 'button';
                    choose.textContent = l.native === l.name ? l.name : `${l.native} · ${l.name}`;
                    if (l.code === ui) choose.setAttribute('aria-current', 'true');
                    choose.addEventListener('click', () => { setUi(l.code); close(); });
                    item.append(choose);
                    list.append(item);
                }
                if (!matches.length) { const none = document.createElement('li'); none.className = 'wl-note'; none.textContent = lbl('none'); list.append(none); }
            };
            search.addEventListener('input', fill);
            pop.append(note, search, list);
            fill();
        });
        listeners.push(paint);
        paint();
    }

    function mountContentPicker(container, options = {}) {
        container.textContent = '';
        container.classList.add('wl-picker');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `wl-btn${options.inline ? ' inline' : ''}`;
        container.append(button);
        const paint = () => {
            paintPickerButton(button, 'songLanguages', content.map((c) => SONG_LANGUAGES.find((l) => l.code === c).short).join(' + '), lbl('pickTwo'));
        };
        const { pop } = popover(button, (box) => {
            const draw = () => {
                box.textContent = '';
                const note = document.createElement('p');
                note.className = 'wl-note';
                note.textContent = lbl('pickTwo');
                const list = document.createElement('ul');
                list.className = 'wl-list';
                for (const l of SONG_LANGUAGES) {
                    const item = document.createElement('li');
                    const label = document.createElement('label');
                    const box2 = document.createElement('input');
                    box2.type = 'checkbox';
                    box2.checked = content.includes(l.code);
                    box2.addEventListener('change', () => {
                        let next = content.filter((c) => c !== l.code);
                        if (box2.checked) next = [...next, l.code].slice(-MAX_SONG_LANGS);
                        if (next.length) setContent(next);
                        draw();
                    });
                    label.append(box2, document.createTextNode(l.native === l.name ? l.name : `${l.native} · ${l.name}`));
                    const at = content.indexOf(l.code);
                    if (at === 0) { const tag = document.createElement('span'); tag.className = 'wl-order'; tag.textContent = lbl('first'); label.append(tag); }
                    item.append(label);
                    list.append(item);
                }
                box.append(note, list);
            };
            draw();
        });
        pop.style.width = '240px';
        listeners.push(paint);
        paint();
    }

    let sessionRequest = null;
    function sessionInfo() {
        // Share in-flight reads so a first visit cannot create competing session cookies.
        return sessionRequest ??= fetch('auth.php?action=me', { credentials: 'same-origin' }).then(response => {
            if (!response.ok) throw new Error(`Session unavailable (HTTP ${response.status()})`);
            return response.json();
        }).finally(() => { sessionRequest = null; });
    }

    window.WL = {
        UI_LANGUAGES, SONG_LANGUAGES, MAX_SONG_LANGS,
        get ui() { return ui; },
        get content() { return content.slice(); },
        short: (code) => SONG_LANGUAGES.find((l) => l.code === code)?.short || code.toUpperCase(),
        name: (code) => SONG_LANGUAGES.find((l) => l.code === code)?.name || code,
        nativeName: (code) => SONG_LANGUAGES.find((l) => l.code === code)?.native || code,
        setUi, setContent, init, mountUiPicker, mountContentPicker, sessionInfo,
        onChange(fn) { listeners.push(fn); },
    };
})();
