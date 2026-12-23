<script setup lang="ts">
import { computed, ref } from 'vue';
import { CameraOff, Check, Copy, RotateCcw, Smartphone } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import { writeClipboard } from '@/lib/clipboard';
import type { CameraErrorKind } from '@/lib/idCapture';

/**
 * Câmera que não abriu (documento pessoal e selfie com documento): o motivo, como resolver e as saídas. No celular, o
 * navegador que não libera a câmera (o de dentro de outro aplicativo) leva ao Safari ou ao Chrome, com o link para copiar.
 * Depois de negada, a permissão só volta a ser perguntada com a página recarregada.
 */
const props = defineProps<{ error: { kind: CameraErrorKind; message: string }; opening: boolean; mobile: boolean; link: string }>();
const emit = defineEmits<{ retry: []; handoff: [] }>();

const TITLES: Record<CameraErrorKind, string> = {
    insecure: 'Conexão não segura',
    unsupported: 'Câmera indisponível neste navegador',
    denied: 'Permita o acesso à câmera',
    notfound: 'Nenhuma câmera encontrada',
    busy: 'A câmera está em uso',
    failed: 'Não foi possível abrir a câmera',
};
const denied = computed(() => props.error.kind === 'denied');
const elsewhere = computed(() => props.mobile && (denied.value || props.error.kind === 'unsupported'));

/** A confirmação fica no próprio botão: o aviso rápido sairia por baixo desta janela. */
const copied = ref<boolean | null>(null);
async function copy() {
    copied.value = await writeClipboard(props.link);
}
const reload = () => window.location.reload();
</script>

<template>
    <CameraOff :size="32" class="mb-3 text-danger-600" />
    <h2 class="pr-10 text-xl font-semibold">{{ TITLES[error.kind] }}</h2>
    <p class="mt-1 text-sm text-on-surface-variant">{{ error.message }}</p>
    <ul v-if="denied" class="mt-4 list-disc space-y-1 rounded-md bg-surface-container-high py-3 pr-4 pl-9 text-sm text-on-surface-variant">
        <template v-if="mobile">
            <li>No iPhone: Ajustes › Safari › Câmera › Permitir, e recarregue a página.</li>
            <li>No Android: toque no cadeado ao lado do endereço › Permissões › Câmera › Permitir.</li>
        </template>
        <li v-else>Clique no ícone de câmera na barra de endereço e permita.</li>
    </ul>
    <p v-else-if="error.kind === 'busy'" class="mt-3 text-sm text-on-surface-variant">Feche outros aplicativos ou abas que estejam usando a câmera e tente de novo.</p>
    <div v-if="elsewhere" class="mt-4 text-sm">
        <p class="text-on-surface-variant">{{ denied ? 'Abriu o link dentro de outro aplicativo, como o de e-mail? Abra este link no Safari ou no Chrome:' : 'Abra este link no Safari ou no Chrome:' }}</p>
        <p class="mt-1 font-medium break-all select-all">{{ link }}</p>
        <p v-if="copied === false" class="mt-1 text-on-surface-variant" role="status">Não foi possível copiar. Toque no link e segure para copiar.</p>
    </div>
    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        <UiButton v-if="denied" variant="primary" class="sm:flex-1" @click="reload"><RotateCcw :size="18" />Recarregar a página</UiButton>
        <UiButton v-if="elsewhere" :variant="denied ? 'secondary' : 'primary'" class="sm:flex-1" @click="copy"><component :is="copied ? Check : Copy" :size="18" />{{ copied ? 'Link copiado' : 'Copiar link' }}</UiButton>
        <UiButton v-if="!denied" :variant="elsewhere ? 'secondary' : 'primary'" :loading="opening" class="sm:flex-1" @click="emit('retry')"><RotateCcw v-if="!opening" :size="18" />Tentar de novo</UiButton>
        <UiButton v-if="!mobile || error.kind === 'notfound'" variant="secondary" @click="emit('handoff')"><Smartphone :size="18" />Continuar no celular</UiButton>
    </div>
</template>
