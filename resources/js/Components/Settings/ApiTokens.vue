<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, Plus } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import HelpLinks from './HelpLinks.vue';
import { formatDate } from '@/lib/format';
import type { ApiDocs, ApiToken } from './types';

/**
 * Aba Tokens de Configurações › API: tokens pessoais (cada um age em nome de quem o criou, com o mesmo papel), criados
 * numa janela, exibidos uma única vez num aviso fixo (com Copiar) e revogados com confirmação (sem Desfazer: um token
 * revogado por vazamento não pode voltar). Ao lado, o endereço da API, o cabeçalho de autenticação e a ajuda.
 */
const props = defineProps<{ tokens: ApiToken[]; newToken: string | null; apiUrl: string; docs: ApiDocs | null }>();
const appName = computed(() => usePage().props.app.name);

const createOpen = ref(false);
const form = useForm({ name: '' });
function openCreate() {
    form.reset();
    form.clearErrors();
    createOpen.value = true;
}
// Sem preserveScroll: a página volta ao topo, onde aparece o aviso com o token.
function create() {
    form.post(route('settings.tokens.store'), { onSuccess: () => (createOpen.value = false) });
}

const revokeOpen = ref(false);
const revoking = ref<ApiToken | null>(null);
const revokeBusy = ref(false);
function askRevoke(t: ApiToken) {
    revoking.value = t;
    revokeOpen.value = true;
}
function revoke() {
    if (!revoking.value) return;
    router.delete(route('settings.tokens.destroy', revoking.value.id), {
        preserveScroll: true,
        onStart: () => (revokeBusy.value = true),
        onFinish: () => (revokeBusy.value = false),
        onSuccess: () => (revokeOpen.value = false),
    });
}

const links = computed(() =>
    props.docs
        ? [
              { label: 'Referência da API', href: props.docs.reference },
              { label: 'Início rápido da API', href: props.docs.quickstart },
              { label: 'Criar e usar um token de API', href: props.docs.token },
          ]
        : [],
);
const lastUse = (t: ApiToken) => (t.last_used_at ? formatDate(t.last_used_at) : 'Nunca usado');
</script>

<template>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-4 xl:col-span-2">
            <div class="flex flex-wrap items-center gap-3">
                <p class="min-w-[12rem] flex-1 text-sm text-ink-700">Com um token, o seu sistema cria, envia e acompanha envelopes pela API em seu nome. Os tokens são pessoais: aqui aparecem só os que você criou.</p>
                <UiButton variant="primary" @click="openCreate"><Plus :size="20" />Novo token</UiButton>
            </div>
            <UiAlert v-if="newToken" tone="success" title="Copie seu token agora">
                <p class="mt-1">Ele não será exibido de novo, nem para a equipe do {{ appName }}. Guarde-o no cofre de segredos do sistema que vai usar a API.</p>
                <UiCopyField class="mt-3" :value="newToken" what="Token" />
            </UiAlert>
            <UiCard :padded="false">
                <UiEmptyState v-if="!tokens.length" title="Nenhum token" description="Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente.">
                    <template #icon><KeyRound :size="28" /></template>
                    <UiButton variant="secondary" @click="openCreate"><Plus :size="20" />Novo token</UiButton>
                </UiEmptyState>
                <div v-else class="relative overflow-x-auto">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th class="hidden sm:table-cell">Criado em</th>
                                <th class="hidden sm:table-cell">Último uso</th>
                                <th class="w-12"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in tokens" :key="t.id">
                                <td class="w-full max-w-0 sm:w-auto sm:max-w-none">
                                    <div class="flex items-center gap-3">
                                        <UiIconAvatar :icon="KeyRound" :color-index="t.id" size="md" />
                                        <div class="min-w-0">
                                            <p v-tooltip.truncated="t.name" class="truncate font-medium">{{ t.name }}</p>
                                            <!-- Celular: datas abaixo do nome (as colunas ficam escondidas). -->
                                            <p class="text-xs text-ink-700 sm:hidden">Criado em {{ formatDate(t.created_at, false) }} · {{ t.last_used_at ? `último uso ${formatDate(t.last_used_at)}` : 'nunca usado' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden whitespace-nowrap sm:table-cell">{{ formatDate(t.created_at, false) }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell" :class="{ 'text-ink-700': !t.last_used_at }">{{ lastUse(t) }}</td>
                                <td class="text-right"><UiButton size="sm" variant="ghost" :aria-label="`Revogar o token ${t.name}`" @click="askRevoke(t)">Revogar</UiButton></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </UiCard>
        </div>

        <UiCard title="Como conectar" class="self-start">
            <div class="space-y-4 text-sm">
                <UiCopyField label="Endereço da API" :value="apiUrl" what="Endereço" compact />
                <div>
                    <p class="ods-label">Autenticação</p>
                    <p class="text-ink-700">Envie o token em todas as chamadas, no cabeçalho:</p>
                    <code class="mt-2 block rounded-sm bg-ink-050 px-3 py-2 font-mono text-xs break-all">Authorization: Bearer ods_...</code>
                </div>
                <ul class="list-disc space-y-1 pl-5 text-ink-700">
                    <li>O token tem o mesmo alcance de quem o criou: o de um administrador chega a todos os envelopes da conta.</li>
                    <li>Use-o só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.</li>
                    <li>Se um token vazar, revogue-o e crie outro.</li>
                </ul>
                <HelpLinks v-if="links.length" :links="links" />
            </div>
        </UiCard>

        <UiModal v-model:open="createOpen" title="Novo token" size="sm">
            <form id="token-form" @submit.prevent="create">
                <UiInput id="token-name" v-model="form.name" label="Nome do token" required maxlength="60" placeholder="ex.: ERP" help="Identifique o sistema que vai usar o token, como ERP ou Portal do cliente." :error="form.errors.name" autofocus />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="createOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="token-form" :loading="form.processing">Criar token</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="revokeOpen" title="Revogar token" size="sm">
            <p class="text-sm">
                O token <b>{{ revoking?.name }}</b> deixa de funcionar na hora: os sistemas que o usam passam a receber o erro <code>401</code> da API. Não é possível desfazer.
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="revokeOpen = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="revokeBusy" @click="revoke">Revogar token</UiButton>
            </template>
        </UiModal>
    </div>
</template>
