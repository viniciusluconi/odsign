<script setup lang="ts">
import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, X } from '@/icons';
import { dismiss, hold, release, toast, toasts } from '@/lib/toast';

/**
 * Avisos rápidos no canto inferior esquerdo, o snackbar do Material 3 (fundo inverso, texto 14/20, raio 4, 48 px,
 * elevação 3, a ação como botão de texto no primary claro e o X de fechar), um por layout (app, Superadmin, assinatura):
 * o `toast()` de `@/lib/toast` e o flash do servidor (`success` e `error`; Excluir é definitivo, sem "Desfazer"). O erro
 * leva o ícone de alerta antes do texto; o aviso igual substitui o anterior.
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
    <div class="ods-toaster pointer-events-none fixed right-4 left-4 z-[60] flex max-w-xl flex-col gap-2 sm:right-auto sm:min-w-80" aria-live="polite" aria-relevant="additions">
        <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200 ease-out" leave-active-class="transition duration-150 ease-in">
            <div v-for="t in toasts" :key="t.id" class="ods-snackbar" @mouseenter="hold(t.id)" @mouseleave="release(t.id)" @focusin="hold(t.id)" @focusout="release(t.id)">
                <CircleAlert v-if="t.kind === 'error'" :size="20" class="ods-snackbar-icon" aria-hidden="true" />
                <!-- A situação não fica só na cor do ícone: o erro começa com "Erro:" para o leitor de tela. -->
                <p class="ods-snackbar-text"><span v-if="t.kind === 'error'" class="sr-only">Erro: </span>{{ t.message }}</p>
                <button v-if="t.action" type="button" class="ods-button ods-button--ghost ods-hit" @click="t.action.run(); dismiss(t.id)">{{ t.action.label }}</button>
                <button type="button" class="ods-icon-button ods-hit" aria-label="Fechar o aviso" @click="dismiss(t.id)"><X :size="20" /></button>
            </div>
        </TransitionGroup>
    </div>
</template>
