<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ShieldCheck, ShieldX, Upload } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatCnpj } from '@/lib/cnpj';
import { formatDateTime } from '@/lib/format';
import type { EnvelopeProofInfo } from '@/types';

interface LiveSeal { ok: boolean; integrity: boolean; covers_whole_file: boolean; chain: boolean; development: boolean; signed_at: string | null; errors: string[]; signer: { subject_name: string | null; cnpj: string | null; issuer_name: string | null } | null }
interface Result {
    valid: boolean;
    match: 'contract' | 'certificate' | null;
    envelope_id?: string;
    subject?: string;
    completed_at?: string;
    final_sha256?: string;
    signers?: { name: string; signed_at: string; method: string }[];
    timestamp?: EnvelopeProofInfo | null;
    seal?: EnvelopeProofInfo | null;
    live?: { timestamp: { ok: boolean; reason: string | null } | null; seal: LiveSeal | null };
}
const props = defineProps<{ hash: string | null; result: Result | null; siteUrl?: string | null }>();
const h = ref(props.hash ?? '');
const form = useForm<{ file: File | null }>({ file: null });
function upload(e: Event) {
    form.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    if (form.file) form.post(route('verify.check'), { forceFormData: true });
}
const checkingHash = ref(false);
const validHash = computed(() => /^[a-f0-9]{64}$/i.test(h.value.trim()));
/** Por que o "Verificar hash" está desabilitado (a dica do UiTooltip); null quando dá para verificar. */
const hashHint = computed(() => (form.processing ? 'Espere a verificação do PDF terminar.' : validHash.value ? null : 'Cole os 64 caracteres do hash SHA-256.'));
function verifyHash() {
    if (!validHash.value || checkingHash.value || form.processing) return;
    checkingHash.value = true;
    router.get(route('verify.show', h.value.trim()), {}, { onFinish: () => (checkingHash.value = false) });
}
const r = computed(() => props.result);
const liveSeal = computed(() => r.value?.live?.seal ?? null);
const liveTs = computed(() => r.value?.live?.timestamp ?? null);
const headline = computed(() => {
    if (!r.value) return '';
    if (r.value.valid) return r.value.match === 'certificate' ? 'Comprovante selado registrado e íntegro' : 'Contrato final registrado e íntegro';
    return liveSeal.value?.ok ? 'Selo válido, mas o arquivo não está registrado aqui' : 'Documento não encontrado ou alterado';
});
const icon = (ok: boolean | null | undefined) => (ok ? CircleCheck : ok === false ? CircleAlert : CircleMinus);
const tone = (ok: boolean | null | undefined) => (ok ? 'text-success-600' : ok === false ? 'text-danger-600' : 'text-on-surface-variant');
const sealChecks = computed(() =>
    liveSeal.value
        ? [
              { ok: liveSeal.value.integrity, label: 'Integridade do conteúdo assinado' },
              { ok: liveSeal.value.covers_whole_file, label: 'Nada acrescentado depois do selo' },
              { ok: liveSeal.value.chain, label: 'Cadeia até uma raiz oficial da ICP-Brasil' },
          ]
        : [],
);
</script>

