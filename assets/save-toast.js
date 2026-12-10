(() => {
    let toast;
    let toastText;
    let timer;
    let frame;
    const thai = () => (window.WL?.ui || document.documentElement.lang) === 'th';

    function container() {
        const activeDialog = document.activeElement?.closest('dialog:modal');
        const dialogs = document.querySelectorAll('dialog:modal');
        return activeDialog || dialogs[dialogs.length - 1] || document.body;
    }

    function hide() {
        clearTimeout(timer);
        cancelAnimationFrame(frame);
        toast?.classList.remove('wl-save-toast-visible');
        toast?.setAttribute('aria-hidden', 'true');
        if (toast) toast.lastElementChild.disabled = true;
    }

    function show(message, error = false) {
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'wl-save-toast';
            toastText = document.createElement('span');
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'wl-toast-close';
            close.textContent = '×';
            close.addEventListener('click', hide);
            toast.append(toastText, close);
        }
        clearTimeout(timer);
        cancelAnimationFrame(frame);
        container().append(toast);
        toast.classList.toggle('wl-save-toast-error', error);
        toast.setAttribute('role', error ? 'alert' : 'status');
        toast.setAttribute('aria-live', error ? 'assertive' : 'polite');
        toast.removeAttribute('aria-hidden');
        toast.lastElementChild.disabled = false;
        toast.lastElementChild.setAttribute('aria-label', thai() ? 'ปิดการแจ้งเตือน' : 'Dismiss notification');
        toastText.textContent = error ? message : `✓ ${message}`;
        frame = requestAnimationFrame(() => toast.classList.add('wl-save-toast-visible'));
        timer = setTimeout(hide, error ? 5000 : 2500);
    }

    document.addEventListener('close', (event) => {
        if (toast && event.target.contains(toast)) container().append(toast);
    }, true);
    window.WLSaveToast = { show, hide, error: (message) => show(message, true) };

    function observeErrors() {
        const seen = new WeakMap();
        const areas = new WeakMap();
        const selector = '.message.error, [role="alert"]:not(.message)';
        function clear(node) {
            const previous = seen.get(node);
            if (!previous) return;
            previous.indicator?.remove();
            node.classList.remove('wl-error-text');
            if (previous.area) {
                const errors = areas.get(previous.area);
                errors.delete(node);
                if (!errors.size) previous.area.classList.remove('wl-error-area');
            }
            seen.delete(node);
        }
        function process(candidates) {
            for (const node of candidates) {
                if (node === toast || toast?.contains(node)) continue;
                if (!node.matches(selector) || node.classList.contains('ok') || !node.textContent.trim()) { clear(node); continue; }
                if (!node.isConnected) { clear(node); continue; }
                if (!node.getClientRects().length) continue;
                const text = node.textContent.trim();
                const previous = seen.get(node);
                if (previous?.text === text) continue;
                clear(node);
                let area, indicator;
                if (!node.querySelector('button, a, input, select, textarea')) {
                    area = node.closest('.field, td, .item, form, .card, section, main') || node.parentElement;
                    if (area === node) area = node.parentElement;
                    if (area && area !== document.body) {
                        indicator = document.createElement('button');
                        indicator.type = 'button';
                        indicator.className = 'wl-error-indicator';
                        indicator.textContent = '!';
                        indicator.setAttribute('aria-label', `${thai() ? 'แสดงข้อผิดพลาด' : 'Show error'}: ${text}`);
                        indicator.title = text;
                        indicator.addEventListener('click', () => show(text, true));
                        node.insertAdjacentElement('afterend', indicator);
                        node.classList.add('wl-error-text');
                        let errors = areas.get(area);
                        if (!errors) { errors = new Set(); areas.set(area, errors); }
                        errors.add(node);
                        area.classList.add('wl-error-area');
                    }
                }
                seen.set(node, { text, area, indicator });
                show(text, true);
            }
        }
        const observer = new MutationObserver((mutations) => {
            const candidates = new Set();
            for (const mutation of mutations) {
                const element = mutation.target.nodeType === Node.ELEMENT_NODE ? mutation.target : mutation.target.parentElement;
                if (element && seen.has(element)) candidates.add(element);
                const closest = element?.closest(selector);
                if (closest) candidates.add(closest);
                for (const node of mutation.addedNodes) {
                    if (node.nodeType !== Node.ELEMENT_NODE) continue;
                    if (node.matches(selector)) candidates.add(node);
                    node.querySelectorAll(selector).forEach((item) => candidates.add(item));
                }
                for (const node of mutation.removedNodes) {
                    if (node.nodeType !== Node.ELEMENT_NODE) continue;
                    if (seen.has(node)) candidates.add(node);
                    node.querySelectorAll('.wl-error-text').forEach((item) => candidates.add(item));
                }
            }
            process(candidates);
        });
        observer.observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class', 'role'] });
        process(document.querySelectorAll(selector));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observeErrors, { once: true });
    else observeErrors();
})();
