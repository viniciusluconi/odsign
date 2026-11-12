// Gera os ícones do ODSign a partir dos Material Symbols (@material-symbols/svg-<peso>, Apache-2.0), conforme
// scripts/icons/map.json (estilo em "style", peso em "weight"):
//   - resources/js/icons/index.ts: um componente Vue por nome usado no app e no Superadmin (veja symbol.ts), com o
//     desenho preenchido junto para os nomes listados em "fill" (prop `filled`);
//   - resources/site/icons.php: o <path> de cada ícone do site e da central de ajuda (SiteKit::icon). No site, a versão
//     preenchida é um símbolo com o sufixo "-fill" (ex.: "check_circle-fill").
// Uso: node scripts/icons/build.mjs   (acrescente o nome e o símbolo no map.json e rode de novo)
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const map = JSON.parse(readFileSync(join(root, 'scripts/icons/map.json'), 'utf8'));
const style = map.style ?? 'outlined';
const weight = map.weight ?? 400;
const pkgName = `@material-symbols/svg-${weight}`;
const pkg = join(root, 'node_modules', pkgName);
const version = JSON.parse(readFileSync(join(pkg, 'package.json'), 'utf8')).version;
const source = `${pkgName} ${version} (Material Symbols ${style[0].toUpperCase()}${style.slice(1)}, peso ${weight}, Apache-2.0)`;

/** Desenho do símbolo: os atributos d dos <path> do SVG oficial (viewBox 0 -960 960 960), num único caminho. */
export function symbolPath(symbol) {
    let svg;
    try {
        svg = readFileSync(join(pkg, style, `${symbol}.svg`), 'utf8');
    } catch {
        throw new Error(`Símbolo inexistente em ${source}: ${symbol}`);
    }
    if (!svg.includes('viewBox="0 -960 960 960"')) throw new Error(`viewBox inesperado em ${symbol}`);
    const d = [...svg.matchAll(/<path\b[^>]*\sd="([^"]+)"/g)].map((m) => m[1]);
    if (!d.length || d.some((p) => !/^[\dA-Za-z.,\s-]+$/.test(p))) throw new Error(`Desenho inesperado em ${symbol}`);
    return compact(d.join(' '), symbol);
}

const ARGS = { m: 2, l: 2, h: 1, v: 1, c: 6, s: 4, q: 4, t: 2, z: 0 };

/**
 * Reescreve o caminho com as coordenadas inteiras na grade de 960 do símbolo. Os pesos fora do 400 vêm interpolados, com
 * duas casas decimais, o que mais que dobra o tamanho do JS. Arredondar em coordenadas ABSOLUTAS (e só depois voltar ao
 * relativo) não acumula erro: cada ponto se move no máximo 0,5 da grade (0,025 px num ícone de 48 px). Nas curvas
 * suavizadas (t/s) o navegador reflete o controle anterior; quando o reflexo dos valores arredondados não cai no controle
 * original arredondado, a curva sai explícita (q/c), para o erro não se propagar de uma curva para a outra.
 */
