(() => {
    'use strict';
    let chart = null;
    let frame = 0;
    let mode = 'auto';
    function refresh() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            if (!chart?.isConnected) return;
            chart.classList.remove('lyrics-columns');
            if (mode !== 'auto') {
                chart.classList.toggle('lyrics-columns', mode === '2');
                return;
            }
            if (!matchMedia('(min-width: 768px)').matches) return;
            const width = (chart.clientWidth - 48) / 2;
            if (width <= 0) return;
            const probe = chart.cloneNode(true);
            probe.classList.add('lyrics-measure');
            probe.setAttribute('aria-hidden', 'true');
            chart.after(probe);
            const fits = [...probe.querySelectorAll('.line, .comment, .section-label')]
                .every((line) => line.getBoundingClientRect().width <= width);
            probe.remove();
            chart.classList.toggle('lyrics-columns', fits);
        });
    }
    const observer = new ResizeObserver(refresh);
    window.WLChartLayout = {
        getMode() { return mode; },
        setMode(value) {
            if (!['auto', '1', '2'].includes(value)) throw new TypeError('Invalid chart column mode');
            mode = value;
            refresh();
        },
        observe(node) {
            observer.disconnect();
            chart = node;
            observer.observe(chart);
            refresh();
        },
        refresh,
    };
    window.addEventListener('resize', refresh);
    document.fonts?.ready.then(refresh);
    document.fonts?.addEventListener('loadingdone', refresh);
})();
