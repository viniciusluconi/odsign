<script setup lang="ts">
import { computed } from 'vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';

/**
 * Campos das credenciais de um provedor de SMS, usados em Superadmin › Integrações e na gaveta de Superadmin › SMS:
 * SMS Mais ("smsmais") ou Comtele ("sms"). Segredos chegam mascarados e só mudam quando reenviados.
 */
type Credentials = Record<string, string | number | boolean | null | undefined>;
const props = defineProps<{ type: string; apis: { value: string; label: string }[]; errors?: Record<string, string | undefined> }>();
const model = defineModel<Credentials>('credentials', { required: true });

const set = (k: string, v: string | number | boolean | null | undefined) => (model.value = { ...model.value, [k]: v ?? null });
const text = (k: string) => (model.value[k] === null || model.value[k] === undefined ? null : String(model.value[k]));
const err = (k: string) => props.errors?.[`credentials.${k}`];
const api = computed(() => text('api') || 'v4');
const longSms = computed(() => [true, 1, '1', 'true'].includes(model.value.long_sms as never));
</script>

<template>
    <template v-if="type === 'smsmais'">
        <UiInput
            :model-value="text('token')"
            label="Token da API"
            placeholder="Cole o token gerado no painel"
            autocomplete="off"
            help="Painel da SMS Mais › Configurações › API. O token de homologação (sbx_...) também funciona: nada é cobrado e só o celular verificado da conta recebe SMS de verdade."
            :error="err('token')"
            @update:model-value="(v) => set('token', v)"
        />
        <UiSwitch :model-value="longSms" label="SMS longo contratado" description="Sem ele, a SMS Mais aceita até 160 caracteres por SMS e os textos maiores saem pelo provedor de reserva." @update:model-value="(v) => set('long_sms', !!v)" />
    </template>
    <template v-else>
        <UiSelect :model-value="api" label="Painel da Comtele" :options="apis" :error="err('api')" help="Painel Novo: você acessa portal.comtele.com.br. Painel Antigo: sms.comtele.com.br." @update:model-value="(v) => set('api', v)" />
        <UiInput
            :model-value="text('api_key')"
            label="API key"
            placeholder="00000000-0000-0000-0000-000000000000"
            autocomplete="off"
            :help="api === 'v4' ? 'Portal da Comtele › Configurações › Chaves de API. Se a conta restringir IPs, autorize o IP deste servidor.' : 'Painel Antigo › Informações do Desenvolvedor.'"
            :error="err('api_key')"
            @update:model-value="(v) => set('api_key', v)"
        />
        <UiInput
            v-if="api === 'v4'"
            :model-value="text('route')"
            label="ID da rota de envio"
            inputmode="numeric"
            autocomplete="off"
            help="Vazio: depois do teste, escolha a rota em Superadmin › SMS (com uma rota só, ela é usada)."
            :error="err('route')"
            @update:model-value="(v) => set('route', v)"
        />
    </template>
    <UiInput
        :model-value="text('webhook_token')"
        label="Token do webhook"
        autocomplete="off"
        help="Vai no fim da URL do webhook (é a autenticação dos avisos). Vazio: um novo é gerado ao salvar; troque se a URL vazar e cadastre a nova no provedor."
        :error="err('webhook_token')"
        @update:model-value="(v) => set('webhook_token', v)"
    />
</template>
