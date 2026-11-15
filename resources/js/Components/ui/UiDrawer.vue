<script setup lang="ts">
import { X } from '@/icons';

defineProps<{ title?: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-150">
            <div v-if="open" class="fixed inset-0 z-40 bg-brand-950/30" @mousedown.self="open = false" @keydown.esc="open = false">
                <aside role="dialog" aria-modal="true" :aria-label="title" class="absolute top-0 right-0 flex h-full w-full flex-col bg-white shadow-modal" :class="wide ? 'max-w-[640px]' : 'max-w-[480px]'">
                    <header class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-4 sm:px-6">
                        <h2 class="text-xl font-semibold">{{ title }}</h2>
                        <button type="button" class="-m-2 shrink-0 rounded-sm p-2 hover:bg-ink-050" aria-label="Fechar" @click="open = false"><X :size="24" /></button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-4 py-5 sm:px-6"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 border-t border-ink-100 px-4 py-3 sm:flex-row sm:flex-wrap sm:justify-end sm:gap-3 sm:px-6 sm:py-4 [&>*]:max-sm:w-full"><slot name="footer" /></footer>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>
