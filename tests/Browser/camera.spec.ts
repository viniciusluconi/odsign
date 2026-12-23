import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, sendEnvelope, signButton, test } from './support';
import { sideways } from './telas';

// O navegador escreve no console o pedido que falha; na consulta do Continuar no celular, ele falha de propósito.
test.use({ expectedErrors: /Failed to load resource/ });

interface Scene {
    /** Tamanho do vídeo da câmera. */
    video: [number, number];
    /** Foto de tests/Fixtures/camera e onde ela aparece no vídeo (x, y, largura e altura), sobre uma parede clara. */
    photo?: string;
    at?: [number, number, number, number];
    mirrored?: boolean;
}
/** Documento na moldura de um celular de 390 × 700 e selfie nas duas molduras dele. */
const documentScene = (photo: string): Scene => ({ video: [1170, 2100], photo, at: [6, 580, 1158, 730] });
const selfieScene = (photo: string, mirrored = false): Scene => ({ video: [1080, 1440], photo, at: [0, 240, 1080, 816], mirrored });

/** Troca a câmera do aparelho por um vídeo parado com a cena. */
async function camera(page: Page, { video, photo, at, mirrored }: Scene): Promise<void> {
    const src = photo && `data:image/jpeg;base64,${readFileSync(new URL(`../Fixtures/camera/${photo}.jpg`, import.meta.url)).toString('base64')}`;
    await page.addInitScript(
        ([[width, height], src, at, mirrored]) => {
            navigator.mediaDevices.getUserMedia = async () => {
                const canvas = Object.assign(document.createElement('canvas'), { width, height });
                const ctx = canvas.getContext('2d')!;
                const image = new Image();
                if (src) await Object.assign(image, { src }).decode();
                // O vídeo do canvas só anda quando o desenho muda.
                const draw = () => {
                    ctx.setTransform(1, 0, 0, 1, 0, 0);
                    ctx.fillStyle = 'rgb(226 226 223)';
                    ctx.fillRect(0, 0, width, height);
                    if (mirrored) ctx.setTransform(-1, 0, 0, 1, width, 0);
                    if (src && at) ctx.drawImage(image, ...at);
                };
                draw();
                setInterval(draw, 100);
                return canvas.captureStream(10);
            };
        },
        [video, src, at, mirrored] as const,
    );
}

const shutter = (page: Page) => page.getByRole('button', { name: 'Tirar a foto', exact: true });
const again = (page: Page) => page.getByRole('button', { name: 'Tentar de novo' });

/** Abre a assinatura com esta forma de autenticação (ou um link já enviado), até a tela que oferece a câmera; devolve o link. */
async function start(page: Page, method: 'document' | 'selfie', sent?: string): Promise<string> {
    const link = sent ?? (await sendEnvelope({ people: [{ auth_method: method }] }))[0];
    await page.goto(link);
    await signButton(page).click();
    return link;
}
async function openCamera(page: Page, method: 'document' | 'selfie', scene: Scene): Promise<void> {
    await camera(page, scene);
    await start(page, method);
    await page.getByRole('button', { name: 'Abrir a câmera' }).click();
}

for (const [method, what, message] of [
    ['document', 'documento recusado', 'A foto ficou tremida ou fora de foco. Segure firme, espere a imagem ficar nítida e tente de novo.'],
    ['selfie', 'selfie recusada', 'Não identificamos seu rosto nem o documento: a foto não ficou boa. Encaixe os dois nas molduras e tente de novo.'],
] as const) {
    for (const [where, device, sizes] of [
        ['no celular, em pé e deitado', PHONE, [[390, 664], [360, 560], [375, 553], [320, 454], [844, 340], [667, 331]]],
        ['no computador', DESKTOP, [[1280, 585], [1366, 607], [1366, 657], [1440, 789]]],
    ] as const) {
        test(`${what} ${where}: os botões aparecem inteiros e recebem o toque`, async ({ visit }) => {
            test.slow(); // sem nada na moldura, o disparador só libera 3 s depois de cada Tentar de novo
            const page = await visit(device);
            await page.route('**/documento-pessoal', (route) => route.fulfill({ json: { accepted: false, side: 'front', reason: 'blur', message } }));
            await openCamera(page, method, { video: [1280, 720] });
            for (const [width, height] of sizes) {
                await page.setViewportSize({ width, height });
                await shutter(page).click();
                if (device === DESKTOP) await page.getByRole('button', { name: 'Continuar no celular' }).click({ trial: true });
                await expect(again(page)).toBeInViewport({ ratio: 1 });
                await again(page).click();
                await expect(again(page)).toHaveCount(0);
            }
        });
    }
}

