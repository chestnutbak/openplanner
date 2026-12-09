(() => {
    function icon(kind) {
        if (kind === 'play') return WLIcons.create('play', 22, 'play-mode-icon');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('class', 'provider-icon');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        const shape = (tag, attrs) => {
            const node = document.createElementNS(svg.namespaceURI, tag);
            for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
            svg.append(node);
        };
        if (kind === 'youtube') {
            shape('path', { fill: '#f00', d: 'M23 7s-.2-1.6-.9-2.3C21.2 3.8 20.2 3.8 19.8 3.7 16.6 3.5 12 3.5 12 3.5s-4.6 0-7.8.2c-.4.1-1.4.1-2.3 1C1.2 5.4 1 7 1 7S.8 8.9.8 10.8v2.4C.8 15.1 1 17 1 17s.2 1.6.9 2.3c.9.9 2 .9 2.5 1 1.8.2 7.6.2 7.6.2s4.6 0 7.8-.2c.4-.1 1.4-.1 2.3-1 .7-.7.9-2.3.9-2.3s.2-1.9.2-3.8v-2.4C23.2 8.9 23 7 23 7Z' });
            shape('path', { fill: '#fff', d: 'm9.5 8 6.5 4-6.5 4Z' });
        } else if (kind === 'spotify') {
            shape('circle', { cx: '12', cy: '12', r: '11', fill: '#1ed760' });
            for (const d of ['M5.5 8.7c4-1.2 8.8-.9 13 1.3', 'M6.5 12.2c3.4-1 7.4-.7 10.7 1.1', 'M7.3 15.5c2.8-.7 5.8-.5 8.7.9']) {
                shape('path', { d, fill: 'none', stroke: '#121212', 'stroke-width': '1.7', 'stroke-linecap': 'round' });
            }
        } else throw new Error('Unsupported media icon');
        return svg;
    }

    function source(media) {
        let url;
        try { url = new URL(media.url); } catch { return null; }
        if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password || url.port) return null;
        if (media.kind === 'youtube') {
            const host = url.hostname.toLowerCase();
            let id;
            if (host === 'youtu.be') id = url.pathname.slice(1).split('/')[0];
            else if (['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'].includes(host)) {
                id = url.pathname === '/watch' ? url.searchParams.get('v') : /^\/(?:shorts|live|embed)\/([^/]+)\/?$/.exec(url.pathname)?.[1];
            }
            return /^[A-Za-z0-9_-]{11}$/.test(id || '') ? `https://www.youtube-nocookie.com/embed/${id}?playsinline=1` : null;
        }
        if (media.kind === 'spotify' && url.hostname === 'open.spotify.com') {
            const match = /^\/(?:intl-[a-z]{2}\/)?(track|album|playlist|episode|show)\/([A-Za-z0-9]{22})\/?$/.exec(url.pathname);
            if (match) return `https://open.spotify.com/embed/${match[1]}/${match[2]}`;
        }
        return null;
    }
    window.WLMedia = Object.freeze({ icon, source });
})();
