<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import { toast } from '@/lib/toast';

/** Assinatura: a assinatura guardada (desenhada ou digitada), usada nos documentos que a pessoa assina. */
const props = defineProps<{
    name: string;
    signature: { full_name: string; initials: string; type: string; image: string | null } | null;
}>();

const sigOpen = ref(false);
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const saving = ref(false);
/** O que o servidor recusou, embaixo do quadro: a janela continua aberta. */
const refused = ref<string | null>(null);
function open() {
    refused.value = null;
    sigOpen.value = true;
}
async function saveSignature() {
    refused.value = null;
    const s = await adopter.value?.produce();
    if (!s) return;
    saving.value = true;
    router.post(route('settings.signature.save'), { ...s } as Record<string, any>, {
        preserveScroll: true,
        onSuccess: () => (sigOpen.value = false),
        onError: (e) => (refused.value = e.signature ?? e.full_name ?? e.initials ?? 'Não foi possível salvar a assinatura. Tente de novo.'),
        onFinish: () => (saving.value = false),
    });
}
</script>

<template>
    <Head title="Assinatura" />
    <SettingsLayout title="Assinatura">
        <UiCard title="Assinatura" description="Usada nos documentos que você assina.">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
                <!-- A assinatura é tinta preta sem fundo: sempre no papel branco, também no tema escuro. -->
                <div v-if="signature?.image" class="flex h-28 w-96 max-w-full items-center rounded-md border border-outline-variant bg-branco px-4">
                    <img :src="signature.image" alt="Sua assinatura" class="max-h-20 max-w-full object-contain object-left" />
                </div>
                <p v-else class="text-sm text-on-surface-variant">Nenhuma assinatura salva. Ela é criada na primeira vez que você assina.</p>
                <UiButton @click="open">{{ signature ? 'Alterar assinatura' : 'Criar assinatura' }}</UiButton>
            </div>
        </UiCard>

        <UiModal v-model:open="sigOpen" title="Sua assinatura" size="lg">
            <SignatureAdopt ref="adopter" :name="props.signature?.full_name || name" :initials="signature?.initials" />
            <p v-if="refused" class="ods-error" role="alert">{{ refused }}</p>
            <template #footer><UiButton variant="ghost" @click="sigOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="saveSignature">Salvar assinatura</UiButton></template>
        </UiModal>
    </SettingsLayout>
</template>
