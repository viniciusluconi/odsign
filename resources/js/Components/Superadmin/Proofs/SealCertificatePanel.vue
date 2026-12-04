<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, Download, FileKey, Trash2, Upload } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiField, { fieldDescription } from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatCnpj } from '@/lib/cnpj';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, formatDateTime } from '@/lib/format';

export interface SealCertificateInfo {
    id: number;
    status: string;
    status_label: string;
    subject_name: string | null;
    cnpj: string | null;
    issuer_name: string | null;
    serial_hex: string | null;
    fingerprint_sha256: string | null;
    not_before: string | null;
    not_after: string | null;
    policy_oids: string[];
    profile: string | null;
    is_development: boolean;
    key_type: string | null;
    revocation_status: string | null;
    revocation_checked_at: string | null;
    uploaded_at: string | null;
    uploaded_by: string | null;
    retired_at: string | null;
    retired_by: string | null;
    password_configured: boolean;
}
/** Ajuda do arquivo do certificado (embaixo do campo e na descrição dele, para o leitor de tela). */
const CERTIFICATE_HELP = 'Selo eletrônico em software (SE-S) ou e-CNPJ A1 da ICP-Brasil, do CNPJ da operadora.';
export interface SealCheck { key: string; label: string; ok: boolean | null; detail: string }
export interface SealInfo {
    certificate: SealCertificateInfo | null;
    history: SealCertificateInfo[];
    operator_cnpj: string | null;
    report: SealCheck[] | null;
    dev_allowed: boolean;
    roots: number;
    policy: string;
    has_sample: boolean;
}

/** Certificado de selo da operadora: dados públicos, envio/substituição (multipart), remoção e relatório da validação. */
const props = defineProps<{ seal: SealInfo }>();

const cert = computed(() => props.seal.certificate);
const replacing = ref(false);
const { request: confirmRequest, ask } = useConfirm();
const fileInput = ref<HTMLInputElement | null>(null);
const form = useForm<{ certificate: File | null; password: string }>({ certificate: null, password: '' });
const showUpload = computed(() => !cert.value || replacing.value);
const expired = computed(() => !!cert.value?.not_after && Date.parse(cert.value.not_after) < Date.now());
const daysLeft = computed(() => (cert.value?.not_after ? Math.floor((Date.parse(cert.value.not_after) - Date.now()) / 86400000) : null));

function pick(e: Event) {
    form.certificate = (e.target as HTMLInputElement).files?.[0] ?? null;
}
function submit() {
    form.post(route('superadmin.integrations.seal.store'), {
        forceFormData: true,
        preserveScroll: true,
        // A senha nunca fica no formulário depois do envio, com sucesso ou não.
        onFinish: () => form.reset('password'),
        onSuccess: () => {
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
            replacing.value = false;
        },
    });
}
/** Remover não tem volta: o arquivo e a senha saem do cofre (ConfirmDialog com o impacto). */
function remove() {
    ask({
        title: 'Remover o certificado do selo?',
        details: cert.value ? [{ label: 'Certificado', value: cert.value.subject_name ?? '—' }, { label: 'Validade', value: `até ${formatDate(cert.value.not_after, false)}` }] : undefined,
        body: ['O arquivo e a senha são apagados do cofre e o selo é desligado. Comprovantes já selados continuam válidos e não mudam; novos envelopes ficam sem selo até outro certificado ser enviado.'],
        confirm: 'Remover certificado',
        danger: true,
        run: (done) => router.delete(route('superadmin.integrations.seal.destroy'), { preserveScroll: true, onFinish: done }),
    });
}
const REVOCATION: Record<string, string> = { good: 'Não revogado', revoked: 'Revogado', unknown: 'Não confirmada', not_checked: 'Não conferida' };
const checkIcon = (ok: boolean | null) => (ok === true ? CircleCheck : ok === false ? CircleAlert : CircleMinus);
const checkTone = (ok: boolean | null) => (ok === true ? 'text-success-600' : ok === false ? 'text-danger-600' : 'text-on-surface-variant');
</script>

