import type { Page, Route } from '@playwright/test';
import { DESKTOP, PHONE, expect, login, newAccount, test } from './support';

/** Página de pagamento, com o Asaas simulado na própria resposta do app: nada é cobrado nem criado. */

// O navegador escreve no console todo pedido que falha; aqui eles falham de propósito.
test.use({ expectedErrors: /Failed to load resource/ });

/** iPhone com a barra do Safari: 390 × 664. */
const SHORT = { ...PHONE, viewport: { width: 390, height: 664 } };
const TOPBAR = 56;

const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const order = (method: string, state: string, more: Record<string, unknown> = {}) => ({
    order: {
        id: 7, state, method, plan: { id: 1, name: 'Business', cycle: 'monthly' }, value: 50, list_value: 50, discount: 0, coupon: null, due_date: null, boleto: null, invoice_url: null, confirming: false, can_replace: state === 'awaiting',
        pix: method === 'pix' ? { image: PIXEL, payload: '00020126PIX', expires_at: null } : null, ...more,
    },
});
const json = (body: unknown, status = 200) => (route: Route) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
/** O que o servidor responde ao Pagar (ou Gerar Pix). */
const answer = (page: Page, handler: (route: Route) => unknown) => page.route('**/configuracoes/plano/pagamento', (route) => (route.request().method() === 'POST' ? handler(route) : route.continue()));

async function open(page: Page, data: Record<string, unknown> = {}, path = ''): Promise<void> {
    const { email, planos } = await newAccount({ plan: 'Starter', ...data });
    await login(page, email);
    await page.goto(`/configuracoes/plano/pagamento?plano=${planos.Business}${path}`);
    await expect(page.getByRole('heading', { name: 'Forma de pagamento' })).toBeVisible();
}
/** Cartão de teste e titular fictícios. */
async function card(page: Page, number = '4111 1111 1111 1111'): Promise<void> {
    await page.getByLabel('Número do cartão').fill(number);
    await page.getByLabel('Validade').fill('12/30');
    await page.getByLabel('CVV').fill('123');
    await page.getByLabel('Nome impresso no cartão').fill('RITA REMETENTE');
    await page.getByLabel('Celular').fill('(11) 98765-4321');
    await page.getByLabel('CEP').fill('01310-100');
    await page.getByLabel('Número do endereço').fill('100');
}
const pay = (page: Page) => page.getByRole('button', { name: /^(Pagar|Gerar)/ });
/** Pagar é tocado com o botão na parte de baixo da tela, como a pessoa o vê ao chegar ao fim do formulário. */
async function tapPay(page: Page): Promise<void> {
    await pay(page).evaluate((b) => b.scrollIntoView({ block: 'end' }));
    await pay(page).click();
}
const top = (page: Page, name: string) => page.getByRole('heading', { name }).evaluate((h) => h.getBoundingClientRect().top);

test('Pagar com um campo errado leva até ele, com o foco', async ({ visit }) => {
    const page = await visit(SHORT);
    // O celular de outro país preenchido pela página não é recusado.
    await open(page, { user: { phone: '351912345678' } });
    await expect(page.getByLabel('Celular')).toHaveValue('+351912345678');
    await card(page, '4111 1111 1111 1112');
    await page.getByLabel('Celular').fill('+351 912 345 678');
    await tapPay(page);
    await expect(page.getByLabel('Número do cartão')).toBeFocused();
    await expect(page.getByLabel('Número do cartão')).toBeInViewport({ ratio: 1 });
    await expect(page.locator('main [aria-invalid="true"]')).toHaveCount(1);
    await expect(page.getByText('Revise os campos destacados.')).toBeAttached();
});

test('o CPF ou CNPJ errado que estava na conta volta no campo, no topo', async ({ visit }) => {
    const page = await visit(SHORT);
    await open(page, { account: { document: '123' } });
    await page.getByText('Pix', { exact: true }).click();
    await tapPay(page);
    const field = page.getByLabel('CPF ou CNPJ da conta');
    await expect(field).toBeFocused();
    await expect(field).toBeInViewport({ ratio: 1 });
    await expect(page.getByText('Informe um CPF ou CNPJ válido.')).toBeVisible();
});