function compact(d, symbol) {
    const tokens = d.match(/[a-zA-Z]|[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/g) ?? [];
    const round = ([px, py]) => [Math.round(px), Math.round(py)];
    const same = (p, q) => p[0] === q[0] && p[1] === q[1];
    const reflect = (cur, cp) => (cp ? [2 * cur[0] - cp[0], 2 * cur[1] - cp[1]] : cur);
    let i = 0;
    let cmd = '';
    let cur = [0, 0]; // ponto atual no desenho original
    let rCur = [0, 0]; // ponto atual arredondado (base das coordenadas relativas da saída)
    let start = [0, 0];
    let rStart = [0, 0];
    let cpQ = null; // último controle de quadrática (original e arredondado) para o reflexo do t
    let rCpQ = null;
    let cpC = null; // último segundo controle de cúbica para o reflexo do s
    let rCpC = null;
    let out = '';
    const put = (n) => {
        const s = String(n || 0);
        out += /\d$/.test(out) && !s.startsWith('-') ? ` ${s}` : s; // separador só entre dois números positivos
    };
    const emit = (c, pts) => {
        out += c;
        if (c === 'h') put(pts[0][0] - rCur[0]);
        else if (c === 'v') put(pts[0][1] - rCur[1]);
        else
            for (const [px, py] of pts) {
                put(px - rCur[0]);
                put(py - rCur[1]);
            }
    };
    while (i < tokens.length) {
        if (/[a-zA-Z]/.test(tokens[i])) cmd = tokens[i++];
        else if (!cmd || /[zZ]/.test(cmd)) throw new Error(`Caminho inesperado em ${symbol}`);
        const lower = cmd.toLowerCase();
        if (!(lower in ARGS)) throw new Error(`Comando ${cmd} não suportado em ${symbol}`);
        const rel = cmd === lower;
        if (lower === 'z') {
            out += 'z';
            [cur, rCur, cpQ, rCpQ, cpC, rCpC] = [start, rStart, null, null, null, null];
            continue;
        }
        const a = tokens.slice(i, i + ARGS[lower]).map(Number);
        if (a.length < ARGS[lower] || a.some(Number.isNaN)) throw new Error(`Caminho inesperado em ${symbol}`);
        i += ARGS[lower];
        // Coordenadas absolutas de cada par (h/v só têm um eixo).
        const pts = [];
        if (lower === 'h') pts.push([rel ? cur[0] + a[0] : a[0], cur[1]]);
        else if (lower === 'v') pts.push([cur[0], rel ? cur[1] + a[0] : a[0]]);
        else for (let k = 0; k < a.length; k += 2) pts.push(rel ? [cur[0] + a[k], cur[1] + a[k + 1]] : [a[k], a[k + 1]]);
        const end = pts[pts.length - 1];
        const r = pts.map(round);
        let [nQ, nRQ, nC, nRC] = [null, null, null, null];
        if (lower === 'm' && !out) {
            out += 'M';
            put(r[0][0]);
            put(r[0][1]);
        } else if (lower === 't' || lower === 's') {
            const quad = lower === 't';
            const cp = reflect(cur, quad ? cpQ : cpC); // controle implícito no desenho original
            const rCp = round(cp);
            const smooth = same(rCp, reflect(rCur, quad ? rCpQ : rCpC)); // o navegador chega no mesmo ponto
            emit(smooth ? lower : quad ? 'q' : 'c', smooth ? r : [rCp, ...r]);
            if (quad) [nQ, nRQ] = [cp, rCp];
            else [nC, nRC] = [pts[0], r[0]];
        } else {
            emit(lower === 'm' ? 'm' : lower, r);
            if (lower === 'q') [nQ, nRQ] = [pts[0], r[0]];
            if (lower === 'c') [nC, nRC] = [pts[1], r[1]];
        }
        [cur, rCur, cpQ, rCpQ, cpC, rCpC] = [end, r[r.length - 1], nQ, nRQ, nC, nRC];
        if (lower === 'm') {
            [start, rStart] = [cur, rCur];
            cmd = rel ? 'l' : 'L'; // pares seguintes de um M são linhas
        }
    }
    return out;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const app = Object.entries(map.app).sort(([a], [b]) => a.localeCompare(b));
    const fill = new Set(map.fill ?? []);
    for (const name of fill) if (!map.app[name]) throw new Error(`"fill" cita um nome que não está em "app": ${name}`);
    const same = [];
    const ts = [
        `// Gerado por scripts/icons/build.mjs a partir do ${source}. Não edite à mão:`,
        '// mude scripts/icons/map.json e rode `node scripts/icons/build.mjs`.',
        "import { symbol } from './symbol';",
        '',
        ...app.map(([name, s]) => {
            const d = symbolPath(s);
            let filled = fill.has(name) ? symbolPath(`${s}-fill`) : null;
            if (filled === d) (same.push(name), (filled = null)); // o preenchido do símbolo é igual ao contorno
            return `export const ${name} = /* @__PURE__ */ symbol('${s}', '${d}'${filled ? `, '${filled}'` : ''});`;
        }),
        '',
    ].join('\n');
    writeFileSync(join(root, 'resources/js/icons/index.ts'), ts);

    const site = Object.entries(map.site).sort(([a], [b]) => a.localeCompare(b));
    const php = [
        '<?php',
        '',
        `// Gerado por scripts/icons/build.mjs a partir do ${source}. Não edite à mão:`,
        '// mude scripts/icons/map.json e rode `node scripts/icons/build.mjs`. SiteKit::icon desenha com viewBox 0 -960 960 960.',
        'return [',
        ...site.map(([name, s]) => `    '${name}' => '<path d="${symbolPath(s)}"/>',`),
        '];',
        '',
    ].join('\n');
    writeFileSync(join(root, 'resources/site/icons.php'), php);
    console.log(`${app.length} ícones do app (${fill.size - same.length} com versão preenchida) e ${site.length} do site gerados (${source}).`);
    if (same.length) console.log(`Preenchido igual ao contorno (sem variante): ${same.join(', ')}.`);
}
