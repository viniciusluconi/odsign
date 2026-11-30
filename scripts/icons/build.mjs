import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { body, map, root, source, writeComponents } from './catalog.mjs';

writeComponents();

const catalog = fileURLToPath(new URL('ios/ODSign/Resources/Assets.xcassets/Icons/', root));
const info = { author: 'xcode', version: 1 };
function writeSet(name, filename, slug, size) {
    const dir = join(catalog, `${name}.imageset`);
    mkdirSync(dir, { recursive: true });
    const contents = {
        images: [{ filename, idiom: 'universal' }],
        info,
        properties: { 'preserves-vector-representation': true, 'template-rendering-intent': 'template' },
    };
    writeFileSync(join(dir, 'Contents.json'), JSON.stringify(contents, null, 4) + '\n');
    writeFileSync(join(dir, filename), `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 16 16">${body(slug)}</svg>\n`);
}
for (const [name, sizes] of Object.entries(map.ios.tamanhos)) {
    const slug = map.ios.icones[name] ?? map.app[name];
    for (const size of sizes) writeSet(`${name}-${size}`, `${name}-${size}.svg`, slug, size);
}
writeSet('brand-whatsapp', 'whatsapp.svg', map.app.WhatsApp, 24);

// Android: um vetor por nome (o VectorDrawable escala sem perder o desenho), com a grade de 16 × 16 do pacote, e o
// catálogo Kotlin que liga o nome das telas (o mesmo do app web e do iPhone) ao recurso.
const android = fileURLToPath(new URL('android/app/src/main/', root));
const drawables = join(android, 'res/drawable');
mkdirSync(drawables, { recursive: true });
const resource = (name) => `ic_${name.replace(/^brand-/, 'brand_').replace(/([a-z0-9])([A-Z])/g, '$1_$2').toLowerCase()}`;
function writeVector(name, slug) {
    const paths = [...body(slug).matchAll(/<path\b([^>]*)\/?>/g)].map(([, attrs]) => {
        const d = attrs.match(/\bd="([^"]+)"/)?.[1];
        if (!d) throw new Error(`path sem d: ${slug}`);
        const evenOdd = /fill-rule="evenodd"/.test(attrs) ? ' android:fillType="evenOdd"' : '';
        return `    <path android:fillColor="#FF000000"${evenOdd} android:pathData="${d}" />`;
    });
    if (!paths.length || /<(?!path\b)\w+/.test(body(slug))) throw new Error(`SVG com elementos além de path: ${slug}`);
    writeFileSync(join(drawables, `${resource(name)}.xml`), [
        `<?xml version="1.0" encoding="utf-8"?>`,
        `<!-- Gerado por scripts/icons/build.mjs (${source}): ${slug}. -->`,
        `<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="16dp" android:height="16dp" android:viewportWidth="16" android:viewportHeight="16">`,
        ...paths,
        `</vector>`, '',
    ].join('\n'));
}
const androidNames = [...Object.keys(map.ios.tamanhos), ...map.android.extras];
for (const name of androidNames) writeVector(name, map.android.icones[name] ?? map.ios.icones[name] ?? map.app[name]);
writeVector('brand-whatsapp', map.app.WhatsApp);
writeFileSync(join(android, 'kotlin/br/com/odsign/app/design/IconCatalog.kt'), [
    `// Gerado por scripts/icons/build.mjs com ${source}. Não edite: mude scripts/icons/map.json (ios e android).`,
    'package br.com.odsign.app.design', '', 'import br.com.odsign.app.R', '',
    '/** Ícones do app pelo nome das telas (o mesmo do app web e do iPhone). */',
    'internal val iconCatalog: Map<String, Int> = mapOf(',
    ...[...androidNames, 'brand-whatsapp'].sort().map((name) => `    "${name}" to R.drawable.${resource(name)},`),
    ')', '',
].join('\n'));

// TCPDF carrega estes vetores locais mesmo numa instalação sem Node.
const pdf = new URL('resources/pdf/icons/', root);
mkdirSync(pdf, { recursive: true });
for (const slug of [map.app.Check, 'record-fill']) {
    // TCPDF lê a cor de cada path e ignora o preenchimento herdado da raiz.
    const paths = body(slug).replaceAll('<path ', '<path fill="currentColor" ');
    writeFileSync(new URL(`${slug}.svg`, pdf), `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16">${paths}</svg>\n`);
}
