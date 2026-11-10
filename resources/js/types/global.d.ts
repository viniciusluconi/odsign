import type { PageProps as InertiaPageProps } from '@inertiajs/core';
import type { SharedProps } from './index';
import type { vTooltip } from '@/lib/tooltip';

type RouteFn = (name?: string, params?: unknown, absolute?: boolean) => string;

declare global {
    interface Window {
        route: RouteFn;
    }
    const route: RouteFn;
}

declare module 'vue' {
    interface ComponentCustomProperties {
        route: RouteFn;
    }
    interface GlobalDirectives {
        vTooltip: typeof vTooltip;
    }
}

declare module '@inertiajs/core' {
    interface PageProps extends InertiaPageProps, SharedProps {}
}

export {};
