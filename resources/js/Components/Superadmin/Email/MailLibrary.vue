<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { FileText, PenLine, Plus, Trash2 } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import MailEditor from './MailEditor.vue';
import type { MailLibrary, MailSignature, MailTemplate } from './types';

/** Assinaturas e modelos de e-mail da equipe: lista à esquerda e edição à direita, salvos juntos. */
const props = defineProps<{ library: MailLibrary | null }>();
const emit = defineEmits<{ saved: [lib: MailLibrary] }>();
const tab = ref<'signatures' | 'templates'>('signatures');
const draft = ref<MailLibrary | null>(null);
const selected = ref<string | null>(null);
const saving = ref(false);
watch(() => props.library, (l) => { if (l && !draft.value) draft.value = JSON.parse(JSON.stringify(l)); }, { immediate: true });
const items = computed<(MailSignature | MailTemplate)[]>(() => (draft.value ? (tab.value === 'signatures' ? draft.value.signatures : draft.value.templates) : []));
const current = computed(() => items.value.find((i) => i.id === selected.value) ?? items.value[0] ?? null);
const newId = (p: string) => `${p}-${Math.random().toString(36).slice(2, 10)}`;
function add() {
    if (!draft.value) return;
    if (tab.value === 'signatures') {
        const s: MailSignature = { id: newId('sig'), name: 'Nova assinatura', html: '<p>Atenciosamente,</p><p><strong>Seu nome</strong><br>ODSign</p>', default: draft.value.signatures.length === 0 };
        draft.value.signatures.push(s);
        selected.value = s.id;
    } else {
        const t: MailTemplate = { id: newId('tpl'), name: 'Novo modelo', subject: '', html: '<p>Olá, {{nome}}.</p><p></p>' };
        draft.value.templates.push(t);
        selected.value = t.id;
    }
}
function remove() {
    if (!draft.value || !current.value) return;
    const id = current.value.id;
    if (tab.value === 'signatures') draft.value.signatures = draft.value.signatures.filter((s) => s.id !== id);
    else draft.value.templates = draft.value.templates.filter((t) => t.id !== id);
    selected.value = null;
}
function setDefault(on: boolean) {
    if (!draft.value || !current.value) return;
    const id = current.value.id;
    draft.value.signatures.forEach((s) => (s.default = on ? s.id === id : s.id === id ? false : s.default));
}
async function save() {
    if (!draft.value) return;
    saving.value = true;
    try {
        const lib = await http<MailLibrary>(route('superadmin.email.library.save'), 'PUT', draft.value);
        draft.value = JSON.parse(JSON.stringify(lib));
        emit('saved', lib);
        toast('Assinaturas e modelos salvos.');
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível salvar.', 'error');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="ods-panel p-4 sm:p-6">
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <UiTabs v-model="tab" :tabs="[{ key: 'signatures', label: `Assinaturas (${draft?.signatures.length ?? 0})` }, { key: 'templates', label: `Modelos (${draft?.templates.length ?? 0})` }]" label="Assinaturas e modelos" @update:model-value="selected = null" />
            <UiButton class="ml-auto" :loading="saving" :disabled="!draft" @click="save">Salvar</UiButton>
        </div>
        <div v-if="draft" class="grid gap-5 md:grid-cols-[220px_minmax(0,1fr)]">
            <div class="flex flex-col gap-2">
                <ul class="flex flex-col gap-1">
                    <li v-for="i in items" :key="i.id">
                        <button type="button" class="flex w-full items-center gap-2 rounded-row px-3 py-2 text-left text-sm hover:bg-surface-container-high" :class="current?.id === i.id ? 'bg-surface-container-high font-medium' : 'text-on-surface-variant'" @click="selected = i.id">
                            <component :is="tab === 'signatures' ? PenLine : FileText" :size="16" />
                            <span class="min-w-0 flex-1 truncate">{{ i.name || 'Sem nome' }}</span>
                            <UiBadge v-if="'default' in i && i.default" tone="info">Padrão</UiBadge>
                        </button>
                    </li>
                </ul>
                <UiButton variant="secondary" size="sm" @click="add"><Plus :size="16" />{{ tab === 'signatures' ? 'Nova assinatura' : 'Novo modelo' }}</UiButton>
            </div>
            <UiEmptyState v-if="!current" compact :title="tab === 'signatures' ? 'Nenhuma assinatura' : 'Nenhum modelo'" description="Crie pelo botão ao lado." />
            <div v-else :key="current.id" class="flex min-w-0 flex-col gap-4">
                <UiInput v-model="current.name" label="Nome" :counter="80" />
                <UiInput v-if="tab === 'templates'" v-model="(current as MailTemplate).subject" label="Assunto" help="Use {{nome}} para o primeiro nome de quem recebe." :counter="250" />
                <MailEditor v-model="current.html" :label="tab === 'signatures' ? 'Assinatura' : 'Texto do modelo'" min-height="160px" />
                <div class="flex flex-wrap items-center gap-3">
                    <UiSwitch v-if="tab === 'signatures'" :model-value="(current as MailSignature).default" label="Usar por padrão nos e-mails novos" @update:model-value="(v) => setDefault(!!v)" />
                    <UiButton variant="secondary-danger" size="sm" class="ml-auto" @click="remove"><Trash2 :size="16" />Excluir</UiButton>
                </div>
            </div>
        </div>
    </div>
</template>
