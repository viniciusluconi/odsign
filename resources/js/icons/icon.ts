import { defineComponent, h, type PropType } from 'vue';

export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

/**
 * O corpo do SVG vem exclusivamente do catálogo gerado na compilação: Fluent UI System Icons na grade de 20 × 20 (o
 * padrão do Windows 11) e, nas marcas que o Fluent não tem, o desenho original de 16 × 16 (`grid`).
 */
export function icon(name: string, svg: string, grid: 16 | 20 = 20) {
    return defineComponent({
        name: `FluentIcon_${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
        },
        setup(props, { attrs }) {
            return () => h('svg', {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: `0 0 ${grid} ${grid}`,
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
