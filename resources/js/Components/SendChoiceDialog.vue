<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { FilePlus2, FileText, WhatsApp } from '@/icons';
import AiSparkIcon from '@/Components/AiSparkIcon.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useBusyAction } from '@/composables/useBusyAction';
import { useFeature } from '@/composables/useFeature';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { toast } from '@/lib/toast';
import type { SendMode } from '@/types';

/**
 * Janela do "Enviar documento" do menu lateral (12/12/2026): duas escolhas separadas. Como a pessoa assina, um cartão por
 * canal (Envio padrão, pelo link pessoal; Assinar pelo WhatsApp, tudo no chat pelo Flow) e, dentro de cada cartão, quem
 * preenche os dados (interruptor Preencher com IA, o envio com IA de sempre: pede o arquivo, cria o envelope com ele e
 * abre Preparar já lendo). A janela abre no último cartão e com a última posição do interruptor de cada um (guardados no
 * servidor ao continuar, `SendModes`). Um canal novo é mais uma entrada em CARDS e em `SendModes::MODES`.
 * `files` (12/12/2026): os arquivos já escolhidos no Início (arrastados ou pelo "escolher no computador"); com eles,
 * Continuar cria o envelope com os arquivos, com ou sem a IA, sem pedir o arquivo de novo.
 */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{ files?: File[] | null }>();
const chosen = computed(() => props.files ?? []);

const page = usePage();
const { has, locked } = useFeature();
const state = computed(() => page.props.sendModes);
const ai = computed(() => state.value?.ai ?? null);
const aiShown = computed(() => !!ai.value?.shown);
const aiAvailable = computed(() => !!ai.value?.available);

interface Card {
    key: SendMode;
    title: string;
    detail: string;
    /** Regras do canal, numa linha curta embaixo. */
    rules?: string;
    icon: Component;
    /** Funcionalidade do canal (cadeado com o plano quando fora dele). */
    feature?: string;
    /** Um arquivo só (a assinatura pelo WhatsApp leva um documento). */
    single?: boolean;
}
const CARDS: Card[] = [
    { key: 'link', title: 'Envio padrão', detail: 'Cada pessoa recebe o link pessoal e assina na página, como sempre.', icon: FilePlus2 },
    {
        key: 'whatsapp',
        title: 'Assinar pelo WhatsApp',
        detail: 'A pessoa assina tudo no chat do WhatsApp, pelo Flow, sem abrir página.',
        rules: 'Um documento só e CPF obrigatório de quem assina.',
        icon: WhatsApp,
        feature: 'whatsapp_signing',
        single: true,
    },
];

const capitalize = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);
const cards = computed(() =>
    CARDS.map((c) => {
        const mode = state.value?.modes.find((m) => m.key === c.key);
        const plan = c.feature ? locked(c.feature) : null;
        // Arquivos já escolhidos: o canal de um documento só não serve para mais de um.
        const tooMany = !!c.single && chosen.value.length > 1;
        const available = !!mode?.available && !tooMany;
        const reason = tooMany && mode?.available ? `Um documento só: você escolheu ${chosen.value.length} arquivos.` : plan ? `No plano ${plan}.` : capitalize(mode?.reason ?? 'Indisponível no momento.');
        return { ...c, available, reason: available ? null : reason };
    }),
);

const selected = ref<SendMode>('link');
const aiOn = ref<Record<string, boolean>>({});
watch(
    open,
    (v) => {
        if (!v || !state.value) return;
        const last = state.value.last;
        selected.value = cards.value.find((c) => c.key === last.mode && c.available)?.key ?? 'link';
        aiOn.value = { ...last.ai };
    },
    { immediate: true },
);
const current = computed(() => cards.value.find((c) => c.key === selected.value)!);
const useAi = computed(() => aiShown.value && aiAvailable.value && !!aiOn.value[selected.value]);

function pick(c: (typeof cards.value)[number]) {
    if (!c.available || busy.value) return;
    selected.value = c.key;
}
function toggleAi(c: (typeof cards.value)[number], on: boolean) {
    aiOn.value = { ...aiOn.value, [c.key]: on };
    pick(c);
}

const ACCEPT = computed(() => envelopeFileAccept(has('docx_conversion')));
const { run } = useBusyAction();
const uploading = ref(false);
const busy = computed(() => uploading.value);
const fileInput = ref<HTMLInputElement | null>(null);

