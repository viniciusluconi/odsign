<script setup lang="ts">
import { ChevronDown } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown, { type MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { AuthUser } from '@/types';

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
            >
                <UiAvatar :name="user.name" :text="user.initials" :src="user.avatar_url" branded size="sm" />
                <ChevronDown :size="16" class="shrink-0 transition-transform max-[359px]:hidden" :class="{ 'rotate-180': open }" aria-hidden="true" />
            </button>
        </template>
        <template #header>
            <div class="ods-profile-card">
                <UiAvatar :name="user.name" :text="user.initials" :src="user.avatar_url" branded size="lg" />
                <strong class="mt-1 text-sm">{{ user.name }}</strong>
                <span v-if="user.email" class="text-xs text-ink-700">{{ user.email }}</span>
            </div>
        </template>
    </UiDropdown>
</template>
