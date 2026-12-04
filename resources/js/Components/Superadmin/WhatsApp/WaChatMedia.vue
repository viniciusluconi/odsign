<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Download, ExternalLink, FileText, Headphones, MapPin } from '@/icons';
import { bytes } from '@/lib/format';
import type { WaChatMedia } from './types';

/**
 * Arquivo dentro do balão do Chat, como no WhatsApp: foto e figurinha na própria conversa (clique abre em outra aba),
 * vídeo e áudio com o player do navegador, documento num cartão com o nome, o tipo, o tamanho e o botão de baixar, e a
 * localização com o link para o mapa. Arquivo indisponível (a Meta só guarda os recebidos por 7 dias) diz o motivo.
 */
const props = defineProps<{ media: WaChatMedia }>();

const LABELS: Record<WaChatMedia['type'], string> = { image: 'Imagem', video: 'Vídeo', audio: 'Áudio', document: 'Documento', sticker: 'Figurinha', location: 'Localização' };
// Arquivo que não carregou (removido, sem conexão): mostra o aviso no lugar.
const failed = ref(false);
watch(
    () => props.media.url,
    () => (failed.value = false),
);
const url = computed(() => (failed.value ? null : props.media.url));
const kind = computed(() => {
    const ext = (props.media.name ?? '').split('.').pop();
    return (ext && ext !== props.media.name ? ext : (props.media.mime ?? '').split('/').pop() ?? '').toUpperCase().slice(0, 5);
});
const download = computed(() => (url.value ? `${url.value}?baixar=1` : null));
</script>

<template>
    <a v-if="media.type === 'location'" :href="media.url ?? undefined" target="_blank" rel="noopener" class="mb-1 flex items-center gap-2 rounded-md bg-surface-container-high px-3 py-2.5 text-sm font-medium text-accent-600 hover:underline">
        <MapPin :size="20" class="shrink-0" aria-hidden="true" />Abrir no mapa<ExternalLink :size="16" class="shrink-0" aria-hidden="true" />
    </a>
    <p v-else-if="!url" class="mb-1 flex items-center gap-1.5 text-sm text-on-surface-variant italic">
        <FileText :size="18" class="shrink-0" aria-hidden="true" />{{ LABELS[media.type] }} indisponível{{ failed ? '' : media.error ? `: ${media.error}` : '' }}
    </p>
    <a v-else-if="media.type === 'image' || media.type === 'sticker'" :href="url" target="_blank" rel="noopener" class="mb-1 block" :aria-label="`Abrir ${LABELS[media.type].toLowerCase()}`">
        <img
            :src="url"
            alt=""
            loading="lazy"
            class="block"
            :class="media.type === 'sticker' ? 'h-32 w-32 object-contain' : 'max-h-80 w-full max-w-[330px] rounded-md bg-surface-container-high object-cover'"
            @error="failed = true"
        />
    </a>
    <video v-else-if="media.type === 'video'" :src="url" controls preload="metadata" class="mb-1 block max-h-80 w-full max-w-[330px] rounded-md bg-nanquim" @error="failed = true" />
    <div v-else-if="media.type === 'audio'" class="mb-1">
        <p v-if="media.voice" class="mb-1 flex items-center gap-1 text-xs text-on-surface-variant"><Headphones :size="16" class="shrink-0" aria-hidden="true" />Mensagem de voz</p>
        <audio :src="url" controls preload="none" class="block w-72 max-w-full" @error="failed = true" />
    </div>
    <div v-else class="mb-1 flex min-w-[14rem] items-center gap-3 rounded-md bg-surface-container-high py-2 pr-2 pl-3">
        <FileText :size="32" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-medium text-on-surface" v-tooltip.truncated="media.name ?? 'Documento'">{{ media.name ?? 'Documento' }}</span>
            <span class="block text-xs text-on-surface-variant">{{ [kind, media.size ? bytes(media.size) : null].filter(Boolean).join(' · ') }}</span>
        </span>
        <a :href="download!" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-on-surface-variant hover:bg-surface" aria-label="Baixar o documento" v-tooltip="'Baixar'"><Download :size="20" /></a>
    </div>
</template>
