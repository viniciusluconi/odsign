// Varre docs/engenharia-reversa/evidencias e mascara dados pessoais/segredos residuais.
// Uso: node scripts/sanitize-evidence.mjs [--check]
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(process.argv[1], '../../docs/engenharia-reversa/evidencias');
const check = process.argv.includes('--check');

const rules = [
  [/eyJ[\w-]{8,}\.[\w-]{8,}\.[\w-]{8,}/g, '<jwt>'],
  [/Bearer\s+[\w.-]+/gi, 'Bearer <token>'],
  [/[\w.+-]+@[\w-]+\.[\w.-]+/g, '<email>'],
  [/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/g, '<ip>'],
  [/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/gi, '<uuid>'],
  [/\b[0-9a-f]{32,}\b/gi, '<hex>'],
  [/Vinicius|Luconi|vsluconi|luconiadv/gi, '<nome>'],
  [/\b46991474\b/g, '<conta>'],
  [/("(?:lockToken|access_token|refresh_token|password|secret)"\s*:\s*")[^"]+"/gi, '$1<redigido>"'],
  [/(x-csrf-token|cookie|authorization)["']?\s*[:=]\s*["']?[^"'\s,}]+/gi, '$1: <redigido>'],
];

const leaks = [];
const walk = (dir) => {
  for (const f of fs.readdirSync(dir)) {
    const p = path.join(dir, f);
    if (fs.statSync(p).isDirectory()) { walk(p); continue; }
    if (!/\.(json|txt|md|html|csv)$/i.test(f)) continue;
    const src = fs.readFileSync(p, 'utf8');
    let out = src;
    for (const [re, rep] of rules) out = out.replace(re, rep);
    if (out !== src) {
      if (check) leaks.push(path.relative(root, p));
      else fs.writeFileSync(p, out);
    }
  }
};
walk(root);
if (check) {
  if (leaks.length) { console.error('Dados sensíveis encontrados em:\n' + leaks.join('\n')); process.exit(1); }
  console.log('OK: nenhuma evidência textual com dado sensível sem máscara.');
} else console.log('Sanitização concluída.');
