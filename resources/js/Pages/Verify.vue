<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ShieldCheck, ShieldX, UploadFilled } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatCnpj } from '@/lib/cnpj';
import { formatDateTime } from '@/lib/format';
import type { EnvelopeProofInfo } from '@/types';

interface LiveSeal { ok: boolean; integrity: boolean; covers_whole_file: boolean; chain: boolean; development: boolean; signed_at: string | null; errors: string[]; signer: { subject_name: string | null; cnpj: string | null; issuer_name: string | null } | null }
interface Result {
    valid: boolean;
    match: 'contract' | 'certificate' | 'erased' | 'original' | null;
    /** Documento de um envelope excluído (match erased): a data da conclusão, "19/11/2026". */
    completed_on?: string | null;
    /** Comprovante com o selo ICP-Brasil; false no que não tem selo. */
    sealed?: boolean;
    envelope_id?: string;
    subject?: string;
    completed_at?: string;
    /** Fuso das horas da trilha (o de quem enviou). */
    timezone?: { name: string; label: string };
    final_sha256?: string;
    signers?: { name: string; signed_at: string; method: string }[];
    /** Com match original: a resposta é a de um PDF enviado, não a de um hash. */
    file?: boolean;
    /** Quantas assinaturas tem o envelope do documento original (match original), sem os nomes. */
    signatures?: number;
    timestamp?: EnvelopeProofInfo | null;
    seal?: EnvelopeProofInfo | null;
    live?: { timestamp: { ok: boolean; reason: string | null } | null; seal: LiveSeal | null };
}
const props = defineProps<{ hash: string | null; result: Result | null; siteUrl?: string | null; uploadLimit: number }>();
const h = ref(props.hash ?? '');
const form = useForm<{ file: File | null }>({ file: null });
const limit = computed(() => `${Math.floor(props.uploadLimit / 1048576)} MB`);
/** O hash da resposta foi calculado neste navegador, de um PDF maior que o limite do envio. */
const local = ref(false);
const hashing = ref(false);
const busyFile = computed(() => form.processing || hashing.value);
function upload(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = ''; // o mesmo arquivo pode ser escolhido de novo
    if (!file) return;
    form.clearErrors();
    h.value = '';
    local.value = false;
    if (file.size > props.uploadLimit) return void checkLocally(file);
    form.file = file;
    form.post(route('verify.check'), { forceFormData: true });
}
/** PDF acima do limite do envio: o navegador calcula o SHA-256, e só ele vai ao servidor. */
async function checkLocally(file: File) {
    hashing.value = true;
    try {
        const digest = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
        const sha = [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
        router.get(route('verify.show', sha), {}, { preserveState: true, onSuccess: () => (local.value = true), onFinish: () => (hashing.value = false) });
    } catch {
        // Navegador sem a função (fora do HTTPS) ou sem memória para um arquivo deste tamanho.
        form.setError('file', `Este PDF passa de ${limit.value}, o limite do envio. Calcule o hash SHA-256 dele no computador e cole no campo abaixo.`);
        hashing.value = false;
    }
}
const checkingHash = ref(false);
const validHash = computed(() => /^[a-f0-9]{64}$/i.test(h.value.trim()));
/** Por que o "Verificar hash" está desabilitado (a dica do UiTooltip); null quando dá para verificar. */
const hashHint = computed(() => (busyFile.value ? 'Espere a verificação do PDF terminar.' : validHash.value ? null : 'Cole os 64 caracteres do hash SHA-256.'));
function verifyHash() {
    if (!validHash.value || checkingHash.value || busyFile.value) return;
    checkingHash.value = true;
    router.get(route('verify.show', h.value.trim()), {}, { onFinish: () => (checkingHash.value = false) });
}
const r = computed(() => props.result);
/** O envelope foi excluído, e o arquivo é o documento assinado dele. */
const erased = computed(() => r.value?.match === 'erased');
/** É o documento de antes das assinaturas: o "SHA-256 original" impresso na trilha. */
const original = computed(() => r.value?.match === 'original');
/** O próprio arquivo original em mãos, enviado ou calculado aqui: não é o número copiado da trilha. */
const originalFile = computed(() => original.value && (r.value?.file || local.value));
const liveSeal = computed(() => r.value?.live?.seal ?? null);
const liveTs = computed(() => r.value?.live?.timestamp ?? null);
/** As horas saem no fuso da trilha, com ele escrito ao lado da conclusão. */
const tz = computed(() => r.value?.timezone?.name);
const headline = computed(() => {
    if (!r.value) return '';
    if (r.value.valid) return r.value.match === 'contract' ? 'Contrato final registrado e íntegro' : `Comprovante ${r.value.sealed ? 'selado ' : ''}registrado e íntegro`;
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
        <div v-if="r" class="mb-8 space-y-6">
            <!-- Veredito -->
            <UiAlert v-if="r.valid" tone="success" :icon="ShieldCheck" :title="headline" />
            <UiAlert v-else-if="erased" tone="accent" :icon="ShieldCheck" title="Documento concluído no ODSign">
                Este arquivo é igual ao documento assinado concluído em {{ r.completed_on }}. Quem enviou excluiu o envelope, e o ODSign não guarda mais os dados dele. Os nomes e as horas das assinaturas estão na trilha, no fim deste PDF.
            </UiAlert>
            <UiAlert v-else-if="originalFile" tone="accent" :icon="ShieldCheck" title="Documento original, sem as assinaturas">
                Este arquivo é o documento como estava antes de ser assinado. Ele foi concluído no ODSign, mas as assinaturas estão em outro PDF: envie abaixo o documento assinado para conferi-las.
            </UiAlert>
            <UiAlert v-else-if="original" tone="success" :icon="ShieldCheck" title="Documento concluído no ODSign">
                <template v-if="r.envelope_id">Este é o “SHA-256 original” da trilha de assinaturas. Confira se o envelope e a data abaixo são os mesmos da sua trilha.</template>
                <template v-else>Este é o “SHA-256 original” da trilha de assinaturas. O mesmo documento foi concluído em mais de um envelope.</template>
                Para ver quem assinou e saber se o seu PDF não foi alterado, envie abaixo o documento assinado.
            </UiAlert>
            <UiAlert v-else tone="danger" :icon="ShieldX" :title="headline">O hash SHA-256 não corresponde a nenhum documento assinado, documento original nem comprovante. Qualquer alteração no arquivo muda o hash.</UiAlert>

            <!-- Dados do envelope registrado -->
            <dl v-if="r.valid" class="ods-properties">
                <UiDetail property label="Assunto" :value="r.subject" />
                <UiDetail property label="Envelope" :value="r.envelope_id" />
                <UiDetail property label="Concluído em" :value="[formatDateTime(r.completed_at, tz), r.timezone?.label].filter(Boolean).join(' · ')" />
                <UiDetail v-if="r.signers?.length" property label="Assinaturas">
                    <ul class="space-y-2 sm:py-2.5">
                        <li v-for="s in r.signers" :key="s.name + s.signed_at">
                            {{ s.name }} · {{ formatDateTime(s.signed_at, tz) }}<span class="ods-list-detail">{{ s.method }}</span>
                        </li>
                    </ul>
                </UiDetail>
            </dl>
            <dl v-else-if="original && r.envelope_id" class="ods-properties">
                <UiDetail property label="Envelope" :value="r.envelope_id" />
                <UiDetail property label="Concluído em" :value="[formatDateTime(r.completed_at, tz), r.timezone?.label].filter(Boolean).join(' · ')" />
                <UiDetail v-if="r.signatures" property label="Assinaturas" :value="String(r.signatures)" />
            </dl>

            <ul class="ods-panel divide-y divide-outline-variant">
                <!-- 1) Correspondência de hash -->
                <li class="ods-list-item ods-list-item--top">
                    <component :is="icon(r.valid || erased || original)" :size="20" :class="tone(r.valid || erased || original)" aria-hidden="true" />
                    <div class="ods-list-text">
                        <p class="flex min-h-6 items-center font-medium">Correspondência de hash (SHA-256)</p>
                        <p class="mt-1 text-on-surface-variant">
                            <template v-if="r.match === 'contract'">O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.</template>
                            <template v-else-if="r.match === 'certificate'">O SHA-256 deste arquivo é o de um comprovante {{ r.sealed ? 'selado ' : '' }}deste envelope. Contrato final vinculado: <span class="break-all">{{ r.final_sha256 }}</span></template>
                            <template v-else-if="erased">O SHA-256 deste arquivo é o do documento assinado, registrado na exclusão do envelope.</template>
                            <template v-else-if="original">Este SHA-256 é o do documento original, registrado no envio e impresso na trilha.</template>
                            <template v-else>Nenhum arquivo registrado com este SHA-256.</template>
                        </p>
                        <p class="mt-1 text-xs break-all text-on-surface-variant">{{ hash }}</p>
                    </div>
                </li>

                <!-- 2) Carimbo do tempo -->
                <ProofStatus v-if="r.valid" kind="timestamp" :proof="r.timestamp ?? null" :tz="tz" compact>
                    <p v-if="liveTs" class="mt-2 flex items-start gap-2 text-sm">
                        <component :is="icon(liveTs.ok)" :size="18" class="mt-px shrink-0" :class="tone(liveTs.ok)" />
                        {{ liveTs.ok ? `Conferido agora: o carimbo da ${r.timestamp?.provider} corresponde a este arquivo (assinatura e cadeia válidas).` : `Conferido agora: ${liveTs.reason}` }}
                    </p>
                </ProofStatus>

                <!-- 3) Selo eletrônico -->
                <ProofStatus v-if="r.valid && !liveSeal" kind="seal" :proof="r.seal ?? null" :tz="tz" compact />
                <li v-if="liveSeal" class="ods-list-item ods-list-item--top">
                    <component :is="icon(liveSeal.ok)" :size="20" :class="tone(liveSeal.ok)" aria-hidden="true" />
                    <div class="ods-list-text">
                        <p class="flex min-h-6 items-center font-medium">Selo eletrônico ICP-Brasil — conferido agora neste arquivo</p>
                        <p v-if="liveSeal.ok" class="mt-1 text-on-surface-variant">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
                        <ul class="mt-2 space-y-1">
                            <li v-for="c in sealChecks" :key="c.label" class="flex items-start gap-2">
                                <component :is="icon(c.ok)" :size="18" class="mt-px shrink-0" :class="tone(c.ok)" />{{ c.label }}
                            </li>
                        </ul>
                        <p v-if="liveSeal.signer" class="mt-2 text-on-surface-variant">
                            Emitente: {{ liveSeal.signer.subject_name }} · CNPJ {{ formatCnpj(liveSeal.signer.cnpj) }} · AC {{ liveSeal.signer.issuer_name }}{{ liveSeal.signed_at ? ` · selado em ${formatDateTime(liveSeal.signed_at, tz)}` : '' }}
                        </p>
                        <p v-if="liveSeal.development" class="mt-1 text-xs font-medium text-warning-600">Credencial de desenvolvimento (fictícia): sem validade jurídica.</p>
                        <p v-for="err in liveSeal.errors" :key="err" class="mt-1 text-danger-600">{{ err }}</p>
                    </div>
                </li>
            </ul>
            <p v-if="local" class="text-xs text-on-surface-variant">O arquivo passa de {{ limit }}: o SHA-256 foi calculado neste navegador, sem enviar o PDF.</p>
            <p v-else-if="r.valid && r.match === 'contract' && !liveTs && r.timestamp?.issued" class="text-xs text-on-surface-variant">Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.</p>
        </div>

        <!-- Enviar o arquivo ou colar o hash -->
        <section :aria-labelledby="r ? 'verify-again' : undefined">
            <h2 v-if="r" id="verify-again" class="ods-section-title mb-4 border-t border-outline-variant pt-6">Verificar outro documento</h2>
            <label for="verify-file" class="ods-dropzone ods-dropzone--center relative">
                <UiSpinner v-if="busyFile" size="md" label="Verificando documento" />
                <span v-else class="ods-dropzone-icon"><UploadFilled :size="24" aria-hidden="true" /></span>
                <span class="ods-dropzone-title">{{ busyFile ? 'Verificando documento…' : 'Enviar o PDF assinado ou o comprovante' }}</span>
                <input id="verify-file" type="file" accept="application/pdf" class="sr-only" :disabled="busyFile || checkingHash" @change="upload" />
            </label>
            <p v-if="form.errors.file" class="ods-error" role="alert">{{ form.errors.file }}</p>
            <!-- O botão na linha da caixa, abaixo do rótulo do campo (28 px). -->
            <form class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-start" @submit.prevent="verifyHash">
                <div class="min-w-0 flex-1"><UiInput id="verify-hash" v-model="h" label="Ou cole o hash SHA-256" help="Use os 64 caracteres do hash, com números de 0 a 9 e letras de A a F." autocomplete="off" autocapitalize="none" spellcheck="false" /></div>
                <UiTooltip class="w-full sm:mt-7 sm:w-auto" :text="hashHint">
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
