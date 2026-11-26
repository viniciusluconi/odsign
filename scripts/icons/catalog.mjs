import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export const root = new URL('../../', import.meta.url);
export const map = JSON.parse(readFileSync(new URL('scripts/icons/map.json', root), 'utf8'));
const pkg = new URL('node_modules/bootstrap-icons/', root);
const { version } = JSON.parse(readFileSync(new URL('package.json', pkg), 'utf8'));
export const source = `Bootstrap Icons ${version} (MIT)`;
const fluentPkg = new URL('node_modules/@fluentui/svg-icons/', root);
const fluentVersion = JSON.parse(readFileSync(new URL('package.json', fluentPkg), 'utf8')).version;
export const webSource = `Fluent UI System Icons ${fluentVersion} (MIT), 20 px regular, e Bootstrap Icons ${version} (MIT) nas marcas`;

// Somente os SVGs estáticos do pacote fixado no lockfile entram nos componentes.
export function body(slug) {
    const svg = readFileSync(new URL(`icons/${slug}.svg`, pkg), 'utf8');
    const match = svg.match(/^<svg\b[^>]*viewBox="0 0 16 16"[^>]*>([\s\S]+)<\/svg>\s*$/);
    if (!match) throw new Error(`SVG inesperado: ${slug}`);
    return match[1].trim().replace(/>\s+</g, '><');
}

// Fluent UI System Icons (Windows 11), na grade de 20 × 20 e no traço regular: os ícones do app, do Superadmin e das
// páginas do navegador desde 26/11/2026.
export function fluentBody(slug) {
    const svg = readFileSync(new URL(`icons/${slug}_20_regular.svg`, fluentPkg), 'utf8');
    const match = svg.match(/^<svg\b[^>]*viewBox="0 0 20 20"[^>]*>([\s\S]+)<\/svg>\s*$/);
    if (!match) throw new Error(`SVG inesperado: ${slug}`);
    return match[1].trim().replace(/>\s+</g, '><');
}

export function writeComponents() {
    const lines = Object.entries(map.app).map(([name, slug]) => map.web[name]
        ? `export const ${name} = /* @__PURE__ */ icon('${map.web[name]}', ${JSON.stringify(fluentBody(map.web[name]))});`
        : `export const ${name} = /* @__PURE__ */ icon('${slug}', ${JSON.stringify(body(slug))}, 16);`);
    writeFileSync(fileURLToPath(new URL('resources/js/icons/index.ts', root)), [
        `// Gerado por scripts/icons/build.mjs com ${webSource}.`,
        "import { icon } from './icon';", '', ...lines, '',
    ].join('\n'));
}
