import type { Page } from '@playwright/test';
import { CPF, PHONE, correctEnvelope, expect, sendEnvelope, signButton, test, type Person } from './support';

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

test('corrigido só o prazo com a página aberta: a assinatura segue sem interrupção', async ({ visit }) => {
    const { link, page } = await open(visit);
    await correctEnvelope(link, 'prazo');
    await signButton(page).click();
    await dialog(page).getByRole('button', { name: 'Confirmar e assinar' }).click();
    await expect(page.getByText('Pronto! Você concluiu sua parte.')).toBeVisible();
});
