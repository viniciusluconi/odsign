// Gera os ícones do ODSign a partir do Hugeicons (@hugeicons/core-free-icons, estilo Stroke Rounded, licença MIT), conforme
// scripts/icons/map.json:
//   - resources/js/icons/index.ts: um componente Vue por nome usado no app e no Superadmin (veja icon.ts), com a versão
//     cheia (prop `filled`) para os nomes listados em "fill";
//   - ios/ODSign/Resources/Assets.xcassets/Icons: os imagesets do app do iPhone ("ios" no mapa; veja iosSvg), mais o
//     glifo do WhatsApp de resources/js/Components/icons/WhatsAppIcon.vue.
// Uso: node scripts/icons/build.mjs   (acrescente o nome e o ícone no map.json e rode de novo)
import { mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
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
 * Solid do próprio Hugeicons. `spec`: a do "fill" do mapa ou outra no mesmo formato (a do iPhone).
 */
export function fillSpec(name, count, spec = map.fill?.[name]) {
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

// ---------------------------------------------------------------- app do iPhone

const IOS_ICONS = join(root, 'ios/ODSign/Resources/Assets.xcassets/Icons');
const CATALOG_INFO = { author: 'xcode', version: 1 };

/** Ícone do Hugeicons de um nome do iPhone: o de "app" ou, para os nomes que só o iPhone usa, o de "ios" › "icones". */
function iosIcon(name) {
    const own = map.ios?.icones?.[name];
    if (own && map.app[name]) throw new Error(`"ios" › "icones" repete um nome de "app": ${name}`);
    if (!own && !map.app[name]) throw new Error(`Nome do iPhone que não está em "app" nem em "ios" › "icones": ${name}`);
    return own ?? map.app[name];
}

/** Versão cheia de um nome do iPhone: a do "fill" do app web ou, se ele não enche esse nome, a de "ios" › "fill". */
function iosFill(name, count) {
    const own = map.ios?.fill?.[name];
    if (own !== undefined && map.fill?.[name] !== undefined) throw new Error(`"ios" › "fill" repete um nome de "fill": ${name}`);
    const fill = fillSpec(name, count, own ?? map.fill?.[name]);
    if (!fill) throw new Error(`"ios" › "cheio" cita um nome sem versão cheia ("fill"): ${name}`);
    return fill;
}

let skia;
/** PathKit (pathkit-wasm: as operações de caminho do Skia em WASM, licença BSD-3-Clause), carregado só para o iPhone. */
function pathKit() {
    if (!skia) {
        const require = createRequire(join(root, 'package.json'));
        let js;
        try {
            js = require.resolve('pathkit-wasm/bin/pathkit.js');
        } catch {
            throw new Error('Os ícones do iPhone precisam do pathkit-wasm (devDependency): rode npm install');
        }
        // O wasm vai pronto: a carga padrão do Emscripten usa fetch, que no Node não abre caminho de arquivo.
        skia = require(js)({ wasmBinary: readFileSync(join(dirname(js), 'pathkit.wasm')) });
    }
    return skia;
}

/** Caminho com os números separados, inclusive as flags dos arcos ("a1 1 0 011 1"), que o leitor do Skia não separa. */
function separate(d, icon) {
    const out = [];
    const number = /^[\s,]*(?:([A-Za-z])|([-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?))/;
    let cmd = '';
    let arg = 0;
    for (let rest = d.trim(); rest; rest = rest.trimStart()) {
        const flag = /[Aa]/.test(cmd) && (arg % 7 === 3 || arg % 7 === 4);
        const m = flag ? /^[\s,]*([01])/.exec(rest) : number.exec(rest);
        if (!m) throw new Error(`Caminho que o gerador não leu em ${icon}`);
        rest = rest.slice(m[0].length);
        if (m[2] === undefined && !flag) {
            cmd = m[1];
            arg = 0;
        } else arg++;
        out.push(m[2] ?? m[1]);
    }
    return out.join(' ');
}

/** Forma de um elemento do desenho (formato de icon.ts) num caminho do Skia, ainda sem o traço. */
function shape(PK, tag, a, icon) {
    for (const k of ['opacity', 'transform', 'clip-rule']) if (a[k] !== undefined) throw new Error(`${k} em ${icon}: o contorno do iPhone não trata`);
    let p;
    if (tag === 'path') p = PK.FromSVGString(separate(a.d, icon));
    else if (tag === 'rect') {
        const { x = 0, y = 0, width: w, height: h } = a;
        const rx = Math.min(a.rx ?? a.ry ?? 0, w / 2);
        const ry = Math.min(a.ry ?? a.rx ?? 0, h / 2);
        const arc = (ex, ey) => `A${rx} ${ry} 0 0 1 ${ex} ${ey}`;
        p = PK.FromSVGString(
            rx && ry
                ? `M${x + rx} ${y}H${x + w - rx}${arc(x + w, y + ry)}V${y + h - ry}${arc(x + w - rx, y + h)}H${x + rx}${arc(x, y + h - ry)}V${y + ry}${arc(x + rx, y)}Z`
                : `M${x} ${y}H${x + w}V${y + h}H${x}Z`,
        );
    } else {
        p = PK.NewPath();
        p.ellipse(a.cx ?? 0, a.cy ?? 0, a.rx ?? a.r, a.ry ?? a.r, 0, 0, 2 * Math.PI, false);
        p.close();
    }
    if (!p) throw new Error(`Desenho que o Skia não leu em ${icon}`);
    if (a['fill-rule'] === 'evenodd') p.setFillType(PK.FillType.EVENODD);
    return p;
}

/** Une ou subtrai caminhos do Skia no primeiro, liberando os demais. */
function combine(PK, paths, op) {
    const [first = PK.NewPath(), ...rest] = paths;
    for (const p of rest) {
        if (!first.op(p, op)) throw new Error('Operação de caminho que o Skia não fez');
        p.delete();
    }
    return first;
}

const CAP = { round: 'ROUND', butt: 'BUTT', square: 'SQUARE' };
const JOIN = { round: 'ROUND', miter: 'MITER', bevel: 'BEVEL' };
/**
 * Ampliação antes de converter o traço: o stroke do PathKit ignora res_scale e, na grade de 24, aproxima as curvas
 * longas (cantos arredondados) com até 1 px de erro num ícone de 40; ampliado 16×, o contorno não se distingue do traço
 * do navegador nem em 6×.
 */
const STROKE_PRECISION = 16;

/**
 * Área que um elemento pinta, como o componente de icon.ts o desenha: o traço da escala (k sobre o do desenho), com as
 * pontas e cantos dele, mais o preenchimento quando há (ou sempre, nas formas cheias da versão cheia).
 */
function paint(PK, e, k, icon, solid = false) {
    const [tag, a] = typeof e === 'string' ? ['path', { d: e }] : e;
    const form = shape(PK, tag, a, icon);
    const parts = [];
    if (solid || a.fill === 'currentColor') parts.push(form.copy());
    if (a.stroke !== 'none') {
        const s = form.copy();
        s.transform(STROKE_PRECISION, 0, 0, 0, STROKE_PRECISION, 0, 0, 0, 1);
        const stroked = s.stroke({
            width: (a['stroke-width'] ?? 1.5) * k * STROKE_PRECISION,
            cap: PK.StrokeCap[CAP[a['stroke-linecap'] ?? 'round']],
            join: PK.StrokeJoin[JOIN[a['stroke-linejoin'] ?? 'round']],
            miter_limit: 4,
        });
        if (!stroked) throw new Error(`Traço que o Skia não converteu em ${icon}`);
        s.transform(1 / STROKE_PRECISION, 0, 0, 0, 1 / STROKE_PRECISION, 0, 0, 0, 1);
        parts.push(s);
    }
    form.delete();
    return combine(PK, parts, PK.PathOp.UNION);
}

/** Contornos do toSVGString do Skia (só M, L, Q, C e Z, absolutos), com os trechos de cada um. */
function contours(d) {
    const tokens = d.match(/[MLQCZ]|[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/g) ?? [];
    const list = [];
    let cmd = null;
    let i = 0;
    const pt = () => [Number(tokens[i++]), Number(tokens[i++])];
    while (i < tokens.length) {
        if (/^[MLQCZ]$/.test(tokens[i])) cmd = tokens[i++];
        if (cmd === 'M') {
            list.push({ start: pt(), segs: [] });
            cmd = 'L';
        } else if (cmd === 'L') list.at(-1).segs.push(['L', pt()]);
        else if (cmd === 'Q') list.at(-1).segs.push(['Q', pt(), pt()]);
        else if (cmd === 'C') list.at(-1).segs.push(['C', pt(), pt(), pt()]);
        else if (cmd !== 'Z') throw new Error(`Comando inesperado no contorno do Skia: ${tokens[i]}`);
    }
    return list;
}

const lerp = (a, b, t) => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t];
/** Ponto do trecho em t (de 0 a 1), saindo de `from`. */
function pointAt(from, seg, t) {
    if (seg[0] === 'L') return lerp(from, seg[1], t);
    if (seg[0] === 'Q') return lerp(lerp(from, seg[1], t), lerp(seg[1], seg[2], t), t);
    const [, c1, c2, to] = seg;
    const [a, b, c] = [lerp(from, c1, t), lerp(c1, c2, t), lerp(c2, to, t)];
    return lerp(lerp(a, b, t), lerp(b, c, t), t);
}

/** Polígono do contorno (cada curva em 8 retas): basta para o sentido e para saber o que está dentro do quê. */
function polygon(c) {
    const pts = [c.start];
    let from = c.start;
    for (const s of c.segs) {
        const steps = s[0] === 'L' ? 1 : 8;
        for (let j = 1; j <= steps; j++) pts.push(pointAt(from, s, j / steps));
        from = s.at(-1);
    }
    return pts;
}

const area2 = (pts) => pts.reduce((sum, p, j) => sum + p[0] * pts[(j + 1) % pts.length][1] - pts[(j + 1) % pts.length][0] * p[1], 0);
function inside([x, y], pts) {
    let hit = false;
    for (let j = 0, l = pts.length - 1; j < pts.length; l = j++) {
        const [[xj, yj], [xl, yl]] = [pts[j], pts[l]];
        if (yj > y !== yl > y && x < ((xl - xj) * (y - yj)) / (yl - yj) + xj) hit = !hit;
    }
    return hit;
}

/** O mesmo contorno no outro sentido. */
function reverse(c) {
    const segs = [...c.segs];
    const last = segs.length ? segs.at(-1).at(-1) : c.start;
    if (last[0] !== c.start[0] || last[1] !== c.start[1]) segs.push(['L', c.start]);
    const ends = [c.start, ...segs.map((s) => s.at(-1))];
    const back = segs.map((s, j) => (s[0] === 'L' ? ['L', ends[j]] : s[0] === 'Q' ? ['Q', s[1], ends[j]] : ['C', s[2], s[1], ends[j]])).reverse();
    return { start: ends.at(-1), segs: back };
}

/**
 * Caminho do Skia para a regra de preenchimento padrão (nonzero), com duas casas: as operações do Skia entregam os
 * contornos para evenodd, então cada um vai no sentido que dá a mesma área nas duas regras (os de fora num sentido, os
 * furos no outro, o que fica dentro de um furo de novo no primeiro). Os contornos do Skia não se cruzam: o meio de
 * alguns trechos de um contorno diz em quantos outros ele está.
 */
function nonzero(d) {
    const list = contours(d);
    const polys = list.map(polygon);
    const n = (v) => String(Math.round(v * 100) / 100);
    const xy = (p) => `${n(p[0])} ${n(p[1])}`;
    return list
        .map((c, j) => {
            let from = c.start;
            const probes = c.segs.slice(0, 5).map((s) => {
                const m = pointAt(from, s, 0.5);
                from = s.at(-1);
                return m;
            });
            const depth = polys.filter((poly, l) => l !== j && probes.filter((q) => inside(q, poly)).length * 2 > probes.length).length;
            return area2(polys[j]) > 0 === (depth % 2 === 0) ? c : reverse(c);
        })
        .map((c) => `M${xy(c.start)}${c.segs.map((s) => s[0] + s.slice(1).map(xy).join(' ')).join('')}Z`)
        .join('')
        .replace(/ -/g, '-');
}

/**
 * SVG de um imageset do iPhone: o desenho de `name` ("Nome" ou "Nome-cheio", nomes de "ios" no mapa) com o traço da
 * escala de `size` (pt, ICON_STROKE) já convertido em contorno, num caminho só, preto (o padrão do SVG; o catálogo usa
 * template rendering, que só aproveita o alfa) e na regra de preenchimento padrão. A versão cheia é recortada como a
 * máscara de icon.ts: formas cheias menos o recorte, mais o que fica só de traço. O CoreSVG do catálogo do Xcode não tem
 * documentação de traço, máscara, fill-rule nem currentColor; um caminho cheio é o mesmo tipo de SVG dos Material
 * Symbols que o catálogo usava.
 */
export async function iosSvg(name, size) {
    const filled = name.endsWith('-cheio');
    const base = filled ? name.slice(0, -'-cheio'.length) : name;
    const icon = iosIcon(base);
    const els = iconElements(icon);
    const fill = filled ? iosFill(base, els.length) : null;
    const k = ((iconStroke(size) / size) * 24) / 1.5;
    const PK = await pathKit();
    let out;
    if (fill) {
        const [solid, keep = []] = fill;
        const cut = els.filter((_, i) => !solid.includes(i) && !keep.includes(i)).map((e) => paint(PK, e, k, icon));
        const body = combine(PK, [combine(PK, solid.map((i) => paint(PK, els[i], k, icon, true)), PK.PathOp.UNION), combine(PK, cut, PK.PathOp.UNION)], PK.PathOp.DIFFERENCE);
        out = combine(PK, [body, ...keep.map((i) => paint(PK, els[i], k, icon))], PK.PathOp.UNION);
    } else out = combine(PK, els.map((e) => paint(PK, e, k, icon)), PK.PathOp.UNION);
    if (!out.simplify()) throw new Error(`Contorno que o Skia não simplificou: ${name}`);
    const d = nonzero(out.toSVGString());
    out.delete();
    if (!d) throw new Error(`Desenho vazio no iPhone: ${name}`);
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24"><path d="${d}"/></svg>\n`;
}

const writeJson = (path, data) => writeFileSync(path, `${JSON.stringify(data, null, 4)}\n`);

/** Imageset do catálogo: vetor preservado (o app redimensiona) e template (a cor vem do app). */
function imageset(dir, file, svg) {
    mkdirSync(dir, { recursive: true });
    writeFileSync(join(dir, file), svg);
    writeJson(join(dir, 'Contents.json'), {
        images: [{ filename: file, idiom: 'universal' }],
        info: CATALOG_INFO,
        properties: { 'preserves-vector-representation': true, 'template-rendering-intent': 'template' },
    });
}

/** Pasta Icons do catálogo do iPhone, inteira: os imagesets de "ios" e o glifo do WhatsApp. Devolve quantos imagesets. */
async function writeIos() {
    const ios = map.ios ?? {};
    const sets = [];
    for (const [key, suffix] of [['tamanhos', ''], ['cheio', '-cheio']]) {
        for (const [name, sizes] of Object.entries(ios[key] ?? {})) {
            if (!Array.isArray(sizes) || !sizes.length || new Set(sizes).size !== sizes.length) throw new Error(`"ios" › "${key}" › ${name}: tamanhos da escala, sem repetir`);
            for (const size of sizes) sets.push(`${name}${suffix}-${size}`);
        }
    }
    for (const name of Object.keys(ios.icones ?? {})) if (!ios.tamanhos?.[name] && !ios.cheio?.[name]) throw new Error(`"ios" › "icones" tem um nome que o iPhone não usa: ${name}`);
    for (const name of Object.keys(ios.fill ?? {})) if (!ios.cheio?.[name]) throw new Error(`"ios" › "fill" tem um nome sem "cheio": ${name}`);
    const svgs = await Promise.all(sets.map((set) => iosSvg(set.replace(/-\d+$/, ''), Number(set.match(/\d+$/)[0]))));
    // WhatsApp: marca de terceiro, fora do Hugeicons; o mesmo glifo e a mesma margem do WhatsAppIcon do site. Já é
    // cheio, então um imageset serve em qualquer tamanho.
    const vue = readFileSync(join(root, 'resources/js/Components/icons/WhatsAppIcon.vue'), 'utf8');
    const [glyph, box] = [vue.match(/\sd="([^"]+)"/)?.[1], vue.match(/\sviewBox="([^"]+)"/)?.[1]];
    if (!glyph || !box) throw new Error('Glifo do WhatsApp não encontrado em WhatsAppIcon.vue');
    mkdirSync(IOS_ICONS, { recursive: true });
    for (const entry of readdirSync(IOS_ICONS)) rmSync(join(IOS_ICONS, entry), { recursive: true, force: true });
    writeJson(join(IOS_ICONS, 'Contents.json'), { info: CATALOG_INFO });
    sets.forEach((set, i) => imageset(join(IOS_ICONS, `${set}.imageset`), `${set}.svg`, svgs[i]));
    imageset(join(IOS_ICONS, 'brand-whatsapp.imageset'), 'whatsapp.svg', `<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="${box}"><path d="${glyph}"/></svg>\n`);
    return sets.length;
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
    const sets = await writeIos();
    console.log(`${sets} imagesets do iPhone e o do WhatsApp em ios/ODSign/Resources/Assets.xcassets/Icons.`);
}
