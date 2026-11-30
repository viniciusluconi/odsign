// Marca do app Android a partir dos arquivos do site (public/brand), como o ios/scripts/brand.php faz no iPhone:
// logotipo e símbolo em vetor, ícone adaptativo (com o monocromático dos ícones temáticos) e o ícone das notificações.
// Uso, na raiz do repositório: node android/scripts/brand.mjs
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = new URL('../../', import.meta.url);
const res = fileURLToPath(new URL('android/app/src/main/res/', root));
// O <metadata> (manifesto C2PA de procedência) não desenha nada e fica de fora.
const svg = (name) => readFileSync(new URL(`public/brand/${name}`, root), 'utf8').replace(/<metadata>[\s\S]*?<\/metadata>/g, '');

function paths(source) {
    const viewBox = source.match(/viewBox="([^"]+)"/)[1].split(/\s+/).map(Number);
    const items = [...source.matchAll(/<path\b([^>]*)\/?>/g)].map(([, attrs]) => ({
        d: attrs.match(/\bd="([^"]+)"/)[1],
        fill: attrs.match(/\bfill="(#[0-9A-Fa-f]{6})"/)?.[1] ?? '#000000',
        evenOdd: /fill-rule="evenodd"/.test(attrs),
    }));
    if (/<(?!path\b|svg\b|title\b|\/)\w+/.test(source)) throw new Error('SVG da marca com elementos além de path');
    return { width: viewBox[2], height: viewBox[3], items };
}

const header = (from) => [`<?xml version="1.0" encoding="utf-8"?>`, `<!-- Gerado por android/scripts/brand.mjs a partir de public/brand/${from}. -->`];
const pathXml = (p, fill, indent = '    ') =>
    `${indent}<path android:fillColor="${fill ?? `#FF${p.fill.slice(1).toUpperCase()}`}"${p.evenOdd ? ' android:fillType="evenOdd"' : ''} android:pathData="${p.d}" />`;

function write(name, lines) {
    mkdirSync(res + name.split('/')[0], { recursive: true });
    writeFileSync(res + name, [...lines, ''].join('\n'));
}

// Logotipo e símbolo nas cores da marca, na proporção do arquivo.
for (const [file, out, height] of [['odsign-horizontal-cor.svg', 'brand_logo_horizontal', 40], ['odsign-simbolo-ultramar.svg', 'brand_symbol', 72]]) {
    const art = paths(svg(file));
    const width = Math.round((art.width / art.height) * height * 100) / 100;
    write(`drawable/${out}.xml`, [
        ...header(file),
        `<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="${width}dp" android:height="${height}dp" android:viewportWidth="${art.width}" android:viewportHeight="${art.height}">`,
        ...art.items.map((p) => pathXml(p)),
        '</vector>',
    ]);
}

// Ícone adaptativo: o símbolo em ultramar sobre branco, com cerca de 60% do ícone visível, como o ícone do iPhone.
const symbol = paths(svg('odsign-simbolo-ultramar.svg'));
const size = 44; // dentro da zona segura de 66 dp da tela de 108 dp, também na máscara redonda
const scale = size / symbol.width;
const offset = (108 - size) / 2;
const layer = (out, fill) => write(`drawable/${out}.xml`, [
    ...header('odsign-simbolo-ultramar.svg'),
    '<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="108dp" android:height="108dp" android:viewportWidth="108" android:viewportHeight="108">',
    `    <group android:translateX="${offset}" android:translateY="${offset}" android:scaleX="${scale}" android:scaleY="${scale}">`,
    ...symbol.items.map((p) => pathXml(p, fill, '        ')),
    '    </group>',
    '</vector>',
]);
layer('ic_launcher_foreground', null);
layer('ic_launcher_monochrome', '#FF000000');
for (const dir of ['mipmap-anydpi']) {
    for (const name of ['ic_launcher', 'ic_launcher_round']) {
        write(`${dir}/${name}.xml`, [
            '<?xml version="1.0" encoding="utf-8"?>',
            '<!-- Gerado por android/scripts/brand.mjs: símbolo do ODSign sobre branco. -->',
            '<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">',
            '    <background android:drawable="@color/launcher_background" />',
            '    <foreground android:drawable="@drawable/ic_launcher_foreground" />',
            '    <monochrome android:drawable="@drawable/ic_launcher_monochrome" />',
            '</adaptive-icon>',
        ]);
    }
}

// Notificação: a silhueta do símbolo (o sistema pinta com a cor do app), 24 dp com margem de 2 dp.
write('drawable/ic_notification.xml', [
    ...header('odsign-simbolo-ultramar.svg'),
    '<vector xmlns:android="http://schemas.android.com/apk/res/android" android:width="24dp" android:height="24dp" android:viewportWidth="24" android:viewportHeight="24">',
    `    <group android:translateX="2" android:translateY="2" android:scaleX="${20 / symbol.width}" android:scaleY="${20 / symbol.height}">`,
    ...symbol.items.map((p) => pathXml(p, '#FFFFFFFF', '        ')),
    '    </group>',
    '</vector>',
]);
console.log('Marca do Android gerada em android/app/src/main/res.');
