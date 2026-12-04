<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { X } from '@/icons';

/**
 * Barra de seleção do Material 3 (surface, raio 12, elevação 2), fixa e flutuando acima da base da janela enquanto há
 * linhas marcadas: o botão de ícone X "Limpar seleção" (que devolve o foco à caixa "marcar todos" do cabeçalho da tabela
 * seguinte) e `label` com quantos estão marcados (anunciado pelo leitor de tela), e as ações no slot (UiButton sm de
 * texto ou contornado; a destrutiva em `secondary-danger`). Reserva a própria altura, com o respiro de baixo, no fim da
 * página (--ods-selection-height), para a barra não cobrir a última linha nem os avisos rápidos. Use logo antes do
 * UiDataTable, com `v-if` na seleção.
 */
defineProps<{ label: string }>();
const emit = defineEmits<{ clear: [] }>();
const bar = ref<HTMLElement | null>(null);
let observer: ResizeObserver | undefined;
onMounted(() => {
    const section = bar.value;
    if (!section) return;
    // A altura da barra mais os 16 px que ela flutua acima da base da janela.
    const reserve = () => document.documentElement.style.setProperty('--ods-selection-height', section.offsetHeight + 16 + 'px');
    reserve();
    observer = new ResizeObserver(reserve);
    observer.observe(section);
});
onBeforeUnmount(() => {
    observer?.disconnect();
    document.documentElement.style.removeProperty('--ods-selection-height');
});
async function clear() {
    const checkbox = bar.value?.nextElementSibling?.querySelector<HTMLInputElement>('thead input[type="checkbox"]');
    emit('clear');
    await nextTick();
    checkbox?.focus({ preventScroll: true });
}
</script>

<template>
    <section ref="bar" class="ods-bulk-bar" aria-label="Ações em lote">
        <div class="ods-selection-count">
            <button v-tooltip="'Limpar seleção'" type="button" class="ods-icon-button" aria-label="Limpar seleção" @click="clear"><X :size="24" /></button>
            <span aria-live="polite">{{ label }}</span>
        </div>
        <div class="ods-selection-actions"><slot /></div>
    </section>
</template>
