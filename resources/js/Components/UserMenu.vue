<script setup lang="ts">
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown, { type MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { AuthUser } from '@/types';

/** Perfil (avatar redondo de 32 no botão de 40, como o do console do Firebase) com o cartão da pessoa no topo do menu. */
defineProps<{ user: AuthUser; items: MenuItem[] }>();
</script>

<template>
    <UiDropdown :items="items" label="Perfil">
        <template #default="{ open }">
            <button
                type="button"
                class="ods-profile-trigger"
                :aria-label="`Perfil de ${user.name}`"
                aria-haspopup="menu"
                :aria-expanded="open"
                v-tooltip.bottom="open ? null : user.name"
            >
                <UiAvatar :name="user.name" :text="user.initials" :src="user.avatar_url" branded size="sm" />
            </button>
        </template>
        <template #header>
            <div class="ods-profile-card">
                <UiAvatar :name="user.name" :text="user.initials" :src="user.avatar_url" branded size="lg" />
                <strong>Olá, {{ user.name.split(' ')[0] }}!</strong>
                <span v-if="user.email">{{ user.email }}</span>
            </div>
        </template>
    </UiDropdown>
</template>
