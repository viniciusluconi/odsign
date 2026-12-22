import { PHONE, expect, ink, sendEnvelope, test } from './support';

test.describe('digitalizações', () => {
    // O que os scanners e as multifuncionais gravam: em cada um, a folha inteira de texto tem de aparecer.
    for (const [file, pages] of [['digitalizado-fax-g4.pdf', 1], ['digitalizado-jbig2.pdf', 2], ['digitalizado-jpeg2000.pdf', 1]] as const) {
        test(`${file} aparece para quem assina`, async ({ visit }) => {
            const [link] = await sendEnvelope({ documents: [file] });
            const page = await visit(PHONE);
            await page.goto(link);
            for (let i = 1; i <= pages; i++) {
                await page.locator(`[data-page="${i}"]`).scrollIntoViewIfNeeded();
                await expect.poll(() => ink(page, i), { message: `tinta da folha ${i}` }).toBeGreaterThan(3);
            }
        });
    }
});
