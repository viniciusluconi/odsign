import { defineComponent, h, type PropType } from 'vue';

/**
 * Escala única dos ícones (px). Cada tamanho tem um papel (docs/engenharia-reversa/DESIGN-SYSTEM.md, "Ícones"):
 * 16 junto de texto de 12 px (badges, metadados) · 18 junto de texto de 14 px (botão sm, abas, listas, tabelas) ·
 * 20 padrão: botão md/lg, menu lateral, campos, alertas · 24 ícone sozinho em botão de 40 px (fechar, menu, mais ações) ·
 * 28 dentro de círculo de 56 px (estado vazio) · 32/40 ilustração em cartão · 48 confirmação. Fora da escala o vue-tsc acusa.
 */
export type IconSize = 16 | 18 | 20 | 24 | 28 | 32 | 40 | 48;

/**
 * Componente de um Material Symbol (Rounded, peso 500), usado pelos ícones gerados em ./index.ts. `size` em px (padrão
 * 20); `filled` troca pelo desenho preenchido (destino ativo do menu e ícones de situação) quando o ícone tem essa
 * variante no scripts/icons/map.json ("fill"). Classes, cor (currentColor) e aria-* vão para o <svg>. Sem aria-label, o
 * ícone é decorativo (aria-hidden).
 */
export function symbol(name: string, d: string, fill?: string) {
    return defineComponent({
        name: `Symbol_${name}`,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
            filled: { type: Boolean, default: false },
        },
        setup(props, { attrs }) {
            return () =>
                h(
                    'svg',
                    {
                        xmlns: 'http://www.w3.org/2000/svg',
                        viewBox: '0 -960 960 960',
                        width: props.size,
                        height: props.size,
                        fill: 'currentColor',
                        'data-symbol': props.filled && fill ? `${name}-fill` : name,
                        ...(attrs['aria-label'] || attrs['aria-labelledby'] ? { role: 'img' } : { 'aria-hidden': 'true', focusable: 'false' }),
                    },
                    [h('path', { d: props.filled && fill ? fill : d })],
                );
        },
    });
}
