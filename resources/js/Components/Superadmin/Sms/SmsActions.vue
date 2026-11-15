<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, KeyRound, MessageSquareText, Power, Receipt } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import type { SmsAction } from './types';

/** Ações da plataforma por grupo (cadastro e acesso, destinatários, cobranças): texto, situação e liga/desliga. */
const props = defineProps<{ actions: SmsAction[] }>();
const emit = defineEmits<{ configure: [a: SmsAction] }>();

const groups = computed(() => {
    const out: { key: string; label: string; items: SmsAction[] }[] = [];
    for (const a of props.actions) {
        let g = out.find((x) => x.key === a.group);
        if (!g) out.push((g = { key: a.group, label: a.group_label, items: [] }));
        g.items.push(a);
    }
    return out;
});
const icon = (a: SmsAction) => (a.variables.includes('codigo') ? KeyRound : a.group === 'billing' ? Receipt : MessageSquareText);
function state(a: SmsAction): { label: string; tone: 'success' | 'warning' | 'neutral' | 'danger'; icon: typeof CircleCheck; detail: string } {
    if (a.ready) return { label: 'Enviando', tone: 'success', icon: CircleCheck, detail: 'Pronta' };
    if (!a.active) return { label: a.fallback ? `Usa "${a.fallback}"` : 'Desligada', tone: 'neutral', icon: CircleMinus, detail: a.fallback ? 'Desligada: envia com o texto da outra ação, quando ela estiver ligada.' : 'Ligue para enviar' };
    return { label: 'Pendente', tone: a.issues.some((i) => i.includes('Integrações') || i.includes('rota') || i.includes('provedor')) ? 'warning' : 'danger', icon: CircleAlert, detail: a.issues[0] ?? '' };
}
function toggle(a: SmsAction, value: boolean) {
    router.put(route('superadmin.sms.actions.update', a.key), { active: value, body: a.body }, { preserveScroll: true });
}
const off = computed(() => props.actions.filter((a) => !a.active).length);
const parts = (n: number) => `${n} ${n === 1 ? 'parte' : 'partes'}`;
const enabling = ref(false);
const enableAll = () => router.post(route('superadmin.sms.actions.enable'), {}, { preserveScroll: true, onStart: () => (enabling.value = true), onFinish: () => (enabling.value = false) });
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ink-100 bg-white px-4 py-4 sm:px-5">
            <p class="min-w-[12rem] flex-1 text-sm text-ink-700">
                No SMS não há modelo para aprovar: cada ação usa o texto abaixo (o padrão foi adaptado das mensagens do WhatsApp). Clique numa ação para editar o texto, ver a prévia com o número de partes e enviar um teste.
            </p>
            <UiButton v-if="off" :loading="enabling" @click="enableAll"><Power :size="20" />Ligar todas ({{ off }})</UiButton>
        </div>
        <!-- Uma tabela só, com o título de cada grupo numa linha: as colunas ficam alinhadas entre os grupos. -->
        <UiDataTable class="!mt-0">
            <table class="ods-table">
                <thead>
                    <tr>
                        <th>Ação</th>
                        <th class="hidden xl:table-cell">Texto</th>
                        <th class="hidden sm:table-cell">Situação</th>
                        <th class="hidden xl:table-cell">No mês</th>
                        <th class="w-20">Ligada</th>
                    </tr>
                </thead>
                <tbody v-for="(g, gi) in groups" :key="g.key">
                    <tr>
                        <th colspan="5" scope="rowgroup" class="bg-white tracking-wide text-ink-700 uppercase"><span class="block" :class="{ 'pt-4': gi > 0 }">{{ g.label }}</span></th>
                    </tr>
                    <tr v-for="a in g.items" :key="a.key">
                        <td class="w-full max-w-0">
                            <button type="button" class="flex w-full items-center gap-3 text-left" @click="emit('configure', a)">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><component :is="icon(a)" :size="20" /></span>
                                <span class="min-w-0">
                                    <span class="block font-medium hover:underline">{{ a.label }}</span>
                                    <span class="hidden max-w-md text-xs text-ink-700 sm:block">{{ a.description }}</span>
                                    <!-- Sob o nome, o que as colunas escondidas mostrariam: situação (celular), tamanho do texto e envios do mês. -->
                                    <span class="mt-1 block sm:hidden"><UiBadge :tone="state(a).tone" class="whitespace-nowrap"><component :is="state(a).icon" :size="16" filled class="shrink-0" />{{ state(a).label }}</UiBadge></span>
                                    <span class="mt-0.5 block text-xs text-ink-500 xl:hidden">{{ a.measure.chars }} caracteres · {{ parts(a.measure.segments) }}{{ a.body ? ' · texto próprio' : '' }} · {{ a.sent_month }} no mês</span>
                                    <span v-if="a.length_note" class="mt-0.5 block text-xs text-warning-600 xl:hidden">{{ a.length_note }}</span>
                                </span>
                            </button>
                        </td>
                        <td class="hidden xl:table-cell">
                            <!-- Largura limitada no próprio texto (max-width na célula não vale para a tabela). -->
                            <span class="line-clamp-2 max-w-xs text-xs text-ink-700">{{ a.preview }}</span>
                            <span class="mt-0.5 block text-xs text-ink-500">{{ a.measure.chars }} caracteres · {{ parts(a.measure.segments) }}{{ a.body ? ' · texto próprio' : '' }}</span>
                            <span v-if="a.length_note" class="mt-0.5 block max-w-xs text-xs text-warning-600">{{ a.length_note }}</span>
                        </td>
                        <td class="hidden sm:table-cell">
                            <UiTooltip v-if="state(a).detail" :text="state(a).detail">
                                <UiBadge :tone="state(a).tone" class="whitespace-nowrap"><component :is="state(a).icon" :size="16" filled class="shrink-0" />{{ state(a).label }}</UiBadge>
                            </UiTooltip>
                            <UiBadge v-else :tone="state(a).tone" class="whitespace-nowrap"><component :is="state(a).icon" :size="16" filled class="shrink-0" />{{ state(a).label }}</UiBadge>
                            <span v-if="!a.quota" class="mt-1 block text-xs whitespace-nowrap text-ink-500">não conta na cota</span>
                        </td>
                        <td class="hidden tabular-nums xl:table-cell">{{ a.sent_month }}</td>
                        <td><UiSwitch :model-value="a.active" :aria-label="`Ligar ${a.label}`" @update:model-value="(v) => toggle(a, !!v)" /></td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
    </div>
</template>
