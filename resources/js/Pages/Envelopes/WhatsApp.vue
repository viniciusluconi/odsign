<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { CircleCheck, UploadFilled, FileText, ShieldCheck, WhatsApp } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { useFeature } from '@/composables/useFeature';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { toast } from '@/lib/toast';

/**
 * Aceite via WhatsApp (12/12/2026): a página do item do menu lateral. Apresenta a forma, recebe o documento (solto na área
 * ou escolhido com um clique) e cria o envelope no modo WhatsApp, que abre Preparar já no envio; o "Como funciona" explica
 * os três passos. Fora do plano, desligada para a conta ou com o mês esgotado, a área fica desativada e o aviso diz o
 * motivo (o administrador vê Ver planos quando é de plano).
 */
const props = defineProps<{ maxMb: number }>();

const page = usePage();
const { has, locked } = useFeature();
const admin = computed(() => page.props.auth.user?.role === 'admin');
const accept = computed(() => envelopeFileAccept(has('docx_conversion')));
const mode = computed(() => page.props.sendModes?.modes.find((m) => m.key === 'whatsapp') ?? null);
/** O plano mais barato com a funcionalidade, quando o da conta não a tem. */
const lockedPlan = computed(() => locked('whatsapp_signing'));
const ready = computed(() => !lockedPlan.value && !!mode.value?.available);
const planIssue = computed(() => !!lockedPlan.value || mode.value?.code === 'plan' || mode.value?.code === 'quota');
/** O motivo do servidor: do plano e do limite, uma frase inteira; dos outros, o que falta depois de "A assinatura pelo WhatsApp". */
const why = computed(() => {
    const reason = mode.value?.reason ?? '';
    return planIssue.value ? reason.charAt(0).toUpperCase() + reason.slice(1) : `A assinatura pelo WhatsApp ${reason}`;
});

const dragging = ref(false);
const uploading = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
function reset() {
    if (fileInput.value) fileInput.value.value = '';
}
/** Um documento só, até o limite do WhatsApp: o envelope nasce no modo WhatsApp com ele e abre Preparar. */
function upload(files: FileList | null | undefined) {
    dragging.value = false;
    const list = Array.from(files ?? []);
    if (!list.length || uploading.value || !ready.value) return;
    if (list.length > 1) {
        toast('O aceite via WhatsApp vale para um documento por vez. Escolha um arquivo.', 'error');
        return reset();
    }
    if (list[0].size > props.maxMb * 1024 * 1024) {
        toast(`${list[0].name}: no WhatsApp, o documento pode ter até ${props.maxMb} MB.`, 'error');
        return reset();
    }
    router.post(
        route('envelopes.store'),
        { files: list, mode: 'whatsapp' },
        {
            forceFormData: true,
            onStart: () => (uploading.value = true),
            onFinish: () => {
                uploading.value = false;
                reset();
            },
            onError: (e) => toast((Object.values(e)[0] as string) ?? 'Não foi possível enviar o documento.', 'error'),
        },
    );
}
function onDragOver(ev: DragEvent) {
    if (!ready.value || !ev.dataTransfer?.types.includes('Files')) return;
    ev.preventDefault();
    dragging.value = true;
}

const benefits = [
    'Quem aceita não precisa abrir link, criar conta nem instalar nada.',
    'A confirmação é feita com o CPF e, se você quiser, com a foto do documento pessoal.',
    'O documento assinado volta para a pessoa na mesma conversa e fica guardado no envelope.',
];
const steps = [
    { icon: FileText, title: 'Envie o documento', text: `Escolha o arquivo (um por envio, até ${props.maxMb} MB) e informe o nome e o celular de quem vai aceitar.` },
    { icon: WhatsApp, title: 'A pessoa aceita na conversa', text: 'Ela recebe o PDF no WhatsApp do ODSign, lê com calma e toca em Assinar, ou em Recusar, com o motivo.' },
    { icon: ShieldCheck, title: 'Tudo fica comprovado', text: 'O envelope guarda a trilha de assinaturas com o CPF, a hora e o número, e qualquer pessoa confere o documento na verificação pública.' },
];
</script>

