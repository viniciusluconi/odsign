<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { preferences } from '@/lib/cli/preferences';
import { schemeOf } from '@/lib/cli/themes';
import { useCli, type Question } from '@/lib/cli/workspace';

/** As perguntas da CLI, uma de cada vez: [Cancelar] e as respostas, com a principal por último. */
const { questions, focus, fail } = useCli();
const formId = useId();
const current = ref<Question>();
const busy = ref(-1);
const value = ref('');
/** A recusa do servidor a um campo fica embaixo dele; a das outras perguntas, no aviso rápido. */
const problem = ref('');
const scheme = computed(() => schemeOf(preferences.scheme));
const open = computed({ get: () => questions.length > 0, set: (v) => !v && busy.value < 0 && close(true) });
// A janela se apaga aos poucos, ainda com a pergunta que foi respondida.
watch(() => questions[0], (q) => q && ((current.value = q), (value.value = q.field?.value ?? '')), { immediate: true });
watch([value, open], () => (problem.value = ''));

function close(canceled = false) {
    const question = questions.shift();
    if (canceled) question?.canceled?.();
    // Sem outra pergunta nem janela aberta, o teclado volta ao terminal; o que se fez no painel lateral continua nele.
    const terminal = !canceled && question?.terminal;
    setTimeout(() => document.querySelectorAll('[role="dialog"][aria-modal="true"]').length < 2 && (terminal || !document.activeElement?.closest('.ods-cli-side')) && focus(), 200);
}
async function answer(index: number) {
    const question = questions[0];
    if (!question || busy.value >= 0 || (question.field && !value.value.trim())) return;
    busy.value = index;
    try {
        await question.answers[index].run(value.value.trim());
        busy.value = -1;
        close();
    } catch (e) {
        busy.value = -1;
        if (question.field && e instanceof Error) problem.value = e.message;
        else fail(e);
    }
}
</script>

<template>
    <UiModal v-model:open="open" :title="current?.title" size="sm" :dismissible="busy < 0">
        <template v-if="current">
            <div v-if="current.body" class="ods-modal-text space-y-2"><p v-for="p in current.body" :key="p">{{ p }}</p></div>
            <pre v-if="current.quote" tabindex="0" role="region" aria-label="Texto" class="ods-cli-sample ods-cli-quote" :style="{ background: scheme.background, color: scheme.foreground }">{{ current.quote }}</pre>
            <form v-if="current.field" :id="formId" :class="{ 'mt-6': current.body || current.quote }" @submit.prevent="answer(current.answers.length - 1)">
                <UiTextarea v-if="current.field.rows" v-model="value" :label="current.field.label" :help="current.field.help" :error="problem" :rows="current.field.rows" autofocus spellcheck="false" />
                <UiInput v-else v-model="value" :label="current.field.label" :help="current.field.help" :error="problem" maxlength="255" autofocus autocomplete="off" spellcheck="false" />
            </form>
        </template>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy >= 0" @click="open = false">Cancelar</UiButton>
            <UiButton
                v-for="(a, i) in current?.answers ?? []"
                :key="a.label"
                :variant="i < current!.answers.length - 1 ? 'secondary' : a.danger ? 'danger' : 'primary'"
                :type="current!.field && i === current!.answers.length - 1 ? 'submit' : 'button'"
                :form="current!.field && i === current!.answers.length - 1 ? formId : undefined"
                :loading="busy === i"
                :disabled="busy >= 0 || (!!current!.field && !value.trim())"
                @click="!(current!.field && i === current!.answers.length - 1) && answer(i)"
            >{{ a.label }}</UiButton>
        </template>
    </UiModal>
</template>
