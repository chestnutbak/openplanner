(function (root, factory) {
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.WLSearch = api;
})(typeof window !== 'undefined' ? window : null, function () {
    'use strict';
    function parts(text, query) {
        text = String(text || '');
        if (!query) return [{ text, match: false }];
        const pattern = new RegExp(String(query).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'giu');
        const result = [];
        let start = 0;
        for (const match of text.matchAll(pattern)) {
            if (match.index > start) result.push({ text: text.slice(start, match.index), match: false });
            result.push({ text: match[0], match: true });
            start = match.index + match[0].length;
        }
        if (start < text.length) result.push({ text: text.slice(start), match: false });
        return result;
    }
    function highlight(node, text, query) {
        node.replaceChildren(...parts(text, query).map((part) => {
            if (!part.match) return document.createTextNode(part.text);
            const mark = document.createElement('mark');
            mark.textContent = part.text;
            return mark;
        }));
    }
    return { parts, highlight };
});
