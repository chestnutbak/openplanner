(() => {
    let toast;
    let toastText;
    let timer;
    let frame;
    let activeErrorSource;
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
        activeErrorSource = null;
    }

    function show(message, error = false, source = null) {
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
        activeErrorSource = error ? source : null;
        container().append(toast);
        toast.classList.toggle('wl-save-toast-error', error);
        toast.setAttribute('role', error ? 'alert' : 'status');
        toast.setAttribute('aria-live', error ? 'assertive' : 'polite');
        toast.removeAttribute('aria-hidden');
        toast.lastElementChild.disabled = false;
        toast.lastElementChild.setAttribute('aria-label', thai() ? 'ปิดการแจ้งเตือน' : 'Dismiss notification');
        toastText.textContent = error ? message : `✓ ${message}`;
        frame = requestAnimationFrame(() => toast.classList.add('wl-save-toast-visible'));
        if (!error) timer = setTimeout(hide, 2500);
    }

    document.addEventListener('close', (event) => {
        if (toast && event.target.contains(toast)) {
            if (toast.classList.contains('wl-save-toast-error')) hide();
            container().append(toast);
        }
    }, true);
    window.WLSaveToast = {
        show, hide,
        hideSuccess: () => { if (!toast?.classList.contains('wl-save-toast-error')) hide(); },
        error: (message) => show(message, true),
    };

    const fieldErrors = new WeakMap();
    let fieldErrorId = 0;
    function clearField(control) {
        const previous = fieldErrors.get(control);
        if (!previous) return;
        const descriptions = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter((id) => id && id !== previous.message.id);
        if (descriptions.length) control.setAttribute('aria-describedby', descriptions.join(' '));
        else control.removeAttribute('aria-describedby');
        if (previous.invalid === null) control.removeAttribute('aria-invalid');
        else control.setAttribute('aria-invalid', previous.invalid);
        control.classList.remove('wl-field-invalid');
        previous.message.remove();
        fieldErrors.delete(control);
        if (activeErrorSource === control) hide();
    }
    function showField(control, text, notify = true) {
        clearField(control);
        if (!text.trim()) return;
        const message = document.createElement('span');
        do { message.id = `wl-field-error-${++fieldErrorId}`; } while (document.getElementById(message.id));
        message.className = 'wl-field-error-text';
        message.textContent = text;
        const previous = { message, invalid: control.getAttribute('aria-invalid') };
        control.insertAdjacentElement('afterend', message);
        control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), message.id].filter(Boolean).join(' '));
        control.setAttribute('aria-invalid', 'true');
        control.classList.add('wl-field-invalid');
        fieldErrors.set(control, previous);
        if (notify) show(text, true, control);
    }
    window.WLFieldErrors = { show: showField, clear: clearField };
    document.addEventListener('input', (event) => clearField(event.target), true);
    document.addEventListener('change', (event) => clearField(event.target), true);
    document.addEventListener('reset', (event) => {
        queueMicrotask(() => {
            if (!event.defaultPrevented) for (const control of event.target.elements) clearField(control);
        });
    }, true);
    let nativeInvalidPending = false;
    document.addEventListener('invalid', (event) => {
        const control = event.target;
        if (!control.matches('input, select, textarea')) return;
        event.preventDefault();
        showField(control, control.validationMessage, !nativeInvalidPending);
        if (!nativeInvalidPending) {
            nativeInvalidPending = true;
            queueMicrotask(() => { nativeInvalidPending = false; });
        }
    }, true);

    function observeErrors() {
        const seen = new WeakMap();
        const selector = '.message.error, [role="alert"]:not(.message)';
        function clear(node) {
            if (!seen.has(node)) return;
            node.classList.remove('wl-error-text');
            seen.delete(node);
            const form = node.closest('form');
            if (activeErrorSource === node && form?.dataset.saving !== 'true' && form?.getAttribute('aria-busy') !== 'true') hide();
        }
        function process(candidates) {
            for (const node of candidates) {
                if (node === toast || toast?.contains(node)) continue;
                if (!node.matches(selector) || node.classList.contains('ok') || !node.textContent.trim()) { clear(node); continue; }
                if (!node.isConnected) { clear(node); continue; }
                if (!node.getClientRects().length) continue;
                const text = node.textContent.trim();
                if (seen.get(node) === text) continue;
                clear(node);
                if (!node.querySelector('button, a, input, select, textarea')) {
                    node.classList.add('wl-error-text');
                }
                seen.set(node, text);
                show(text, true, node);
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
