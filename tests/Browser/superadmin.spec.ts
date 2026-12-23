import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import type { BrowserContextOptions, Page } from '@playwright/test';
import { env, php, root } from './env.mjs';
import { DESKTOP, PHONE, expect, test } from './support';

/** As telas do Superadmin, com os dados fictícios de superadmin.php. */
const app = async <T>(...args: string[]): Promise<T> => JSON.parse((await promisify(execFile)(php, ['tests/Browser/superadmin.php', ...args], { cwd: root, env })).stdout) as T;

// Um arquivo só, na ordem: os dados são criados uma vez.
test.describe.configure({ mode: 'default' });
let data: { conta: number; pessoa: number };
test.beforeAll(async () => {
    data = await app('dados');
});

/** Entra como um membro novo da equipe (com todos os módulos ou só os dados), pela senha e pelo código das duas etapas. */
async function enter(visit: (options?: BrowserContextOptions) => Promise<Page>, options: BrowserContextOptions = DESKTOP, modules?: string[]): Promise<Page> {
    const member = await app<{ email: string; code: string }>('membro', ...(modules ? [JSON.stringify(modules)] : []));
    const page = await visit(options);
    await page.goto('/login');
    await page.getByLabel(/^E-mail/).fill(member.email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    await page.getByRole('textbox', { name: /Código/ }).first().fill(member.code);
    await page.getByRole('button', { name: 'Próxima' }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
    return page;
}

/** Abre a página e espera a tela montar. */
async function open(page: Page, url: string): Promise<void> {
    await page.goto(url);
    await expect(page.locator('main h1')).toBeVisible();
}

/** Pedidos que mudam alguma coisa, na ordem. */
function changes(page: Page): string[] {
    const sent: string[] = [];
    page.on('request', (r) => r.method() !== 'GET' && sent.push(`${r.method()} ${new URL(r.url()).pathname}`));
    return sent;
}

test('Trocar plano abre com o desconto do plano e só diz que veio dele quando veio', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto(`/superadmin/contas/${data.conta}`);
    await page.getByRole('button', { name: 'Trocar plano' }).click();
    const drawer = page.getByRole('dialog');
    const discount = drawer.getByLabel('Desconto (R$)');
    await expect(discount).toHaveValue('5.52');
    await expect(drawer.getByText('Preenchido com o desconto do plano (16%).')).toBeVisible();
    await discount.fill('0');
    await expect(drawer.getByText(/O desconto do plano é de R\$\s5,52 \(16%\)\./)).toBeVisible();
});

test('mudar o limite de um plano em uso diz quantas contas mudam antes de salvar', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto('/superadmin/planos');
    await page.getByRole('button', { name: 'Plano com desconto', exact: true }).click();
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByText(/Muda para/)).toHaveCount(0);
    await drawer.getByLabel('Envelopes por mês').fill('5');
    await expect(drawer.getByText(/Muda para \d+ contas?, ao salvar\./)).toBeVisible();
});

test('Promover à equipe abre a escolha do acesso e não muda nada antes de confirmar', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto(`/superadmin/usuarios/${data.pessoa}`);
    const sent = changes(page);
    await page.getByRole('button', { name: 'Mais ações do usuário' }).click();
    await page.getByRole('menuitem', { name: 'Promover à equipe Superadmin' }).click();
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByText('Maria Aparecida dos Santos Oliveira')).toBeVisible();
    const add = drawer.getByRole('button', { name: 'Adicionar à equipe' });
    await expect(add).toBeDisabled();
    await drawer.getByRole('button', { name: 'Suporte' }).click();
    await expect(add).toBeEnabled();
    expect(sent).toEqual([]);
});

test('Bloquear e Encerrar sessões só valem depois da confirmação', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto('/superadmin/usuarios?q=maria@example.com');
    const sent = changes(page);
    await page.getByRole('checkbox', { name: 'Selecionar Maria Aparecida dos Santos Oliveira' }).check({ force: true });
    for (const [button, title] of [['Bloquear', 'Bloquear 1 usuário?'], ['Encerrar sessões', 'Encerrar as sessões de 1 usuário?']] as const) {
        await page.getByRole('button', { name: button, exact: true }).click();
        await expect(page.getByRole('dialog').getByRole('heading', { name: title })).toBeVisible();
        await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByRole('dialog')).toHaveCount(0);
    }
    expect(sent).toEqual([]);

    // Uma pessoa só, na página dela: confirmado, o pedido sai.
    await page.goto(`/superadmin/usuarios/${data.pessoa}`);
    await page.getByRole('button', { name: 'Mais ações do usuário' }).click();
    await page.getByRole('menuitem', { name: 'Encerrar sessões' }).click();
    expect(sent).toEqual([]);
    await page.getByRole('dialog').getByRole('button', { name: 'Encerrar sessões' }).click();
    await expect(page.getByText('Sessões encerradas.')).toBeVisible();
    expect(sent).toEqual([`POST /superadmin/usuarios/${data.pessoa}/encerrar-sessoes`]);
});

