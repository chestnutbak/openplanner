'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let scheduled, resize, fontLoaded, viewport = 1200, removed = 0;
const classes = new Set();
const chart = {
    isConnected: true, clientWidth: 848, widths: [300, 400],
    classList: {
        remove: key => classes.delete(key),
        toggle: (key, enabled) => enabled ? classes.add(key) : classes.delete(key),
    },
    cloneNode() {
        assert.ok(!classes.has('lyrics-columns'), 'Measure using the single-column chart');
        return {
            classList: { add() {} }, setAttribute() {},
            querySelectorAll: () => this.widths.map(width => ({ getBoundingClientRect: () => ({ width }) })),
            remove: () => removed++,
        };
    },
    after() {},
};
const window = { addEventListener: (name, fn) => { if (name === 'resize') resize = fn; } };
vm.runInNewContext(fs.readFileSync(require.resolve('../assets/song-layout.js'), 'utf8'), {
    window, matchMedia: () => ({ matches: viewport >= 768 }),
    ResizeObserver: class { constructor(fn) { resize = fn; } disconnect() {} observe() {} },
    requestAnimationFrame: fn => { scheduled = fn; return 1; }, cancelAnimationFrame() {},
    document: { fonts: { ready: Promise.resolve(), addEventListener: (_, fn) => { fontLoaded = fn; } } },
});
const flush = () => scheduled();
const columns = () => classes.has('lyrics-columns');
window.WLChartLayout.observe(chart);
flush();
assert.ok(columns(), 'Exact-fit lines allow two columns');
chart.widths = [400.5];
resize(); flush();
assert.ok(!columns(), 'Even a slightly oversized line requires one column');
chart.clientWidth = 1000;
resize(); flush();
assert.ok(columns(), 'Widening the chart restores columns');
chart.widths = [500];
fontLoaded(); flush();
assert.ok(!columns(), 'Font changes remeasure line widths');
chart.widths = [100];
viewport = 767;
resize(); flush();
assert.ok(!columns(), 'Mobile stays in one column');
viewport = 1200;
window.WLChartLayout.refresh(); flush();
assert.ok(columns(), 'Play-mode refresh rechecks layout');
assert.equal(removed, 5, 'All measurement probes are removed');
window.WLChartLayout.setMode('1'); flush();
assert.ok(!columns(), 'Manual single column overrides fitting short lines');
viewport = 390;
chart.widths = [1000];
window.WLChartLayout.setMode('2'); flush();
assert.ok(columns(), 'Manual dual columns override width and mobile defaults');
resize(); flush();
assert.ok(columns(), 'Manual mode survives resize');
window.WLChartLayout.observe(chart); flush();
assert.ok(columns(), 'Manual mode survives chart rerender');
assert.equal(window.WLChartLayout.getMode(), '2');
window.WLChartLayout.setMode('auto'); flush();
assert.ok(!columns(), 'Auto restores adaptive layout');
assert.throws(() => window.WLChartLayout.setMode('invalid'), /Invalid chart column mode/);
console.log('Song column layout checks passed');
