<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, KeyRound, Link2, Megaphone, MessageSquareText, MoreVertical } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { TEMPLATE_TONE, type WaAction, type WaTemplate } from './types';

/** Ações da plataforma agrupadas (conta e acesso; assinatura), com o modelo escolhido, situação e liga/desliga. */
const props = defineProps<{ actions: WaAction[]; templates: WaTemplate[] }>();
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
function state(a: WaAction): { label: string; tone: 'success' | 'warning' | 'neutral' | 'danger'; icon: typeof CircleCheck; detail: string } {
    if (a.ready) return { label: 'Enviando', tone: 'success', icon: CircleCheck, detail: a.key === 'phone_verification' && a.required ? 'Confirmação obrigatória para usar o app' : 'Pronta' };
    if (!a.template_id) return { label: a.fallback ? `Usa "${a.fallback}"` : 'Sem modelo', tone: 'neutral', icon: CircleMinus, detail: a.fallback ? 'Sem modelo próprio: envia com o modelo da outra ação, quando ela estiver pronta.' : (a.issues[0] ?? '') };
    if (!a.active) return { label: 'Desligada', tone: 'neutral', icon: CircleMinus, detail: 'Ligue para enviar' };
    const t = templateOf(a);
    if (t && t.status !== 'APPROVED') return { label: 'Aguardando Meta', tone: 'warning', icon: CircleAlert, detail: a.issues[0] ?? '' };
    return { label: 'Pendente', tone: 'danger', icon: CircleAlert, detail: a.issues[0] ?? '' };
}
function toggle(a: WaAction, value: boolean) {
    if (value && !a.template_id) return emit('configure', a);
    router.put(route('superadmin.whatsapp.actions.update', a.key), { template_id: a.template_id, mapping: a.mapping, active: value, required: a.required }, { preserveScroll: true });
}
const menu = (a: WaAction) => [{ label: 'Configurar', action: () => emit('configure', a) }];
const linking = ref(false);
/** Liga cada ação ao modelo correspondente da conta (pelo nome e pelo texto), sem trocar as que já estão prontas. */
const autoLink = () => router.post(route('superadmin.whatsapp.actions.autolink'), {}, { preserveScroll: true, onStart: () => (linking.value = true), onFinish: () => (linking.value = false) });
const suggestions = computed(() => props.actions.filter((a) => a.suggested && a.suggested !== a.template_id && !a.ready).length);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ink-100 bg-white px-5 py-4">
            <p class="text-sm text-ink-700">
                Cada ação usa um modelo aprovado da conta.
                <template v-if="suggestions">Há <b>{{ suggestions }}</b> ação(ões) com modelo correspondente para ligar.</template>
                <template v-else>Use a associação automática depois de criar ou sincronizar modelos.</template>
            </p>
            <UiButton :variant="suggestions ? 'primary' : 'secondary'" :loading="linking" @click="autoLink"><Link2 :size="20" />Associar automaticamente</UiButton>
        </div>
        <section v-for="g in groups" :key="g.key">
            <h2 class="mb-2 font-sans text-sm font-semibold tracking-wide text-ink-700 uppercase">{{ g.label }}</h2>
            <UiDataTable>
                <table class="ods-table">
                    <thead><tr><th>Ação</th><th class="hidden md:table-cell">Modelo</th><th class="hidden sm:table-cell">Situação</th><th class="hidden text-right lg:table-cell">No mês</th><th>Ligada</th><th class="w-12"><span class="sr-only">Mais ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="a in g.items" :key="a.key">
                            <td>
                                <button type="button" class="flex items-center gap-3 text-left" @click="emit('configure', a)">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><component :is="a.category === 'AUTHENTICATION' ? KeyRound : a.category === 'MARKETING' ? Megaphone : MessageSquareText" :size="20" /></span>
                                    <span class="min-w-0">
                                        <span class="block font-medium hover:underline">{{ a.label }}</span>
                                        <span class="hidden max-w-md text-xs text-ink-700 sm:block">{{ a.description }}</span>
                                        <!-- Celular: modelo e situação abaixo do nome (as colunas ficam escondidas). -->
                                        <span class="block text-xs text-ink-700 md:hidden">{{ templateOf(a)?.name ?? 'Sem modelo' }}</span>
                                        <span class="mt-0.5 inline-flex items-center gap-1 text-xs sm:hidden"><component :is="state(a).icon" :size="16" filled class="shrink-0" :class="{ success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', neutral: 'text-ink-500' }[state(a).tone]" />{{ state(a).label }}</span>
                                    </span>
                                </button>
                            </td>
                            <td class="hidden md:table-cell">
                                <template v-if="templateOf(a)">
                                    <span class="block text-sm">{{ templateOf(a)!.name }}</span>
                                    <UiBadge :tone="TEMPLATE_TONE[templateOf(a)!.status] ?? 'neutral'">{{ templateOf(a)!.status_label }}</UiBadge>
                                </template>
                                <span v-else class="text-xs text-ink-500">Nenhum</span>
                            </td>
                            <td class="hidden sm:table-cell">
                                <UiTooltip v-if="state(a).detail" :text="state(a).detail">
                                    <span class="inline-flex items-center gap-1.5 text-sm"><component :is="state(a).icon" :size="18" filled class="shrink-0" :class="{ success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', neutral: 'text-ink-500' }[state(a).tone]" />{{ state(a).label }}</span>
                                </UiTooltip>
                                <span v-else class="inline-flex items-center gap-1.5 text-sm"><component :is="state(a).icon" :size="18" filled class="shrink-0 text-ink-500" />{{ state(a).label }}</span>
                                <span v-if="a.key === 'phone_verification' && a.required && a.active" class="mt-1 block"><UiBadge tone="accent">Obrigatória</UiBadge></span>
                            </td>
                            <td class="hidden text-right tabular-nums lg:table-cell">{{ a.sent_month }}</td>
                            <td><UiSwitch :model-value="a.active" :aria-label="`Ligar ${a.label}`" @update:model-value="(v) => toggle(a, !!v)" /></td>
                            <td><UiDropdown :items="menu(a)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${a.label}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
            </UiDataTable>
        </section>
        <p class="text-xs text-ink-700">Convite, lembrete, documento concluído e o código do signatário contam na cota mensal de WhatsApp do plano de cada conta; vão só para destinatários com a forma de envio WhatsApp (o documento concluído, só para quem não tem e-mail). Recusa, anulação, expiração e avisos ao remetente vão só por e-mail. Confirmação do celular e recuperação de senha não contam na cota.</p>
    </div>
</template>
