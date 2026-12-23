import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, draw, expect, sendEnvelope, signButton, test } from './support';
import { sideways } from './telas';

// O navegador escreve no console o pedido que falha sem internet.
test.use({ expectedErrors: /Failed to load resource/ });

const dialog = (page: Page) => page.getByRole('dialog');
const board = (page: Page) => page.getByLabel('Desenhe sua assinatura');
const done = (page: Page) => page.getByRole('heading', { name: 'Pronto! Você concluiu sua parte.' });

/** Onde o traço começa e termina na tela. */
const stroke = (page: Page) =>
    board(page).evaluate((element) => {
        const canvas = element as HTMLCanvasElement;
        const { left, width } = canvas.getBoundingClientRect();
        const { data } = canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height);
        let from = Infinity;
        let to = -1;
        for (let i = 3; i < data.length; i += 4) {
            if (data[i] < 50) continue;
            const x = ((i - 3) / 4) % canvas.width;
            from = Math.min(from, x);
            to = Math.max(to, x);
        }
        return { from: left + (from * width) / canvas.width, to: left + (to * width) / canvas.width };
    });

test('desenho de outra visita: a pessoa vê a assinatura guardada antes de assinar com ela', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'signature' }, {}] });
    const before = await visit(PHONE);
    await before.goto(link);
    await signButton(before).click();
    await draw(before);
    // O desenho é guardado, e a pessoa fecha a página antes de concluir.
    await before.route('**/concluir', () => {});
    await dialog(before).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(before.getByText('Finalizando a sua assinatura…')).toBeVisible();

    const page = await visit(PHONE);
    const sent: string[] = [];
    page.on('request', (r) => r.method() === 'POST' && sent.push(r.url().split('/').pop()!));
    await page.goto(link);
    await signButton(page).click();
    await expect(dialog(page).getByRole('img', { name: 'Sua assinatura' })).toBeVisible();
    expect(sent).not.toContain('concluir');
    await dialog(page).getByRole('button', { name: 'Desenhar de novo' }).click();
    await draw(page);
    await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(done(page)).toBeVisible();
    expect(sent.slice(-2)).toEqual(['assinatura', 'concluir']);
});

test('desenho de outra visita: usar o que já estava guardado', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'signature' }, {}] });
    const before = await visit(PHONE);
    await before.goto(link);
    await signButton(before).click();
    await draw(before);
    await before.route('**/concluir', () => {});
    await dialog(before).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(before.getByText('Finalizando a sua assinatura…')).toBeVisible();

    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(done(page)).toBeVisible();
});

for (const [screen, where] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${where}: na janela do desenho, o nome é só para conferir, o mesmo que sai no documento`, async ({ visit }) => {
        const name = `Maria ${'Aparecida '.repeat(8)}da Silva`;
        const [link] = await sendEnvelope({ people: [{ name, auth_method: 'signature' }, {}] });
        const page = await visit(screen);
        await page.goto(link);
        await signButton(page).click();
        await expect(dialog(page).getByText(`No documento, seu nome sai como ${name}. Se estiver errado, peça a quem enviou para corrigir.`)).toBeVisible();
        await expect(dialog(page).getByRole('textbox')).toHaveCount(0);
        expect(await sideways(page)).toBe(0);
        await draw(page);
        await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
        await expect(done(page)).toBeVisible();
    });

test('sem internet na hora de assinar: o desenho fica no quadro e segue quando a conexão volta', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'signature' }, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await draw(page);
    await page.context().setOffline(true);
    await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(page.getByText('Sem conexão. Confira a internet e tente de novo.')).toBeVisible();
    await page.context().setOffline(false);
    await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(done(page)).toBeVisible();
});

test('fotos de outra visita: a janela mostra o que foi aceito antes de concluir', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'document' }, {}], photos: ['front', 'back'] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await expect(page.getByRole('heading', { name: 'Documento reconhecido' })).toBeVisible();
    await page.getByRole('button', { name: 'Concluir assinatura' }).click();
    await expect(done(page)).toBeVisible();
});

test('girar o celular com o quadro aberto: o traço continua embaixo do dedo, e o desenho fica', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'signature' }, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await expect(board(page)).toBeVisible();
    await page.setViewportSize({ width: 844, height: 390 });
    await board(page).scrollIntoViewIfNeeded();
    await board(page).hover();
    const { y } = (await board(page).boundingBox())!;
    await page.mouse.move(120, y + 60);
    await page.mouse.down();
    for (let x = 120; x <= 700; x += 20) await page.mouse.move(x, y + 60);
    await page.mouse.up();
    let line = await stroke(page);
    expect(line.from).toBeCloseTo(120, -1);
    expect(line.to).toBeCloseTo(700, -1);

    // De volta em pé, o desenho cabe inteiro no quadro.
    await page.setViewportSize({ width: 390, height: 700 });
    await expect.poll(async () => (await stroke(page)).to).toBeLessThan(366);
    line = await stroke(page);
    expect(line.to - line.from).toBeGreaterThan(200);
    await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
    await expect(done(page)).toBeVisible();
});

test('rubrica: a prévia é a que sai na margem do documento, em três linhas e sem moldura', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ name: 'Maria da Silva Souza', initials: true }, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    const note = dialog(page).getByText('Seu nome, o ID da assinatura e a data vão na margem lateral das 2 páginas').locator('..').locator('div');
    const date = new Intl.DateTimeFormat('pt-BR', { timeZone: 'America/Sao_Paulo' }).format(new Date());
    await expect(note.locator('p')).toHaveText(['Maria', 'ID ••••••...', date]);
    await expect(note).toHaveCSS('border-top-width', '0px');
    await expect(note).toHaveCSS('font-family', /^Arial/);
});
