import { computed, defineComponent, h, type Component, type PropType } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { IconSize } from '@/icons/icon';
import { useSidebar } from '@/composables/useSidebar';
import UiCount from '@/Components/ui/UiCount.vue';

/**
 * Ícone do item Atendimento do menu do Superadmin com as conversas aguardando a equipe (prop compartilhada
 * support_waiting, calculada só para quem tem o módulo superadmin.support). Com os nomes, o número (UiCount, o mesmo
 * contador do "Aguardando você" do menu do app) vai para o fim da linha: fica fora do ícone e o `order-last` o leva para
 * depois do rótulo, no flex do link. No menu recolhido, o ponto accent-600 sobre o ícone, como no app. As classes que o
 * menu passa ao ícone (shrink-0) ficam no ícone. O mesmo ícone devolve sempre o mesmo componente (o menu é recalculado a
 * cada navegação e um componente novo seria montado de novo).
 */
const cache = new WeakMap<Component, Component>();
export function withSupportWaiting(icon: Component): Component {
    const known = cache.get(icon);
    if (known) return known;
    const component = defineComponent({
        name: 'SupportNavIcon',
        inheritAttrs: false,
        props: {
            size: { type: Number as PropType<IconSize>, default: 20 },
        },
        setup(props, { attrs }) {
            const page = usePage();
            const { mini } = useSidebar();
            const waiting = computed(() => Number(page.props.support_waiting ?? 0));
            return () => {
                const n = waiting.value;
                const label = n === 1 ? '1 conversa aguardando a equipe' : `${n} conversas aguardando a equipe`;
                return [
                    h('span', { ...attrs, class: ['relative inline-flex', attrs.class] }, [
                        h(icon, { size: props.size }),
                        n > 0 && mini.value ? h('span', { class: 'absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-accent-600', 'aria-hidden': 'true' }) : null,
                        n > 0 ? h('span', { class: 'sr-only' }, `${label}: `) : null,
                    ]),
                    n > 0 && !mini.value ? h(UiCount, { value: n, max: 99, class: 'order-last ml-auto', 'aria-hidden': 'true' }) : null,
                ];
            };
        },
    });
    cache.set(icon, component);
    return component;
}
