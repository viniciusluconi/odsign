<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ImageUp, Trash2 } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Envio de logotipo (PNG/SVG) ou favicon (PNG/SVG/ICO) com prévia. v-model:file = arquivo escolhido; v-model:remove =
 * pedir remoção do atual. `dark` mostra a prévia sobre o fundo escuro (onde o logotipo aparece, ex.: menu do
 * Superadmin). `favicon` aceita ICO e mostra a prévia quadrada, no tamanho de ícone. Clicar na prévia abre a escolha
 * do arquivo. `id`: o mesmo `for` do UiField em volta, para o rótulo e a ajuda ou o erro dele (`<id>-help`, `<id>-error`;
 * o UiField mostra um ou outro) ficarem ligados ao botão.
 */
const props = defineProps<{ current: string | null; dark?: boolean; favicon?: boolean; label: string; id?: string }>();
const accept = computed(() => (props.favicon ? '.png,.svg,.ico,image/png,image/svg+xml,image/x-icon,image/vnd.microsoft.icon' : '.png,.svg,image/png,image/svg+xml'));
const file = defineModel<File | null>('file', { default: null });
const remove = defineModel<boolean>('remove', { default: false });

const input = ref<HTMLInputElement | null>(null);
const localPreview = ref<string | null>(null);
watch(file, (chosen, _, onCleanup) => {
    const url = chosen ? URL.createObjectURL(chosen) : null;
    localPreview.value = url;
    if (url) onCleanup(() => URL.revokeObjectURL(url));
}, { immediate: true });
const preview = computed(() => remove.value ? null : localPreview.value ?? props.current);
// Formulário limpo após salvar: zera o input de arquivo.
watch(file, (v) => !v && input.value && (input.value.value = ''));

function pick(e: Event) {
    const f = (e.target as HTMLInputElement).files?.[0] ?? null;
    if (!f) return;
    file.value = f;
    remove.value = false;
}
function clear() {
    file.value = null;
    remove.value = true;
}
</script>

<template>
    <div class="flex items-center gap-2">
        <!-- A própria prévia é o botão de enviar/trocar; ao passar o mouse (ou no foco por teclado) mostra a ação. -->
        <button
            :id="id"
            type="button"
            :aria-describedby="id ? `${id}-error ${id}-help` : undefined"
            class="group relative flex h-11 shrink-0 items-center justify-center overflow-hidden rounded-sm border border-dashed transition-colors"
            :class="[dark ? 'border-inverse-on-surface/30 bg-inverse-surface hover:border-inverse-on-surface/70' : 'border-outline bg-surface-container-high hover:border-on-surface', favicon ? 'w-11' : 'min-w-28 px-2.5']"
            :aria-label="`${preview ? 'Trocar' : 'Enviar'} ${label.toLowerCase()}`"
            v-tooltip="preview ? 'Trocar imagem' : 'Enviar imagem'"
            @click="input?.click()"
        >
            <template v-if="preview">
                <img :src="preview" alt="" :class="favicon ? 'size-6 object-contain' : 'h-7 w-auto max-w-[150px] object-contain'" />
                <span
                    class="absolute inset-0 flex items-center justify-center gap-1.5 bg-inverse-surface/75 text-xs font-medium text-inverse-on-surface opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                >
                    <ImageUp :size="16" /><span v-if="!favicon">Trocar</span>
                </span>
            </template>
            <span v-else class="flex items-center gap-1.5 text-xs" :class="dark ? 'text-inverse-on-surface/70 group-hover:text-inverse-on-surface' : 'text-on-surface-variant group-hover:text-on-surface'">
                <ImageUp :size="16" /><span v-if="!favicon">Enviar imagem</span>
            </span>
        </button>
        <input ref="input" type="file" :accept="accept" class="hidden" tabindex="-1" aria-hidden="true" @change="pick" />
        <UiButton v-if="preview" variant="secondary" size="sm" icon type="button" :aria-label="`Remover ${label.toLowerCase()}`" v-tooltip="'Remover'" @click="clear">
            <Trash2 :size="20" />
        </UiButton>
    </div>
</template>
