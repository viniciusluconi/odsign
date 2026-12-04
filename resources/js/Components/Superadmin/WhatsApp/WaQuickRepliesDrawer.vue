<script setup lang="ts">
import { ref, watch } from 'vue';
import { Plus, Trash2, Zap } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import type { WaQuickReply } from './types';

/**
 * Respostas rápidas da equipe no Chat, como no WhatsApp Business: um atalho e o texto. Na caixa de mensagem, "/" e o
 * atalho trazem o texto; {nome} vira o primeiro nome da pessoa. Valem para toda a equipe.
 */
const props = defineProps<{ replies: WaQuickReply[] }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [WaQuickReply[]] }>();

const rows = ref<WaQuickReply[]>([]);
const saving = ref(false);
const errors = ref<Record<string, string[]>>({});
watch(open, (v) => {
    if (!v) return;
    rows.value = props.replies.length ? props.replies.map((r) => ({ ...r })) : [{ shortcut: '', text: '' }];
    errors.value = {};
});
const add = () => rows.value.push({ shortcut: '', text: '' });
const remove = (i: number) => rows.value.splice(i, 1);
// Atalho como o servidor grava: sem acento, minúsculo, letras, números, "-" e "_".
const clean = (v: string) =>
    v
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, '')
        .slice(0, 30);

async function save() {
    saving.value = true;
    errors.value = {};
    try {
        const replies = rows.value.map((r) => ({ shortcut: clean(r.shortcut), text: r.text.trim() })).filter((r) => r.shortcut || r.text);
        const data = await http<{ replies: WaQuickReply[] }>(route('superadmin.whatsapp.chat.quick-replies'), 'PUT', { replies });
        emit('saved', data.replies);
        toast('Respostas rápidas salvas.');
        open.value = false;
    } catch (e) {
        if (e instanceof HttpError) errors.value = e.errors;
        toast(e instanceof HttpError ? e.message : 'Não foi possível salvar. Tente de novo.', 'error');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <UiDrawer v-model:open="open" title="Respostas rápidas">
        <p class="text-sm text-on-surface-variant">Na caixa de mensagem, digite <strong>/</strong> e o atalho para usar o texto. <strong>{nome}</strong> vira o primeiro nome da pessoa. Valem para toda a equipe.</p>
        <UiEmptyState v-if="!rows.length" class="mt-6" title="Nenhuma resposta rápida" description="Adicione os textos que a equipe mais usa.">
            <template #icon><Zap :size="28" /></template>
        </UiEmptyState>
        <ul class="mt-5 space-y-4">
            <li v-for="(r, i) in rows" :key="i" class="rounded-lg border border-outline-variant p-4">
                <div class="mb-3 flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <UiInput :id="`wa-reply-shortcut-${i}`" v-model="r.shortcut" label="Atalho" placeholder="boas-vindas" maxlength="30" :error="errors[`replies.${i}.shortcut`]?.[0]" @blur="r.shortcut = clean(r.shortcut)" />
                    </div>
                    <UiButton icon variant="ghost" class="mt-6" aria-label="Excluir esta resposta" v-tooltip="'Excluir'" @click="remove(i)"><Trash2 :size="24" /></UiButton>
                </div>
                <UiTextarea :id="`wa-reply-text-${i}`" v-model="r.text" label="Texto" :rows="3" auto-grow :max-rows="8" maxlength="4096" placeholder="Olá, {nome}! Como posso ajudar?" :error="errors[`replies.${i}.text`]?.[0]" />
            </li>
        </ul>
        <UiButton class="mt-4" size="sm" @click="add"><Plus :size="18" />Adicionar resposta</UiButton>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="saving" @click="save">Salvar</UiButton>
        </template>
    </UiDrawer>
</template>
