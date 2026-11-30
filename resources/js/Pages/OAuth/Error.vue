<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Pedido de conexão de um aplicativo que não pode continuar: aplicativo desconhecido ou desativado, endereço de retorno
 * que não confere (nunca redireciona, RFC 6749 §4.1.2.1) ou pedido vencido.
 */
defineProps<{ message: string }>();
</script>

<template>
    <Head title="Não foi possível conectar" />
    <AuthLayout title="Não foi possível conectar" :subtitle="message">
        <div class="flex flex-col gap-3 sm:flex-row sm:justify-end">
            <!-- A única saída da página é a ação principal (como o "Receber outro link" do link vencido da senha). -->
            <UiButton variant="primary" :href="route('home')">Ir para o início</UiButton>
        </div>
    </AuthLayout>
</template>
