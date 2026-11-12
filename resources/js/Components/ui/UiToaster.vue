<script setup lang="ts">
import { watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert, X } from '@/icons';
import { dismiss, toast, toasts } from '@/lib/toast';

const page = usePage();

// Converte flash do backend em toasts (com "Desfazer" quando o backend envia a ação de restauração).
watch(
    () => page.props.flash,
    (f) => {
        if (!f) return;
        if (f.success) {
            const undo = f.undo;
            toast(f.success, 'success', undo ? { label: undo.label, run: () => router.post(undo.url, (undo.data ?? {}) as any, { preserveScroll: true }) } : undefined);
        }
        if (f.error) toast(f.error, 'error');
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <div class="pointer-events-none fixed right-4 bottom-4 left-4 z-[60] flex max-w-md flex-col gap-2 sm:right-auto" aria-live="polite">
        <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div
                v-for="t in toasts"
                :key="t.id"
                class="pointer-events-auto flex items-start gap-3 rounded-sm border bg-white px-4 py-3 text-sm shadow-menu"
                :class="t.kind === 'error' ? 'border-danger-600' : 'border-ink-100'"
                role="status"
            >
                <CircleAlert v-if="t.kind === 'error'" :size="20" filled class="shrink-0 text-danger-600" />
                <CircleCheck v-else :size="20" filled class="shrink-0 text-success-600" />
                <p class="flex-1">{{ t.message }}</p>
                <button v-if="t.action" type="button" class="font-semibold text-accent-600 hover:underline" @click="t.action.run(); dismiss(t.id)">{{ t.action.label }}</button>
                <button type="button" class="-m-1 shrink-0 rounded-sm p-1 text-ink-700 hover:bg-ink-050 hover:text-ink-900" aria-label="Fechar" @click="dismiss(t.id)"><X :size="18" /></button>
            </div>
        </TransitionGroup>
    </div>
</template>
