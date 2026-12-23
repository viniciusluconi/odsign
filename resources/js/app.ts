import '../css/app.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import type { SharedProps } from '@/types';
import { vTooltip } from '@/lib/tooltip';
import { titleWithCount } from '@/lib/notifications';
import { FIREBASE_SMS_HEADER, startFirebaseSms, type FirebaseSmsChallenge } from '@/lib/firebaseSms';
import { httpProblem } from '@/lib/http';
import { toast } from '@/lib/toast';

const appName = document.title || 'ODSign';
/** Endereço da tela que está abrindo: se o arquivo dela não chega (a conexão caiu, saiu versão nova), a página inteira é pedida de novo. */
let arriving = '';
router.on('beforeUpdate', (event) => void (arriving = event.detail.page.url));
router.on('navigate', () => void (arriving = ''));

createInertiaApp({
    // Com notificações novas, o título da aba leva o contador do sino: "(3) Envelopes · ODSign".
    title: (title) => titleWithCount(title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Página não encontrada: ${name}`);
        return page().catch((e) => {
            if (!arriving) throw e; // na primeira página, quem explica é o texto do HTML (app.blade.php)
            window.location.assign(arriving);
            return new Promise<DefineComponent>(() => undefined);
        });
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });
        app.config.globalProperties.route = window.route;
        app.directive('tooltip', vTooltip);
        app.use(plugin).mount(el);
    },
    progress: { color: '#2F4BE3' },
});

// Códigos por SMS pelo Firebase (lib/firebaseSms.ts): todo pedido do app avisa que o navegador sabe pedir o SMS ao
// Firebase, e o desafio que o servidor devolve (flash `firebaseSms`) dispara o pedido.
router.on('before', (event) => {
    event.detail.visit.headers = { ...event.detail.visit.headers, [FIREBASE_SMS_HEADER]: '1' };
});
router.on('flash', (event) => {
    const challenge = (event.detail.flash as { firebaseSms?: FirebaseSmsChallenge } | undefined)?.firebaseSms;
    if (challenge) void startFirebaseSms(challenge);
});

// As listas se atualizam trocando a própria página (`replace`), e a pesquisa delas espera 350 ms sem digitar. Quem já saiu para
// outra página, ou está saindo, não é puxado de volta. Uma ação da própria lista (Reenviar) não é sair dela.
let leaving = false;
const elsewhere = (url: URL) => url.pathname !== window.location.pathname;
router.on('start', ({ detail: { visit } }) => void (visit.async || (leaving = visit.method === 'get' && elsewhere(visit.url))));
router.on('finish', ({ detail: { visit } }) => void (visit.async || (leaving = false)));
router.on('before', ({ detail: { visit } }) => (visit.replace && (leaving || elsewhere(visit.url)) ? false : undefined));

// Sem internet, ou com o pedido barrado antes do app (a resposta não é uma página do Inertia): um aviso em português, no lugar
// de nada ou da página de erro de quem barrou. As atualizações de fundo (assíncronas) falham em silêncio e tentam de novo.
let asked = 0;
router.on('start', (event) => void (event.detail.visit.async || asked++));
router.on('finish', (event) => void (event.detail.visit.async || asked--));
router.on('networkError', () => {
    if (asked) toast(httpProblem(0), 'error');
    return false;
});
router.on('httpException', (event) => {
    const { status, headers, data } = event.detail.response;
    // A página de depuração do Laravel (APP_DEBUG) continua abrindo na janela do Inertia.
    if (status < 400 || headers['x-inertia'] || (status === 500 && String(data).includes('<html'))) return;
    if (asked) toast(httpProblem(status), 'error');
    return false;
});

// Favicon configurável: o do Superadmin dentro do painel (próprio ou o do app), o do app no resto.
router.on('navigate', (event) => {
    const page = event.detail.page;
    const app = (page.props as unknown as SharedProps).app;
    const inSuperadmin = /^\/superadmin(\/|\?|$)/.test(page.url);
    const href = (inSuperadmin ? app?.superadmin_favicon_url : null) ?? app?.favicon_url ?? '/favicon.svg';
    const link = document.getElementById('favicon') as HTMLLinkElement | null;
    if (link && link.getAttribute('href') !== href) {
        link.setAttribute('href', href);
        // O padrão é SVG; o enviado no Superadmin pode ser PNG ou ICO, e o navegador descobre o tipo pelo conteúdo.
        if (href.endsWith('.svg')) link.setAttribute('type', 'image/svg+xml');
        else link.removeAttribute('type');
    }
});