<template>
    <Head title="Aceite via WhatsApp" />
    <AppLayout>
        <div class="ods-page">
            <UiPageHeader title="Aceite via WhatsApp" description="Para os acordos do dia a dia: o documento chega no WhatsApp de quem precisa aceitar." />

            <UiAlert v-if="lockedPlan" tone="accent" class="mb-6" title="Disponível em outro plano">
                O aceite via WhatsApp faz parte do plano {{ lockedPlan }}.<template v-if="!admin"> Fale com o administrador da conta.</template>
                <template v-if="admin" #action><UiButton variant="ghost" :href="route('settings.plan')">Ver planos</UiButton></template>
            </UiAlert>
            <UiAlert v-else-if="mode && !mode.available" :tone="mode.code === 'quota' ? 'warning' : 'info'" class="mb-6" title="O aceite via WhatsApp está indisponível">
                {{ why }}<template v-if="planIssue && !admin"> Fale com o administrador da conta.</template>
                <template v-if="planIssue && admin" #action><UiButton variant="ghost" :href="route('settings.plan')">Ver planos</UiButton></template>
            </UiAlert>

            <UiCard>
                <div class="ods-feature-intro">
                    <div class="min-w-0">
                        <h2 class="ods-feature-title">Feche acordos sem tirar ninguém do WhatsApp</h2>
                        <p class="ods-feature-lead">Contratos rápidos, propostas, termos e autorizações: a pessoa lê o documento e aceita ali mesmo, na conversa, e você acompanha tudo pelo ODSign.</p>
                        <ul class="ods-feature-list">
                            <li v-for="b in benefits" :key="b"><CircleCheck :size="20" aria-hidden="true" />{{ b }}</li>
                        </ul>
                    </div>
                    <!-- A área de envio do Início e de Preparar: o bloco inteiro abre a escolha do arquivo, e soltar o documento nele
                         também começa o envelope. -->
                    <button
                        type="button"
                        class="ods-dropzone ods-dropzone--button ods-dropzone--center"
                        :data-dragging="dragging"
                        :aria-busy="uploading || undefined"
                        :disabled="!ready || uploading"
                        @click="fileInput?.click()"
                        @dragover="onDragOver"
                        @dragleave.self="dragging = false"
                        @drop.prevent="upload($event.dataTransfer?.files)"
                    >
                        <span class="ods-dropzone-icon" aria-hidden="true"><UiSpinner v-if="uploading" size="md" /><UploadFilled v-else :size="24" /></span>
                        <span class="ods-dropzone-text">
                            <span class="ods-dropzone-title">{{ uploading ? 'Enviando documento…' : 'Enviar documento' }}</span>
                            <span class="ods-dropzone-detail">
                                <template v-if="dragging">Solte o documento aqui</template>
                                <template v-else><span class="[@media(hover:none)]:hidden">Clique aqui ou arraste o documento</span><span class="hidden [@media(hover:none)]:inline">Toque para escolher o documento</span></template>
                            </span>
                        </span>
                    </button>
                    <input ref="fileInput" type="file" class="sr-only" :accept="accept" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />
                </div>
            </UiCard>

            <section class="mt-10" aria-labelledby="como-funciona">
                <h2 id="como-funciona" class="ods-howto-title">Como funciona</h2>
                <ol class="ods-howto">
                    <li v-for="(s, i) in steps" :key="s.title" class="ods-feature-card">
                        <span class="ods-feature-card-icon" aria-hidden="true"><component :is="s.icon" :size="20" /></span>
                        <div class="ods-feature-card-body">
                            <p class="ods-feature-card-title"><span class="sr-only">Passo {{ i + 1 }}: </span>{{ s.title }}</p>
                            <p class="ods-feature-card-text">{{ s.text }}</p>
                        </div>
                    </li>
                </ol>
            </section>
        </div>
    </AppLayout>
</template>
