import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { body, map, root, writeComponents } from './catalog.mjs';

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

// TCPDF carrega estes vetores locais mesmo numa instalação sem Node.
const pdf = new URL('resources/pdf/icons/', root);
mkdirSync(pdf, { recursive: true });
for (const slug of [map.app.Check, 'record-fill']) {
    // TCPDF lê a cor de cada path e ignora o preenchimento herdado da raiz.
    const paths = body(slug).replaceAll('<path ', '<path fill="currentColor" ');
    writeFileSync(new URL(`${slug}.svg`, pdf), `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16">${paths}</svg>\n`);
}
