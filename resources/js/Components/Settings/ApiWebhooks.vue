<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Webhook } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTableScroll from '@/Components/ui/UiTableScroll.vue';
import HelpLinks from './HelpLinks.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate } from '@/lib/format';
import { docLinks, type ApiDocs, type WebhookDelivery, type WebhookEvent, type WebhookRow } from './types';

/**
 * Aba Webhooks de Configurações › API (funcionalidade `webhooks` do plano): webhooks da conta com as últimas 10 entregas,
 * criar (botão do cabeçalho da página, `openCreate`) e editar numa gaveta (eventos com a descrição da referência da API),
 * testar (`test.ping`), editar e excluir (de vez, com confirmação) no menu ⋮ e o segredo exibido uma única vez num aviso fixo. Ao lado,
 * como as entregas chegam e a ajuda.
 */
const props = defineProps<{ webhooks: WebhookRow[]; events: WebhookEvent[]; newSecret: string | null; timeout: number; docs: ApiDocs }>();
const appName = computed(() => usePage().props.app.name);

/** Com o https://, como o campo aceita. */
const URL_EXAMPLE = 'https://seu-sistema.com.br/webhooks/odsign';
const drawer = ref(false);
const editing = ref<WebhookRow | null>(null);
const form = useForm({ url: '', events: [] as string[], active: true });
function open(w?: WebhookRow) {
    editing.value = w ?? null;
    form.defaults({ url: w?.url ?? '', events: [...(w?.events ?? ['envelope.completed'])], active: w?.active ?? true });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function toggle(ev: string, on?: boolean) {
    form.events = on ? [...form.events, ev] : form.events.filter((e) => e !== ev);
}
// Criar volta ao topo, onde aparece o aviso com o segredo; editar mantém a rolagem.
function submit() {
    if (editing.value) form.put(route('settings.webhooks.update', editing.value.id), { preserveScroll: true, onSuccess: () => (drawer.value = false) });
    else form.post(route('settings.webhooks.store'), { onSuccess: () => (drawer.value = false) });
}
const groups = computed(() => [
    { label: 'Envelope', events: props.events.filter((e) => e.key.startsWith('envelope.')) },
    { label: 'Destinatário', events: props.events.filter((e) => !e.key.startsWith('envelope.')) },
]);

const testing = ref<number | null>(null);
function test(w: WebhookRow) {
    router.post(route('settings.webhooks.test', w.id), {}, { preserveScroll: true, onStart: () => (testing.value = w.id), onFinish: () => (testing.value = null) });
}
const { request: confirmRequest, ask } = useConfirm();
function destroy(w: WebhookRow) {
    ask({
        title: 'Excluir o webhook?',
        details: [{ label: 'URL', value: w.url }],
        body: 'O webhook sai de vez e o seu sistema deixa de receber os eventos. Não dá para desfazer.',
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('settings.webhooks.destroy', w.id), { preserveScroll: true, onFinish: close }),
    });
}

defineExpose({ openCreate: () => open() });

const status = (d: WebhookDelivery) => (d.delivered_at ? { tone: 'success' as const, label: 'Entregue' } : d.error ? { tone: 'danger' as const, label: 'Falhou' } : { tone: 'neutral' as const, label: 'Pendente' });
const links = computed(() =>
    docLinks([
        { label: 'Webhooks de saída', href: props.docs.webhooks },
        { label: 'Validar a assinatura dos webhooks', href: props.docs.signature },
        { label: 'Eventos na referência da API', href: props.docs.events },
    ]),
);
</script>

