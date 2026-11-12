<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ShieldCheck, ShieldX, Upload } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import { formatCnpj } from '@/lib/cnpj';
import { formatDate } from '@/lib/format';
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
const props = defineProps<{ hash: string | null; result: Result | null }>();
const h = ref(props.hash ?? '');
const form = useForm<{ file: File | null }>({ file: null });
function upload(e: Event) {
    form.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    if (form.file) form.post(route('verify.check'), { forceFormData: true });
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
const tone = (ok: boolean | null | undefined) => (ok ? 'text-success-600' : ok === false ? 'text-danger-600' : 'text-ink-500');
</script>

<template>
    <Head title="Verificar documento" />
    <AuthLayout title="Verificar documento" subtitle="Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado.">
        <div v-if="r" class="mb-6 space-y-3">
            <div class="rounded-sm p-4" :class="r.valid ? 'bg-success-100' : 'bg-danger-100'">
                <div class="flex items-center gap-2 font-semibold">
                    <ShieldCheck v-if="r.valid" :size="24" filled class="shrink-0 text-success-600" /><ShieldX v-else :size="24" filled class="shrink-0 text-danger-600" />
                    {{ headline }}
                </div>
                <dl v-if="r.valid" class="mt-3 space-y-1 text-sm">
                    <div><dt class="inline font-medium">Assunto: </dt><dd class="inline">{{ r.subject }}</dd></div>
                    <div><dt class="inline font-medium">Envelope: </dt><dd class="inline font-medium tabular-nums text-xs">{{ r.envelope_id }}</dd></div>
                    <div><dt class="inline font-medium">Concluído: </dt><dd class="inline">{{ formatDate(r.completed_at) }}</dd></div>
                    <div v-for="s in r.signers" :key="s.name">✓ {{ s.name }} — {{ formatDate(s.signed_at) }} <span class="text-ink-700">· {{ s.method }}</span></div>
                </dl>
                <p v-else class="mt-2 text-sm">O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash.</p>
            </div>

            <!-- 1) Correspondência de hash -->
            <div class="rounded-sm border border-ink-100 bg-white p-3 text-sm">
                <p class="flex items-center gap-2 font-medium"><component :is="icon(r.valid)" :size="18" filled class="shrink-0" :class="tone(r.valid)" />Correspondência de hash (SHA-256)</p>
                <p class="mt-1 text-ink-700">
                    <template v-if="r.match === 'contract'">O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.</template>
                    <template v-else-if="r.match === 'certificate'">O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado: <span class="font-medium tabular-nums text-xs break-all">{{ r.final_sha256 }}</span></template>
                    <template v-else>Nenhum arquivo registrado com este SHA-256.</template>
                </p>
                <p class="mt-1 font-medium tabular-nums text-xs break-all text-ink-700">{{ hash }}</p>
            </div>

            <!-- 2) Carimbo do tempo -->
            <template v-if="r.valid">
                <ProofStatus kind="timestamp" :proof="r.timestamp ?? null" compact>
                    <p v-if="liveTs" class="mt-2 flex items-start gap-2 text-sm">
                        <component :is="icon(liveTs.ok)" :size="18" filled class="mt-px shrink-0" :class="tone(liveTs.ok)" />
                        {{ liveTs.ok ? 'Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas).' : `Conferido agora: ${liveTs.reason}` }}
                    </p>
                </ProofStatus>
            </template>

            <!-- 3) Selo eletrônico -->
            <ProofStatus v-if="r.valid && !liveSeal" kind="seal" :proof="r.seal ?? null" compact />
            <div v-if="liveSeal" class="rounded-sm border border-ink-100 bg-white p-3 text-sm">
                <p class="flex items-center gap-2 font-medium"><component :is="icon(liveSeal.ok)" :size="18" filled class="shrink-0" :class="tone(liveSeal.ok)" />Selo eletrônico ICP-Brasil — conferido agora neste arquivo</p>
                <p v-if="liveSeal.ok" class="mt-1 text-ink-700">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
                <ul class="mt-2 space-y-1">
                    <li class="flex items-center gap-2"><component :is="icon(liveSeal.integrity)" :size="18" filled class="shrink-0" :class="tone(liveSeal.integrity)" />Integridade do conteúdo assinado</li>
                    <li class="flex items-center gap-2"><component :is="icon(liveSeal.covers_whole_file)" :size="18" filled class="shrink-0" :class="tone(liveSeal.covers_whole_file)" />Nada acrescentado depois do selo</li>
                    <li class="flex items-center gap-2"><component :is="icon(liveSeal.chain)" :size="18" filled class="shrink-0" :class="tone(liveSeal.chain)" />Cadeia até uma raiz oficial da ICP-Brasil</li>
                </ul>
                <p v-if="liveSeal.signer" class="mt-2 text-ink-700">Emitente: {{ liveSeal.signer.subject_name }} · CNPJ {{ formatCnpj(liveSeal.signer.cnpj) }} · AC {{ liveSeal.signer.issuer_name }}{{ liveSeal.signed_at ? ` · selado em ${formatDate(liveSeal.signed_at)}` : '' }}</p>
                <p v-if="liveSeal.development" class="mt-1 text-xs font-medium text-warning-600">Credencial de desenvolvimento (fictícia): sem validade jurídica.</p>
                <p v-for="err in liveSeal.errors" :key="err" class="mt-1 text-danger-600">{{ err }}</p>
            </div>
            <p v-if="r.valid && r.match === 'contract' && !liveTs && r.timestamp?.issued" class="text-xs text-ink-700">Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.</p>
        </div>
        <label class="flex h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-sm border-2 border-dashed border-ink-300 bg-ink-050 text-center text-sm">
            <Upload :size="24" />{{ form.processing ? 'Calculando…' : 'Enviar o PDF assinado ou o comprovante' }}
            <input type="file" accept="application/pdf" class="sr-only" @change="upload" />
        </label>
        <p v-if="form.errors.file" class="ods-error">{{ form.errors.file }}</p>
        <form class="mt-6 space-y-3" @submit.prevent="router.get(route('verify.show', h.trim()))">
            <UiInput v-model="h" label="Ou cole o hash SHA-256" placeholder="64 caracteres hexadecimais" />
            <UiButton type="submit" variant="secondary" block :disabled="h.trim().length !== 64">Verificar hash</UiButton>
        </form>
    </AuthLayout>
</template>
