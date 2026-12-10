'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
new Function(fs.readFileSync(path.join(root, 'sw.js'), 'utf8'));
for (const name of fs.readdirSync(path.join(root, 'assets')).filter((n) => n.endsWith('.js'))) {
    new Function(fs.readFileSync(path.join(root, 'assets', name), 'utf8'));
}
for (const name of fs.readdirSync(path.join(root, 'lib', 'org_views')).filter((n) => n.endsWith('.php'))) {
    try { new Function(fs.readFileSync(path.join(root, 'lib', 'org_views', name), 'utf8')); }
    catch (error) { throw new Error(`lib/org_views/${name}: ${error.message}`); }
}
for (const file of [...fs.readdirSync(root).filter((n) => n.endsWith('.php')), 'lib/page.php', 'lib/org_page.php']) {
    const text = fs.readFileSync(path.join(root, file), 'utf8');
    for (const [, attributes, body] of text.matchAll(/<script\b((?:<\?[\s\S]*?\?>|[^>])*)>([\s\S]*?)<\/script>/gi)) {
        if (attributes.includes('application/ld+json') || attributes.includes('application/json')) continue;
        try { new Function(body.replace(/<\?[\s\S]*?\?>/g, 'null')); }
        catch (error) { throw new Error(`${file}: ${error.message}`); }
    }
}
console.log('JavaScript and embedded-script syntax checks passed');
