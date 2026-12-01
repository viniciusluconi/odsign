/* eslint-disable vue/one-component-per-file -- fábricas de ícones: cada chamada gera um componente. */
import { defineComponent, h, type Component, type PropType } from 'vue';

export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

const a11y = (attrs: Record<string, unknown>) =>
    attrs['aria-label'] || attrs['aria-labelledby'] ? { role: 'img' } : { 'aria-hidden': 'true' };

/** Ícone das telas: o componente do Lucide (preset shadcn-vue) na escala IconSize. */
export function lucide(name: string, component: Component) {
    return defineComponent({
        name: `Icon_${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
        },
        setup(props, { attrs }) {
            return () => h(component, {
                size: props.size,
                'data-icon': name,
                focusable: 'false',
                ...a11y(attrs),
            });
        },
    });
}

/** Marca (Bootstrap Icons): o corpo do SVG vem exclusivamente do catálogo gerado na compilação. */
export function icon(name: string, svg: string) {
    return defineComponent({
        name: `BootstrapIcon_${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
        },
        setup(props, { attrs }) {
            return () => h('svg', {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 0 16 16',
                width: props.size,
                height: props.size,
                fill: 'currentColor',
                'data-icon': name,
                focusable: 'false',
                ...a11y(attrs),
                innerHTML: svg,
            });
        },
    });
}
