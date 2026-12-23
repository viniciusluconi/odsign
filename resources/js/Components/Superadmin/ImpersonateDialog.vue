<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { LogIn } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';

export interface ImpersonateTarget {
    id: number;
    name: string;
    email?: string | null;
    /** Por que não dá para acessar agora (a conta está suspensa); null: dá. */
    refusal?: string | null;
}

/**
 * Confirmação do "Acessar como": quem, o que fica registrado e o tempo do acesso, com o motivo opcional (vai para o log).
 * Ao encerrar (ou depois de 60 minutos), a pessoa volta para a tela de onde saiu.
 */
const target = defineModel<ImpersonateTarget | null>('target', { default: null });
const open = computed({ get: () => !!target.value, set: (v) => !v && !busy.value && (target.value = null) });
const reason = ref('');
const busy = ref(false);
watch(target, (t) => t && (reason.value = ''));
function go() {
    const t = target.value;
    if (!t) return;
    router.post(route('superadmin.impersonate', t.id), { reason: reason.value.trim() || null }, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
</script>

<template>
    <UiModal v-model:open="open" :title="target ? `Acessar como ${target.name}?` : 'Acessar como'" size="sm" :dismissible="!busy">
        <div v-if="target" class="space-y-3 text-sm">
            <p>Você entra no app como <b class="font-medium">{{ target.name }}</b><template v-if="target.email"> ({{ target.email }})</template> e vê o que essa pessoa vê.</p>
            <p>É só para consulta: nada pode ser enviado, assinado, mudado ou excluído no lugar do cliente. O acesso fica em Atividades, em seu nome, termina sozinho em 60 minutos e volta para esta tela.</p>
            <UiTextarea id="impersonate-reason" v-model="reason" label="Motivo (opcional)" :rows="2" maxlength="300" placeholder="Ex.: chamado de suporte, conferir um envio" help="Fica em Atividades, junto com o acesso." />
        </div>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="busy" @click="go"><LogIn :size="18" />Acessar como</UiButton>
        </template>
    </UiModal>
</template>
