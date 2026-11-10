<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';

const props = defineProps<{
    profile: { name: string; email: string; timezone: string };
    signature: { full_name: string; initials: string; type: string; image: string | null } | null;
    timezones: string[];
}>();
const form = useForm({ ...props.profile });
const pw = useForm({ current_password: '', password: '', password_confirmation: '' });
const pwErr = computed(() => (pw.password ? passwordError(pw.password) : null));
const sigOpen = ref(false);
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const saving = ref(false);
async function saveSignature() {
    const s = await adopter.value?.produce();
    if (!s) return;
    saving.value = true;
    router.post(route('settings.signature.save'), { ...s } as Record<string, any>, { preserveScroll: true, onSuccess: () => (sigOpen.value = false), onFinish: () => (saving.value = false) });
}
</script>

<template>
    <Head title="Perfil" />
    <SettingsLayout title="Perfil e assinatura">
        <div class="grid max-w-4xl gap-6">
            <UiCard title="Dados pessoais">
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="form.put(route('settings.profile.update'), { preserveScroll: true })">
                    <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                    <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                    <UiSelect v-model="form.timezone" label="Fuso horário" :options="timezones.map((t) => ({ value: t, label: t }))" />
                    <div class="flex items-end"><UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton></div>
                </form>
            </UiCard>
            <UiCard title="Assinatura">
                <div class="flex flex-wrap items-center gap-6">
                    <div class="flex h-24 min-w-[260px] items-center border-l-2 border-accent-600 pl-4">
                        <img v-if="signature?.image" :src="signature.image" alt="Sua assinatura" class="max-h-20" />
                        <span v-else class="text-sm text-ink-700">Nenhuma assinatura salva. Ela será criada na primeira vez que você assinar.</span>
                    </div>
                    <UiButton variant="secondary" @click="sigOpen = true">{{ signature ? 'Alterar assinatura' : 'Criar assinatura' }}</UiButton>
                </div>
            </UiCard>
            <UiCard title="Senha">
                <form class="grid gap-4 md:grid-cols-3" @submit.prevent="pw.put(route('settings.password.update'), { preserveScroll: true, onSuccess: () => pw.reset() })">
                    <UiInput v-model="pw.current_password" label="Senha atual" type="password" required :error="pw.errors.current_password" />
                    <UiInput v-model="pw.password" label="Nova senha" type="password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="pw.errors.password || pwErr" />
                    <UiInput v-model="pw.password_confirmation" label="Confirmar" type="password" required />
                    <div><UiButton type="submit" variant="primary" :loading="pw.processing" :disabled="!!pwErr">Alterar senha</UiButton></div>
                </form>
            </UiCard>
        </div>
        <UiModal v-model:open="sigOpen" title="Sua assinatura" size="lg">
            <SignatureAdopt ref="adopter" :name="signature?.full_name || profile.name" :initials="signature?.initials" />
            <template #footer><UiButton variant="ghost" @click="sigOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="saveSignature">Salvar assinatura</UiButton></template>
        </UiModal>
    </SettingsLayout>
</template>
