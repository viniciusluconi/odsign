import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, login, newAccount, test } from './support';

/** Configurações, Plano e cobrança, Contatos, Notificações, Usuários e envio em massa, com os dados de conta.php. */

/** iPhone com a barra do Safari: 390 × 664. */
const SHORT = { ...PHONE, viewport: { width: 390, height: 664 } };

async function open(page: Page, url: string): Promise<void> {
    await page.goto(url);
    await expect(page.locator('main h1')).toBeVisible();
}
async function enter(page: Page, data: Record<string, unknown>, url: string) {
    const account = await newAccount(data);
    await login(page, account.email);
    await open(page, url);
    return account;
}

test('cobrança vencida: o prazo e o Pagar agora ficam no alto da tela, e todas as cobranças se alcançam', async ({ visit }) => {
    const page = await visit(SHORT);
    const payments = [{ days: -3, status: 'overdue' }, ...Array.from({ length: 29 }, (_, i) => ({ days: -33 - 30 * i }))];
    await enter(page, { subscription: { status: 'overdue', next_due_date: '2020-01-10' }, payments }, '/configuracoes/plano');
    const alert = page.getByRole('alert').filter({ hasText: 'Cobrança vencida' });
    await expect(alert).toContainText(/A cobrança de R\$\s119,00 venceu em \d\d\/\d\d\/\d{4}\. Pague até \d\d\/\d\d\/\d{4} para a conta não ser suspensa\./);
    await expect(alert.getByRole('link', { name: 'Pagar agora' })).toBeInViewport({ ratio: 1 });
    await expect(page.getByText('Venceu em', { exact: true })).toBeAttached();

    await page.getByRole('button', { name: 'Ver todas as 30 cobranças' }).click();
    await expect(page.locator('table').first().locator('tbody tr')).toHaveCount(30);

    // O trilho da barra de uso aparece no cartão, no claro e no escuro.
    for (const theme of ['light', 'dark']) {
        await page.evaluate((t) => localStorage.setItem('odsign.aparencia', t), theme);
        await open(page, '/configuracoes/plano');
        const [track, card] = await page.locator('.ods-feature-card .ods-progress').first().evaluate((bar) => [bar, bar.closest('.ods-feature-card')!].map((e) => getComputedStyle(e).backgroundColor));
        expect(track, theme).not.toBe(card);
    }
});

test('equipe grande: uma página por vez, com a pesquisa', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { users: 30 }, '/configuracoes/usuarios');
    await expect(page.locator('tbody tr')).toHaveCount(25);
    await expect(page.locator('main').getByText('1–25 de 31')).toBeVisible();
    await page.getByRole('searchbox', { name: 'Pesquisar usuários' }).fill('pessoa 29');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.getByText(/^31 usuários|^31 de/)).toBeVisible();
    await page.getByRole('searchbox', { name: 'Pesquisar usuários' }).fill('ninguém');
    await page.getByRole('button', { name: 'Limpar pesquisa' }).click();
    await expect(page.locator('tbody tr')).toHaveCount(25);
});

test('envio em massa: a janela pesquisa entre muitos modelos, e as linhas vêm em páginas', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const { lote } = await enter(page, { templates: 30, batch: { name: 'Contratos de julho', rows: 60 } }, '/envios-em-massa');
    await page.getByRole('button', { name: 'Novo envio em massa' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('link')).toHaveCount(25);
    await expect(dialog.getByText('Há mais modelos: pesquise pelo nome.')).toBeVisible();
    await dialog.getByRole('searchbox').fill('prestacao 30');
    await expect(dialog.getByRole('link')).toHaveCount(1);
    await dialog.getByRole('link', { name: 'Contrato de prestação 30' }).click();
    await expect(page.getByRole('heading', { name: 'Envio em massa', level: 1 })).toBeVisible();

    await open(page, `/envios-em-massa/${lote}`);
    await expect(page.locator('tbody tr')).toHaveCount(25);
    await page.getByRole('button', { name: 'Próxima página' }).click();
    await expect(page.locator('tbody tr').first()).toContainText('Pessoa 26');
    await page.getByRole('button', { name: /^Não enviadas/ }).click();
    await expect(page).toHaveURL(/linhas=nao-enviadas$/);
    await expect(page.locator('tbody tr').first()).toContainText('Pessoa 1');
});

test.describe('recurso fora do plano', () => {
    test.use({ expectedErrors: /status of 403/ });

    test('a página diz qual plano tem e leva aos planos', async ({ visit }) => {
        const page = await visit();
        await enter(page, { plan: 'Starter' }, '/relatorios');
        await expect(page.getByRole('heading', { name: 'Fora do seu plano' })).toBeVisible();
        await expect(page.getByText(/^Relatórios fazem parte do plano \S+\. Veja em Configurações › Plano e cobrança\.$/)).toBeVisible();
        await page.getByRole('link', { name: 'Ver planos' }).click();
        await expect(page.getByRole('heading', { name: 'Plano e cobrança', level: 1 })).toBeVisible();
    });
});
