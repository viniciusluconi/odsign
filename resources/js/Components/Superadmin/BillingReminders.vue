<script setup lang="ts">
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { useFeature } from '@/composables/useFeature';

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
    <form class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3" @submit.prevent="save">
        <div class="space-y-6 lg:col-span-2">
            <UiCard title="Antes do vencimento">
                <div class="space-y-4">
                    <UiSwitch v-model="form.before_enabled" label="Lembrar antes do vencimento" description="Para faturas pendentes. Assinaturas no cartão de crédito não recebem: o Asaas cobra automaticamente." />
                    <div v-if="form.before_enabled">
                        <p class="ods-label">Dias antes do vencimento</p>
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Dias antes do vencimento">
                            <button
                                v-for="d in beforeOptions"
                                :key="d"
                                type="button"
                                :aria-pressed="form.before_days.includes(d)"
                                class="rounded-full border px-3 py-1.5 text-sm tabular-nums"
                                :class="form.before_days.includes(d) ? 'border-accent-600 bg-accent-100 font-medium text-accent-600' : 'border-ink-100 text-ink-700 hover:bg-ink-050'"
                                @click="toggle(form.before_days, d, 5)"
                            >
                                {{ d }} dia{{ d > 1 ? 's' : '' }}
                            </button>
                        </div>
                        <p class="ods-help mt-2">Até 5 lembretes por fatura. Ex.: 3 e 1 dia antes.</p>
                        <p v-if="form.errors.before_days" class="ods-error">{{ form.errors.before_days }}</p>
                    </div>
                </div>
            </UiCard>

            <UiCard title="Em atraso (inadimplência)">
                <div class="space-y-4">
                    <UiSwitch v-model="form.overdue_enabled" label="Avisar faturas em atraso" description="Para qualquer forma de pagamento, inclusive cartão recusado. Combine com a suspensão automática da aba Inadimplência." />
                    <div v-if="form.overdue_enabled">
                        <p class="ods-label">Dias de atraso</p>
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Dias de atraso">
                            <button
                                v-for="d in afterOptions"
                                :key="d"
                                type="button"
                                :aria-pressed="form.overdue_days.includes(d)"
                                class="rounded-full border px-3 py-1.5 text-sm tabular-nums"
                                :class="form.overdue_days.includes(d) ? 'border-accent-600 bg-accent-100 font-medium text-accent-600' : 'border-ink-100 text-ink-700 hover:bg-ink-050'"
                                @click="toggle(form.overdue_days, d, 6)"
                            >
                                {{ d }} dia{{ d > 1 ? 's' : '' }}
                            </button>
                        </div>
                        <p class="ods-help mt-2">Até 6 avisos por fatura, enquanto ela estiver em aberto. Ex.: 1, 3 e 7 dias depois do vencimento.</p>
                        <p v-if="form.errors.overdue_days" class="ods-error">{{ form.errors.overdue_days }}</p>
                    </div>
                </div>
            </UiCard>

            <div class="flex items-center justify-end gap-3">
                <span v-if="form.isDirty" class="text-sm text-ink-700">Há alterações não salvas.</span>
                <UiButton type="submit" variant="primary" :loading="form.processing" :disabled="!form.isDirty">Salvar</UiButton>
            </div>
        </div>

        <UiCard title="Situação">
            <dl class="space-y-3 text-sm">
                <div class="flex items-start justify-between gap-3">
                    <dt class="text-ink-700">Lembrete de vencimento</dt>
                    <dd class="flex items-center gap-1 text-right" :class="reminders.before_ready.ready ? 'text-success-600' : 'text-warning-600'">
                        <component :is="reminders.before_ready.ready ? CircleCheck : CircleAlert" :size="16" filled class="shrink-0" />{{ reminders.before_ready.ready ? 'pronto' : 'indisponível' }}
                    </dd>
                </div>
                <p v-if="issue(reminders.before_ready)" class="-mt-2 text-xs text-ink-700">{{ issue(reminders.before_ready) }}</p>
                <div class="flex items-start justify-between gap-3">
                    <dt class="text-ink-700">Cobrança em atraso</dt>
                    <dd class="flex items-center gap-1 text-right" :class="reminders.overdue_ready.ready ? 'text-success-600' : 'text-warning-600'">
                        <component :is="reminders.overdue_ready.ready ? CircleCheck : CircleAlert" :size="16" filled class="shrink-0" />{{ reminders.overdue_ready.ready ? 'pronto' : 'indisponível' }}
                    </dd>
                </div>
                <p v-if="issue(reminders.overdue_ready)" class="-mt-2 text-xs text-ink-700">{{ issue(reminders.overdue_ready) }}</p>
                <div class="flex justify-between gap-3"><dt class="text-ink-700">Enviados no mês</dt><dd class="tabular-nums">{{ reminders.sent_month }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-700">Sem celular do administrador</dt><dd class="tabular-nums">{{ reminders.skipped_month }}</dd></div>
            </dl>
            <p class="mt-4 text-xs text-ink-700">Vão para os administradores da conta com celular (os confirmados primeiro), todo dia às 09:00 de Brasília, pelo agendador (<code>billing:sms-reminders</code>). Cada etapa sai uma vez por fatura e não conta na cota de SMS do plano.</p>
            <Link v-if="has('superadmin.integrations')" :href="route('superadmin.sms.index', { tab: 'actions' })" class="mt-3 inline-block text-sm text-accent-600 hover:underline">Editar os textos em SMS › Mensagens</Link>
        </UiCard>
    </form>
</template>