<template>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-4 xl:col-span-2">
            <UiAlert v-if="newSecret" tone="success" title="Copie o segredo do webhook agora">
                <p class="mt-1">Ele não será exibido de novo. Use-o para conferir a assinatura <code>X-Signature</code> das entregas.</p>
                <UiCopyField class="mt-3" :value="newSecret" what="Segredo" />
            </UiAlert>
            <UiCard v-if="!webhooks.length" :padded="false">
                <UiEmptyState title="Nenhum webhook" description="Crie um para notificar seu sistema quando envelopes forem assinados.">
                    <template #icon><Webhook :size="48" /></template>
                    <UiButton variant="secondary" @click="open()"><Plus :size="18" />Novo webhook</UiButton>
                </UiEmptyState>
            </UiCard>
            <UiCard v-for="w in webhooks" :key="w.id" :padded="false">
                <div class="flex flex-wrap items-start gap-3 px-4 py-4 sm:px-6">
                    <UiIconAvatar :icon="Webhook" :color-index="w.id" size="md" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium">
                            <span class="break-all">{{ w.url }}</span>
                            <UiBadge :tone="w.active ? 'success' : 'neutral'">{{ w.active ? 'Ativo' : 'Inativo' }}</UiBadge>
                        </p>
                        <div class="mt-2 flex flex-wrap gap-1">
                            <UiBadge v-for="e in w.events" :key="e">{{ e }}</UiBadge>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <UiButton size="sm" :loading="testing === w.id" @click="test(w)">Testar</UiButton>
                        <UiRowMenu
                            :items="[
                                { label: 'Editar', action: () => open(w) },
                                { label: 'Excluir', danger: true, action: () => destroy(w) },
                            ]"
                            :label="`Mais ações do webhook ${w.url}`"
                        />
                    </div>
                </div>
                <div class="border-t border-outline-variant">
                    <p class="px-4 pt-3 text-sm font-semibold text-on-surface-variant sm:px-6">Últimas entregas</p>
                    <UiTableScroll v-if="w.deliveries.length" class="mt-1" label="Últimas entregas">
                        <table class="ods-table">
                            <thead>
                                <tr>
                                    <th>Quando</th>
                                    <th class="hidden sm:table-cell">Evento</th>
                                    <th>Situação</th>
                                    <th class="hidden md:table-cell">HTTP</th>
                                    <th class="hidden text-right 2xl:table-cell">Tentativas</th>
                                    <th class="hidden 2xl:table-cell">Erro</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="d in w.deliveries" :key="d.id">
                                    <td class="whitespace-nowrap">
                                        {{ formatDate(d.created_at) }}
                                        <!-- Celular: o evento abaixo da data (a coluna fica escondida). -->
                                        <p class="text-xs text-on-surface-variant sm:hidden">{{ d.event }}</p>
                                    </td>
                                    <td class="hidden sm:table-cell">{{ d.event }}</td>
                                    <td>
                                        <UiBadge :tone="status(d).tone">{{ status(d).label }}</UiBadge>
                                        <!-- Até 2xl (com o menu e a coluna Como funciona ao lado): tentativas e erro embaixo da situação. -->
                                        <p v-if="d.attempts > 1" class="mt-1 text-xs text-on-surface-variant 2xl:hidden">{{ d.attempts }} tentativas</p>
                                        <p v-if="d.error" class="mt-1 text-xs text-danger-600 2xl:hidden">{{ d.error }}</p>
                                    </td>
                                    <td class="hidden md:table-cell">{{ d.status_code ?? '—' }}</td>
                                    <td class="hidden text-right 2xl:table-cell">{{ d.attempts }}</td>
                                    <td class="hidden text-danger-600 2xl:table-cell">{{ d.error ?? '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </UiTableScroll>
                    <p v-else class="px-4 pt-1 pb-4 text-sm text-on-surface-variant sm:px-6">Nenhuma entrega ainda. Use <b class="font-medium">Testar</b> para enviar um evento <code>test.ping</code> agora.</p>
                </div>
            </UiCard>
        </div>

        <UiCard title="Como funciona" class="self-start">
            <div class="space-y-4 text-sm">
                <p class="text-on-surface-variant">A cada evento escolhido, o {{ appName }} faz um <code>POST</code> com o JSON do evento para a URL do webhook, com três cabeçalhos:</p>
                <dl class="space-y-2">
                    <div>
                        <dt><code>X-Event</code></dt>
                        <dd class="text-on-surface-variant">o nome do evento, como <code>envelope.completed</code>;</dd>
                    </div>
                    <div>
                        <dt><code>X-Delivery</code></dt>
                        <dd class="text-on-surface-variant">o identificador da entrega, o mesmo em todas as tentativas, para o seu sistema não processar o evento duas vezes;</dd>
                    </div>
                    <div>
                        <dt><code>X-Signature</code></dt>
                        <dd class="text-on-surface-variant">o HMAC-SHA256 do corpo, calculado com o segredo do webhook.</dd>
                    </div>
                </dl>
                <p class="text-on-surface-variant">Responda com um código 2xx em até {{ timeout }} segundos. Sem isso, a entrega é repetida por 6 horas, com intervalos cada vez maiores. Se ela não chegar, os administradores da conta recebem um aviso no sino.</p>
                <p class="text-on-surface-variant"><b class="font-medium text-on-surface">Testar</b> envia na hora um evento <code>test.ping</code>, assinado da mesma forma, e mostra o resultado.</p>
                <HelpLinks v-if="links.length" :links="links" />
            </div>
        </UiCard>

        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar webhook' : 'Novo webhook'">
            <form id="wh-form" class="space-y-6" @submit.prevent="submit">
                <UiInput id="webhook-url" v-model="form.url" label="URL" type="url" required maxlength="255" :placeholder="URL_EXAMPLE" help="Endereço público http ou https (endereços internos, como localhost e IPs privados, são recusados)." :error="form.errors.url" />
                <fieldset>
                    <legend class="ods-label">Eventos</legend>
                    <div class="space-y-4">
                        <div v-for="g in groups" :key="g.label">
                            <p class="mb-2 text-sm font-semibold text-on-surface-variant">{{ g.label }}</p>
                            <div class="grid gap-4">
                                <UiCheckbox v-for="e in g.events" :key="e.key" :model-value="form.events.includes(e.key)" :description="e.description ?? undefined" @update:model-value="(v) => toggle(e.key, v)">
                                    <code class="text-sm">{{ e.key }}</code>
                                </UiCheckbox>
                            </div>
                        </div>
                    </div>
                    <p v-if="form.errors.events" class="ods-error">{{ form.errors.events }}</p>
                </fieldset>
                <UiSwitch v-if="editing" v-model="form.active" label="Ativo" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="wh-form" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiDrawer>
        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
