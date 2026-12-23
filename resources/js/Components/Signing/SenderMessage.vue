<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';

/** Mensagem de quem enviou, no topo da assinatura: a que passa de 6 linhas aparece recolhida, para o documento ficar perto. */
defineProps<{ text: string }>();
const message = ref<HTMLElement | null>(null);
const whole = ref(false);
/** Tem linha escondida: muda ao girar o aparelho e com o zoom. */
const cut = ref(false);
const observer = new ResizeObserver(() => (cut.value = !!message.value && message.value.scrollHeight > message.value.clientHeight + 1));
onMounted(() => observer.observe(message.value!));
onBeforeUnmount(() => observer.disconnect());
async function show() {
    whole.value = true;
    await nextTick();
    message.value?.focus({ preventScroll: true });
}
</script>

<template>
    <div class="mt-3 border-l-2 border-outline-control pl-3 text-sm">
        <p ref="message" tabindex="-1" class="whitespace-pre-line text-on-surface-variant outline-none" :class="{ 'line-clamp-6': !whole }">{{ text }}</p>
        <UiButton v-if="cut && !whole" variant="link" class="mt-1" @click="show">Ver mensagem inteira</UiButton>
    </div>
</template>
