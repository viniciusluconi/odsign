import { defineComponent, h, useId, type PropType, type VNode } from 'vue';

/**
 * Escala única dos ícones (px). Cada tamanho tem um papel (docs/design-system.md, "Ícones"):
 * 16 junto de texto de 12 px (badges, metadados) · 18 junto de texto de 14 px (botão sm, abas, listas, tabelas) ·
 * 20 padrão: botão md/lg, menu lateral, campos, alertas · 24 ícone sozinho em botão de 40 px (fechar, menu, mais ações) ·
 * 28 dentro de círculo de 56 px (estado vazio) · 32/40 ilustração em cartão · 48 confirmação. Fora da escala o vue-tsc acusa.
 */
export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

/**
 * Traço na tela (px) de cada tamanho, óptico (docs/design-system.md, "Ícones"): o desenho do Hugeicons tem 1,5 na grade
 * de 24, o que dá 1 px num ícone de 16 e 1,25 px num de 20, mais fino que o texto ao lado (rótulos de 12 a 16 px). Até
 * 20 px o traço acompanha o dos rótulos; daí para cima cresce menos que o ícone, para as ilustrações não pesarem.
 */
export const ICON_STROKE: Record<IconSize, number> = { 16: 1.25, 18: 1.35, 20: 1.5, 24: 1.6, 28: 1.75, 32: 2, 40: 2.25, 48: 2.5 };

type Tag = 'path' | 'circle' | 'rect' | 'ellipse';
type Attrs = Readonly<Record<string, string | number>>;
/** Elemento do desenho (grade de 24): o `d` de um caminho com o traço padrão, ou [tag, atributos do SVG]. */
export type IconElement = string | readonly [Tag, Attrs];
/** Versão cheia: índices dos elementos que viram forma cheia e, se houver, dos que ficam só de traço. */
export type IconFill = readonly [solid: readonly number[], keep?: readonly number[]];

const SVG = 'http://www.w3.org/2000/svg';

/**
 * Componente de um ícone do Hugeicons (Stroke Rounded), usado pelos ícones gerados em ./index.ts. `size` em px (padrão
 * 20), com o traço de ICON_STROKE; `filled` troca pela versão cheia (destino ativo do menu e ícones de situação) quando o
 * ícone tem essa variante no scripts/icons/map.json ("fill"): as formas indicadas ficam cheias e o resto do desenho é
 * recortado delas (máscara), como no estilo Solid do Hugeicons. Classes, cor (currentColor) e aria-* vão para o <svg>.
 * Sem aria-label, o ícone é decorativo (aria-hidden).
 */
export function icon(name: string, elements: readonly IconElement[], fill?: IconFill) {
    return defineComponent({
        name: `Icon${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
            filled: { type: Boolean, default: false },
        },
        setup(props, { attrs }) {
            const mask = `icone-${useId().replace(/[^\w-]/g, '-')}`;
            return () => {
                const size = props.size;
                // Fator sobre o traço do desenho (1,5 na grade de 24) para chegar ao traço em px da escala.
                const k = (((ICON_STROKE[size] ?? size / 16) / size) * 24) / 1.5;
                const draw = (e: IconElement, over?: Attrs): VNode => {
                    const [tag, a]: readonly [Tag, Attrs] = typeof e === 'string' ? ['path', { d: e }] : e;
                    const w = a['stroke-width'];
                    return h(tag, w === undefined ? { ...a, ...over } : { ...a, 'stroke-width': Number(w) * k, ...over });
                };
                let children: VNode[];
                if (props.filled && fill) {
                    const [solid, keep = []] = fill;
                    const cut = elements.filter((_, i) => !solid.includes(i) && !keep.includes(i));
                    children = [
                        h('mask', { id: mask, maskUnits: 'userSpaceOnUse', x: -2, y: -2, width: 28, height: 28 }, [
                            h('rect', { x: -2, y: -2, width: 28, height: 28, fill: '#fff', stroke: 'none' }),
                            ...cut.map((e) => {
                                const a = typeof e === 'string' ? {} : e[1];
                                return draw(e, a.stroke === 'none' ? { fill: '#000' } : a.fill ? { stroke: '#000', fill: '#000' } : { stroke: '#000' });
                            }),
                        ]),
                        h('g', { mask: `url(#${mask})` }, solid.map((i) => draw(elements[i], { fill: 'currentColor' }))),
                        ...keep.map((i) => draw(elements[i])),
                    ];
                } else {
                    children = elements.map((e) => draw(e));
                }
                return h(
                    'svg',
                    {
                        xmlns: SVG,
                        viewBox: '0 0 24 24',
                        width: size,
                        height: size,
                        fill: 'none',
                        stroke: 'currentColor',
                        'stroke-width': 1.5 * k,
                        'stroke-linecap': 'round',
                        'stroke-linejoin': 'round',
                        'data-icon': props.filled && fill ? `${name}-cheio` : name,
                        ...(attrs['aria-label'] || attrs['aria-labelledby'] ? { role: 'img' } : { 'aria-hidden': 'true', focusable: 'false' }),
                    },
                    children,
                );
            };
        },
    });
}
