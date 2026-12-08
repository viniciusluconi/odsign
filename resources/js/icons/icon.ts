/* eslint-disable vue/one-component-per-file -- fábricas de ícones: cada chamada gera um componente. */
import { defineComponent, h, type PropType } from 'vue';

/** Escala dos ícones (Material 3): 24 nos botões só de ícone e nas barras, 20 ao lado do texto 14/20 (menus, listas, avisos, busca e menu lateral), 18 nos botões, 16 em texto, 48 no estado vazio. */
export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

const a11y = (attrs: Record<string, unknown>) =>
    attrs['aria-label'] || attrs['aria-labelledby'] ? { role: 'img' } : { 'aria-hidden': 'true' };

/** Tamanho óptico usado para cada tamanho desenhado (o eixo opsz da fonte dos Material Symbols). O 48 só existe nos ícones de map.grandes; nos outros, o 24. */
const optical = (size: number) => (size <= 20 ? 20 : size < 40 ? 24 : 48);

/** Material Symbol Outlined (FILL 0, wght 400, GRAD 0), com o desenho do tamanho óptico mais próximo. */
export function material(name: string, paths: Record<number, string>) {
    return defineComponent({
        name: `Symbol_${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
        },
        setup(props, { attrs }) {
            return () => h('svg', {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 -960 960 960',
                width: props.size,
                height: props.size,
                fill: 'currentColor',
                'data-icon': name,
                focusable: 'false',
                ...a11y(attrs),
            }, [h('path', { d: paths[optical(props.size)] ?? paths[24] })]);
        },
    });
}

/** Marca (Bootstrap Icons): o corpo do SVG vem exclusivamente do catálogo gerado na compilação. */
export function brand(name: string, svg: string) {
    return defineComponent({
        name: `Brand_${name}`,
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
