<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import { Ban, Link2, Pause } from '@/icons';

/**
 * Link do domínio curto (ods.li) que não abre: não existe, foi bloqueado por segurança ou está pausado (ShortRedirectController). Quem abriu
 * não é cliente do ODSign e não resolve nada aqui: o texto diz com quem falar, e nunca conta o que se passa com a conta de quem criou o link.
 */
const props = defineProps<{ reason: 'missing' | 'blocked' | 'paused'; domain: string | null; reportUrl: string | null }>();

const texts = {
    missing: { icon: Link2, title: 'Link não encontrado', subtitle: 'O endereço pode estar incompleto, ou o link foi excluído. Peça um novo a quem o enviou a você.' },
    blocked: { icon: Ban, title: 'Link bloqueado', subtitle: 'O endereço para onde ele levava pode ser perigoso. Por segurança, este link não abre mais.' },
    paused: { icon: Pause, title: 'Link pausado', subtitle: 'Este link não abre no momento. Fale com quem o enviou a você.' },
};
const text = computed(() => texts[props.reason] ?? texts.missing);
</script>

<template>
    <Head :title="text.title" />
    <AuthLayout :title="text.title" :subtitle="text.subtitle">
        <template #icon><component :is="text.icon" :size="24" /></template>
        <div class="ods-auth-actions">
            <UiButton variant="primary" external href="/">Conhecer o ODSign</UiButton>
        </div>
        <template v-if="reportUrl" #below>
            Recebeu um link suspeito de {{ domain }}? <UiButton variant="ghost" external :href="reportUrl">Avisar a equipe</UiButton>
        </template>
    </AuthLayout>
</template>
