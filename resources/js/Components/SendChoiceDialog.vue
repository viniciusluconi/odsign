<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { FilePlus2, Sparkles } from '@/icons';
import AiSparkIcon from '@/Components/AiSparkIcon.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { useBusyAction } from '@/composables/useBusyAction';
import { useFeature } from '@/composables/useFeature';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { toast } from '@/lib/toast';

/**
 * Janela do "Enviar documento" do menu lateral (12/12/2026), só quando o Enviar com IA aparece para a pessoa
 * (`aiSend.shown`): Enviar documento, como sempre (cria o envelope e abre Preparar), ou Enviar com IA, grátis, que pede
 * o arquivo, cria o envelope com ele e abre Preparar já lendo (o mesmo do Início). As leituras do mês acabaram: o cartão
 * da IA fica desativado com o motivo.
 */
const open = defineModel<boolean>('open', { default: false });

const page = usePage();
const { has } = useFeature();
const ai = computed(() => page.props.aiSend);
const available = computed(() => !!ai.value?.available);
const ACCEPT = computed(() => envelopeFileAccept(has('docx_conversion')));

const { run } = useBusyAction();
function sendNormal() {
    if (uploading.value) return;
    open.value = false;
    run('start', route('envelopes.store'));
}

const uploading = ref(false);
const aiInput = ref<HTMLInputElement | null>(null);
function pickAi() {
    if (!available.value || uploading.value) return;
    aiInput.value?.click();
}
function clearInput() {
    if (aiInput.value) aiInput.value.value = '';
}
// Os mesmos limites do Início e de Preparar, antes de subir (acima de 25 MB o proxy recusa o corpo com 413).
function upload(files: FileList | null | undefined) {
    const list = Array.from(files ?? []);
    if (!list.length || uploading.value) return;
    if (list.length > 10) {
        toast('Escolha até 10 arquivos para começar o envelope. Você pode adicionar os demais em Preparar.', 'error');
        return clearInput();
    }
    const tooBig = list.filter((f) => f.size > 25 * 1024 * 1024);
    if (tooBig.length) {
        tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
        return clearInput();
    }
    router.post(route('envelopes.store'), { files: list, ai: 1 }, {
        forceFormData: true,
        onStart: () => (uploading.value = true),
        onSuccess: () => (open.value = false),
        onFinish: () => {
            uploading.value = false;
            clearInput();
        },
        onError: (e) => toast((Object.values(e)[0] as string) ?? 'Não foi possível enviar o arquivo.', 'error'),
    });
}
</script>

<template>
    <UiModal v-model:open="open" title="Como você quer enviar?" :dismissible="!uploading">
        <div class="ods-choice-grid">
            <button type="button" class="ods-choice-card ods-send-choice" :aria-disabled="uploading || undefined" @click="sendNormal">
                <span class="ods-send-choice-icon" aria-hidden="true"><FilePlus2 :size="24" /></span>
                <span class="ods-choice-card-text">
                    <span class="ods-choice-card-title">Enviar documento</span>
                    <span class="ods-choice-card-detail">Você escolhe o documento e preenche quem assina, como sempre.</span>
                </span>
            </button>
            <button
                type="button"
                class="ods-choice-card ods-send-choice ods-send-choice--ai"
                :aria-disabled="!available || uploading || undefined"
                :aria-busy="uploading || undefined"
                @click="pickAi"
            >
                <AiSparkIcon :size="40" :active="uploading" />
                <span class="ods-choice-card-text">
                    <span class="ods-send-choice-head">
                        <span class="ods-choice-card-title">Enviar com IA</span>
                        <UiBadge v-if="available" tone="accent">Grátis</UiBadge>
                    </span>
                    <span class="ods-choice-card-detail">
                        <template v-if="!available && !uploading">{{ ai?.reason }}</template>
                        <template v-else>A IA lê o documento e preenche nome, CPF, celular e e-mail de quem assina. Você confere antes de enviar.</template>
                    </span>
                    <span v-if="uploading" class="ods-send-choice-note" role="status"><UiSpinner size="sm" decorative />Enviando arquivo…</span>
                    <span v-else-if="available" class="ods-send-choice-note"><Sparkles :size="16" aria-hidden="true" />Experimente agora</span>
                </span>
            </button>
        </div>
        <input ref="aiInput" type="file" class="sr-only" multiple :accept="ACCEPT" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />
    </UiModal>
</template>
