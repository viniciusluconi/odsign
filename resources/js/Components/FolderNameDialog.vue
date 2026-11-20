<script setup lang="ts">
import { useId, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';

const props = defineProps<{ folder?: { id: number; name: string } | null }>();
const open = defineModel<boolean>('open', { required: true });
const formId = useId();
const form = useForm({ name: '' });

watch(open, (visible) => {
    if (visible) {
        form.name = props.folder?.name ?? '';
        form.clearErrors();
    }
});

function submit() {
    if (form.processing || !form.name.trim()) return;
    const onSuccess = () => { open.value = false; };
    if (props.folder) {
        form.put(route('folders.update', props.folder.id), { preserveScroll: true, onSuccess });
    } else {
        form.post(route('folders.store'), { onSuccess });
    }
}
</script>

<template>
    <UiModal v-model:open="open" :title="folder ? 'Renomear pasta' : 'Nova pasta'" size="sm" :dismissible="!form.processing">
        <form :id="formId" @submit.prevent="submit">
            <UiInput v-model="form.name" label="Nome da pasta" required maxlength="80" autofocus :error="form.errors.name" :disabled="form.processing" />
        </form>
        <template #footer>
            <UiButton variant="ghost" :disabled="form.processing" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" :form="formId" :loading="form.processing" :disabled="!form.name.trim()">{{ folder ? 'Salvar' : 'Criar' }}</UiButton>
        </template>
    </UiModal>
</template>
