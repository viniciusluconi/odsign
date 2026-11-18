// Gera os ícones do ODSign a partir do Hugeicons (@hugeicons/core-free-icons, estilo Stroke Rounded, licença MIT), conforme
// scripts/icons/map.json:
//   - resources/js/icons/index.ts: um componente Vue por nome usado no app e no Superadmin (veja icon.ts), com a versão
//     cheia (prop `filled`) para os nomes listados em "fill".
// Uso: node scripts/icons/build.mjs   (acrescente o nome e o ícone no map.json e rode de novo)
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const map = JSON.parse(readFileSync(join(root, 'scripts/icons/map.json'), 'utf8'));
const pkg = join(root, 'node_modules/@hugeicons/core-free-icons');
const version = JSON.parse(readFileSync(join(pkg, 'package.json'), 'utf8')).version;
export const source = `@hugeicons/core-free-icons ${version} (Hugeicons Stroke Rounded, MIT)`;
const hugeicons = await import(pathToFileURL(join(pkg, 'dist/esm/index.js')).href);

const TAGS = new Set(['path', 'circle', 'rect', 'ellipse']);
const GEOMETRY = ['cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'width', 'height'];
const PASS = { opacity: 'opacity', fillRule: 'fill-rule', clipRule: 'clip-rule', transform: 'transform' };
const KNOWN = new Set(['key', 'd', 'stroke', 'strokeWidth', 'strokeLinecap', 'strokeLinejoin', 'fill', ...GEOMETRY, ...Object.keys(PASS)]);

/** Número com no máximo duas casas na grade de 24 (0,005 unidade = 0,01 px num ícone de 48 px). */
const num = (v) => String(Math.round(Number(v) * 100) / 100);

/**
 * Coordenadas do caminho com duas casas: o pacote traz até cinco, o que mais que dobra o JS. Os caminhos do Hugeicons
 * são absolutos, então arredondar cada número não acumula erro. Arcos (A) ficam como vieram: as flags podem vir
 * coladas ("011") e seriam lidas como um número só.
 */
function compact(d, name) {
    if (!/^[\dA-Za-z.,\s-]+$/.test(d)) throw new Error(`Desenho inesperado em ${name}`);
    if (/[Aa]/.test(d)) return d.trim();
    return d
        .replace(/[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/g, num)
        .replace(/\s*([A-Za-z])\s*/g, '$1')
        .replace(/\s+/g, ' ')
        .replace(/ -/g, '-')
        .trim();
}

/**
 * Um elemento do desenho no formato de icon.ts: só o `d` (caminho com o traço padrão) ou [tag, atributos], com os
 * atributos já com o nome do SVG. O padrão do <svg> é traço currentColor de 1,5 com pontas e cantos redondos; aqui
 * fica só o que foge dele (traço de outra largura, ponta reta, ponto cheio).
 */
function element([tag, a], name) {
    if (!TAGS.has(tag)) throw new Error(`Elemento <${tag}> inesperado em ${name}`);
    for (const k of Object.keys(a)) if (!KNOWN.has(k)) throw new Error(`Atributo ${k} inesperado em ${name}`);
    if (a.stroke !== undefined && a.stroke !== 'currentColor') throw new Error(`Traço ${a.stroke} inesperado em ${name}`);
    if (a.fill !== undefined && a.fill !== 'currentColor' && a.fill !== 'none') throw new Error(`Preenchimento ${a.fill} inesperado em ${name}`);
    const out = {};
    if (tag === 'path') out.d = compact(a.d, name);
    for (const g of GEOMETRY) if (a[g] !== undefined) out[g] = Number(num(a[g]));
    if (a.stroke === undefined) out.stroke = 'none';
    else {
        // Sem stroke-width, o SVG usa 1; sem as pontas e cantos, ponta reta e canto vivo.
        const w = a.strokeWidth === undefined ? 1 : Number(a.strokeWidth);
        if (w !== 1.5) out['stroke-width'] = w;
        if (a.strokeLinecap !== 'round') out['stroke-linecap'] = a.strokeLinecap ?? 'butt';
        if (a.strokeLinejoin !== 'round') out['stroke-linejoin'] = a.strokeLinejoin ?? 'miter';
    }
    if (a.fill === 'currentColor') out.fill = 'currentColor';
    for (const [k, attr] of Object.entries(PASS)) if (a[k] !== undefined) out[attr] = a[k];
    return tag === 'path' && Object.keys(out).length === 1 ? out.d : [tag, out];
}

/** Desenho do ícone do Hugeicons (nome exportado pelo pacote, ex.: Tick02Icon) no formato de icon.ts. */
export function iconElements(icon) {
    const els = hugeicons[icon];
    if (!Array.isArray(els) || !els.length) throw new Error(`Ícone inexistente em ${source}: ${icon}`);
    return els.map((e) => element(e, icon));
}

/**
 * Elementos da versão cheia (`filled`): "fill" no mapa traz, por nome, os índices dos elementos que viram forma cheia
 * (lista) ou { "cheio": [...], "contorno": [...] }, com os que continuam só de traço (alça da lupa, haste do plugue).
 * Os demais elementos são recortados das formas cheias (o check do círculo, os ponteiros do relógio), como no estilo
 * Solid do próprio Hugeicons.
 */
export function fillSpec(name, count) {
    const spec = map.fill?.[name];
    if (spec === undefined) return null;
    const solid = Array.isArray(spec) ? spec : spec.cheio;
    const keep = Array.isArray(spec) ? [] : (spec.contorno ?? []);
    const all = [...solid, ...keep];
    if (!solid?.length || all.some((i) => !Number.isInteger(i) || i < 0 || i >= count) || new Set(all).size !== all.length) {
        throw new Error(`"fill" inválido para ${name}: índices de 0 a ${count - 1}, sem repetir`);
    }
    return keep.length ? [solid, keep] : [solid];
}

/** Traço em px de um tamanho da escala, lido do ICON_STROKE de resources/js/icons/icon.ts (fonte única do traço). */
export function iconStroke(size) {
    const ts = readFileSync(join(root, 'resources/js/icons/icon.ts'), 'utf8');
    const table = ts.match(/ICON_STROKE[^=]*=\s*\{([^}]+)\}/)?.[1];
    if (!table) throw new Error('ICON_STROKE não encontrado em resources/js/icons/icon.ts');
    const strokes = Object.fromEntries(table.split(',').map((pair) => pair.split(':').map((v) => Number(v.trim()))));
    if (!strokes[size]) throw new Error(`Tamanho fora da escala: ${size}`);
    return strokes[size];
}

/** SVG avulso (contorno) de um nome do app, desenhado como o componente de icon.ts: usado nos PNG dos e-mails. */
export function iconSvg(name, size, color) {
    if (!map.app[name]) throw new Error(`Nome que não está em "app": ${name}`);
    const k = ((iconStroke(size) / size) * 24) / 1.5;
    const body = iconElements(map.app[name])
        .map((e) => {
            const [tag, a] = typeof e === 'string' ? ['path', { d: e }] : e;
            const attrs = Object.entries(a).map(([key, v]) => [key, key === 'stroke-width' ? v * k : v === 'currentColor' ? color : v]);
            return `<${tag} ${attrs.map(([key, v]) => `${key}="${v}"`).join(' ')}/>`;
        })
        .join('');
    return (
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="${color}" ` +
        `stroke-width="${1.5 * k}" stroke-linecap="round" stroke-linejoin="round">${body}</svg>`
    );
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const app = Object.entries(map.app).sort(([a], [b]) => a.localeCompare(b));
    for (const name of Object.keys(map.fill ?? {})) if (!map.app[name]) throw new Error(`"fill" cita um nome que não está em "app": ${name}`);
    for (const [mail, name] of Object.entries(map.mail ?? {})) if (!map.app[name]) throw new Error(`"mail" (${mail}) cita um nome que não está em "app": ${name}`);
    const ts = [
        `// Gerado por scripts/icons/build.mjs a partir do ${source}. Não edite à mão:`,
        '// mude scripts/icons/map.json e rode `node scripts/icons/build.mjs`.',
        "import { icon } from './icon';",
        '',
        ...app.map(([name, hi]) => {
            const els = iconElements(hi);
            const fill = fillSpec(name, els.length);
            return `export const ${name} = /* @__PURE__ */ icon('${hi.replace(/Icon$/, '')}', ${JSON.stringify(els)}${fill ? `, ${JSON.stringify(fill)}` : ''});`;
        }),
        '',
    ].join('\n');
    writeFileSync(join(root, 'resources/js/icons/index.ts'), ts);
    console.log(`${app.length} ícones do app (${Object.keys(map.fill ?? {}).length} com versão cheia) gerados (${source}).`);
}
