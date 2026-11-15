<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import { X } from '@/icons';

const props = withDefaults(defineProps<{ title?: string; size?: 'sm' | 'md' | 'lg' | 'full'; dismissible?: boolean }>(), { size: 'md', dismissible: true });
const open = defineModel<boolean>('open', { default: false });

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.dismissible) open.value = false;
}
watch(open, (v) => (v ? window.addEventListener('keydown', onKey) : window.removeEventListener('keydown', onKey)), { immediate: true });
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-150">
            <!-- Celular: a janela sobe da base da tela (folha), com os botões ao alcance do polegar; do sm para cima, centralizada. -->
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex justify-center bg-brand-950/40"
                :class="size === 'full' ? 'items-center p-4' : 'items-end sm:items-center sm:p-4'"
                @mousedown.self="dismissible && (open = false)"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    class="flex w-full flex-col overflow-hidden bg-white shadow-modal"
                    :class="{
                        'max-h-[92dvh] rounded-t-lg sm:max-h-[92vh] sm:rounded-lg': size !== 'full',
                        'sm:max-w-md': size === 'sm',
                        'sm:max-w-xl': size === 'md',
                        'sm:max-w-3xl': size === 'lg',
                        'h-full max-h-[92vh] max-w-none rounded-none': size === 'full',
                    }"
                >
                    <header v-if="title || $slots.header" class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-4 sm:px-6">
                        <slot name="header"><h2 class="text-xl font-semibold">{{ title }}</h2></slot>
                        <button v-if="dismissible" type="button" class="-m-2 shrink-0 rounded-sm p-2 hover:bg-ink-050" aria-label="Fechar" @click="open = false"><X :size="24" /></button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-4 py-5 sm:px-6"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 border-t border-ink-100 px-4 py-3 sm:flex-row sm:flex-wrap sm:justify-end sm:gap-3 sm:px-6 sm:py-4 [&>*]:max-sm:w-full"><slot name="footer" /></footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
