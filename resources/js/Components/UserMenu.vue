<script setup lang="ts">
import { ChevronDown } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown, { type MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { AuthUser } from '@/types';

// Gatilho do menu do usuário no cabeçalho (app e superadmin): avatar + nome + chevron. Abaixo do lg (celular e tablet),
// só o avatar e o chevron, para o cabeçalho não apertar a busca e o sino; o nome nunca quebra linha (corta com "…").
defineProps<{ user: AuthUser; items: MenuItem[] }>();
</script>

<template>
    <UiDropdown :items="items" label="Perfil">
        <template #default="{ open }">
            <button
                type="button"
                class="flex h-10 min-w-0 items-center gap-2 rounded-full py-1 pr-2 pl-1 text-sm text-ink-700 hover:bg-ink-050"
                aria-haspopup="menu"
                :aria-expanded="open"
            >
                <span class="sr-only">Perfil de </span>
                <UiAvatar aria-hidden="true" :name="user.name" :text="user.initials" :src="user.avatar_url" :color-index="user.id" size="sm" />
                <span v-tooltip.truncated.bottom="user.name" class="sr-only lg:not-sr-only lg:block lg:max-w-[12rem] lg:truncate">{{ user.name }}</span>
                <ChevronDown :size="16" class="shrink-0 transition-transform max-[359px]:hidden" :class="{ 'rotate-180': open }" aria-hidden="true" />
            </button>
        </template>
        <!-- Quem está conectado, no topo do menu (no tablet e no celular o nome não aparece no cabeçalho). -->
        <template #header>
            <p class="truncate text-sm font-semibold text-ink-900">{{ user.name }}</p>
            <p v-if="user.email" class="truncate text-xs text-ink-700">{{ user.email }}</p>
        </template>
    </UiDropdown>
</template>
