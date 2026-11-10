<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ShieldCheck, ShieldX, Upload } from '@lucide/vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import { formatDate } from '@/lib/format';

const props = defineProps<{
    hash: string | null;
    result: { valid: boolean; envelope_id?: string; subject?: string; completed_at?: string; signers?: { name: string; signed_at: string }[] } | null;
}>();
const h = ref(props.hash ?? '');
const form = useForm<{ file: File | null }>({ file: null });
function upload(e: Event) {
    form.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    if (form.file) form.post(route('verify.check'), { forceFormData: true });
}
</script>

<template>
    <Head title="Verificar documento" />
    <AuthLayout title="Verificar documento" subtitle="Confira se um PDF assinado é autêntico e não foi alterado.">
        <div v-if="result" class="mb-6 rounded-sm p-4" :class="result.valid ? 'bg-success-100' : 'bg-danger-100'">
            <div class="flex items-center gap-2 font-semibold">
                <ShieldCheck v-if="result.valid" :size="22" class="text-success-600" /><ShieldX v-else :size="22" class="text-danger-600" />
                {{ result.valid ? 'Documento autêntico e íntegro' : 'Documento não encontrado ou alterado' }}
            </div>
            <dl v-if="result.valid" class="mt-3 space-y-1 text-sm">
                <div><dt class="inline font-medium">Assunto: </dt><dd class="inline">{{ result.subject }}</dd></div>
                <div><dt class="inline font-medium">Envelope: </dt><dd class="inline font-mono text-xs">{{ result.envelope_id }}</dd></div>
                <div><dt class="inline font-medium">Concluído: </dt><dd class="inline">{{ formatDate(result.completed_at) }}</dd></div>
                <div v-for="s in result.signers" :key="s.name">✓ {{ s.name }} — {{ formatDate(s.signed_at) }}</div>
            </dl>
            <p v-else class="mt-2 text-sm">O hash SHA-256 não corresponde a nenhum documento concluído. Qualquer alteração no arquivo muda o hash.</p>
        </div>
        <label class="flex h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-sm border-2 border-dashed border-ink-300 bg-ink-050 text-sm">
            <Upload :size="22" />{{ form.processing ? 'Calculando…' : 'Enviar o PDF assinado' }}
            <input type="file" accept="application/pdf" class="sr-only" @change="upload" />
        </label>
        <p v-if="form.errors.file" class="ods-error">{{ form.errors.file }}</p>
        <form class="mt-6 space-y-3" @submit.prevent="router.get(route('verify.show', h.trim()))">
            <UiInput v-model="h" label="Ou cole o hash SHA-256" placeholder="64 caracteres hexadecimais" />
            <UiButton type="submit" variant="secondary" block :disabled="h.trim().length !== 64">Verificar hash</UiButton>
        </form>
    </AuthLayout>
</template>
