<script setup lang="ts">
import { computed } from 'vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';

/**
 * Campos das credenciais de um provedor de SMS, na aba Conexão de Superadmin › SMS: SMS Mais ("smsmais") ou Comtele
 * ("comtele"). Segredos chegam mascarados e só mudam quando reenviados.
 */
type Credentials = Record<string, string | number | boolean | null | undefined>;
const props = defineProps<{ type: string; errors?: Record<string, string | undefined> }>();
const model = defineModel<Credentials>('credentials', { required: true });

const set = (k: string, v: string | number | boolean | null | undefined) => (model.value = { ...model.value, [k]: v ?? null });
const text = (k: string) => (model.value[k] === null || model.value[k] === undefined ? null : String(model.value[k]));
const err = (k: string) => props.errors?.[`credentials.${k}`];
const longSms = computed(() => [true, 1, '1', 'true'].includes(model.value.long_sms as never));
const PANELS = [
    { value: 'v4', label: 'Painel Novo (portal.comtele.com.br)' },
    { value: 'v2', label: 'Painel Antigo (sms.comtele.com.br)' },
];
const panel = computed(() => text('api') || 'v4');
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
    <template v-else-if="type === 'comtele'">
        <UiSelect :model-value="panel" label="Painel da Comtele" :options="PANELS" help="O endereço que você abre para entrar na Comtele." :error="err('api')" @update:model-value="(v) => set('api', v as string)" />
        <UiInput
            :model-value="text('api_key')"
            label="Chave da API"
            placeholder="00000000-0000-0000-0000-000000000000"
            autocomplete="off"
            :help="panel === 'v4' ? 'Portal da Comtele › Configurações › Chaves de API. Se a conta limitar os IPs, autorize o deste servidor.' : 'Painel Antigo › API › Chave de API.'"
            :error="err('api_key')"
            @update:model-value="(v) => set('api_key', v)"
        />
        <UiInput
            v-if="panel === 'v4'"
            :model-value="text('route')"
            type="number"
            min="1"
            label="ID da Rota Premium"
            placeholder="Achada pelo nome"
            help="Vazio, o ODSign usa a rota da conta que se chama Premium. Preencha só se ela tiver outro nome: o teste mostra as rotas."
            :error="err('route')"
            @update:model-value="(v) => set('route', v)"
        />
        <p v-else class="text-sm text-on-surface-variant">O Painel Antigo não escolhe a rota em cada envio: peça à Comtele que a conta fique na Rota Premium.</p>
        <UiInput
            :model-value="text('sender')"
            label="Identificação nos relatórios"
            placeholder="ODSign"
            maxlength="40"
            autocomplete="off"
            help="Aparece só nos relatórios da Comtele: quem recebe o SMS não a vê."
            :error="err('sender')"
            @update:model-value="(v) => set('sender', v)"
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
