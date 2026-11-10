<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown, { type MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { AuthUser } from '@/types';

// Gatilho do menu do usuário no cabeçalho (app e superadmin): avatar + nome + chevron.
defineProps<{ user: AuthUser; items: MenuItem[] }>();
</script>

<template>
    <UiDropdown :items="items" label="Perfil">
        <template #default="{ open }">
            <button type="button" class="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 text-sm text-ink-700 hover:bg-ink-050" :aria-label="`Perfil de ${user.name}`" :aria-expanded="open">
                <UiAvatar :name="user.name" :text="user.initials" :src="user.avatar_url" :color-index="user.id" size="sm" />
                <span class="hidden sm:inline">{{ user.name }}</span>
                <ChevronDown :size="16" class="transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
            </button>
        </template>
    </UiDropdown>
</template>
