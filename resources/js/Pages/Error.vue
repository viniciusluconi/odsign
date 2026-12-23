<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Página de erro das telas (não da API): no lugar das páginas em inglês do Laravel. `message` é o texto do abort()
 * quando o app deu um (ex.: "Este link expirou. Peça ao remetente para reenviar."); sem ele, o texto padrão do código.
 * Recurso que o plano não tem (`outsidePlan`): a mensagem diz qual plano tem, e o administrador segue para os planos
 * (`plansUrl`). Montada por bootstrap/app.php (ErrorPage).
 */
const props = defineProps<{ status: number; message?: string | null; outsidePlan?: boolean; plansUrl?: string | null }>();

const texts: Record<number, { title: string; subtitle: string }> = {
    403: { title: 'Acesso não permitido', subtitle: 'Você não tem permissão para abrir esta página.' },
    404: { title: 'Página não encontrada', subtitle: 'O endereço pode estar incompleto ou o conteúdo foi excluído. Se você recebeu um link para assinar, peça ao remetente para enviar de novo.' },
    405: { title: 'Este endereço não abre direto', subtitle: 'Ele só responde a uma ação de outra página. Se você estava assinando um documento, abra de novo o link que recebeu.' },
    410: { title: 'Link expirado', subtitle: 'Este link não vale mais. Peça ao remetente para enviar de novo.' },
    413: { title: 'Arquivo grande demais', subtitle: 'O envio passa de 30 MB. Escolha arquivos menores ou envie menos arquivos por vez.' },
    419: { title: 'Sua sessão expirou', subtitle: 'A página ficou aberta por muito tempo. Recarregue e tente de novo.' },
    429: { title: 'Muitas tentativas', subtitle: 'Aguarde um minuto e tente de novo.' },
    500: { title: 'Algo deu errado', subtitle: 'Não foi possível concluir agora. Tente de novo em alguns minutos.' },
    503: { title: 'Voltamos em instantes', subtitle: 'O ODSign está passando por uma atualização. Tente de novo em alguns minutos.' },
};

const text = computed(() => (props.outsidePlan ? { title: 'Fora do seu plano', subtitle: '' } : (texts[props.status] ?? texts[500])));
const subtitle = computed(() => props.message || text.value.subtitle);
function retry() {
    window.location.reload();
}
const reload = computed(() => props.status === 419 || props.status === 429 || props.status >= 500);
</script>

<template>
    <Head :title="text.title" />
    <AuthLayout :title="text.title" :subtitle="subtitle">
        <div class="ods-auth-actions">
            <template v-if="plansUrl">
                <UiButton variant="ghost" external href="/">Ir para o início</UiButton>
                <UiButton variant="primary" external :href="plansUrl">Ver planos</UiButton>
            </template>
            <UiButton v-else-if="reload" variant="primary" @click="retry">Tentar de novo</UiButton>
            <UiButton v-else variant="primary" external href="/">Ir para o início</UiButton>
        </div>
        <template #below>
            <span v-if="!outsidePlan" class="text-on-surface-variant">Erro {{ status }}</span>
        </template>
    </AuthLayout>
</template>
