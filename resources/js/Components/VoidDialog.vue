<script setup lang="ts">
import { ref, useId, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiModal from './ui/UiModal.vue';
import UiButton from './ui/UiButton.vue';
import UiRadio from './ui/UiRadio.vue';
import UiTextarea from './ui/UiTextarea.vue';
import UiTooltip from './ui/UiTooltip.vue';

const props = defineProps<{ envelopeId: string | null }>();
const open = defineModel<boolean>('open', { default: false });
const preset = ref<string>('Uma ou mais partes recusaram os termos');
const form = useForm({ reason: '' });
const labelId = useId();
const options = [
    { value: 'Uma ou mais partes recusaram os termos', label: 'Uma ou mais partes recusaram os termos' },
    { value: 'É necessário atualizar e reenviar o documento', label: 'É necessário atualizar e reenviar o documento' },
    { value: 'other', label: 'Outro motivo' },
];
watch(open, (v) => v && form.reset());

function submit() {
    form.reason = preset.value === 'other' ? form.reason : preset.value;
    if (!props.envelopeId) return;
    form.post(route('envelopes.void', props.envelopeId), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        // O envelope não pode mais ser anulado (acabou de ser concluído): o aviso do canto diz o motivo, e não há o que tentar aqui.
        onError: (errors) => !errors.reason && (open.value = false),
    });
}
</script>

<template>
    <UiModal v-model:open="open" title="Anular envelope" size="md">
        <p class="text-sm text-on-surface-variant">
            Ao anular, as assinaturas pendentes são canceladas. Quem já assinou recebe um e-mail com o motivo; quem ainda não assinou perde o acesso ao documento. Não dá para desfazer.
        </p>
        <!-- O rótulo nomeia o grupo de opções para o leitor de tela; o asterisco no vermelho dos campos obrigatórios. -->
        <p :id="labelId" class="mt-5 mb-2 text-sm font-medium">Motivo da anulação<span class="text-danger-600"> *</span></p>
        <UiRadio v-model="preset" name="void-reason" :options="options" :aria-labelledby="labelId" />
        <UiTextarea v-if="preset === 'other'" v-model="form.reason" class="mt-3" :counter="200" maxlength="200" :rows="3" :error="form.errors.reason" placeholder="Descreva o motivo" aria-label="Outro motivo" />
        <p v-else-if="form.errors.reason" class="ods-error">{{ form.errors.reason }}</p>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiTooltip :text="preset === 'other' && !form.reason.trim() ? 'Descreva o motivo da anulação.' : null">
                <UiButton variant="danger" class="max-sm:flex-1" :loading="form.processing" :disabled="preset === 'other' && !form.reason.trim()" @click="submit">Anular</UiButton>
            </UiTooltip>
        </template>
    </UiModal>
</template>
