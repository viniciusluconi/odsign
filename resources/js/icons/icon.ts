import { defineComponent, h, type PropType } from 'vue';

export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

/** O corpo do SVG vem exclusivamente do catálogo gerado na compilação. */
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
                ...(attrs['aria-label'] || attrs['aria-labelledby'] ? { role: 'img' } : { 'aria-hidden': 'true' }),
                innerHTML: svg,
            });
        },
    });
}