<template>
    <Head title="Verificar documento" />
    <AuthLayout title="Verificar documento" subtitle="Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado." wide>
        <div v-if="r" class="mb-8 space-y-3">
            <!-- Veredito -->
            <div class="flex items-start gap-3 rounded-lg border p-4" :class="r.valid ? 'border-success-600 bg-success-100' : 'border-danger-600 bg-danger-100'" role="status">
                <ShieldCheck v-if="r.valid" :size="24" class="shrink-0 text-success-600" /><ShieldX v-else :size="24" class="shrink-0 text-danger-600" />
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ headline }}</p>
                    <p v-if="!r.valid" class="mt-1 text-sm">O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash.</p>
                </div>
            </div>

            <!-- Dados do envelope registrado -->
            <dl v-if="r.valid" class="divide-y divide-outline-variant rounded-lg border border-outline-variant text-sm">
                <div class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[8.5rem_1fr] sm:gap-4">
                    <dt class="text-on-surface-variant">Assunto</dt>
                    <dd class="font-medium break-words">{{ r.subject }}</dd>
                </div>
                <div class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[8.5rem_1fr] sm:gap-4">
                    <dt class="text-on-surface-variant">Envelope</dt>
                    <dd class="font-medium break-all tabular-nums">{{ r.envelope_id }}</dd>
                </div>
                <div class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[8.5rem_1fr] sm:gap-4">
                    <dt class="text-on-surface-variant">Concluído em</dt>
                    <dd class="tabular-nums">{{ formatDateTime(r.completed_at) }}</dd>
                </div>
                <div v-if="r.signers?.length" class="grid grid-cols-1 gap-1 px-4 py-3 sm:grid-cols-[8.5rem_1fr] sm:gap-4">
                    <dt class="text-on-surface-variant">Assinaturas</dt>
                    <dd>
                        <ul class="space-y-2">
                            <li v-for="s in r.signers" :key="s.name + s.signed_at" class="flex items-start gap-2">
                                <CircleCheck :size="18" class="mt-px shrink-0 text-success-600" aria-hidden="true" />
                                <span class="min-w-0">
                                    <span class="font-medium">{{ s.name }}</span>
                                    <span class="text-on-surface-variant tabular-nums"> · {{ formatDateTime(s.signed_at) }}</span>
                                    <span class="block text-xs text-on-surface-variant">{{ s.method }}</span>
                                </span>
                            </li>
                        </ul>
                    </dd>
                </div>
            </dl>

            <!-- 1) Correspondência de hash -->
            <div class="flex items-start gap-2 rounded-lg border border-outline-variant p-3 text-sm">
                <component :is="icon(r.valid)" :size="18" class="mt-px shrink-0" :class="tone(r.valid)" />
                <div class="min-w-0 flex-1">
                    <p class="font-medium">Correspondência de hash (SHA-256)</p>
                    <p class="mt-1 text-on-surface-variant">
                        <template v-if="r.match === 'contract'">O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.</template>
                        <template v-else-if="r.match === 'certificate'">O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado: <span class="text-xs font-medium break-all tabular-nums">{{ r.final_sha256 }}</span></template>
                        <template v-else>Nenhum arquivo registrado com este SHA-256.</template>
                    </p>
                    <p class="mt-1 text-xs font-medium break-all text-on-surface-variant tabular-nums">{{ hash }}</p>
                </div>
            </div>

            <!-- 2) Carimbo do tempo -->
            <ProofStatus v-if="r.valid" kind="timestamp" :proof="r.timestamp ?? null" compact>
                <p v-if="liveTs" class="mt-2 flex items-start gap-2 text-sm">
                    <component :is="icon(liveTs.ok)" :size="18" class="mt-px shrink-0" :class="tone(liveTs.ok)" />
                    {{ liveTs.ok ? `Conferido agora: o carimbo da ${r.timestamp?.provider} corresponde a este arquivo (assinatura e cadeia válidas).` : `Conferido agora: ${liveTs.reason}` }}
                </p>
            </ProofStatus>

            <!-- 3) Selo eletrônico -->
            <ProofStatus v-if="r.valid && !liveSeal" kind="seal" :proof="r.seal ?? null" compact />
            <div v-if="liveSeal" class="flex items-start gap-2 rounded-lg border border-outline-variant p-3 text-sm">
                <component :is="icon(liveSeal.ok)" :size="18" class="mt-px shrink-0" :class="tone(liveSeal.ok)" />
                <div class="min-w-0 flex-1">
                    <p class="font-medium">Selo eletrônico ICP-Brasil — conferido agora neste arquivo</p>
                    <p v-if="liveSeal.ok" class="mt-1 text-on-surface-variant">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
                    <ul class="mt-2 space-y-1">
                        <li v-for="c in sealChecks" :key="c.label" class="flex items-start gap-2">
                            <component :is="icon(c.ok)" :size="18" class="mt-px shrink-0" :class="tone(c.ok)" />{{ c.label }}
                        </li>
                    </ul>
                    <p v-if="liveSeal.signer" class="mt-2 text-on-surface-variant">
                        Emitente: {{ liveSeal.signer.subject_name }} · CNPJ {{ formatCnpj(liveSeal.signer.cnpj) }} · AC {{ liveSeal.signer.issuer_name }}{{ liveSeal.signed_at ? ` · selado em ${formatDateTime(liveSeal.signed_at)}` : '' }}
                    </p>
                    <p v-if="liveSeal.development" class="mt-1 text-xs font-medium text-warning-600">Credencial de desenvolvimento (fictícia): sem validade jurídica.</p>
                    <p v-for="err in liveSeal.errors" :key="err" class="mt-1 text-danger-600">{{ err }}</p>
                </div>
            </div>
            <p v-if="r.valid && r.match === 'contract' && !liveTs && r.timestamp?.issued" class="text-xs text-on-surface-variant">Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.</p>
        </div>

        <!-- Enviar o arquivo ou colar o hash -->
        <section :aria-labelledby="r ? 'verify-again' : undefined">
            <h2 v-if="r" id="verify-again" class="mb-3 border-t border-outline-variant pt-6 text-base font-semibold">Verificar outro documento</h2>
            <label for="verify-file" class="relative flex min-h-32 flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-outline bg-surface-container-low px-4 py-6 text-center text-sm transition-colors hover:border-primary hover:bg-primary-container">
                <UiSpinner v-if="form.processing" size="md" label="Calculando" />
                <Upload v-else :size="24" class="text-accent-600" />
                <span class="font-medium">{{ form.processing ? 'Calculando…' : 'Enviar o PDF assinado ou o comprovante' }}</span>
                <input id="verify-file" type="file" accept="application/pdf" class="sr-only" :disabled="form.processing || checkingHash" @change="upload" />
            </label>
            <p v-if="form.errors.file" class="ods-error" role="alert">{{ form.errors.file }}</p>
            <form class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="verifyHash">
                <div class="min-w-0 flex-1"><UiInput id="verify-hash" v-model="h" label="Ou cole o hash SHA-256" help="Use os 64 caracteres do hash, com números de 0 a 9 e letras de A a F." autocomplete="off" autocapitalize="none" spellcheck="false" /></div>
                <UiTooltip class="w-full sm:w-auto" :text="hashHint">
                    <UiButton type="submit" variant="secondary" class="w-full" :loading="checkingHash" :disabled="!!hashHint">Verificar hash</UiButton>
                </UiTooltip>
            </form>
        </section>
        <!-- Quem verifica conhece a plataforma que emitiu as provas (link discreto, com a campanha da verificação). -->
        <p v-if="siteUrl" class="mt-8 border-t border-outline-variant pt-5 text-center text-sm text-on-surface-variant">
            Verificado pelo {{ $page.props.app.name }} · <a :href="siteUrl" target="_blank" rel="noopener" class="ods-hit font-medium text-accent-600 hover:underline">conheça a plataforma<span class="sr-only"> (abre em outra aba)</span></a>
        </p>
    </AuthLayout>
</template>
