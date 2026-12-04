import { mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { body, bootstrapSource, map, optical, root, source, symbol, writeComponents } from './catalog.mjs';

// Telas web (resources/js/icons/index.ts).
writeComponents();

// iPhone: um imageset por nome e tamanho, com o desenho do tamanho óptico do Material Symbol (template, vetorial).
const catalog = fileURLToPath(new URL('ios/ODSign/Resources/Assets.xcassets/Icons/', root));
rmSync(catalog, { recursive: true, force: true });
mkdirSync(catalog, { recursive: true });
writeFileSync(join(catalog, 'Contents.json'), JSON.stringify({ info: { author: 'xcode', version: 1 } }, null, 4) + '\n');
const info = { author: 'xcode', version: 1 };
function writeSet(name, filename, svg) {
    const dir = join(catalog, `${name}.imageset`);
    mkdirSync(dir, { recursive: true });
    const contents = {
        images: [{ filename, idiom: 'universal' }],
        info,
        properties: { 'preserves-vector-representation': true, 'template-rendering-intent': 'template' },
    };
    writeFileSync(join(dir, 'Contents.json'), JSON.stringify(contents, null, 4) + '\n');
    writeFileSync(join(dir, filename), svg);
}
const materialSvg = (name, size) =>
    `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 -960 960 960"><path d="${symbol(name, optical(size))}"/></svg>\n`;
const brandSvg = (slug, size) =>
    `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 16 16">${body(slug)}</svg>\n`;
for (const [name, sizes] of Object.entries(map.ios.tamanhos)) {
    for (const size of sizes) {
        const svg = map.brands[name] ? brandSvg(map.brands[name], size) : materialSvg(name, size);
        writeSet(`${name}-${size}`, `${name}-${size}.svg`, svg);
    }
}
writeSet('brand-whatsapp', 'whatsapp.svg', brandSvg(map.brands.WhatsApp, 24));

// Android: um vetor por nome (24 dp, Material Symbol no tamanho óptico 24; o viewport dos Material Symbols começa em
// y = −960, por isso o grupo desce 960) e o catálogo Kotlin que liga o nome das telas ao recurso.
const android = fileURLToPath(new URL('android/app/src/main/', root));
const drawables = join(android, 'res/drawable');
mkdirSync(drawables, { recursive: true });
for (const file of readdirSync(drawables)) {
    if (/^ic_(?!launcher|notification).*\.xml$/.test(file)) rmSync(join(drawables, file));
}
const resource = (name) => `ic_${name.replace(/^brand-/, 'brand_').replace(/([a-z0-9])([A-Z])/g, '$1_$2').toLowerCase()}`;
function writeVector(name, lines, comment) {
    writeFileSync(join(drawables, `${resource(name)}.xml`), [
        `<?xml version="1.0" encoding="utf-8"?>`,
        `<!-- Gerado por scripts/icons/build.mjs (${comment}). -->`,
        ...lines, '',
    ].join('\n'));
}
function writeMaterialVector(name) {
    writeVector(name, [
        `<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="24dp" android:height="24dp" android:viewportWidth="960" android:viewportHeight="960">`,
        `    <group android:translateY="960">`,
        `        <path android:fillColor="#FF000000" android:pathData="${symbol(name, 24)}" />`,
        `    </group>`,
        `</vector>`,
    ], `${source}: ${map.material[name]}`);
}
function writeBrandVector(name, slug) {
    const paths = [...body(slug).matchAll(/<path\b([^>]*)\/?>/g)].map(([, attrs]) => {
        const d = attrs.match(/\bd="([^"]+)"/)?.[1];
        if (!d) throw new Error(`path sem d: ${slug}`);
        const evenOdd = /fill-rule="evenodd"/.test(attrs) ? ' android:fillType="evenOdd"' : '';
        return `    <path android:fillColor="#FF000000"${evenOdd} android:pathData="${d}" />`;
    });
    writeVector(name, [
        `<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="24dp" android:height="24dp" android:viewportWidth="16" android:viewportHeight="16">`,
        ...paths,
        `</vector>`,
    ], `${bootstrapSource}: ${slug}`);
}
const androidNames = [...new Set([...Object.keys(map.ios.tamanhos), ...map.android.extras])];
for (const name of androidNames) {
    if (map.brands[name]) writeBrandVector(name, map.brands[name]);
    else writeMaterialVector(name);
}
writeBrandVector('brand-whatsapp', map.brands.WhatsApp);
writeFileSync(join(android, 'kotlin/br/com/odsign/app/design/IconCatalog.kt'), [
    `// Gerado por scripts/icons/build.mjs com ${source}. Não edite: mude scripts/icons/map.json (ios e android).`,
    'package br.com.odsign.app.design', '', 'import br.com.odsign.app.R', '',
    '/** Ícones do app pelo nome das telas (o mesmo do app web e do iPhone): Material Symbols Outlined, 24 dp. */',
    'internal val iconCatalog: Map<String, Int> = mapOf(',
    ...[...androidNames, 'brand-whatsapp'].sort().map((name) => `    "${name}" to R.drawable.${resource(name)},`),
    ')', '',
].join('\n'));

// TCPDF (trilha e comprovante, fora do redesenho do app) carrega estes vetores locais mesmo numa instalação sem Node.
const pdf = new URL('resources/pdf/icons/', root);
mkdirSync(pdf, { recursive: true });
for (const slug of [map.bootstrap.Check, 'record-fill']) {
    const paths = body(slug).replaceAll('<path ', '<path fill="currentColor" ');
    writeFileSync(new URL(`${slug}.svg`, pdf), `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16">${paths}</svg>\n`);
}
