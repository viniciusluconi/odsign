// Gera os ícones dos e-mails (public/email/icone-<nome>.png, 2x) com os ícones do app do map.json ("mail": nome do PNG →
// nome do app, o mesmo desenho Hugeicons e o mesmo traço da escala): o ícone em branco, com 28 px (metade do quadrado),
// sobre o quadrado ultramar de 56 px com raio de 12 px nos quatro cantos, como o resto do e-mail (sem o canto reto desde
// 17/11/2026). Precisa do Playwright (o mesmo das capturas em scripts/whatsapp-headers), por exemplo:
//   docker run --rm -v "$PWD:/app" -v "<pasta com playwright>:/pw" -w /app -e PLAYWRIGHT_MODULE=/pw/node_modules/playwright/index.mjs \
//     mcr.microsoft.com/playwright:v1.49.1-noble node scripts/icons/mail.mjs
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { iconSvg } from './build.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const map = JSON.parse(readFileSync(join(root, 'scripts/icons/map.json'), 'utf8'));
const module = process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright';
const { chromium } = await import(module);

const browser = await chromium.launch();
const page = await browser.newPage({ deviceScaleFactor: 2, viewport: { width: 120, height: 120 } });
for (const [file, name] of Object.entries(map.mail)) {
    await page.setContent(
        `<body style="margin:0;background:transparent"><div id="i" style="width:56px;height:56px;display:flex;align-items:center;justify-content:center;background:#2F4BE3;border-radius:12px">` +
            `${iconSvg(name, 28, '#FFFFFF')}</div></body>`,
    );
    await page.locator('#i').screenshot({ path: join(root, `public/email/icone-${file}.png`), omitBackground: true });
    console.log(`public/email/icone-${file}.png (${name}: ${map.app[name]})`);
}
await browser.close();