test('O Painel lista os jobs com falha e as provas que não saíram, com a ação de cada um', async ({ visit }) => {
    const page = await enter(visit);
    // O endereço do aviso do sino: a lista fica à vista.
    await page.goto('/superadmin/dashboard#provas');
    const proof = page.locator('#provas').getByRole('listitem').filter({ hasText: 'A autoridade do carimbo não respondeu.' });
    await expect(proof).toBeInViewport();
    await expect(proof.getByRole('button', { name: /^Reemitir Carimbo do tempo/ })).toBeVisible();
    const job = page.locator('#jobs').getByRole('listitem').filter({ hasText: 'O destino não respondeu' });
    await expect(job.getByRole('button', { name: 'Reprocessar DeliverWebhook' })).toBeVisible();
    await job.getByRole('button', { name: 'Descartar DeliverWebhook' }).click();
    await expect(page.getByRole('dialog').getByRole('heading', { name: 'Descartar o job com falha?' })).toBeVisible();
});

/** Largura que sobra para o texto da coluna principal (a que encolhe) na linha que tem `text`. */
const mainWidth = (page: Page, text: string): Promise<number> =>
    page.locator('.ods-table tbody tr', { hasText: text }).first().locator('td.w-full').evaluate((cell) => {
        const inner = cell.querySelector('div > .min-w-0');
        const { paddingLeft, paddingRight } = getComputedStyle(cell);
        const box = cell.getBoundingClientRect();
        return Math.round(box.right - parseFloat(paddingRight) - (inner ? inner.getBoundingClientRect().left : box.left + parseFloat(paddingLeft)));
    });
/** Quanto a tabela passa do cartão dela. */
const tableOverflow = (page: Page): Promise<number> => page.locator('.ods-table-scroll').evaluate((e) => e.scrollWidth - e.clientWidth);

test('O nome da pessoa, da conta e do destinatário cabe nas listas em qualquer largura', async ({ visit }) => {
    const page = await enter(visit);
    const lists: [url: string, text: string, widths: number[], least: number][] = [
        ['/superadmin/usuarios?q=maria@example.com', 'Maria Aparecida', [768, 1024, 1280, 1440], 160],
        ['/superadmin/cobrancas?tab=subscriptions', 'Associação Beneficente', [390, 768, 1024, 1280], 160],
        ['/superadmin/sms?tab=messages', 'fora do ar', [390, 1024, 1280], 160],
        ['/superadmin/whatsapp?tab=falhas', 'Convite', [390, 1024, 1280], 160],
    ];
    for (const [url, text, widths, least] of lists) {
        for (const width of widths) {
            await page.setViewportSize({ width, height: 900 });
            await open(page, url);
            expect(await mainWidth(page, text), `${url} em ${width} px`).toBeGreaterThanOrEqual(least);
            expect(await tableOverflow(page), `${url} em ${width} px`).toBeLessThanOrEqual(0);
        }
    }

    // No celular, Alterar a assinatura fica no menu da linha.
    await page.setViewportSize({ width: 390, height: 900 });
    await open(page, '/superadmin/cobrancas?tab=subscriptions');
    await page.getByRole('button', { name: /^Ações da assinatura de Associação/ }).click();
    await page.getByRole('menuitem', { name: 'Alterar' }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
});

test('Nada rola de lado no celular, com o maior texto e nomes sem espaço', async ({ visit }) => {
    const page = await enter(visit, PHONE);
    await page.evaluate(() => localStorage.setItem('odsign.escala', '2'));
    const urls = ['dashboard', `contas/${data.conta}`, `contas/${data.conta}?tab=activity`, `usuarios/${data.pessoa}`, 'usuarios', 'cobrancas', 'cobrancas?tab=subscriptions', 'cobrancas?tab=reminders', 'planos', 'whatsapp', 'sms?tab=messages', 'integracoes'];
    for (const url of urls) {
        await open(page, `/superadmin/${url}`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), url).toBeLessThanOrEqual(0);
    }

    // O valor do indicador fica inteiro numa linha. As cobranças vencidas dos outros testes somam nele.
    await open(page, '/superadmin/cobrancas');
    const value = page.locator('.ods-metric-value', { hasText: /9[89]\.\d{3},43/ });
    expect(await value.evaluate((e) => e.getBoundingClientRect().height / parseFloat(getComputedStyle(e).lineHeight))).toBeLessThan(1.5);
});

test.describe('sem resposta do servidor', () => {
    test.use({ expectedErrors: /ERR_INTERNET_DISCONNECTED|Network error/ });

    test('O interruptor da integração só fica na posição nova quando salvou', async ({ visit }) => {
        const page = await enter(visit);
        await open(page, '/superadmin/integracoes?tab=webhooks');
        const active = page.getByRole('switch', { name: 'Ativa no painel' });
        await expect(active).toHaveAttribute('aria-checked', 'false');
        await page.context().setOffline(true);
        const refused = page.waitForEvent('requestfailed');
        await active.click();
        await refused;
        await expect(active).toHaveAttribute('aria-checked', 'false');
        await page.context().setOffline(false);

        // Com um campo que o servidor recusa, também volta, e o motivo aparece no campo.
        const timeout = page.getByLabel('Tempo limite');
        await timeout.fill('999');
        await active.click();
        await expect(timeout).toHaveAttribute('aria-invalid', 'true');
        await expect(active).toHaveAttribute('aria-checked', 'false');
        await timeout.fill('15');
        await active.click();
        await expect(page.getByText('Integração salva.')).toBeVisible();
        await expect(active).toHaveAttribute('aria-checked', 'true');
    });
});
