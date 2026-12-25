<script setup lang="ts">
import { PhoneIphone } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';

/** Convite do Início para confirmar o celular: diz o que a pessoa ganha, e "Agora não" o tira da página. */
defineProps<{ href: string }>();
const emit = defineEmits<{ dismiss: [] }>();
</script>

<template>
    <UiAlert tone="accent" prominent :icon="PhoneIphone" title="Entre sem senha, só com o celular">
        Confirme seu número uma vez. Ele também recupera a conta se você esquecer a senha.
        <template #action>
            <UiButton variant="ghost" @click="emit('dismiss')">Agora não</UiButton>
            <UiButton variant="ghost" :href="href">Confirmar celular</UiButton>
        </template>
    </UiAlert>
</template>
