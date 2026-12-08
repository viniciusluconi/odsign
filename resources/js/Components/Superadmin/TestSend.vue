<script setup lang="ts">
import { computed } from 'vue';
import { Send } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';

/**
 * "Enviar teste" para um celular, nas gavetas das ações de WhatsApp e de SMS: uma seção da gaveta, com o título, a frase do
 * que o teste usa, o celular e o botão ao lado (no celular, embaixo, na largura toda). `blocked`: o motivo de o teste
 * não poder sair agora (salvar antes, escolher um modelo), escrito também embaixo; com ele ou sem o celular, o botão fica
 * desabilitado com a dica (UiTooltip), lida também pelo leitor de tela. Enter no campo envia.
 */
const props = defineProps<{ description: string; processing?: boolean; error?: string; blocked?: string | null }>();
const phone = defineModel<string>('phone', { default: '' });
const emit = defineEmits<{ send: [] }>();
const hint = computed(() => props.blocked || (phone.value.trim() ? null : 'Digite o celular que vai receber o teste.'));
function send() {
    if (!hint.value && !props.processing) emit('send');
}
</script>

<template>
    <section class="border-t border-outline-variant pt-6" aria-labelledby="test-send-title">
        <h3 id="test-send-title" class="ods-section-title">Enviar teste</h3>
        <p class="mb-4 text-sm text-on-surface-variant">{{ description }}</p>
        <form class="flex flex-col gap-3 sm:flex-row sm:items-start" @submit.prevent="send">
            <div class="min-w-0 flex-1">
                <UiPhoneInput v-model="phone" aria-label="Celular para o teste" :error="error" />
            </div>
            <UiTooltip :text="hint" class="max-sm:w-full">
                <UiButton type="submit" class="max-sm:w-full" :loading="processing" :disabled="!!hint"><Send :size="18" />Enviar teste</UiButton>
            </UiTooltip>
        </form>
        <!-- O motivo também à vista (não só na dica do botão); o leitor de tela já o ouve no botão, pelo UiTooltip. -->
        <p v-if="blocked" class="mt-2 text-xs text-on-surface-variant" aria-hidden="true">{{ blocked }}</p>
    </section>
</template>