/** Continuar: com os arquivos do Início, cria o envelope com eles; sem IA, cria o envelope e abre Preparar; com IA, pede o arquivo antes. */
function proceed() {
    if (busy.value || !current.value.available) return;
    if (chosen.value.length) return upload(chosen.value, useAi.value);
    if (useAi.value) return fileInput.value?.click();
    open.value = false;
    run('start', route('envelopes.store'), { mode: selected.value, ai: 0 });
}
function clearInput() {
    if (fileInput.value) fileInput.value.value = '';
}
// Os mesmos limites do Início e de Preparar, antes de subir (acima de 25 MB o proxy recusa o corpo com 413).
function upload(files: FileList | File[] | null | undefined, ai = true) {
    const list = Array.from(files ?? []);
    if (!list.length || busy.value) return;
    if (current.value.single && list.length > 1) {
        toast('A assinatura pelo WhatsApp aceita um documento só. Escolha um arquivo.', 'error');
        return clearInput();
    }
    if (list.length > 10) {
        toast('Escolha até 10 arquivos para começar o envelope. Você pode adicionar os demais em Preparar.', 'error');
        return clearInput();
    }
    const tooBig = list.filter((f) => f.size > 25 * 1024 * 1024);
    if (tooBig.length) {
        tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
        return clearInput();
    }
    router.post(route('envelopes.store'), { files: list, ai: ai ? 1 : 0, mode: selected.value }, {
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
    <UiModal v-model:open="open" title="Como a pessoa vai assinar?" size="lg" :dismissible="!busy">
        <p v-if="chosen.length" class="ods-send-choice-files">
            <FileText :size="20" aria-hidden="true" />
            <span class="min-w-0 truncate" v-tooltip.truncated="chosen.map((f) => f.name).join(', ')">{{ chosen.length === 1 ? chosen[0].name : `${chosen.length} arquivos: ${chosen.map((f) => f.name).join(', ')}` }}</span>
        </p>
        <div class="ods-choice-grid" role="radiogroup" aria-label="Como a pessoa vai assinar">
            <div
                v-for="c in cards"
                :key="c.key"
                class="ods-choice-card ods-send-choice"
                :data-selected="selected === c.key && c.available ? 'true' : undefined"
                :data-disabled="!c.available ? 'true' : undefined"
                @click="pick(c)"
            >
                <button
                    type="button"
                    role="radio"
                    class="ods-send-choice-pick"
                    :aria-checked="selected === c.key && c.available"
                    :aria-disabled="!c.available || busy || undefined"
                    :aria-describedby="`send-${c.key}-detail`"
                    @click.stop="pick(c)"
                >
                    <span class="ods-send-choice-icon" aria-hidden="true"><component :is="c.icon" :size="24" /></span>
                    <span class="ods-choice-card-title">{{ c.title }}</span>
                </button>
                <span :id="`send-${c.key}-detail`" class="ods-choice-card-detail">
                    {{ c.detail }}
                    <span v-if="c.rules" class="ods-send-choice-rules">{{ c.rules }}</span>
                    <span v-if="!c.available" class="ods-send-choice-off">{{ c.reason }}</span>
                </span>
                <div v-if="aiShown && c.available" class="ods-send-choice-ai" @click.stop>
                    <UiTooltip :text="aiAvailable ? null : ai?.reason ?? null" class="w-full">
                        <UiSwitch
                            :model-value="aiAvailable && !!aiOn[c.key]"
                            :disabled="!aiAvailable || busy"
                            description="A IA lê o documento e preenche quem assina. Você confere antes de enviar."
                            @update:model-value="(v) => toggleAi(c, !!v)"
                        >
                            <span class="ods-send-choice-head">
                                <AiSparkIcon :size="20" :active="uploading && selected === c.key" />Preencher com IA
                                <UiBadge v-if="aiAvailable" tone="accent">Grátis</UiBadge>
                            </span>
                        </UiSwitch>
                    </UiTooltip>
                </div>
            </div>
        </div>
        <input
            ref="fileInput"
            type="file"
            class="sr-only"
            :multiple="!current.single"
            :accept="ACCEPT"
            tabindex="-1"
            aria-hidden="true"
            @change="upload(($event.target as HTMLInputElement).files)"
        />
        <template #footer>
            <span v-if="uploading" class="ods-send-choice-status" role="status"><UiSpinner size="sm" decorative />Enviando arquivo…</span>
            <UiButton variant="ghost" :disabled="busy" @click="open = false">Cancelar</UiButton>
            <UiButton :disabled="busy || !current.available" @click="proceed">{{ useAi && !chosen.length ? (current.single ? 'Escolher o documento' : 'Escolher os documentos') : 'Continuar' }}</UiButton>
        </template>
    </UiModal>
</template>