test('a recusa sem campo e a do cupom aparecem para quem tocou no botão', async ({ visit }) => {
    const page = await visit(SHORT);
    await open(page);
    await page.getByText('Pix', { exact: true }).click();
    await answer(page, json({ message: 'x', errors: { plan_id: ['O valor escolhido em plano não é válido.'] } }, 422));
    await tapPay(page);
    await expect(page.getByText('O valor escolhido em plano não é válido.')).toBeInViewport({ ratio: 1 });

    await page.unrouteAll();
    await answer(page, json({ message: 'x', errors: { coupon: ['Este cupom não está disponível.'] } }, 422));
    await tapPay(page);
    await expect(page.getByLabel('Cupom de desconto')).toBeFocused();
    await expect(page.getByLabel('Cupom de desconto')).toBeInViewport({ ratio: 1 });
    await expect(page.getByText('Este cupom não está disponível. Nada foi cobrado: confira o valor sem ele.')).toBeAttached();
});

test('o Pix gerado aparece desde o título, com o foco nele', async ({ visit }) => {
    const page = await visit(SHORT);
    await open(page);
    await page.getByText('Pix', { exact: true }).click();
    await answer(page, json(order('pix', 'awaiting')));
    await tapPay(page);
    await expect(page.getByRole('heading', { name: 'Pague com Pix' })).toBeFocused();
    await expect(page.getByRole('img', { name: 'QR Code Pix' })).toBeInViewport({ ratio: 1 });
    await expect.poll(() => top(page, 'Pague com Pix')).toBeGreaterThan(TOPBAR);
});

test('a conexão caiu ao pagar com o cartão: a página diz para conferir antes de pagar de novo', async ({ visit }) => {
    const page = await visit(SHORT);
    await open(page);
    await card(page);
    await answer(page, (route) => route.abort('connectionreset'));
    await tapPay(page);
    await expect(page.getByText('A conexão caiu antes da resposta, e o cartão pode já ter sido cobrado. Confira em Plano e cobrança antes de pagar de novo.')).toBeInViewport();
    await expect(page.getByRole('link', { name: 'Ver Plano e cobrança' })).toBeVisible();
});

test('cartão em análise: pagar de outra forma só quando dá, e a aprovação aparece mesmo depois', async ({ visit }) => {
    const page = await visit(SHORT);
    await open(page);
    await card(page);
    await page.clock.install();
    let status = order('credit_card', 'processing');
    await page.route('**/configuracoes/plano/pagamento/situacao**', (route) => json(status)(route));
    await answer(page, json(status));
    await tapPay(page);
    await expect(page.getByRole('heading', { name: /^Confirmando o pagamento/ })).toBeInViewport();
    const other = page.getByRole('button', { name: 'Pagar de outra forma' });
    await page.clock.runFor(30_000);
    await expect(page.getByText('Está demorando mais que o normal.')).toBeVisible();
    await expect(other).toHaveCount(0);

    status = order('credit_card', 'processing', { can_replace: true });
    await page.clock.runFor(4_000);
    await other.click();
    await expect(pay(page)).toBeVisible();
    status = order('credit_card', 'paid');
    await page.clock.runFor(6_000);
    await expect(page.getByRole('heading', { name: 'Pagamento confirmado' })).toBeInViewport({ ratio: 1 });
});

test('o nome de cada forma de pagamento cabe no cartão dela em qualquer largura', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await open(page);
    for (const width of [390, 700, 1023, 1024, 1112, 1180, 1279, 1280, 1440]) {
        await page.setViewportSize({ width, height: 800 });
        const outside = await page.locator('.ods-choice-card').evaluateAll((cards) =>
            cards.map((el) => {
                const range = document.createRange();
                range.selectNodeContents(el.querySelector('.ods-choice-card-text')!);
                return Math.round(range.getBoundingClientRect().right - el.getBoundingClientRect().right);
            }),
        );
        expect(Math.max(...outside), `${width} px`).toBeLessThanOrEqual(0);
    }
});
