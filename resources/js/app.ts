import '../css/app.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import type { SharedProps } from '@/types';
import { vTooltip } from '@/lib/tooltip';
import { titleWithCount } from '@/lib/notifications';

const appName = document.title || 'OdSign';

createInertiaApp({
    // Com notificações novas, o título da aba leva o contador do sino: "(3) Envelopes · ODSign".
    title: (title) => titleWithCount(title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Página não encontrada: ${name}`);
        return page();
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });
        app.config.globalProperties.route = window.route;
        app.directive('tooltip', vTooltip);
        app.use(plugin).mount(el);
    },
    progress: { color: '#2F4BE3' },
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
