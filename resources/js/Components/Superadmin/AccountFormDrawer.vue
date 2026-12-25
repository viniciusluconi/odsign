<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@/icons';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import { maskTaxId } from '@/lib/taxId';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { PASSWORD_MIN } from '@/lib/validation';
import type { Option } from './types';

interface Editable {
    id: number;
    name: string;
    document: string | null;
    email: string | null;
    plan_id: number | null;
    custom_limits: Record<string, number | null>;
}
/**
 * Cadastro da conta: o essencial (nome, documento, e-mail de cobrança e plano) à vista; os limites personalizados
 * recolhidos, com o resumo do que vale; na conta nova, o administrador (opcional) numa seção à parte.
 */
const props = defineProps<{ account: Editable | null; plans: Option[] }>();
const open = defineModel<boolean>('open', { default: false });
const form = useForm({ name: '', document: '', email: '', plan_id: null as number | null, custom_limits: { max_users: null as number | null, max_envelopes_month: null as number | null, max_whatsapp_month: null as number | null, max_sms_month: null as number | null, max_short_links_month: null as number | null, max_custom_links: null as number | null }, admin_name: '', admin_email: '', admin_phone: '', admin_password: '' });
const phoneRequired = computed(() => !!usePage().props.platform?.phone_required);

const LIMITS = [
    { key: 'max_users', label: 'Usuários', short: 'usuários' },
    { key: 'max_envelopes_month', label: 'Envelopes por mês', short: 'envelopes/mês' },
    { key: 'max_whatsapp_month', label: 'WhatsApp por mês', short: 'WhatsApp/mês' },
    { key: 'max_sms_month', label: 'SMS por mês', short: 'SMS/mês' },
    { key: 'max_short_links_month', label: 'Links curtos por mês', short: 'links curtos/mês' },
    { key: 'max_custom_links', label: 'Finais personalizados', short: 'finais personalizados' },
] as const;
/** Campo numérico vazio chega como '' (v-model.number): conta como "do plano". */
const customLimits = computed(() => LIMITS.filter((l) => form.custom_limits[l.key] !== null && String(form.custom_limits[l.key]) !== ''));
const limitsSummary = computed(() => (customLimits.value.length ? customLimits.value.map((l) => `${Number(form.custom_limits[l.key]).toLocaleString('pt-BR')} ${l.short}`).join(' · ') : 'Usa os limites do plano'));
const showLimits = ref(false);
/** Abre sozinho com erro num limite. */
const limitsOpen = computed(() => showLimits.value || LIMITS.some((l) => !!form.errors[`custom_limits.${l.key}`]));

watch(open, (v) => {
    if (!v) return;
    const a = props.account;
    form.defaults({
        name: a?.name ?? '', document: a?.document ?? '', email: a?.email ?? '', plan_id: a?.plan_id ?? null,
        custom_limits: { max_users: a?.custom_limits?.max_users ?? null, max_envelopes_month: a?.custom_limits?.max_envelopes_month ?? null, max_whatsapp_month: a?.custom_limits?.max_whatsapp_month ?? null, max_sms_month: a?.custom_limits?.max_sms_month ?? null, max_short_links_month: a?.custom_limits?.max_short_links_month ?? null, max_custom_links: a?.custom_limits?.max_custom_links ?? null },
        admin_name: '', admin_email: '', admin_phone: '', admin_password: '',
    });
    form.reset();
    form.clearErrors();
    showLimits.value = false;
});
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (open.value = false) };
    // O plano só vai na conta nova (na existente, ele muda pela assinatura).
    if (props.account) form.transform(({ name, document, email, custom_limits }) => ({ name, document, email, custom_limits })).put(route('superadmin.accounts.update', props.account.id), o);
    else form.transform((d) => d).post(route('superadmin.accounts.store'), o);
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="account ? 'Editar conta' : 'Nova conta'">
        <form id="acc-form" class="space-y-6" @submit.prevent="submit">
            <UiInput id="acc-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                <UiInput id="acc-document" :model-value="form.document" label="CPF ou CNPJ" :error="form.errors.document" @update:model-value="(v) => (form.document = maskTaxId(String(v ?? ''), true))" />
                <UiInput id="acc-email" v-model="form.email" label="E-mail de cobrança" type="email" :error="form.errors.email" />
            </div>
            <!-- Conta nova começa num plano (sem assinatura). Depois, o plano muda só pela assinatura (Ações › Trocar plano, em
                 Cobranças), que cria a cobrança e espelha no Asaas: mudar só o plano aqui deixava a assinatura para trás. -->
            <UiSelect v-if="!account" id="acc-plan" v-model="form.plan_id" label="Plano" placeholder="Sem plano" :options="plans.filter((p) => !p.usage_based).map((p) => ({ value: p.id, label: p.name }))" :error="form.errors.plan_id" help="Define os limites e as funcionalidades da conta." />
            <p v-else class="ods-help">Plano: <b class="font-medium text-on-surface">{{ plans.find((p) => p.id === account?.plan_id)?.name ?? 'sem plano' }}</b>. Para trocar, use Ações › Trocar plano na página da conta (cria a assinatura e a cobrança).</p>

            <!-- Limites personalizados: recolhidos, com o resumo do que vale -->
            <div>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <UiButton variant="ghost" size="sm" class="-ml-3" :aria-expanded="limitsOpen" aria-controls="acc-limits" @click="showLimits = !limitsOpen">
                        <ChevronDown :size="18" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': limitsOpen }" aria-hidden="true" />Limites personalizados
                    </UiButton>
                    <span v-if="!limitsOpen" class="text-sm text-on-surface-variant">{{ limitsSummary }}</span>
                </div>
                <UiCollapse id="acc-limits" :open="limitsOpen">
                    <div class="mt-3 border-l-2 border-outline-control pl-4">
                        <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                            <UiInput v-for="l in LIMITS" :id="`acc-${l.key}`" :key="l.key" v-model.number="form.custom_limits[l.key]" type="number" min="0" :label="l.label" placeholder="Do plano" :error="form.errors[`custom_limits.${l.key}`]" />
                        </div>
                        <p class="ods-help mt-2">Em branco, vale o limite do plano.</p>
                    </div>
                </UiCollapse>
            </div>

            <section v-if="!account" class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="acc-admin-title">
                <div>
                    <h3 id="acc-admin-title" class="ods-section-title">Administrador da conta</h3>
                    <p class="text-sm text-on-surface-variant">Opcional: já cria o acesso de quem vai cuidar da conta.</p>
                </div>
                <UiInput id="acc-admin-name" v-model="form.admin_name" label="Nome" :error="form.errors.admin_name" />
                <UiInput id="acc-admin-email" v-model="form.admin_email" label="E-mail" type="email" :required="!!form.admin_name" :error="form.errors.admin_email" />
                <UiPhoneInput id="acc-admin-phone" v-model="form.admin_phone" label="Celular (WhatsApp)" :required="phoneRequired && !!form.admin_email" :error="form.errors.admin_phone" help="Confirmado pela própria pessoa no primeiro acesso." />
                <UiInput id="acc-admin-password" v-model="form.admin_password" label="Senha" type="password" autocomplete="new-password" :required="!!form.admin_email" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.admin_password" />
            </section>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="acc-form" :loading="form.processing">{{ account ? 'Salvar' : 'Criar conta' }}</UiButton>
        </template>
    </UiDrawer>
</template>
