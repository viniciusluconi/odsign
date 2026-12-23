import type { Page } from '@playwright/test';
import { CPF, DESKTOP, PHONE, correctEnvelope, expect, sendEnvelope, signButton, test, type Person } from './support';

// O navegador escreve no console a ação recusada (422).
test.use({ expectedErrors: /Failed to load resource/ });

const dialog = (page: Page) => page.getByRole('dialog');
const notice = (page: Page) => page.getByText('O remetente corrigiu este documento', { exact: true });

/** A página de assinatura aberta e pronta, antes de o remetente corrigir. */
async function open(visit: (options?: object) => Promise<Page>, person: Person = {}): Promise<{ link: string; page: Page }> {
    const [link] = await sendEnvelope({ people: [person, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await expect(signButton(page)).toBeEnabled();
    return { link, page };
}

const steps: Record<string, { person?: Person; before?: (page: Page) => Promise<void>; act: (page: Page) => Promise<void> }> = {
    Assinar: { act: (page) => signButton(page).click() },
    'Confirmar e assinar': {
        before: async (page) => (await signButton(page).click(), await expect(dialog(page)).toBeVisible()),
        act: (page) => dialog(page).getByRole('button', { name: 'Confirmar e assinar' }).click(),
    },
    'o CPF': {
        person: { require_tax_id: true },
        before: async (page) => (await signButton(page).click(), await dialog(page).getByRole('textbox').fill(CPF)),
        act: (page) => dialog(page).getByRole('button', { name: 'Continuar' }).click(),
    },
    Recusar: {
        before: async (page) => {
            await page.getByRole('button', { name: 'Outras ações' }).click();
            await page.getByRole('menuitem', { name: 'Recusar assinatura' }).click();
            await dialog(page).getByRole('textbox').fill('valor errado');
        },
        act: (page) => dialog(page).getByRole('button', { name: /Recusar/ }).last().click(),
    },
};
for (const [name, step] of Object.entries(steps)) {
    test(`corrigido com a página aberta, em ${name}: ela abre de novo na versão atual, com o aviso`, async ({ visit }) => {
        const { link, page } = await open(visit, step.person);
        await step.before?.(page);
        await correctEnvelope(link, 'documento');
        await step.act(page);
        await expect(notice(page)).toBeVisible();
        await expect(dialog(page)).toHaveCount(0);

        // Lida a versão nova, a assinatura segue.
        await expect(signButton(page)).toBeEnabled();
        await signButton(page).click();
        await expect(dialog(page)).toBeVisible();
    });
}

test('a conexão cai bem na hora de abrir a versão nova: o próximo toque em Assinar abre', async ({ visit }) => {
    const { link, page } = await open(visit);
    await correctEnvelope(link, 'documento');
    let dropped = false;
    await page.route(/\/assinar\/\w+$/, (route) => (dropped ? route.continue() : ((dropped = true), route.abort('internetdisconnected'))));
    await signButton(page).click();
    await expect.poll(() => dropped).toBe(true);
    await expect(notice(page)).toHaveCount(0);
    await signButton(page).click();
    await expect(notice(page)).toBeVisible();
});

test('corrigido com campos ainda a guardar: a página que abre de novo mostra o que ficou guardado', async ({ visit }) => {
    const labels = ['Autorizo o uso da imagem', 'Quero cópia em papel', 'Aceito a cláusula 5', 'Aceito a cláusula 6'];
    const [link] = await sendEnvelope({ people: [{}, {}], fields: labels.map((label, i) => ({ type: 'checkbox', page: 1, x: 60, y: 280 + i * 30, width: 14, height: 14, label })) });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await expect(page.getByRole('checkbox', { name: labels[0] })).toBeVisible();
    await correctEnvelope(link, 'papel');
    const saves: number[] = [];
    page.on('response', (r) => r.request().method() === 'PUT' && saves.push(r.status()));
    await page.route(/\/campos\/\d+$/, async (route) => (await new Promise((done) => setTimeout(done, 400)), route.fallback()));
    for (const name of labels) await page.getByRole('checkbox', { name }).check({ force: true });
    await expect(notice(page)).toBeVisible();
    await page.waitForTimeout(400 * labels.length);
    expect(saves).not.toContain(200);
    for (const name of labels) await expect(page.getByRole('checkbox', { name })).not.toBeChecked();
});

test('corrigido só o prazo com a página aberta: a assinatura segue sem interrupção', async ({ visit }) => {
    const { link, page } = await open(visit);
    await correctEnvelope(link, 'prazo');
    await signButton(page).click();
    await dialog(page).getByRole('button', { name: 'Confirmar e assinar' }).click();
    await expect(page.getByText('Pronto! Você concluiu sua parte.')).toBeVisible();
});