for (const [method, tip] of [['document', 'Coloque o documento sobre um fundo escuro e liso.'], ['selfie', 'Fique diante de um fundo escuro e liso.']] as const) {
    for (const [where, device, sizes] of [['no celular', PHONE, [[390, 664], [320, 454], [667, 331]]], ['no computador', DESKTOP, [[1280, 585]]]] as const) {
        test(`${method} ${where}: na terceira recusa seguida, a tela diz o que tentar e com quem falar`, async ({ visit }) => {
            test.slow(); // sem nada na moldura, o disparador só libera 3 s depois de cada Tentar de novo
            const page = await visit(device);
            // A foto que não chegou ao servidor não é uma recusa.
            let sent = 0;
            await page.route('**/documento-pessoal', (route) => (sent++ ? route.fulfill({ json: { accepted: false, side: 'front', reason: 'shape', message: 'Não encontramos um documento na foto. Encaixe-o inteiro na moldura e tente de novo.' } }) : route.abort()));
            await openCamera(page, method, { video: [1280, 720] });
            const stuck = page.getByText(`Não está conseguindo? ${tip} Se não der certo, fale com Rita Remetente (rita@example.com).`);
            for (let attempt = 0; attempt < 4; attempt++) {
                await shutter(page).click();
                await expect(again(page)).toBeVisible();
                await expect(stuck).toHaveCount(attempt < 3 ? 0 : 1);
                if (attempt < 3) await again(page).click();
            }
            for (const [width, height] of sizes) {
                await page.setViewportSize({ width, height });
                for (const part of [stuck, again(page)]) await expect(part).toBeInViewport({ ratio: 1 });
                expect(await sideways(page)).toBe(0);
            }
            await again(page).click();
            await expect(stuck).toHaveCount(0);
        });
    }
}

test('dicas do documento: a lente, a superfície escura e, no passaporte, o que fotografar no verso', async ({ visit }) => {
    for (const device of [PHONE, DESKTOP]) {
        const page = await visit(device);
        await start(page, 'document');
        for (const tip of ['Limpe a lente da câmera', 'Coloque o documento sobre uma superfície escura']) await expect(page.getByText(tip)).toBeVisible();
        const passport = page.getByText('No passaporte, a frente é a página com a foto. No verso, fotografe a capa ou outra página.');
        await expect(passport).toHaveCount(0);
        await page.getByText('Outro documento oficial com foto').click();
        await expect(passport).toBeVisible();
    }
});

test('documento: com o RG aberto sobre a mesa, a moldura fica verde e a mesma foto é aceita', async ({ visit }) => {
    const page = await visit(PHONE);
    await openCamera(page, 'document', documentScene('rg_aberto_madeira_clara'));
    await expect(page.getByText('Documento detectado: toque em Tirar a foto')).toBeVisible();
    await shutter(page).click();
    await expect(page.getByText('Frente reconhecida')).toBeVisible();
});

for (const skin of ['clara', 'escura', 'mais_escura']) {
    test(`selfie: pele ${skin.replace('_', ' ')} diante da parede clara, as molduras ficam verdes e a mesma foto é aceita`, async ({ visit }) => {
        const page = await visit(PHONE);
        await openCamera(page, 'selfie', selfieScene(`selfie_pele_${skin}`));
        await expect(page.getByText('Tudo certo: toque em Tirar a foto')).toBeVisible();
        await shutter(page).click();
        await expect(page.getByRole('heading', { name: 'Selfie aceita' })).toBeVisible();
    });
}

test('selfie: com o documento na outra mão, as molduras trocam de lado sozinhas', async ({ visit }) => {
    const page = await visit(PHONE);
    await openCamera(page, 'selfie', selfieScene('selfie_pele_clara', true));
    const label = page.locator('svg text', { hasText: 'Documento' });
    const side = async () => ((await label.boundingBox())!.x < 195 ? 'esquerda' : 'direita');
    expect(await side()).toBe('esquerda');
    await expect.poll(side).toBe('direita');
    await expect(page.getByText('Tudo certo: toque em Tirar a foto')).toBeVisible();
});

