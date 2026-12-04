import { writeFileSync } from 'node:fs';
import { Resvg } from '@resvg/resvg-js';
import { body, map, root } from './catalog.mjs';

// PNG 2× para clientes de e-mail. O glifo de 28 px fica centrado no quadrado de 56 px.
for (const [file, name] of Object.entries(map.mail)) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="112" height="112" viewBox="0 0 56 56">
        <rect width="56" height="56" rx="12" fill="#2F4BE3"/>
        <g transform="translate(14 14) scale(1.75)" fill="white">${body(map.bootstrap[name])}</g>
    </svg>`;
    const png = new Resvg(svg).render().asPng();
    writeFileSync(new URL(`public/email/icone-${file}.png`, root), png);
}
