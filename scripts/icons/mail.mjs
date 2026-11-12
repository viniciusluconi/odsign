// Gera os ícones dos e-mails (public/email/icone-<nome>.png, 2x) com os Material Symbols do map.json ("mail", no
// estilo e peso do mapa): o símbolo em branco, com 28 px (metade do quadrado), sobre o quadrado ultramar de 56 px com o
// canto superior esquerdo reto, como o resto do layout (Identidade visual · 09). Precisa do Playwright (o mesmo das
// capturas em scripts/docs-screenshots), por exemplo:
//   docker run --rm -v "$PWD:/app" -v "<pasta com playwright>:/pw" -w /app -e PLAYWRIGHT_MODULE=/pw/node_modules/playwright/index.mjs \
//     mcr.microsoft.com/playwright:v1.49.1-noble node scripts/icons/mail.mjs
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { symbolPath } from './build.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const map = JSON.parse(readFileSync(join(root, 'scripts/icons/map.json'), 'utf8'));
const module = process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright';
const { chromium } = await import(module);

const browser = await chromium.launch();
const page = await browser.newPage({ deviceScaleFactor: 2, viewport: { width: 120, height: 120 } });
for (const [name, symbol] of Object.entries(map.mail)) {
    await page.setContent(
        `<body style="margin:0;background:transparent"><div id="i" style="width:56px;height:56px;display:flex;align-items:center;justify-content:center;background:#2F4BE3;border-radius:0 12px 12px 12px">` +
            `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960" width="28" height="28" fill="#FFFFFF"><path d="${symbolPath(symbol)}"/></svg></div></body>`,
    );
    await page.locator('#i').screenshot({ path: join(root, `public/email/icone-${name}.png`), omitBackground: true });
    console.log(`public/email/icone-${name}.png (${symbol})`);
}
await browser.close();
