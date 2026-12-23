import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { CPF, DESKTOP, PHONE, draw, expect, sendEnvelope, signButton, test } from './support';
import { post } from './telas';

const CONTRACT = fileURLToPath(new URL('../Fixtures/contrato-teste.pdf', import.meta.url));

for (const [size, device] of [['390 px', PHONE], ['1280 px', DESKTOP]] as const) {
    test(`enviar, assinar, concluir, baixar o assinado e verificar em ${size}`, async ({ visit }) => {
        // Quem envia: entra, solta o arquivo no Início, preenche a pessoa e envia.
        const sender = await visit(device);
        await sender.goto('/login');
        await sender.getByLabel(/^E-mail/).fill('rita@example.com');
        await sender.getByLabel(/^Senha/).fill('senha-de-teste');
        await sender.keyboard.press('Enter');
        await expect(sender.getByText('Enviar documentos').first()).toBeVisible();
        await sender.locator('input[type=file]').first().setInputFiles(CONTRACT);
        await sender.getByRole('combobox', { name: 'Nome' }).fill('Ana Souza');
        await sender.getByRole('textbox', { name: 'E-mail' }).fill('ana@example.com');
        await sender.getByText('Assinatura na tela').click();
        await sender.getByText('Rubricar todas as páginas').click();
        await sender.getByRole('textbox', { name: 'Assunto' }).fill(`Contrato em ${size}`);
        await sender.getByRole('button', { name: 'Enviar para assinatura' }).click();
        await sender.getByRole('link', { name: `Contrato em ${size}` }).first().click();
        const [link] = await Promise.all([
            sender.waitForResponse((r) => r.url().endsWith('/link') && r.request().method() === 'POST').then((r) => r.json() as Promise<{ url: string }>),
            sender.getByRole('button', { name: 'Copiar o link de assinatura de Ana Souza' }).click(),
        ]);

        // Quem assina, sem conta: lê, informa o CPF, desenha e conclui.
        const signer = await visit({ ...device, acceptDownloads: true });
        await signer.goto(link.url);
        await expect(signer.locator('[data-page] canvas').first()).toBeVisible();
        // Antes de assinar, dá para guardar o PDF e ler com calma.
        await signer.getByRole('button', { name: 'Outras ações' }).click();
        const [before] = await Promise.all([signer.waitForEvent('download'), signer.getByRole('menuitem', { name: 'Baixar o documento' }).click()]);
        expect(before.suggestedFilename()).toMatch(/-original\.pdf$/);
        await signButton(signer).click();
        await signer.getByRole('dialog').getByRole('textbox').fill(CPF);
        await signer.getByRole('button', { name: 'Continuar' }).click();
        await draw(signer);
        await signer.getByRole('button', { name: 'Rubricar e assinar' }).click();
        await expect(signer.getByRole('heading', { name: 'Documento concluído' })).toBeVisible({ timeout: 20_000 });

        // O documento assinado aparece na página, é baixado e a verificação pública o reconhece.
        await expect(signer.locator('[data-page] canvas').first()).toBeVisible();
        const [download] = await Promise.all([signer.waitForEvent('download'), signer.getByRole('link', { name: /^Documento assinado/ }).click()]);
        const verifier = await visit(device);
        await verifier.goto('/verificar');
        await verifier.locator('input[type=file]').setInputFiles(await download.path());
        await expect(verifier.getByText('Contrato final registrado e íntegro')).toBeVisible();
        await expect(verifier.getByText('Ana Souza')).toBeVisible();

        // Quem enviou exclui o envelope: o PDF de quem assinou continua reconhecido, sem dizer de quem é.
        await post(sender, new URL(sender.url()).pathname, { _method: 'DELETE' });
        await verifier.goto('/verificar');
        await verifier.locator('input[type=file]').setInputFiles(await download.path());
        await expect(verifier.getByText('Documento concluído no ODSign')).toBeVisible();
        await expect(verifier.getByText('Quem enviou excluiu o envelope')).toBeVisible();
        await expect(verifier.getByText('Ana Souza')).toHaveCount(0);
    });
}

test('PDF maior que o limite do envio: o navegador calcula o SHA-256, e o arquivo não sai do aparelho', async ({ visit }) => {
    const page = await visit(PHONE);
    await page.goto('/verificar');
    const buffer = Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(26 * 1024 * 1024, 'a')]);
    const sent: number[] = [];
    page.on('request', (request) => sent.push(request.postDataBuffer()?.length ?? 0));
    await page.locator('input[type=file]').setInputFiles({ name: 'grande.pdf', mimeType: 'application/pdf', buffer });
    await expect(page).toHaveURL(new RegExp(`/${createHash('sha256').update(buffer).digest('hex')}$`), { timeout: 20_000 });
    await expect(page.getByText('o SHA-256 foi calculado neste navegador, sem enviar o PDF')).toBeVisible();
    expect(Math.max(...sent)).toBeLessThan(10_000);
});

test('documentos pedidos: a janela diz quem abre os arquivos', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ attachment_requests: [{ name: 'Comprovante de residência' }] }] });
    const page = await visit(PHONE);
    await page.goto(link);
    // O termo diz o mesmo, e o que fica registrado da pessoa, também de quem só tem o celular no envelope.
    await page.getByRole('button', { name: /^termo de uso/ }).first().click();
    await expect(page.getByRole('dialog')).toContainText('Registraremos seu e-mail ou celular');
    await expect(page.getByRole('dialog')).toContainText('na trilha de assinaturas e no comprovante de conclusão');
    await expect(page.getByRole('dialog')).toContainText('que só o remetente e os administradores da conta dele abrem');
    await page.getByRole('dialog').getByRole('button', { name: 'Fechar' }).last().click();
    await signButton(page).click();
    await expect(page.getByRole('dialog')).toContainText('só o remetente e os administradores da conta dele abrem os arquivos');
});
