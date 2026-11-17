<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowLeft, Contact, MessageSquarePlus, UserPlus } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import type { WaChatContact, WaChatContacts, WaChatThread } from './types';

/**
 * Nova conversa, como no WhatsApp: a agenda (contatos salvos, usuários da plataforma, cadastro público e signatários
 * com celular, um por número, em ordem alfabética), o número digitado na busca e o "Novo contato" (nome completo e
 * celular). Escolher abre a conversa (a da agenda sem mensagens é criada agora; a primeira mensagem é um modelo
 * aprovado) e o WaChat a mostra.
 */
const emit = defineEmits<{ back: []; open: [number]; opened: [WaChatThread] }>();

const q = ref('');
const limit = ref(40);
const data = ref<WaChatContacts>({ contacts: [], more: false, typed: null });
const loading = ref(true);

async function load() {
    loading.value = true;
    try {
        data.value = await http<WaChatContacts>(route('superadmin.whatsapp.chat.contacts', { q: q.value || undefined, limit: limit.value }));
    } catch {
        // mantém a última lista
    } finally {
        loading.value = false;
    }
}
let typing: ReturnType<typeof setTimeout> | undefined;
watch(q, () => {
    clearTimeout(typing);
    typing = setTimeout(() => ((limit.value = 40), load()), 300);
});
onMounted(load);
onBeforeUnmount(() => clearTimeout(typing));

const starting = ref<string | null>(null);
/** Abre (ou cria) a conversa do número; com o nome, salva o contato. Devolve o erro do celular, se houver. */
async function start(phone: string, name?: string): Promise<string | null> {
    starting.value = phone;
    try {
        emit('opened', await http<WaChatThread>(route('superadmin.whatsapp.chat.start'), 'POST', { phone, name }));
        return null;
    } catch (e) {
        return e instanceof HttpError ? e.message : 'Não foi possível abrir a conversa.';
    } finally {
        starting.value = null;
    }
}
async function pick(c: WaChatContact) {
    if (c.conversation_id) emit('open', c.conversation_id);
    else if (!starting.value) {
        const problem = await start(c.number);
        if (problem) toast(problem, 'error');
    }
}
async function typed(number: string) {
    const problem = starting.value ? null : await start(number);
    if (problem) toast(problem, 'error');
}
// Cor do avatar: a da conversa ou, sem ela, uma fixa pelo número.
const colorIndex = (c: WaChatContact) => c.conversation_id ?? (Number(c.number.slice(-6)) || 0);

// ---------------------------------------------------------------- novo contato
const creating = ref(false);
const form = ref({ name: '', phone: '' });
const errors = ref<Record<string, string>>({});
const saving = ref(false);
function newContact() {
    const digits = q.value.replace(/\D+/g, '');
    form.value = { name: digits.length >= 8 ? '' : q.value.trim(), phone: digits.length >= 8 ? q.value.trim() : '' };
    errors.value = {};
    creating.value = true;
}
async function save() {
    errors.value = {};
    if (!form.value.name.trim()) errors.value.name = 'Informe o nome completo.';
    if (!form.value.phone.trim()) errors.value.phone = 'Informe o celular.';
    if (Object.keys(errors.value).length) return;
    saving.value = true;
    const problem = await start(form.value.phone, form.value.name.trim());
    saving.value = false;
    if (problem) errors.value.phone = problem;
    else creating.value = false;
}
const empty = computed(() => !loading.value && !data.value.contacts.length && !data.value.typed);
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div class="flex items-center gap-3 px-4 pt-3">
            <UiButton icon variant="ghost" aria-label="Voltar para as conversas" v-tooltip="'Voltar'" @click="emit('back')"><ArrowLeft :size="24" /></UiButton>
            <p class="flex-1 font-medium">Nova conversa</p>
            <UiSpinner v-if="starting && !creating" size="sm" />
        </div>
        <div class="px-4 pt-3 pb-2">
            <SearchInput v-model="q" pill placeholder="Nome, celular ou e-mail" width="w-full" />
        </div>
        <ul class="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
            <li>
                <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left hover:bg-ink-050/60" @click="newContact">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-selo text-white"><UserPlus :size="20" /></span>
                    <span class="text-sm font-semibold text-ink-900">Novo contato</span>
                </button>
            </li>
            <li v-if="data.typed">
                <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left hover:bg-ink-050/60" @click="typed(data.typed.number)">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-selo text-white"><MessageSquarePlus :size="20" /></span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-ink-900">Conversar com <span class="whitespace-nowrap">{{ data.typed.phone }}</span></span>
                        <span class="block text-sm text-ink-700">Número fora da agenda</span>
                    </span>
                </button>
            </li>
            <li v-if="data.contacts.length" class="px-2 pt-4 pb-2 text-sm font-medium text-selo">Contatos</li>
            <li v-for="c in data.contacts" :key="c.number">
                <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left hover:bg-ink-050/60" @click="pick(c)">
                    <UiAvatar :name="c.name" :src="c.avatar_url" :color-index="colorIndex(c)" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-ink-900" v-tooltip.truncated="c.name">{{ c.name }}</span>
                        <span class="block truncate text-sm text-ink-700">{{ c.phone }} · {{ c.detail }}</span>
                    </span>
                </button>
            </li>
            <li v-if="data.more" class="p-3 text-center"><UiButton size="sm" variant="ghost" :loading="loading" @click="(limit += 40), load()">Mostrar mais</UiButton></li>
            <li v-if="loading && !data.contacts.length" class="flex justify-center py-8"><UiSpinner /></li>
        </ul>
        <UiEmptyState v-if="empty" class="flex-1" :title="q ? 'Ninguém com esse nome ou número' : 'Agenda vazia'" description="Digite o celular com DDD para conversar com um número novo, ou salve um novo contato.">
            <template #icon><Contact :size="28" /></template>
        </UiEmptyState>

        <UiModal v-model:open="creating" title="Novo contato" size="sm">
            <form id="wa-new-contact" class="space-y-4" @submit.prevent="save">
                <UiInput id="wa-new-contact-name" v-model="form.name" label="Nome completo" required maxlength="120" autocomplete="off" :error="errors.name" />
                <UiPhoneInput id="wa-new-contact-phone" v-model="form.phone" label="Celular" required :error="errors.phone" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="creating = false">Cancelar</UiButton>
                <UiButton type="submit" form="wa-new-contact" variant="primary" :loading="saving">Salvar e abrir conversa</UiButton>
            </template>
        </UiModal>
    </div>
</template>
