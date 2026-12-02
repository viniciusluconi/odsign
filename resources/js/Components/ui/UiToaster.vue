<script setup lang="ts">
import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert, Info, X } from '@/icons';
import { dismiss, hold, release, toast, toasts } from '@/lib/toast';

/**
 * Avisos rápidos (toasts) no canto inferior esquerdo, um por layout (app, Superadmin, assinatura): o `toast()` de
 * `@/lib/toast` e o flash do servidor (`success` e `error`; Excluir é definitivo, sem "Desfazer"). Sucesso com o
 * ícone em success, informação em info e erro com a borda e o ícone em danger; o toast igual substitui o anterior.
 * Fica acima das barras fixas de baixo (ações em lote, Assinar, fluxo de Preparar no celular): `.ods-toaster` (app.css).
 */
const page = usePage();

// Converte o flash do backend em toasts.
watch(
    () => page.props.flash,
    (f) => {
        if (!f) return;
        if (f.success) toast(f.success, 'success');
        if (f.error) toast(f.error, 'error');
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <!-- Uma região viva só (os avisos dentro dela sem role próprio: a região dentro de outra fazia o leitor de tela ler duas
         vezes). O aviso não some enquanto o mouse ou o foco estão nele (hold/release). -->
    <div class="ods-toaster pointer-events-none fixed right-4 left-4 z-[60] flex max-w-md flex-col gap-2 sm:right-auto" aria-live="polite" aria-relevant="additions">
        <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div
                v-for="t in toasts"
                :key="t.id"
                class="pointer-events-auto flex items-start gap-3 rounded-2xl border bg-popover px-4 py-3 text-sm text-popover-foreground shadow-menu"
                :class="t.kind === 'error' ? 'border-destructive/40 text-destructive' : 'border-border'"
                @mouseenter="hold(t.id)"
                @mouseleave="release(t.id)"
                @focusin="hold(t.id)"
                @focusout="release(t.id)"
            >
                <CircleAlert v-if="t.kind === 'error'" :size="20" class="shrink-0 text-danger-600" />
                <Info v-else-if="t.kind === 'info'" :size="20" class="shrink-0 text-info-600" />
                <CircleCheck v-else :size="20" class="shrink-0 text-success-600" />
                <!-- A situação não fica só na cor do ícone: o erro começa com "Erro:" para o leitor de tela. -->
                <p class="flex-1"><span v-if="t.kind === 'error'" class="sr-only">Erro: </span>{{ t.message }}</p>
                <button v-if="t.action" type="button" class="ods-hit font-semibold text-accent-600 hover:underline" @click="t.action.run(); dismiss(t.id)">{{ t.action.label }}</button>
                <button type="button" class="ods-hit -m-1 shrink-0 rounded-full p-1 text-ink-700 hover:bg-muted hover:text-foreground" aria-label="Fechar o aviso" @click="dismiss(t.id)"><X :size="18" /></button>
            </div>
        </TransitionGroup>
    </div>
</template>
