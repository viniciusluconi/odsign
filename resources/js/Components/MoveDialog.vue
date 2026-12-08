<script setup lang="ts">
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Folder, FolderOpen } from '@/icons';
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
        <p v-if="!folders.length" class="mb-2 text-sm text-on-surface-variant">Você ainda não tem pastas. Crie uma no menu, em Envelopes › Nova pasta.</p>
        <div class="ods-list--bleed">
            <button v-for="f in folders" :key="f.id" type="button" class="ods-list-item" @click="move(f.id)">
                <Folder :size="24" aria-hidden="true" /><span class="ods-list-text">{{ f.name }}</span>
            </button>
            <div v-if="folders.length" class="ods-menu-divider" />
            <button type="button" class="ods-list-item" @click="move(null)"><FolderOpen :size="24" aria-hidden="true" /><span class="ods-list-text">Tirar da pasta</span></button>
        </div>
    </UiModal>
</template>
