<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { KeyRound, Link2, MessageSquareText } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import TableGroupRow from '../TableGroupRow.vue';
import { TEMPLATE_TONE, type WaAction, type WaMethod, type WaTemplate } from './types';

/**
 * Ações da plataforma agrupadas (conta e acesso; assinatura), com o modelo escolhido, situação e liga/desliga. No WhatsApp
 * por QR Code, cada ação sai como mensagem comum (sem modelo) e a assinatura pelo WhatsApp fica só na Cloud API.
 */
const props = withDefaults(defineProps<{ actions: WaAction[]; templates: WaTemplate[]; method?: WaMethod }>(), { method: 'cloud' });
const qrMode = computed(() => props.method === 'qr');
const emit = defineEmits<{ configure: [a: WaAction] }>();

const groups = computed(() => {
    const out: { key: string; label: string; items: WaAction[] }[] = [];
    for (const a of props.actions) {
        let g = out.find((x) => x.key === a.group);
        if (!g) out.push((g = { key: a.group, label: a.group_label, items: [] }));
        g.items.push(a);
    }
    return out;
});
const templateOf = (a: WaAction) => props.templates.find((t) => t.id === a.template_id) ?? null;
function state(a: WaAction): { label: string; tone: 'success' | 'warning' | 'neutral' | 'danger'; detail: string } {
    if (a.ready) return { label: 'Enviando', tone: 'success', detail: a.key === 'phone_verification' && a.required ? 'Confirmação obrigatória para usar o app' : 'Pronta' };
    if (qrMode.value) {
        if (!a.qr_text) return { label: 'Só na Cloud API', tone: 'neutral', detail: a.issues[0] ?? '' };
        if (!a.active) return { label: 'Desligada', tone: 'neutral', detail: 'Ligue para enviar' };
        return { label: 'Pendente', tone: 'danger', detail: a.issues[0] ?? '' };
    }
    if (!a.template_id) return { label: a.fallback ? `Usa "${a.fallback}"` : 'Sem modelo', tone: 'neutral', detail: a.fallback ? 'Sem modelo próprio: envia com o modelo da outra ação, quando ela estiver pronta.' : (a.issues[0] ?? '') };
    if (!a.active) return { label: 'Desligada', tone: 'neutral', detail: 'Ligue para enviar' };
    const t = templateOf(a);
    if (t && t.status !== 'APPROVED') return { label: 'Aguardando Meta', tone: 'warning', detail: a.issues[0] ?? '' };
    return { label: 'Pendente', tone: 'danger', detail: a.issues[0] ?? '' };
}
function toggle(a: WaAction, value: boolean) {
    if (qrMode.value && !a.qr_text) return;
    if (value && !a.template_id && !qrMode.value) return emit('configure', a);
    router.put(route('superadmin.whatsapp.actions.update', a.key), { template_id: a.template_id, mapping: a.mapping, active: value, required: a.required }, { preserveScroll: true });
}
const linking = ref(false);
/** Liga cada ação ao modelo correspondente da conta (pelo nome e pelo texto), sem trocar as que já estão prontas. */
const autoLink = () => router.post(route('superadmin.whatsapp.actions.autolink'), {}, { preserveScroll: true, onStart: () => (linking.value = true), onFinish: () => (linking.value = false) });
const suggestions = computed(() => props.actions.filter((a) => a.suggested && a.suggested !== a.template_id && !a.ready).length);
</script>