<template>
    <div class="space-y-6">
        <UiCard title="Certificado do selo (.pfx/.p12)">
            <template v-if="cert">
                <div class="flex flex-wrap items-center gap-2">
                    <FileKey :size="20" class="text-accent-600" />
                    <p class="font-medium">{{ cert.subject_name }}</p>
                    <UiBadge :tone="expired ? 'danger' : 'success'">{{ expired ? 'Expirado' : cert.status_label }}</UiBadge>
                    <UiBadge :tone="cert.is_development ? 'warning' : 'accent'">{{ cert.is_development ? 'Desenvolvimento (fictício)' : cert.profile }}</UiBadge>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
                    <UiDetail stacked label="Razão social" :value="cert.subject_name" />
                    <UiDetail stacked label="CNPJ"><span class="tabular-nums">{{ formatCnpj(cert.cnpj) }}</span></UiDetail>
                    <UiDetail stacked label="Emissor (AC)" :value="cert.issuer_name" />
                    <UiDetail stacked label="Validade">
                        <span class="tabular-nums">{{ formatDate(cert.not_before, false) }} a {{ formatDate(cert.not_after, false) }}</span><span v-if="daysLeft !== null && daysLeft >= 0 && daysLeft <= 30" class="text-warning-600"> · {{ daysLeft === 0 ? 'vence hoje' : daysLeft === 1 ? 'vence em 1 dia' : `vence em ${daysLeft} dias` }}</span>
                    </UiDetail>
                    <UiDetail stacked label="Situação de revogação">
                        {{ REVOCATION[cert.revocation_status ?? 'not_checked'] ?? cert.revocation_status }}<span v-if="cert.revocation_checked_at" class="text-on-surface-variant"> · conferida em {{ formatDateTime(cert.revocation_checked_at) }}</span>
                    </UiDetail>
                    <UiDetail stacked label="Senha" :value="cert.password_configured ? 'Configurada' : 'Não configurada'" />
                    <UiDetail stacked label="Chave" :value="cert.key_type" />
                    <UiDetail stacked label="Enviado por">{{ cert.uploaded_by ?? '—' }} · {{ formatDateTime(cert.uploaded_at) }}</UiDetail>
                    <UiDetail stacked class="sm:col-span-2" label="Impressão SHA-256 do certificado"><span class="text-xs font-medium break-all tabular-nums">{{ cert.fingerprint_sha256 }}</span></UiDetail>
                    <UiDetail stacked class="sm:col-span-2" label="Políticas"><span class="text-xs font-medium break-all tabular-nums">{{ cert.policy_oids.join(', ') || '—' }}</span></UiDetail>
                </dl>
                <!-- Remover fica afastado das outras ações (à direita no computador). -->
                <div class="mt-4 flex flex-wrap gap-2 border-t border-outline-variant pt-4">
                    <UiButton v-if="!replacing" variant="secondary" size="sm" @click="replacing = true"><Upload :size="18" />Substituir certificado</UiButton>
                    <UiButton v-if="seal.has_sample" variant="ghost" size="sm" :href="route('superadmin.integrations.seal.sample')"><Download :size="18" />PDF do último teste</UiButton>
                    <UiButton variant="secondary-danger" size="sm" class="sm:ml-auto" @click="remove"><Trash2 :size="18" />Remover</UiButton>
                </div>
            </template>
            <p v-else class="text-sm text-on-surface-variant">Nenhum certificado enviado. O selo só pode ser ativado depois que um certificado ICP-Brasil do CNPJ da operadora, selo eletrônico em software (SE-S) ou e-CNPJ A1, passar em todas as conferências.</p>

            <form v-if="showUpload" class="mt-4 space-y-4 border-t border-outline-variant pt-4" @submit.prevent="submit">
                <p v-if="cert" class="text-sm text-on-surface-variant">O novo certificado é validado por completo (e sela um PDF de teste) antes de substituir o atual. Envelopes já selados não mudam.</p>
                <UiField label="Arquivo do certificado (.pfx ou .p12)" :error="form.errors.certificate" :help="CERTIFICATE_HELP" for="seal-file">
                    <input id="seal-file" ref="fileInput" type="file" :aria-describedby="fieldDescription('seal-file', form.errors.certificate, CERTIFICATE_HELP)" :aria-invalid="form.errors.certificate ? true : undefined" accept=".pfx,.p12,application/x-pkcs12" class="block w-full text-sm file:mr-3 file:rounded-sm file:border file:border-outline file:bg-surface file:px-3 file:py-1.5 file:text-sm" @change="pick" />
                </UiField>
                <UiInput id="seal-password" v-model="form.password" type="password" label="Senha do arquivo" autocomplete="new-password" :error="form.errors.password" help="Usada só para abrir o arquivo; fica cifrada no cofre do selo e nunca é exibida." />
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <UiButton v-if="cert" variant="ghost" @click="((replacing = false), form.reset())">Cancelar</UiButton>
                    <UiTooltip :text="!form.certificate ? 'Escolha o arquivo do certificado.' : !form.password ? 'Digite a senha do arquivo.' : null">
                        <UiButton variant="primary" type="submit" class="max-sm:w-full" :loading="form.processing" :disabled="!form.certificate || !form.password">Validar e ativar</UiButton>
                    </UiTooltip>
                </div>
            </form>
        </UiCard>

        <UiCard v-if="seal.report?.length" title="Resultado da última validação">
            <ul class="space-y-2">
                <li v-for="c in seal.report" :key="c.key" class="flex items-start gap-2 text-sm">
                    <component :is="checkIcon(c.ok)" :size="18" class="mt-px shrink-0" :class="checkTone(c.ok)" />
                    <span><b class="font-medium">{{ c.label }}:</b> {{ c.detail }}</span>
                </li>
            </ul>
        </UiCard>

        <UiAlert v-if="seal.dev_allowed" tone="warning" title="Ambiente de desenvolvimento">
            Fora de produção, a raiz fictícia gerada por <code>php artisan seal:dev-credential</code> também é aceita, para testar o mecanismo. Em produção, só as {{ seal.roots }} raízes oficiais da ICP-Brasil valem: o perfil real (SE-S ou e-CNPJ A1), o CNPJ, a cadeia oficial e a LCR da AC só são conferidos quando o superadmin envia o certificado de produção.
        </UiAlert>

        <UiCard v-if="seal.history.length" title="Certificados anteriores">
            <ul class="divide-y divide-outline-variant text-sm">
                <li v-for="h in seal.history" :key="h.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ h.subject_name }} · {{ formatCnpj(h.cnpj) }} · até {{ formatDate(h.not_after, false) }}</span>
                    <span class="text-xs text-on-surface-variant">{{ h.status_label }} por {{ h.retired_by ?? '—' }} em {{ formatDateTime(h.retired_at) }}</span>
                </li>
            </ul>
        </UiCard>

        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
