<script setup lang="ts">
import { CheckCheck, Copy, ExternalLink } from '@lucide/vue';
import type { WaPreviewData } from './types';

/**
 * Prévia da mensagem como aparece no WhatsApp (balão, rodapé e botões), com a formatação do WhatsApp
 * (*negrito*, _itálico_, ~riscado~). Só cores da paleta: fundo névoa, balão branco, botões e ✓✓ em ultramar.
 */
withDefaults(defineProps<{ preview: WaPreviewData; auth?: boolean; sender?: string | null; compact?: boolean }>(), { auth: false, sender: null, compact: false });

function format(text: string | null | undefined): string {
    const safe = String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    return safe
        .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
        .replace(/(^|\s)_([^_\n]+)_(?=\s|$|[.,!?])/g, '$1<em>$2</em>')
        .replace(/~([^~\n]+)~/g, '<s>$1</s>')
        .replace(/\n/g, '<br>');
}
</script>

<template>
    <div class="rounded-lg bg-nevoa" :class="compact ? 'p-3' : 'p-5'" aria-label="Prévia da mensagem no WhatsApp">
        <p v-if="sender" class="mb-3 text-center text-xs text-ink-700">{{ sender }}</p>
        <div class="max-w-[340px]">
            <div class="rounded-md rounded-tl-none bg-white px-3 pt-2 pb-1.5 shadow-sm">
                <p v-if="preview.header" class="mb-1 text-sm font-semibold break-words">{{ preview.header }}</p>
                <p v-if="preview.body" class="text-sm leading-5 break-words text-ink-900" v-html="format(preview.body)" />
                <p v-else class="text-sm text-ink-500 italic">Escreva o texto da mensagem…</p>
                <p v-if="preview.footer" class="mt-1 text-xs text-ink-500">{{ preview.footer }}</p>
                <p class="mt-0.5 flex items-center justify-end gap-1 text-[11px] text-ink-500">10:24<CheckCheck :size="14" class="text-ultramar" aria-hidden="true" /></p>
            </div>
            <div v-for="(b, i) in preview.buttons" :key="i" class="mt-0.5 flex items-center justify-center gap-2 rounded-md bg-white px-3 py-2 text-sm font-medium text-accent-600 shadow-sm">
                <component :is="auth || b.type === 'OTP' || b.type === 'COPY_CODE' ? Copy : ExternalLink" :size="15" aria-hidden="true" />{{ b.text }}
            </div>
        </div>
    </div>
</template>
