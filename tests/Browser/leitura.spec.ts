import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, draw, expect, sendEnvelope, signButton, test } from './support';
import { enter, newEnvelope, newOwner, sideways } from './telas';

/** Ler, preencher e entrar em qualquer aparelho, com o dedo, o teclado ou o leitor de tela. */
const board = (page: Page) => page.getByLabel('Desenhe sua assinatura');

test('mensagem com um link comprido: a página fica na largura do celular, com o Assinar à vista', async ({ visit }) => {
    const message = `Segue a pasta do contrato: https://drive.google.com/drive/folders/${'1aB2cD3eF4'.repeat(6)}?usp=sharing\nDúvidas: ${'comercial.'.repeat(5)}empresa@example.com`;
    const [link] = await sendEnvelope({ attrs: { message } });
    const page = await visit(PHONE);
    await page.goto(link);
    await expect(page.getByText('Segue a pasta do contrato')).toBeVisible();
    expect(await sideways(page)).toBe(0);
    await expect(signButton(page)).toBeInViewport({ ratio: 1 });
});

for (const [screen, where] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${where}: a mensagem longa vem recolhida, e a curta não`, async ({ visit }) => {
        const message = `Olá, tudo bem?\n${'Leia com calma cada cláusula do contrato antes de assinar.\n'.repeat(40)}Um abraço, Rita.`;
        const page = await visit(screen);
        await page.goto((await sendEnvelope({ attrs: { message } }))[0]);
        const sheet = page.locator('[data-page="1"]');
        const more = page.getByRole('button', { name: 'Ver mensagem inteira' });
        await expect(more).toBeVisible();
        await expect(sheet).toBeInViewport();
        expect(await sideways(page)).toBe(0);
        await more.click();
        await expect(more).toHaveCount(0);
        await expect(sheet).not.toBeInViewport();
        await page.getByText('Um abraço, Rita.').scrollIntoViewIfNeeded();

        await page.goto((await sendEnvelope({ attrs: { message: 'Olá! Segue o contrato.\nQualquer dúvida, é só responder.' } }))[0]);
        await expect(page.getByText('Segue o contrato.')).toBeVisible();
        await expect(sheet).toBeVisible();
        await expect(more).toHaveCount(0);
    });

test('leitor de tela: o texto de cada página vem antes do botão Assinar', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: ['contrato-teste.pdf', 'digitalizado-fax-g4.pdf'] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await expect(page.getByRole('img', { name: 'Página 1 de 2' })).toBeVisible();
    await page.locator('[data-page]').last().scrollIntoViewIfNeeded();
    await expect(page.getByText('Esta página é uma imagem, sem texto para o leitor de tela.')).toBeAttached();
    const heard = await page.locator('main').ariaSnapshot();
    const [text, button] = [heard.indexOf('Contrato de Teste - Pagina 1'), heard.lastIndexOf('button "Assinar"')];
    expect(text).toBeGreaterThan(heard.indexOf('Página 1 de 2'));
    expect(button).toBeGreaterThan(text);
    expect(await sideways(page)).toBe(0);
});

test('quem só visualiza: a barra diz para ler e concluir, sem falar em campos', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ type: 'viewer' }, {}] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await expect(page.getByText('Leia o documento e selecione Concluir.')).toBeVisible();
    await expect(page.getByText(/Você preencheu/)).toHaveCount(0);
    await expect(signButton(page)).toHaveText('Concluir');
});

for (const [screen, name] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${name}: quem só visualiza não tem Recusar; quem aprova tem`, async ({ visit }) => {
        const [viewer, approver] = await sendEnvelope({ people: [{ type: 'viewer' }, { sign_as: ['approve'] }] });
        const page = await visit(screen);
        const items = page.getByRole('menuitem');
        for (const [link, texts] of [[viewer, ['Baixar o documento', 'Terminar mais tarde']], [approver, ['Baixar o documento', 'Terminar mais tarde', 'Recusar assinatura']]] as const) {
            await page.goto(link);
            await page.getByRole('button', { name: 'Outras ações' }).click();
            await expect(items).toHaveText([...texts]);
        }
        await page.goto(viewer);
        await page.getByRole('button', { name: 'termo de uso' }).first().click();
        await expect(page.getByRole('dialog')).toContainText('Você pode solicitar uma cópia em papel ao remetente.');
        expect(await sideways(page)).toBe(0);
    });

