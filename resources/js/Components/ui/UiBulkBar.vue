<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { X } from '@/icons';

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
            <button type="button" class="ods-tool" aria-label="Limpar seleção" v-tooltip="'Limpar seleção'" @click="clear"><X :size="20" /></button>
            <span aria-live="polite">{{ label }}</span>
        </div>
        <div class="ods-selection-actions"><slot /></div>
    </section>
</template>
