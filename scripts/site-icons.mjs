// Gera resources/site/icons.php (ícones Lucide em SVG para as views Blade do site e da central de ajuda).
// Uso: node scripts/site-icons.mjs   (acrescente nomes em ICONS e rode de novo)
import { writeFileSync, existsSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const ICONS = [
    'arrow-right', 'arrow-up-right', 'badge-check', 'chart-column', 'bell', 'book-open', 'briefcase', 'building', 'calendar', 'check', 'chevron-down',
    'chevron-left', 'chevron-right', 'circle-check', 'circle-question-mark', 'clock', 'cloud', 'code-xml', 'copy', 'credit-card', 'eye', 'file-check', 'file-text',
    'fingerprint-pattern', 'folder-open', 'gift', 'globe', 'graduation-cap', 'handshake', 'hard-drive', 'hash', 'id-card', 'info', 'key-round', 'layout-template',
    'life-buoy', 'lightbulb', 'list-checks', 'list-ordered', 'lock', 'log-in', 'mail', 'menu', 'message-circle', 'minus', 'pen-line', 'phone', 'plus',
    'rocket', 'scale', 'search', 'send', 'server', 'shield-check', 'smartphone', 'sparkles', 'thumbs-down', 'thumbs-up', 'triangle-exclamation-point', 'user-cog',
    'users', 'webhook', 'x', 'zap', 'workflow', 'stamp', 'signature', 'timer', 'refresh-cw', 'upload', 'download', 'play', 'square-terminal', 'braces',
];
const out = {};
for (const name of ICONS) {
    const file = join(root, 'node_modules/@lucide/vue/dist/esm/icons', `${name}.mjs`);
    if (!existsSync(file)) {
        console.warn(`ícone não encontrado: ${name}`);
        continue;
    }
    const mod = await import(pathToFileURL(file).href);
    const data = mod.__iconData;
    out[name] = data.node
        .map(([tag, attrs]) => `<${tag} ${Object.entries(attrs).filter(([k]) => k !== 'key').map(([k, v]) => `${k}="${v}"`).join(' ')}/>`)
        .join('');
}
const php = `<?php\n\n// Gerado por scripts/site-icons.mjs a partir do @lucide/vue (ISC). Não edite à mão.\nreturn [\n${Object.entries(out)
    .map(([k, v]) => `    '${k}' => '${v.replace(/'/g, "\\'")}',`)
    .join('\n')}\n];\n`;
writeFileSync(join(root, 'resources/site/icons.php'), php);
console.log(`${Object.keys(out).length} ícones gravados em resources/site/icons.php`);
