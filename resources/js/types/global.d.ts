import type { PageProps as InertiaPageProps } from '@inertiajs/core';
import type { SharedProps } from './index';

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
}

declare module '@inertiajs/core' {
    interface PageProps extends InertiaPageProps, SharedProps {}
}

export {};
