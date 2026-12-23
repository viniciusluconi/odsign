<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { formatDate, todayISO } from '@/lib/format';

/** Estender o teste grátis ou os dias grátis da conta: quantos dias e o motivo (os dois vão para o log). */
export interface ExtendTarget {
    type: 'trial' | 'free';
    accountId: number;
    /** Último dia atual (aaaa-mm-dd). */
    until: string | null;
    /** Envios parados no fim dos dias grátis: estender solta. */
    reactivates?: boolean;
}
const target = defineModel<ExtendTarget | null>('target', { default: null });
const open = computed({ get: () => !!target.value, set: (v) => !v && !form.processing && (target.value = null) });
const form = useForm({ type: 'trial' as 'trial' | 'free', days: 7 as number | string, reason: '' });
watch(target, (t) => {
    if (!t) return;
    form.defaults({ type: t.type, days: 7, reason: '' });
    form.reset();
    form.clearErrors();
});
/** O novo último dia: os dias somados ao último dia atual (ou a hoje, se ele já passou). */
const preview = computed(() => {
    const n = Number(form.days);
    if (!target.value || !Number.isInteger(n) || n < 1) return null;
    const today = todayISO();
    const base = target.value.until && target.value.until >= today ? target.value.until : null;
    const d = new Date(`${base ?? today}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + (base ? n : n - 1));
    return d.toISOString().slice(0, 10);
});
const submit = () => target.value && form.post(route('superadmin.accounts.extend', target.value.accountId), { preserveScroll: true, onSuccess: () => (target.value = null) });
</script>

<template>
    <UiModal v-model:open="open" :title="target?.type === 'free' ? 'Estender os dias grátis' : 'Estender o teste grátis'" size="sm" :dismissible="!form.processing">
        <form v-if="target" id="extend-form" class="space-y-6" @submit.prevent="submit">
            <p class="text-sm">Hoje vale até <b class="font-medium">{{ formatDate(target.until, false) }}</b>. Os dias somam a partir dele (ou de hoje, se já passou), e o aviso de fim sai de novo antes do novo último dia.</p>
            <p v-if="target.reactivates" class="text-sm">Os envios da conta pararam no fim dos dias grátis: estender os solta na hora.</p>
            <div class="sm:w-1/2 sm:pr-1.5">
                <UiInput id="extend-days" v-model="form.days" type="number" min="1" max="90" label="Dias a mais" required :error="form.errors.days" :help="preview ? `Novo último dia: ${formatDate(preview, false)}` : 'De 1 a 90 dias.'" />
            </div>
            <UiInput id="extend-reason" v-model="form.reason" label="Motivo" required maxlength="200" placeholder="Ex.: negociação em andamento, instabilidade no envio" :error="form.errors.reason" help="Fica na aba Atividade da conta." />
        </form>
        <template #footer>
            <UiButton variant="ghost" :disabled="form.processing" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="extend-form" :loading="form.processing">Estender</UiButton>
        </template>
    </UiModal>
</template>
