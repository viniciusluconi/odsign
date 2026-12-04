<script setup lang="ts">
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Folder } from '@/icons';
import UiModal from '@/Components/ui/UiModal.vue';

/**
 * Mover para pasta: um envelope (menu da linha ou da página do envelope, sem depender das ações em lote) ou os
 * selecionados na lista. As pastas são as do menu lateral (props compartilhadas).
 */
const props = defineProps<{ ids: string[] }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ done: [] }>();
const page = usePage();
const folders = computed(() => page.props.nav?.folders ?? []);

function move(folderId: number | null) {
    const done = { preserveScroll: true, onSuccess: () => emit('done') };
    if (props.ids.length === 1) router.put(route('envelopes.move', props.ids[0]), { folder_id: folderId }, done);
    else router.post(route('envelopes.bulk'), { action: 'move', ids: props.ids, folder_id: folderId }, done);
    open.value = false;
}
</script>

<template>
    <UiModal v-model:open="open" title="Mover para pasta" size="sm">
        <p v-if="!folders.length" class="mb-2 text-sm text-on-surface-variant">Você ainda não tem pastas. Crie uma no menu, em Envelopes › Pastas › Nova pasta.</p>
        <div class="space-y-1">
            <button v-for="f in folders" :key="f.id" type="button" class="flex w-full items-center gap-3 rounded-row px-3 py-2.5 text-left hover:bg-surface-container-high" @click="move(f.id)">
                <Folder :size="20" class="shrink-0 text-on-surface-variant" />{{ f.name }}
            </button>
            <div v-if="folders.length" class="my-1 border-t border-outline-variant" />
            <button type="button" class="flex w-full items-center gap-3 rounded-row px-3 py-2.5 text-left text-on-surface-variant hover:bg-surface-container-high" @click="move(null)">Tirar da pasta</button>
        </div>
    </UiModal>
</template>
