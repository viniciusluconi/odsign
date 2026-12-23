import { fileURLToPath } from 'node:url';
import { CPF, DESKTOP, PHONE, draw, expect, sendEnvelope, signButton, test } from './support';

/** Com 10 e com 50 pessoas, o mesmo que com uma: todas aparecem, e o documento conclui, é baixado e confere. */

const CONTRACT = fileURLToPath(new URL('../Fixtures/contrato-teste.pdf', import.meta.url));
const people = (count: number) => Array.from({ length: count }, (_, i) => `Pessoa ${String(i + 1).padStart(2, '0')} da Silva`);

for (const count of [10, 50]) {
    test(`${count} pessoas: as duas últimas assinam no celular e no computador, e a verificação mostra todas`, async ({ visit }) => {
        test.setTimeout(150_000);
        const names = people(count);
        const links = await sendEnvelope({
            subject: `Contrato de ${count} pessoas`,
            people: names.map((name) => ({ name, auth_method: 'signature', auth_methods: ['signature'], require_tax_id: true, initials: true })),
            signed: count - 2,
        });
        for (const [i, device, title] of [[count - 2, PHONE, 'Pronto! Você concluiu sua parte.'], [count - 1, DESKTOP, 'Documento concluído']] as const) {
            const signer = await visit({ ...device, acceptDownloads: true });
            await signer.goto(links[i]);
            await expect(signer.locator('[data-page] canvas').first()).toBeVisible();
            await signButton(signer).click();
            await signer.getByRole('dialog').getByRole('textbox').fill(CPF);
            await signer.getByRole('button', { name: 'Continuar' }).click();
            await draw(signer);
            await signer.getByRole('button', { name: 'Rubricar e assinar' }).click();
            await expect(signer.getByRole('heading', { name: title })).toBeVisible({ timeout: 60_000 });
            if (i !== count - 1) continue;

            const [download] = await Promise.all([signer.waitForEvent('download'), signer.getByRole('link', { name: /^Documento assinado/ }).click()]);
            for (const screen of [PHONE, DESKTOP]) {
                const verifier = await visit(screen);
                await verifier.goto('/verificar');
                await verifier.locator('input[type=file]').setInputFiles(await download.path());
                await expect(verifier.getByText('Contrato final registrado e íntegro')).toBeVisible();
                for (const name of names) await expect(verifier.getByRole('listitem').filter({ hasText: `${name} · ` })).toBeVisible();
                expect(await verifier.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'nada passa da largura').toBe(true);
            }
        }
    });
}

for (const [count, device, size] of [[10, PHONE, '390 px'], [50, DESKTOP, '1280 px']] as const) {
    test(`enviar para ${count} pessoas em ${size}: todas entram no envelope, com o nome inteiro`, async ({ visit }) => {
        test.setTimeout(150_000);
        const names = people(count);
        const sender = await visit(device);
        await sender.goto('/login');
        await sender.getByLabel(/^E-mail/).fill('rita@example.com');
        await sender.getByLabel(/^Senha/).fill('senha-de-teste');
        await sender.keyboard.press('Enter');
        await expect(sender.getByText('Enviar documentos').first()).toBeVisible();
        await sender.locator('input[type=file]').first().setInputFiles(CONTRACT);
        for (const [i, name] of names.entries()) {
            if (i) await sender.getByRole('button', { name: 'Adicionar destinatário', exact: true }).click();
            await sender.getByRole('combobox', { name: 'Nome' }).nth(i).fill(name);
            await sender.getByRole('textbox', { name: 'E-mail' }).nth(i).fill(`muitas${i + 1}@example.com`);
        }
        await sender.getByRole('textbox', { name: 'Assunto' }).fill(`Assembleia com ${count} pessoas`);
        await sender.getByRole('button', { name: 'Enviar para assinatura' }).click();
        await sender.getByRole('link', { name: `Assembleia com ${count} pessoas` }).first().click({ timeout: 60_000 });
        for (const [i, name] of names.entries()) {
            await expect(sender.getByText(`muitas${i + 1}@example.com`, { exact: true })).toBeVisible();
            await expect(sender.getByRole('button', { name: `Copiar o link de assinatura de ${name}` })).toBeVisible();
        }
        expect(await sender.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'nada passa da largura').toBe(true);
    });
}