test('selfie: webcam simples em janela grande manda uma foto do tamanho que o servidor aceita', async ({ visit }) => {
    for (const [video, viewport] of [[[640, 480], { width: 1920, height: 937 }], [[1280, 720], { width: 2560, height: 1289 }]] as const) {
        const page = await visit({ viewport });
        await openCamera(page, 'selfie', { video: [...video] });
        await expect(shutter(page)).toBeEnabled();
        const [request] = await Promise.all([page.waitForRequest('**/documento-pessoal'), shutter(page).click()]);
        // Altura e largura no cabeçalho do JPEG (marcador SOF0), dentro do formulário enviado.
        const body = request.postDataBuffer()!;
        const frame = body.indexOf(Buffer.from([0xff, 0xc0]), body.indexOf('image/jpeg'));
        expect(Math.min(body.readUInt16BE(frame + 5), body.readUInt16BE(frame + 7))).toBeGreaterThanOrEqual(360);
    }
});

test('selfie: a câmera abre sem esperar o detector de rosto baixar', async ({ visit }) => {
    const page = await visit(PHONE);
    let arrive = () => {};
    const slow = new Promise<void>((resolve) => (arrive = resolve));
    await page.route('**/*.bin', async (route) => {
        await slow;
        await route.continue();
    });
    await openCamera(page, 'selfie', selfieScene('selfie_pele_clara'));
    await expect(shutter(page)).toBeEnabled();
    // Sem ele, o documento já é conferido, mas o rosto ainda não: a moldura do rosto não fica verde.
    const green = page.locator('.stroke-success-600');
    await expect(green).toHaveCount(1);
    arrive();
    await expect(page.getByText('Tudo certo: toque em Tirar a foto')).toBeVisible();
    await expect(green).toHaveCount(2);
});

test('celular com a câmera bloqueada: o link é copiado para abrir no Safari ou no Chrome, e recarregar pede a permissão de novo', async ({ visit }) => {
    const page = await visit(PHONE);
    // Navegador de dentro de outro aplicativo: sem câmera e sem a área de transferência nova.
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'mediaDevices', { value: undefined });
        Object.defineProperty(navigator, 'clipboard', { value: undefined });
        document.addEventListener('copy', () => (document.title = (document.activeElement as HTMLTextAreaElement).value));
    });
    await start(page, 'document');
    await page.getByRole('button', { name: 'Abrir a câmera' }).click();
    await expect(page.getByText('Abra este link no Safari ou no Chrome:')).toBeVisible();
    await page.getByRole('button', { name: 'Copiar link' }).click();
    await expect(page.getByRole('button', { name: 'Link copiado' })).toBeVisible();
    expect(await page.title()).toMatch(/\/s\/\w{11}$/);

    const denied = await visit(PHONE);
    await denied.addInitScript(() => {
        navigator.mediaDevices.getUserMedia = () => Promise.reject(new DOMException('', 'NotAllowedError'));
    });
    await start(denied, 'selfie');
    await denied.getByRole('button', { name: 'Abrir a câmera' }).click();
    await expect(denied.getByRole('button', { name: 'Copiar link' })).toBeVisible();
    await Promise.all([denied.waitForEvent('load'), denied.getByRole('button', { name: 'Recarregar a página' }).click()]);
});

test('Continuar no celular: uma consulta que falha não tira o QR Code da tela, e a selfie do celular aparece no computador', async ({ visit }) => {
    test.slow(); // a consulta é a cada 4 s
    const page = await visit(DESKTOP);
    const link = await start(page, 'selfie');
    await page.getByRole('button', { name: 'Continuar no celular' }).click();
    const qr = page.getByRole('img', { name: 'QR Code do seu link pessoal' });
    await expect(qr).toBeVisible();

    const failures = [
        { status: 429, headers: { 'x-inertia': 'true' }, json: { component: 'Error', props: { status: 429, message: null, errors: {} }, url: '/', version: null } },
        { status: 500, body: 'erro' },
    ];
    let failed = 0;
    await page.route(/\/assinar\/\w+$/, (route) => (failed < failures.length ? route.fulfill(failures[failed++]) : route.continue()));
    await page.waitForResponse((r) => /\/assinar\/\w+$/.test(r.url()) && r.ok(), { timeout: 20_000 });
    expect(failed).toBe(failures.length);
    await expect(qr).toBeVisible();

    const phone = await visit(PHONE);
    await camera(phone, selfieScene('selfie_pele_clara'));
    await start(phone, 'selfie', link);
    await phone.getByRole('button', { name: 'Abrir a câmera' }).click();
    await expect(phone.getByText('Tudo certo: toque em Tirar a foto')).toBeVisible();
    await shutter(phone).click();
    await expect(page.getByRole('heading', { name: 'Selfie aceita' })).toBeVisible();
});
