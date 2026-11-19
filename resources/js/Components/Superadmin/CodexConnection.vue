<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import { http } from '@/lib/http';

type Status = { connected: boolean; status: 'idle' | 'starting' | 'waiting' | 'failed'; code: string | null };
const state = ref<Status>();
const message = ref('');
const busy = ref(false);
let timer: ReturnType<typeof setTimeout>;
let alive = true;
async function update(action: 'status' | 'connect' | 'disconnect' | 'test' = 'status') {
    clearTimeout(timer);
    busy.value = true;
    message.value = '';
    try {
        if (action === 'test') {
            message.value = (await http<{ message: string }>(route('superadmin.integrations.codex.test'), 'POST')).message;
        } else {
            state.value = await http<Status>(route('superadmin.integrations.codex.' + action), action === 'status' ? 'GET' : action === 'connect' ? 'POST' : 'DELETE');
            if (alive && ['starting', 'waiting'].includes(state.value.status)) timer = setTimeout(() => update(), 2500);
        }
    } catch (e) {
        message.value = e instanceof Error ? e.message : 'Falha de conexão com o servidor.';
    } finally {
        busy.value = false;
    }
}
onMounted(() => update());
onBeforeUnmount(() => { alive = false; clearTimeout(timer); });
</script>

<template>
    <UiCard title="Minha assinatura ChatGPT (Codex)">
        <div class="space-y-3 text-sm">
            <p>Conecte sua conta pelo Codex para usar sua assinatura nas notas de versão e nas operações de Git que você iniciar.</p>
            <template v-if="state?.connected">
                <p>Codex conectado à sua conta.</p>
                <UiButton :disabled="busy" @click="update('test')">Testar minha assinatura</UiButton>
                <UiButton variant="secondary" :disabled="busy" @click="update('disconnect')">Desconectar Codex</UiButton>
            </template>
            <template v-else-if="state?.status === 'waiting' || state?.status === 'starting'">
                <template v-if="state.code">
                    <UiCopyField :value="state.code" label="Código temporário do Codex" what="Código" />
                    <a class="text-accent-600 underline" href="https://auth.openai.com/codex/device" target="_blank" rel="noopener noreferrer">Abrir a OpenAI para autorizar</a>
                    <p>Insira o código na OpenAI. Este painel reconhece a autorização automaticamente.</p>
                </template>
                <p v-else>Solicitando o código ao Codex…</p>
                <UiButton variant="secondary" :disabled="busy" @click="update('disconnect')">Cancelar conexão</UiButton>
            </template>
            <template v-else>
                <p v-if="state?.status === 'failed'">A autorização não foi concluída. Confira se o login por código de dispositivo está habilitado nas configurações de segurança do ChatGPT.</p>
                <UiButton :disabled="busy" @click="update('connect')">Conectar Codex por código</UiButton>
            </template>
            <p v-if="message" role="status">{{ message }}</p>
        </div>
    </UiCard>
</template>
