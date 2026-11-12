<script setup lang="ts">
import { watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { Star } from '@/icons';
import type { WaAssistant, WaChatStats } from './types';

/** Ajustes do assistente de IA do Chat: ligar e orientações da equipe (o modelo e a API key ficam em Integrações › Anthropic). */
const props = defineProps<{ assistant: WaAssistant; stats: WaChatStats; supportHours: string }>();
const pct = (n: number, d: number) => `${d ? Math.round((n / d) * 100) : 0}%`;
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ enabled: props.assistant.enabled, instructions: props.assistant.instructions });
watch(open, (v) => {
    if (v) {
        form.defaults({ enabled: props.assistant.enabled, instructions: props.assistant.instructions });
        form.reset();
        form.clearErrors();
    }
});
const save = () => form.put(route('superadmin.whatsapp.assistant.update'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <UiDrawer v-model:open="open" title="Assistente de IA" wide>
        <form id="wa-assistant" class="space-y-5" @submit.prevent="save">
            <UiSwitch v-model="form.enabled" label="Assistente ligado" description="Responde na hora, a qualquer hora, às conversas que estão com a IA. Desligado, saem as respostas automáticas de sempre e a equipe responde pelo Chat." />
            <UiAlert v-if="!assistant.ready" tone="warning" title="Ainda não responde">
                {{ assistant.issues[0] }}
                <Link :href="route('superadmin.integrations.index', { tab: 'anthropic' })" class="text-accent-600 hover:underline">Abrir Integrações</Link>
            </UiAlert>

            <!-- Últimos 30 dias: notas, atendimentos resolvidos pela IA e quem voltou em até 24 h. -->
            <div v-if="stats.closed || stats.ratings" class="rounded-md border border-ink-100 p-4 text-sm">
                <p class="font-medium">Últimos 30 dias</p>
                <ul class="mt-2 space-y-1 text-ink-700">
                    <li v-if="stats.rating_avg !== null" class="flex items-center gap-1">
                        <Star :size="18" filled class="shrink-0 text-warning-600" aria-hidden="true" />Nota média {{ stats.rating_avg.toLocaleString('pt-BR') }} ({{ stats.ratings }} nota(s), {{ pct(stats.rating_good, stats.ratings) }} com 4 ou 5)
                    </li>
                    <li v-if="stats.closed">{{ stats.closed }} atendimento(s) encerrado(s), {{ pct(stats.resolved_by_ai, stats.closed) }} resolvidos pela IA</li>
                    <li v-if="stats.reopened_24h">{{ stats.reopened_24h }} voltaram em até 24 h</li>
                </ul>
            </div>

            <div class="rounded-md border border-ink-100 p-4 text-sm">
                <p class="font-medium">O que ele faz</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-ink-700">
                    <li>Conversa de forma natural e resolve o atendimento do começo ao fim, sem passar para a equipe.</li>
                    <li>Conhece o app pela referência do produto, gerada do próprio código (telas, botões, regras, limites e mensagens de erro, atualizada todo dia quando o código muda), além da central de ajuda e dos planos e preços de Superadmin › Planos.</li>
                    <li>Envia o link para criar uma nova senha ao e-mail da conta, como em "Esqueci minha senha".</li>
                    <li>Antes de falar de plano, cobranças, uso ou envelopes, confirma a identidade com um código de 6 dígitos enviado ao e-mail da conta.</li>
                    <li>Mostra a quem recebeu um documento a situação dos convites enviados para aquele número.</li>
                    <li>Se a pessoa parar de responder, manda uma única mensagem depois de {{ assistant.followup_minutes }} min perguntando se ficou alguma dúvida ou se pode encerrar; sem resposta, encerra {{ assistant.close_minutes / 60 }} h depois.</li>
                    <li>Ao final, pergunta se pode encerrar e pede uma nota de 1 a 5 estrelas, que aparece na conversa e nos números do Chat.</li>
                </ul>
                <p class="mt-2 text-ink-700">Ele não altera dados, plano, cobrança nem envelopes, e só fala do ODSign (regra da Meta para IA no WhatsApp). Para o que ele não executa (reembolso, cancelamento, dados pessoais), explica o caminho. A equipe pode assumir qualquer conversa: a IA para de responder nela.</p>
            </div>

            <UiTextarea
                v-model="form.instructions"
                label="Orientações da equipe (opcional)"
                :rows="5"
                :counter="3000"
                maxlength="3000"
                :error="form.errors.instructions"
                help="Valem para todas as conversas. Ex.: uma promoção em vigor ou como tratar um assunto."
            />
            <p class="text-xs text-ink-700">
                Modelo: {{ assistant.model }}, escolhido em Integrações › Anthropic. O assistente usa a API key (a assinatura Claude não pode atender clientes) e cada resposta consome tokens da API. Ao passar
                para a equipe, ele informa o horário de atendimento: {{ supportHours }} (Jornadas › Ajustes).
            </p>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="form.processing" @click="save">Salvar</UiButton>
        </template>
    </UiDrawer>
</template>
