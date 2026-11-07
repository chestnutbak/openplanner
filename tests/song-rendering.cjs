'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor() {
        this.children = [];
        this.className = '';
        this.ownText = '';
        this.classList = { add: name => { this.className += ` ${name}`; } };
    }
    append(child) { child.parent = this; this.children.push(child); }
    get childElementCount() { return this.children.length; }
    set textContent(text) { this.ownText = text; }
    get textContent() { return this.ownText + this.children.map(child => child.textContent).join(''); }
    querySelectorAll(selector) {
        const classes = selector.split('.').filter(Boolean);
        return this.children.flatMap(child => [
            ...(classes.every(name => child.className.split(' ').includes(name)) ? [child] : []),
            ...child.querySelectorAll(selector),
        ]);
    }
    remove() { this.parent.children = this.parent.children.filter(child => child !== this); }
}
const source = fs.readFileSync(require.resolve('../lib/page.php'), 'utf8');
const rendering = source.slice(source.indexOf('const directiveLabels ='), source.indexOf('let listState ='));
const context = vm.createContext({
    document: { createElement: () => new Element() },
    chordsHidden: false,
    transposeChord: chord => chord,
});
vm.runInContext(rendering, context);
const render = (text, hidden, lineGroups = []) => {
    context.chordsHidden = hidden;
    context.chart = text;
    context.lineGroups = lineGroups;
    return vm.runInContext('renderLyrics(chart, lineGroups)', context);
};
const chart = '{Intro}\n[D] /// | ////\n\n{Verse 1}\n[D]Hello [G]world\n\n{Turnaround}\n[A] // [Bm] // | [G] // [D] //\n{Chorus}\n[D]Amen\n{Outro}\n[C][G]\n';
let visible = render(chart, false);
assert.match(visible.textContent, /Intro/);
assert.match(visible.textContent, /Turnaround/);
assert.match(visible.textContent, /Outro/);
assert.equal(visible.querySelectorAll('.line.chord-only').length, 3);
let hidden = render(chart, true);
assert.doesNotMatch(hidden.textContent, /Intro|Turnaround|Outro|\/|\|/);
assert.match(hidden.textContent, /Verse 1Hello world/);
assert.match(hidden.textContent, /ChorusAmen/);
assert.equal(hidden.querySelectorAll('.chord').length, 0);
assert.match(render(chart, false).textContent, /Turnaround/, 'Showing chords restores sections');
assert.equal(render('[C] / | /\nHello', true).textContent, 'Hello', 'Unheaded chord lines are hidden too');
assert.match(render('{Verse}\n[C]123\n[G]---\nWords', true).textContent, /Verse123Words/, 'Numeric lyrics and mixed sections are retained');
assert.match(render('{Intro}\n[C] {c: sing softly}\n{Verse}\n[D]Words', true).textContent, /Intro.*sing softly/, 'Inline instructions are preserved');
assert.match(render('{Verse}\nWords without chords', true).textContent, /VerseWords without chords/);
const bilingual = render('[G]Hello\nสวัสดี\n[D]Again\nอีกครั้ง', false, [0, 0, 1, 1]);
assert.equal(bilingual.querySelectorAll('.lyric-line-group').length, 2, 'Translations share spacing groups');
assert.equal(bilingual.children[0].querySelectorAll('.line').length, 2, 'No extra group between languages');
assert.equal(render('[G]Hello\n[D]Again', false).querySelectorAll('.lyric-line-group').length, 2, 'Single-language lines have separate spacing groups');
const bilingualInstrumental = render('{Intro}\n[G] /// | ////\n /// | ////\n{Verse}\n[G]Hello\nสวัสดี', true, [null, 0, 0, null, 1, 1]);
assert.doesNotMatch(bilingualInstrumental.textContent, /Intro|\/|\|/, 'Chord-stripped translated rhythms disappear with chords');
assert.equal(bilingualInstrumental.querySelectorAll('.lyric-line-group').length, 1, 'No empty instrumental spacing groups remain');
console.log('Song rendering checks passed');
