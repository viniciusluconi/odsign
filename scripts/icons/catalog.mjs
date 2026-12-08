import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export const root = new URL('../../', import.meta.url);
export const map = JSON.parse(readFileSync(new URL('scripts/icons/map.json', root), 'utf8'));
const bootstrapPkg = new URL('node_modules/bootstrap-icons/', root);
const { version } = JSON.parse(readFileSync(new URL('package.json', bootstrapPkg), 'utf8'));
export const source = 'Material Symbols Outlined (Apache 2.0)';
export const bootstrapSource = `Bootstrap Icons ${version} (MIT)`;

/** Tamanho óptico dos Material Symbols para um tamanho desenhado (como o opsz da fonte variável). */
export const optical = (size) => (size <= 20 ? 20 : size < 40 ? 24 : 48);

/** Caminho (atributo d) do Material Symbol no tamanho óptico, do catálogo extraído em resources/icons/material-symbols. */
export function symbol(name, opsz = 24) {
    const slug = map.material[name];
    if (!slug) throw new Error(`ícone sem Material Symbol em map.json: ${name}`);
    const svg = readFileSync(new URL(`resources/icons/material-symbols/${opsz}/${slug}.svg`, root), 'utf8');
    const match = svg.match(/<path d="([^"]+)"\/>/);
    if (!match) throw new Error(`SVG inesperado: ${slug}`);
    return match[1];
}

/** Corpo do SVG do Bootstrap Icons (16 × 16): só as marcas e os ícones dos e-mails. */
export function body(slug) {
    const svg = readFileSync(new URL(`icons/${slug}.svg`, bootstrapPkg), 'utf8');
    const match = svg.match(/^<svg\b[^>]*viewBox="0 0 16 16"[^>]*>([\s\S]+)<\/svg>\s*$/);
    if (!match) throw new Error(`SVG inesperado: ${slug}`);
    return match[1].trim().replace(/>\s+</g, '><');
}

// Telas web: um componente por nome, com os tamanhos ópticos 20 e 24 e, nos de map.grandes, também o 48 (o componente
// escolhe pelo tamanho); as marcas vêm do Bootstrap Icons.
export function writeComponents() {
    const names = Object.keys(map.material).sort();
    const lines = names.map((name) => {
        const paths = Object.fromEntries([20, 24, ...(map.grandes.includes(name) ? [48] : [])].map((opsz) => [opsz, symbol(name, opsz)]));
        return `export const ${name} = /* @__PURE__ */ material('${map.material[name]}', ${JSON.stringify(paths)});`;
    });
    const brands = Object.entries(map.brands).map(([name, slug]) =>
        `export const ${name} = /* @__PURE__ */ brand('${slug}', ${JSON.stringify(body(slug))});`);
    writeFileSync(fileURLToPath(new URL('resources/js/icons/index.ts', root)), [
        `// Gerado por scripts/icons/build.mjs: ${source} nas telas e ${bootstrapSource} nas marcas. Não edite: mude`,
        '// scripts/icons/map.json e rode `node scripts/icons/build.mjs`.',
        "import { brand, material } from './icon';", '', ...lines, ...brands, '',
    ].join('\n'));
}