test('campos no celular: a folga em volta vale como toque, e a rubrica pequena fica só com o ícone', async ({ visit }) => {
    const field = { page: 1, x: 60, width: 140, height: 18, required: false };
    const [link] = await sendEnvelope({
        people: [{}, {}],
        fields: [{ ...field, type: 'initials', y: 300, width: 48, height: 30 }, { ...field, type: 'text', y: 340, label: 'Cidade' }, { ...field, type: 'checkbox', y: 380, width: 14, height: 14, label: 'Li' }],
    });
    const page = await visit(PHONE);
    await page.goto(link);
    const [city, read] = [page.getByRole('textbox', { name: 'Cidade' }), page.getByRole('checkbox', { name: 'Li' })];
    await city.scrollIntoViewIfNeeded();
    await expect(page.getByRole('button', { name: 'Rubricar aqui' })).toHaveText('');
    // A borda de baixo da Cidade continua dela, mesmo dentro da folga da caixa.
    const text = (await city.boundingBox())!;
    await page.touchscreen.tap(text.x + 6, text.y + text.height - 1);
    await expect(city).toBeFocused();
    const box = (await read.boundingBox())!;
    expect(box.height).toBeLessThan(12);
    await page.touchscreen.tap(box.x + box.width / 2 + 14, box.y + box.height / 2);
    await expect(read).toBeChecked();
});

test('quadro da assinatura: o pedido para desenhar some quando a pessoa desenha', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'signature' }, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await expect(board(page)).toBeVisible();
    await page.getByRole('dialog').getByRole('button', { name: 'Assinar', exact: true }).click();
    const ask = page.getByText('Desenhe sua assinatura no quadro.', { exact: true });
    await expect(ask).toBeVisible();
    await draw(page);
    await expect(ask).toHaveCount(0);
});

test('caixas de seleção no toque: cada uma com 44 px, da folga de cima à de baixo', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(PHONE);
    await enter(page, owner, `${await newEnvelope(owner)}/preparar`);
    const drawing = page.getByRole('checkbox', { name: 'Assinatura na tela' });
    await drawing.scrollIntoViewIfNeeded();
    const row = (await drawing.locator('..').boundingBox())!;
    for (const [y, checked] of [[row.y - 10, true], [row.y + row.height + 10, false], [row.y + row.height / 2, true]] as const) {
        await page.touchscreen.tap(row.x + row.width / 2, y);
        await expect(drawing).toBeChecked({ checked });
    }
});

test('código das duas etapas: o cursor já está nele, e quem digita direto não perde nada', async ({ visit }) => {
    const { email } = await newOwner({ account: null });
    const page = await visit(DESKTOP);
    await page.goto('/login');
    await expect(page.getByLabel(/^E-mail/)).toBeFocused();
    await page.keyboard.type(email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    const code = page.getByRole('textbox', { name: 'Código' });
    await expect(code).toBeFocused();
    await page.keyboard.type('123456');
    await expect(code).toHaveValue('123456');
});

test.describe('o JavaScript não chega', () => {
    test.use({ expectedErrors: /Failed to (load resource|fetch dynamically imported module)|Unable to preload CSS/ });

    test('a página que não abriu diz o que fazer, em vez de ficar em branco', async ({ visit }) => {
        const page = await visit(PHONE);
        const block = page.route(/assets\/app-.*\.js/, (route) => route.abort());
        await block;
        await page.goto('/login');
        const notice = page.getByRole('status');
        await expect(notice).toBeHidden();
        // Os 8 s de espera, sem esperar por eles.
        await page.evaluate(() => document.getAnimations().forEach((animation) => animation.finish()));
        await expect(notice).toContainText('A página ainda não abriu. Confira a internet e recarregue.');
        await page.unrouteAll();
        await notice.getByRole('link', { name: 'Recarregar' }).click();
        await expect(page.getByRole('heading', { name: 'Entrar' })).toBeVisible();
        await expect(page.getByText('A página ainda não abriu.')).toHaveCount(1);
        await expect(page.getByText('A página ainda não abriu.')).toBeHidden();
    });

    test('a tela que não chegou é pedida de novo, com a página inteira', async ({ visit }) => {
        const page = await visit(DESKTOP);
        await enter(page, await newOwner());
        let refused = 0;
        await page.route(/assets\/Index-.*\.js/, (route) => (refused++ ? route.continue() : route.fulfill({ status: 404, body: 'Not found' })));
        await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Contatos' }).click();
        await expect(page.getByRole('heading', { name: 'Contatos', exact: true })).toBeVisible();
        expect(refused).toBeGreaterThan(1);
        await expect(page).toHaveURL(/\/contatos$/);
    });
});
