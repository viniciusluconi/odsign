<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';
import { useFeature } from '@/composables/useFeature';
import SaveActions from './SaveActions.vue';

/**
 * Superadmin › Cobranças › Lembretes por SMS: dias antes do vencimento (exceto assinaturas no cartão, cobradas
 * automaticamente) e dias de atraso (inadimplência). Os textos ficam em Superadmin › SMS › Mensagens.
 */
export interface ReminderSettings {
    before_enabled: boolean;
    before_days: number[];
    overdue_enabled: boolean;
    overdue_days: number[];
    sms_configured: boolean;
    before_ready: { ready: boolean; issues: string[] };
    overdue_ready: { ready: boolean; issues: string[] };
    sent_month: number;
    skipped_month: number;
}
const props = defineProps<{ reminders: ReminderSettings }>();
const { has } = useFeature();
const form = useForm({ before_enabled: props.reminders.before_enabled, before_days: [...props.reminders.before_days], overdue_enabled: props.reminders.overdue_enabled, overdue_days: [...props.reminders.overdue_days] });
const BEFORE = [1, 2, 3, 5, 7, 10, 15];
const AFTER = [1, 2, 3, 5, 7, 10, 15, 30];
const beforeOptions = computed(() => [...new Set([...BEFORE, ...props.reminders.before_days])].sort((a, b) => a - b));
const afterOptions = computed(() => [...new Set([...AFTER, ...props.reminders.overdue_days])].sort((a, b) => a - b));
function toggle(list: number[], d: number, max: number) {
    const i = list.indexOf(d);
    if (i >= 0) list.splice(i, 1);
    else if (list.length < max) list.push(d);
    list.sort((a, b) => a - b);
}
const save = () => form.put(route('superadmin.billing.reminders'), { preserveScroll: true });
const issue = (s: { ready: boolean; issues: string[] }) => (s.ready ? null : (s.issues[0] ?? 'Indisponível'));
</script>

<template>
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
        <!-- Um formulário, um cartão e um Salvar: antes do vencimento e em atraso são duas seções do mesmo ajuste. -->
        <form class="lg:col-span-2" @submit.prevent="save">
            <UiCard title="Lembretes por SMS" description="Para os administradores da conta, uma vez por fatura em cada dia escolhido.">
                <div class="divide-y divide-outline-variant">
                    <section class="space-y-4 pb-5" aria-label="Antes do vencimento">
                        <UiSwitch v-model="form.before_enabled" label="Antes do vencimento" description="Faturas pendentes. Assinaturas no cartão de crédito ficam de fora: o Asaas cobra sozinho." />
                        <div v-if="form.before_enabled">
                            <p class="ods-label">Dias antes do vencimento</p>
                            <div class="flex flex-wrap gap-2" role="group" aria-label="Dias antes do vencimento">
                                <UiTogglePill v-for="d in beforeOptions" :key="d" class="tabular-nums" :pressed="form.before_days.includes(d)" @click="toggle(form.before_days, d, 5)">{{ d }} dia{{ d > 1 ? 's' : '' }}</UiTogglePill>
                            </div>
                            <p class="ods-help mt-2">Até 5 lembretes por fatura. Ex.: 3 e 1 dia antes.</p>
                            <p v-if="form.errors.before_days" class="ods-error">{{ form.errors.before_days }}</p>
                        </div>
                    </section>
                    <section class="space-y-4 pt-5" aria-label="Em atraso">
                        <UiSwitch v-model="form.overdue_enabled" label="Em atraso (inadimplência)" description="Qualquer forma de pagamento, inclusive cartão recusado. Combine com a suspensão automática da aba Inadimplência." />
                        <div v-if="form.overdue_enabled">
                            <p class="ods-label">Dias de atraso</p>
                            <div class="flex flex-wrap gap-2" role="group" aria-label="Dias de atraso">
                                <UiTogglePill v-for="d in afterOptions" :key="d" class="tabular-nums" :pressed="form.overdue_days.includes(d)" @click="toggle(form.overdue_days, d, 6)">{{ d }} dia{{ d > 1 ? 's' : '' }}</UiTogglePill>
                            </div>
                            <p class="ods-help mt-2">Até 6 avisos por fatura, enquanto ela estiver em aberto. Ex.: 1, 3 e 7 dias depois do vencimento.</p>
                            <p v-if="form.errors.overdue_days" class="ods-error">{{ form.errors.overdue_days }}</p>
                        </div>
                    </section>
                </div>
                <template #footer><SaveActions :dirty="form.isDirty" :processing="form.processing" submit /></template>
            </UiCard>
        </form>

        <UiCard title="Situação">
            <dl class="space-y-3 text-sm">
                <UiDetail label="Antes do vencimento">
                    <span class="inline-flex items-center gap-1" :class="reminders.before_ready.ready ? 'text-success-600' : 'text-warning-600'">
                        <component :is="reminders.before_ready.ready ? CircleCheck : CircleAlert" :size="16" class="shrink-0" />{{ reminders.before_ready.ready ? 'pronto' : 'indisponível' }}
                    </span>
                </UiDetail>
                <p v-if="issue(reminders.before_ready)" class="-mt-2 text-xs text-on-surface-variant">{{ issue(reminders.before_ready) }}</p>
                <UiDetail label="Em atraso">
                    <span class="inline-flex items-center gap-1" :class="reminders.overdue_ready.ready ? 'text-success-600' : 'text-warning-600'">
                        <component :is="reminders.overdue_ready.ready ? CircleCheck : CircleAlert" :size="16" class="shrink-0" />{{ reminders.overdue_ready.ready ? 'pronto' : 'indisponível' }}
                    </span>
                </UiDetail>
                <p v-if="issue(reminders.overdue_ready)" class="-mt-2 text-xs text-on-surface-variant">{{ issue(reminders.overdue_ready) }}</p>
                <UiDetail label="Enviados no mês"><span class="tabular-nums">{{ reminders.sent_month }}</span></UiDetail>
                <UiDetail label="Sem celular do administrador"><span class="tabular-nums">{{ reminders.skipped_month }}</span></UiDetail>
            </dl>
            <p class="ods-help mt-4">Saem todo dia às 09:00 de Brasília pelo agendador (<code>billing:sms-reminders</code>), para os administradores com celular (os confirmados primeiro). Não contam na cota de SMS do plano.</p>
            <UiButton v-if="has('superadmin.integrations')" variant="ghost" size="sm" class="mt-3 -ml-3" :href="route('superadmin.sms.index', { tab: 'actions' })">Editar os textos em SMS › Mensagens</UiButton>
        </UiCard>
    </div>
</template>
