// Adds a calendar picker to every dd/mm/yyyy text input. The text stays dd/mm/yyyy whatever the browser locale is;
// the native picker is only used to choose a day.
(() => {
    const style = document.createElement('style');
    style.textContent = '.datepick{display:flex;gap:6px;align-items:center;width:100%}.datepick>input[type=text]{flex:1;min-width:0}.datepick .dp-open{flex:none;width:40px;height:40px;padding:0;border:1px solid #d5d8dc;border-radius:5px;background:#fff;color:#252b49;font-size:18px;line-height:1}.datepick .dp-open:hover{border-color:#252B49}.datepick .dp-open:disabled{opacity:.5;cursor:default}.datepick .dp-native{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}.datepick{position:relative}';
    document.head.append(style);

    const toIso = (text) => {
        const m = String(text || '').trim().match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/);
        return m ? `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}` : '';
    };

    function enhance(input) {
        if (input.dataset.datepick || input.type !== 'text') return;
        input.dataset.datepick = '1';
        const wrap = document.createElement('span');
        wrap.className = 'datepick';
        input.replaceWith(wrap);
        const native = document.createElement('input');
        native.type = 'date';
        native.className = 'dp-native';
        native.tabIndex = -1;
        native.setAttribute('aria-hidden', 'true');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'dp-open';
        button.append(WLIcons.create('calendar-days'));
        button.setAttribute('aria-label', 'Choose date');
        button.disabled = input.disabled;
        button.addEventListener('click', () => {
            native.value = toIso(input.value);
            if (native.showPicker) native.showPicker(); else native.focus();
        });
        native.addEventListener('change', () => {
            const m = native.value.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!m) return;
            input.value = `${m[3]}/${m[2]}/${m[1]}`;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        wrap.append(input, button, native);
        new MutationObserver(() => { button.disabled = input.disabled; }).observe(input, { attributes: true, attributeFilter: ['disabled'] });
    }

    const scan = (root) => root.querySelectorAll?.('input[placeholder="dd/mm/yyyy"]').forEach(enhance);
    new MutationObserver((records) => {
        for (const record of records) for (const node of record.addedNodes) {
            if (node.nodeType !== 1) continue;
            if (node.matches('input[placeholder="dd/mm/yyyy"]')) enhance(node); else scan(node);
        }
    }).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', () => scan(document));
    scan(document);
})();