<template>
    <div class="space-y-4">
        <div v-if="qrMode" class="ods-panel px-4 py-4 text-sm text-on-surface-variant sm:px-6">
            No WhatsApp por QR Code, cada ação sai como mensagem comum, com o link por extenso no lugar do botão: abra a ação para ver o texto. As jornadas ligadas aqui são as mesmas da Cloud API.
        </div>
        <div v-else class="flex flex-wrap items-center justify-between gap-3 ods-panel px-4 py-4 sm:px-6">
            <p class="min-w-[12rem] flex-1 text-sm text-on-surface-variant">
                Cada ação usa um modelo aprovado da conta.
                <template v-if="suggestions">{{ suggestions === 1 ? 'Há 1 ação com modelo correspondente para ligar.' : `Há ${suggestions} ações com modelo correspondente para ligar.` }}</template>
                <template v-else>Use a associação automática depois de criar ou sincronizar modelos.</template>
            </p>
            <UiButton :variant="suggestions ? 'primary' : 'secondary'" :loading="linking" @click="autoLink"><Link2 :size="18" />Associar automaticamente</UiButton>
        </div>
        <!-- Uma tabela só, com o título de cada grupo numa linha: as colunas ficam alinhadas entre os grupos. -->
        <UiDataTable class="!mt-0">
            <table class="ods-table">
                <thead>
                    <tr>
                        <th>Ação</th>
                        <th class="hidden xl:table-cell">{{ qrMode ? 'Envio' : 'Modelo' }}</th>
                        <th class="hidden sm:table-cell">Situação</th>
                        <th class="hidden xl:table-cell">No mês</th>
                        <th class="w-20">Ligada</th>
                    </tr>
                </thead>
                <tbody v-for="(g, gi) in groups" :key="g.key">
                    <TableGroupRow :label="g.label" :colspan="5" :first="gi === 0" />
                    <tr v-for="a in g.items" :key="a.key">
                        <td class="w-full max-w-0">
                            <button type="button" class="flex w-full items-center gap-3 text-left" @click="emit('configure', a)">
                                <UiIconAvatar :icon="a.category === 'AUTHENTICATION' ? KeyRound : MessageSquareText" tone="accent" />
                                <span class="min-w-0">
                                    <span class="block font-medium hover:underline">{{ a.label }}</span>
                                    <span class="hidden max-w-md text-xs text-on-surface-variant sm:block">{{ a.description }}</span>
                                    <!-- Sob o nome, o que as colunas escondidas mostrariam: situação (celular), modelo e envios do mês. -->
                                    <span class="mt-1 block sm:hidden"><UiBadge :tone="state(a).tone" class="whitespace-nowrap">{{ state(a).label }}</UiBadge></span>
                                    <span class="mt-0.5 block truncate text-xs text-on-surface-variant xl:hidden">{{ qrMode ? (a.qr_text ? (a.qr_template !== a.qr_default ? 'Texto editado' : 'Texto padrão') : 'Só na Cloud API') : templateOf(a) ? `${templateOf(a)!.name} (${templateOf(a)!.status_label.toLowerCase()})` : 'Nenhum modelo' }} · {{ a.sent_month }} no mês</span>
                                </span>
                            </button>
                        </td>
                        <td class="hidden xl:table-cell">
                            <span v-if="qrMode" class="text-xs whitespace-nowrap text-on-surface-variant">{{ a.qr_text ? (a.qr_template !== a.qr_default ? 'Texto editado' : 'Texto padrão') : 'Só na Cloud API' }}</span>
                            <template v-else-if="templateOf(a)">
                                <span class="block text-sm">{{ templateOf(a)!.name }}</span>
                                <UiBadge :tone="TEMPLATE_TONE[templateOf(a)!.status] ?? 'neutral'">{{ templateOf(a)!.status_label }}</UiBadge>
                            </template>
                            <span v-else class="text-xs text-on-surface-variant">Nenhum</span>
                        </td>
                        <td class="hidden sm:table-cell">
                            <UiTooltip v-if="state(a).detail" :text="state(a).detail">
                                <UiBadge :tone="state(a).tone" class="whitespace-nowrap">{{ state(a).label }}</UiBadge>
                            </UiTooltip>
                            <UiBadge v-else :tone="state(a).tone" class="whitespace-nowrap">{{ state(a).label }}</UiBadge>
                            <span v-if="a.key === 'phone_verification' && a.required && a.active" class="mt-1 block"><UiBadge tone="accent">Obrigatória</UiBadge></span>
                        </td>
                        <td class="hidden xl:table-cell">{{ a.sent_month }}</td>
                        <td><UiSwitch :model-value="a.active" :disabled="qrMode && !a.qr_text" :aria-label="`Ligar ${a.label}`" @update:model-value="(v) => toggle(a, !!v)" /></td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
        <p class="text-xs text-on-surface-variant">Convite, lembrete, documento concluído e o código do signatário contam na cota mensal de WhatsApp do plano de cada conta; vão só para destinatários com a forma de envio WhatsApp (o documento concluído, só para quem não tem e-mail). Recusa, anulação, expiração e avisos ao remetente vão só por e-mail. Confirmação do celular e recuperação de senha não contam na cota.</p>
    </div>
</template>
