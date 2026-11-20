<script setup lang="ts">
import { MoreVertical } from '@/icons';
import UiButton from './UiButton.vue';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

/** Menu de ações da linha. Use `bordered` junto aos botões da página ou `inverse` na barra escura da assinatura.
 * `label` identifica o botão e o menu para quem usa leitor de tela. */
defineProps<{ items: MenuItem[]; label: string; bordered?: boolean; inverse?: boolean; align?: 'left' | 'right' }>();
</script>

<template>
    <UiDropdown :items="items" :label="label" :align="align">
        <UiButton v-if="bordered" variant="secondary" icon :aria-label="label"><MoreVertical class="rotate-90" :size="20" /></UiButton>
        <button v-else type="button" :class="inverse ? 'flex h-10 w-10 items-center justify-center rounded-md text-white hover:bg-white/10' : 'ods-row-action'" :aria-label="label">
            <MoreVertical :class="{ 'rotate-90': !inverse }" :size="inverse ? 24 : 20" />
        </button>
    </UiDropdown>
</template>
