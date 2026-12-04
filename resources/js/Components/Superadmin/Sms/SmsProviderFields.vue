<script setup lang="ts">
import { computed } from 'vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';

/**
 * Campos das credenciais de um provedor de SMS, usados em Superadmin › Integrações e na gaveta de Superadmin › SMS:
 * SMS Mais ("smsmais"). Segredos chegam mascarados e só mudam quando reenviados.
 */
type Credentials = Record<string, string | number | boolean | null | undefined>;
const props = defineProps<{ type: string; errors?: Record<string, string | undefined> }>();
const model = defineModel<Credentials>('credentials', { required: true });

const set = (k: string, v: string | number | boolean | null | undefined) => (model.value = { ...model.value, [k]: v ?? null });
const text = (k: string) => (model.value[k] === null || model.value[k] === undefined ? null : String(model.value[k]));
const err = (k: string) => props.errors?.[`credentials.${k}`];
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
        <UiSwitch :model-value="longSms" label="SMS longo contratado" description="Sem ele, a SMS Mais aceita até 160 caracteres por SMS e recusa os textos maiores." @update:model-value="(v) => set('long_sms', !!v)" />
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
