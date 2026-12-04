<script setup lang="ts">
import { CameraOff, RotateCcw, Smartphone } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import type { CameraErrorKind } from '@/lib/idCapture';

/** Câmera que não abriu (documento pessoal e selfie com documento): o motivo, como resolver e as saídas. */
defineProps<{ error: { kind: CameraErrorKind; message: string }; opening: boolean; mobile: boolean }>();
const emit = defineEmits<{ retry: []; handoff: [] }>();

const TITLES: Record<CameraErrorKind, string> = {
    insecure: 'Conexão não segura',
    unsupported: 'Câmera indisponível neste navegador',
    denied: 'Permita o acesso à câmera',
    notfound: 'Nenhuma câmera encontrada',
    busy: 'A câmera está em uso',
    failed: 'Não foi possível abrir a câmera',
};
</script>

<template>
    <CameraOff :size="32" class="mb-3 text-danger-600" />
    <h2 class="pr-10 text-xl font-semibold">{{ TITLES[error.kind] }}</h2>
    <p class="mt-1 text-sm text-on-surface-variant">{{ error.message }}</p>
    <ul v-if="error.kind === 'denied'" class="mt-4 list-disc space-y-1 rounded-md bg-surface-container-high py-3 pr-4 pl-9 text-sm text-on-surface-variant">
        <li>No iPhone: Ajustes › Safari › Câmera › Permitir, e recarregue a página.</li>
        <li>No Android: toque no cadeado ao lado do endereço › Permissões › Câmera › Permitir.</li>
        <li>No computador: clique no ícone de câmera na barra de endereço e permita.</li>
    </ul>
    <p v-else-if="error.kind === 'busy'" class="mt-3 text-sm text-on-surface-variant">Feche outros aplicativos ou abas que estejam usando a câmera e tente de novo.</p>
    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        <UiButton variant="primary" :loading="opening" class="sm:flex-1" @click="emit('retry')"><RotateCcw v-if="!opening" :size="18" />Tentar de novo</UiButton>
        <UiButton v-if="!mobile || error.kind === 'notfound'" variant="secondary" @click="emit('handoff')"><Smartphone :size="18" />Continuar no celular</UiButton>
    </div>
</template>
