import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export const root = new URL('../../', import.meta.url);
export const map = JSON.parse(readFileSync(new URL('scripts/icons/map.json', root), 'utf8'));
const pkg = new URL('node_modules/bootstrap-icons/', root);
const { version } = JSON.parse(readFileSync(new URL('package.json', pkg), 'utf8'));
export const source = `Bootstrap Icons ${version} (MIT)`;

// Somente os SVGs estáticos do pacote fixado no lockfile entram nos componentes.
export function body(slug) {
    const svg = readFileSync(new URL(`icons/${slug}.svg`, pkg), 'utf8');
    const match = svg.match(/^<svg\b[^>]*viewBox="0 0 16 16"[^>]*>([\s\S]+)<\/svg>\s*$/);
    if (!match) throw new Error(`SVG inesperado: ${slug}`);
    return match[1].trim().replace(/>\s+</g, '><');
}

// Telas web: Lucide (preset shadcn-vue, desde 01/12/2026), com o mesmo nome; as marcas de map.web.bootstrap seguem no
// Bootstrap Icons. E-mails, PDFs, iPhone e Android continuam lendo o Bootstrap por body().
export function writeComponents() {
    const keep = new Set(map.web.bootstrap);
    const names = Object.keys(map.app);
    const lucideNames = names.filter((name) => !keep.has(name));
    const imports = lucideNames.map((name) => {
        const target = map.web.lucide[name] ?? name;
        return `    ${target} as Lucide${name},`;
    });
    const lines = names.map((name) => keep.has(name)
        ? `export const ${name} = /* @__PURE__ */ icon('${map.app[name]}', ${JSON.stringify(body(map.app[name]))});`
        : `export const ${name} = /* @__PURE__ */ lucide('${name}', Lucide${name});`);
    writeFileSync(fileURLToPath(new URL('resources/js/icons/index.ts', root)), [
        `// Gerado por scripts/icons/build.mjs: Lucide (@lucide/vue) nas telas e ${source} nas marcas.`,
        'import {', ...imports, "} from '@lucide/vue';",
        "import { icon, lucide } from './icon';", '', ...lines, '',
    ].join('\n'));
}
