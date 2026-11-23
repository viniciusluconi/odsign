<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { X } from '@/icons';

/**
 * Faixa das ações em lote, fixa no rodapé da janela enquanto há linhas marcadas: o X "Limpar seleção" (que devolve o
 * foco à caixa "marcar todos" do cabeçalho da tabela seguinte) e `label` com quantos estão marcados (anunciado pelo
 * leitor de tela), e as ações no slot (UiButton sm; a destrutiva em `secondary-danger`, com Desfazer). Reserva a própria
 * altura no fim da página (--ods-selection-height), para a faixa não cobrir a última linha. Use logo antes do
 * UiDataTable, com `v-if` na seleção. No celular o X fica com 32 px de altura (workspace.css), com a área de toque de 40
 * (ods-hit).
 */
defineProps<{ label: string }>();
const emit = defineEmits<{ clear: [] }>();
const bar = ref<HTMLElement | null>(null);
let observer: ResizeObserver | undefined;
onMounted(() => {
    const section = bar.value;
    if (!section) return;
    const reserve = () => document.documentElement.style.setProperty('--ods-selection-height', section.offsetHeight + 'px');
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
            <button type="button" class="ods-tool ods-hit" aria-label="Limpar seleção" v-tooltip="'Limpar seleção'" @click="clear"><X :size="20" /></button>
            <span aria-live="polite">{{ label }}</span>
        </div>
        <div class="ods-selection-actions"><slot /></div>
    </section>
</template>
