import type { Page } from '@playwright/test';
import { maskPhoneInput, normalizePhone } from '../../resources/js/lib/phone';
import { CPF, DESKTOP, PHONE, expect, sendEnvelope, signButton, test, type Person } from './support';

const dialog = (page: Page) => page.getByRole('dialog');

test('celular com o DDD 55: um dígito a mais é ignorado, e o número colado com o código do país continua certo', () => {
    expect(maskPhoneInput('(55) 99123-45678')).toBe('(55) 99123-4567');
    expect(maskPhoneInput('(11) 98765-43210')).toBe('(11) 98765-4321');
    for (const pasted of ['5555991234567', '+55 55 99123-4567', '(55) 55 99123-4567']) {
        expect(normalizePhone(maskPhoneInput(pasted)), pasted).toBe('5555991234567');
    }
    expect(maskPhoneInput('(55) 11 3333-4444')).toBe('(11) 3333-4444');
});

test('celular digitado tecla a tecla com o 55 do país na frente: vale o número certo, em qualquer DDD', () => {
    for (let ddd = 11; ddd <= 99; ddd++) {
        const typed = [...`55${ddd}987654321`].reduce((field, key) => maskPhoneInput(field + key), '');
        expect(typed, `DDD ${ddd}`).toBe(`(${ddd}) 98765-4321`);
    }
});

test('código de acesso: o teclado do celular não troca a primeira letra por maiúscula', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ access_code: 'casa123' }] });
    const page = await visit(PHONE);
    await page.goto(link);
    const field = page.getByRole('textbox', { name: 'Código' });
    await expect(field).toHaveAttribute('autocapitalize', 'none');
    await expect(field).toHaveAttribute('autocorrect', 'off');
    await expect(field).toHaveAttribute('spellcheck', 'false');
});

test.describe('texto ampliado e teclado aberto: o campo continua à vista', () => {
    const cases: [string, Person, (page: Page) => Promise<void>][] = [
        ['CPF', { require_tax_id: true }, async (page) => signButton(page).click()],
        ['código', { auth_method: 'email', initials: true }, async (page) => signButton(page).click()],
        [
            'motivo da recusa',
            {},
            async (page) => {
                await page.getByRole('button', { name: 'Outras ações' }).click();
                await page.getByRole('menuitem', { name: 'Recusar assinatura' }).click();
            },
        ],
    ];
    for (const [what, person, open] of cases) {
        test(what, async ({ visit }) => {
            const [link] = await sendEnvelope({ people: [person] });
            const page = await visit(PHONE);
            await page.goto(link);
            await page.addStyleTag({ content: 'html { font-size: 150% !important }' });
            await expect(signButton(page)).toBeEnabled();
            await open(page);
            const field = dialog(page).getByRole('textbox');
            await field.click();
            await page.setViewportSize({ width: 390, height: 330 });
            await expect(field).toBeInViewport({ ratio: 0.95 });
            expect(await dialog(page).evaluate((el) => el.scrollWidth - el.clientWidth)).toBe(0);
            // As ações continuam ao alcance, rolando a janela.
            await dialog(page).getByRole('button', { name: 'Cancelar' }).click();
            await expect(dialog(page)).toHaveCount(0);
        });
    }
});

test('pelo teclado do computador: o cursor já está no código quando a janela abre', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'email', require_tax_id: true }] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await expect(signButton(page)).toBeEnabled();
    await signButton(page).focus();
    await page.keyboard.press('Enter');
    await expect(dialog(page).getByRole('textbox')).toBeFocused();
    await page.keyboard.type(CPF.replace(/\D/g, ''));
    await page.keyboard.press('Enter');
    const code = page.getByRole('dialog', { name: 'Assinar com código por e-mail' });
    await expect(code.getByText('Enviamos um código de 6 dígitos')).toBeVisible();
    await page.keyboard.type('123456');
    await expect(code.getByRole('textbox')).toHaveValue('123456');
});
