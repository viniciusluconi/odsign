// Gera as imagens de cabeçalho dos modelos do WhatsApp (1200×628, identidade visual do site) em out/.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
mkdirSync('out', { recursive: true });
const images = {
    'boas-vindas': { t: 'Boas-vindas <span>ao ODSign</span>', s: 'Sua conta está pronta.' },
    marca: { t: 'Assinatura eletrônica <span>em minutos</span>', s: 'Envie, assine e guarde documentos.' },
};
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1200, height: 628 } });
for (const [name, { t, s }] of Object.entries(images)) {
    await p.goto(`file:///w/header.html?${new URLSearchParams({ t, s })}`, { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(300);
    await p.screenshot({ path: `out/${name}.png` });
}
await b.close();
