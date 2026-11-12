<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { FileText, SendHorizontal } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http, HttpError } from '@/lib/http';
import WaPreview from './WaPreview.vue';
import type { WaChatDetail, WaChatTemplate, WaChatThread, WaPreviewData } from './types';

/**
 * Modelo aprovado pela Meta enviado pela equipe: começa a conversa com um número ou contato e retoma o atendimento
 * depois da janela de 24 h (fora dela só sai modelo). Os campos de cada parâmetro já vêm com o que se sabe da pessoa
 * (nome, empresa, plano) e a prévia mostra a mensagem como ela vai chegar. Cada modelo é cobrado pela Meta.
 */
const props = defineProps<{ conversation: WaChatDetail }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ sent: [WaChatThread] }>();

const templates = ref<WaChatTemplate[]>([]);
const loading = ref(false);
const chosen = ref<number | null>(null);
const values = ref<Record<string, string>>({});
const sending = ref(false);
const error = ref<string | null>(null);

const template = computed(() => templates.value.find((t) => t.id === chosen.value) ?? null);
const options = computed(() => templates.value.map((t) => ({ value: t.id, label: `${t.name} · ${t.language}` })));

watch(open, async (v) => {
    if (!v) return;
    error.value = null;
    loading.value = true;
    try {
        templates.value = (await http<{ templates: WaChatTemplate[] }>(route('superadmin.whatsapp.chat.templates', props.conversation.id))).templates;
        chosen.value = (templates.value.find((t) => !t.blocked) ?? templates.value[0])?.id ?? null;
    } catch (e) {
        error.value = e instanceof HttpError ? e.message : 'Não foi possível carregar os modelos.';
    } finally {
        loading.value = false;
    }
});
watch(template, (t) => (values.value = Object.fromEntries((t?.fields ?? []).map((f) => [f.key, f.value]))));

/** Prévia com o que a equipe digitou no lugar de cada {{…}} (o campo vazio mostra o nome dele). */
const preview = computed<WaPreviewData | null>(() => {
    const t = template.value;
    if (!t) return null;
    const fill = (text: string | null, component: 'header' | 'body') =>
        text === null
            ? null
            : text.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (whole, name: string) => {
                  const f = t.fields.find((x) => x.component === component && x.name === name);
                  return f ? values.value[f.key]?.trim() || `[${f.label}]` : whole;
              });
    return { ...t.preview, header: fill(t.preview.header, 'header'), body: fill(t.preview.body, 'body') ?? '' };
});
const missing = computed(() => (template.value?.fields ?? []).filter((f) => !values.value[f.key]?.trim()).length);

async function send() {
    const t = template.value;
    if (!t || t.blocked || missing.value || sending.value) return;
    sending.value = true;
    error.value = null;
    try {
        const data = await http<WaChatThread>(route('superadmin.whatsapp.chat.template', props.conversation.id), 'POST', { template_id: t.id, values: t.fields.map((f) => ({ key: f.key, value: values.value[f.key] ?? '' })) });
        emit('sent', data);
        open.value = false;
    } catch (e) {
        error.value = e instanceof HttpError ? e.message : 'Não foi possível enviar o modelo. Tente de novo.';
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <UiDrawer v-model:open="open" title="Enviar modelo" wide>
        <p class="text-sm text-ink-700">
            Para {{ conversation.title }} ({{ conversation.phone }}). Mensagem aprovada pela Meta: é o que começa uma conversa e o que sai depois da janela de 24 h. Cada envio é cobrado pela Meta e não conta na cota das contas.
        </p>
        <div v-if="loading" class="flex justify-center py-12"><UiSpinner /></div>
        <UiEmptyState v-else-if="!templates.length && !error" class="mt-6" title="Nenhum modelo aprovado" description="Crie um modelo de utilidade ou marketing na aba Modelos e aguarde a aprovação da Meta.">
            <template #icon><FileText :size="28" /></template>
        </UiEmptyState>
        <div v-else-if="template" class="mt-5 space-y-5">
            <div>
                <UiSelect id="wa-template" v-model="chosen" label="Modelo" :options="options" />
                <p class="mt-2 flex flex-wrap items-center gap-2">
                    <UiBadge :tone="template.category === 'MARKETING' ? 'warning' : 'info'">{{ template.category_label }}</UiBadge>
                    <span class="text-xs text-ink-700">{{ template.language }}</span>
                </p>
            </div>
            <UiAlert v-if="template.blocked" tone="warning">{{ template.blocked }}</UiAlert>
            <div v-if="template.fields.length" class="space-y-4">
                <UiInput v-for="f in template.fields" :id="`wa-template-${f.key}`" :key="f.key" v-model="values[f.key]" :label="f.label" :help="f.hint" required maxlength="1000" />
            </div>
            <WaPreview :preview="preview!" :sender="`Para ${conversation.title}`" compact />
        </div>
        <UiAlert v-if="error" tone="danger" class="mt-4">{{ error }}</UiAlert>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="sending" :disabled="!template || !!template.blocked || missing > 0" @click="send"><SendHorizontal :size="20" />Enviar modelo</UiButton>
        </template>
    </UiDrawer>
</template>
