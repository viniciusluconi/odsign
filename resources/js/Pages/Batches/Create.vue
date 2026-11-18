<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, Upload, CircleCheck, CircleX, Send, FileText } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';

interface Role {
    label: string;
    type: string;
    fixed: boolean;
    name: string | null;
    contact: string | null;
    channel: 'email' | 'whatsapp' | 'sms';
}
interface PreviewRow {
    line: number;
    people: { role: string; name: string; contact: string; channel: 'email' | 'whatsapp' | 'sms' }[];
    subject: string | null;
    errors: string[];
    warnings: string[];
}
interface Preview {
    token: string;
    valid: number;
    invalid: number;
    warnings: string[];
    remaining: number | null;
    rows: PreviewRow[];
}

const props = defineProps<{
    template: { id: string; name: string; subject: string | null; documents: number };
    roles: Role[];
    headers: string[];
    /** Envelopes que a conta ainda pode enviar neste mês (null = sem limite). */
    remaining: number | null;
    maxRows: number;
}>();

const input = ref<HTMLInputElement | null>(null);
const checking = ref(false);
const sending = ref(false);
const fileName = ref<string | null>(null);
const preview = ref<Preview | null>(null);
const onlyErrors = ref(false);
const saveContacts = ref(true);
const SHOWN = 100;
const TYPE_LABELS: Record<string, string> = { signer: 'Assina', in_person_signer: 'Assina presencialmente', cc: 'Recebe uma cópia', viewer: 'Só visualiza' };
const CHANNEL: Record<string, string> = { email: 'e-mail', whatsapp: 'WhatsApp', sms: 'SMS' };

const shownRows = computed(() => (preview.value?.rows ?? []).filter((r) => !onlyErrors.value || r.errors.length).slice(0, SHOWN));
const hiddenRows = computed(() => Math.max(0, (preview.value?.rows ?? []).filter((r) => !onlyErrors.value || r.errors.length).length - SHOWN));
const remainingNow = computed(() => preview.value?.remaining ?? props.remaining);
const overLimit = computed(() => !!preview.value && remainingNow.value !== null && preview.value.valid > remainingNow.value);
/** Acima do limite: o administrador vai a Plano e cobrança; os outros falam com ele. */
const admin = computed(() => usePage().props.auth.user?.role === 'admin');

async function check(list: FileList | null) {
    const file = list?.[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
        toast('A planilha passa de 2 MB.', 'error');
        return;
    }
    checking.value = true;
    fileName.value = file.name;
    preview.value = null;
    const fd = new FormData();
    fd.append('file', file);
    try {
        preview.value = await http<Preview>(route('batches.preview', props.template.id), 'POST', fd);
        onlyErrors.value = preview.value.invalid > 0 && preview.value.valid === 0;
    } catch (e) {
        toast((e as Error).message, 'error');
        fileName.value = null;
    } finally {
        checking.value = false;
        if (input.value) input.value.value = '';
    }
}
function send() {
    if (!preview.value) return;
    sending.value = true;
    router.post(route('batches.store', props.template.id), { token: preview.value.token, save_contacts: saveContacts.value }, {
        onError: (e) => toast((e.token as string) ?? 'Não foi possível iniciar o envio.', 'error'),
        onFinish: () => (sending.value = false),
    });
}
</script>

<template>
    <Head title="Envio em massa" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 lg:py-8">
            <UiBackLink :href="route('templates.index')" label="Modelos" />
            <h1 class="text-2xl leading-8 font-semibold sm:text-[32px] sm:leading-10">Envio em massa</h1>
            <p class="mt-1 flex items-center gap-1.5 text-ink-700"><FileText :size="20" class="shrink-0 text-ink-500" aria-hidden="true" /><span class="min-w-0 break-words">{{ template.name }}</span></p>
            <p class="mt-3 max-w-3xl text-sm text-ink-700">Cada linha da planilha vira um envelope com os documentos, as funções e as formas de envio e de autenticação do modelo. Cada envelope conta no limite do seu plano.</p>

            <UiAlert v-if="!template.documents" tone="warning" class="mt-6">Este modelo não tem documento. Edite o modelo e adicione o documento antes de enviar em massa.</UiAlert>

            <!-- Passos 1 e 2 lado a lado na tela larga (até ela, um embaixo do outro: o botão do passo 2 não caberia); a conferência embaixo, na largura toda. -->
            <div class="mt-6 grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <!-- 1. Planilha do modelo -->
                <UiCard title="1. Baixe a planilha do modelo" class="min-w-0">
                    <p class="text-sm text-ink-700">A planilha já vem com as colunas deste modelo. Preencha uma linha por envelope, com até {{ maxRows }} linhas, e salve em CSV (no Excel: Salvar como › CSV UTF-8).</p>
                    <div class="relative mt-4 overflow-x-auto">
                        <table class="ods-table">
                            <thead><tr><th>Função</th><th class="hidden md:table-cell">Participação</th><th>O que preencher</th></tr></thead>
                            <tbody>
                                <tr v-for="r in roles" :key="r.label">
                                    <td class="font-medium">{{ r.label }}<p class="text-xs font-normal text-ink-700 md:hidden">{{ TYPE_LABELS[r.type] ?? r.type }}</p></td>
                                    <td class="hidden md:table-cell">{{ TYPE_LABELS[r.type] ?? r.type }}</td>
                                    <td>
                                        <template v-if="r.fixed">
                                            <span class="text-ink-700">Fixo no modelo: <b class="font-medium text-ink-900">{{ r.name }}</b> ({{ r.contact }}). Deixe em branco para manter.</span>
                                        </template>
                                        <template v-else>Nome e {{ r.channel === 'email' ? 'e-mail' : `celular (${CHANNEL[r.channel]})` }}<span class="text-ink-700"> · ou o {{ r.channel === 'email' ? 'celular' : 'e-mail' }}, se for o caso</span></template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-3 text-xs text-ink-700">Colunas opcionais: <b>Assunto</b> e <b>Mensagem</b>, para trocar o assunto e a mensagem do modelo em cada linha. Célula vazia mantém o que o modelo já tem.</p>
                    <template #footer>
                        <UiButton variant="secondary" external :href="route('batches.sample', template.id)"><Download :size="20" />Baixar planilha de exemplo (.csv)</UiButton>
                    </template>
                </UiCard>

                <!-- 2. Planilha preenchida -->
                <UiCard title="2. Envie a planilha preenchida" class="min-w-0">
                    <p class="text-sm text-ink-700">Conferimos cada linha antes de enviar: nada sai até você confirmar.</p>
                    <p v-if="fileName" class="mt-3 flex min-w-0 items-center gap-1.5 text-sm font-medium">
                        <FileText :size="18" class="shrink-0 text-ink-500" aria-hidden="true" /><span class="min-w-0 truncate" v-tooltip.truncated="fileName">{{ fileName }}</span>
                    </p>
                    <input ref="input" type="file" class="hidden" accept=".csv,text/csv" aria-label="Planilha em CSV" @change="check(($event.target as HTMLInputElement).files)" />
                    <template #footer>
                        <UiButton :variant="preview ? 'secondary' : 'primary'" :loading="checking" :disabled="!template.documents" @click="input?.click()"><Upload :size="20" />{{ preview ? 'Enviar outra planilha' : 'Escolher planilha (.csv)' }}</UiButton>
                    </template>
                </UiCard>
            </div>

            <!-- 3. Conferência -->
            <UiCard v-if="preview" class="mt-6" title="3. Confira e envie">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge tone="success"><CircleCheck :size="16" filled aria-hidden="true" />{{ preview.valid }} {{ preview.valid === 1 ? 'linha pronta' : 'linhas prontas' }}</UiBadge>
                    <UiBadge v-if="preview.invalid" tone="danger"><CircleX :size="16" filled aria-hidden="true" />{{ preview.invalid }} com erro</UiBadge>
                    <UiSwitch v-if="preview.invalid && preview.valid" v-model="onlyErrors" class="ml-auto" label="Só as linhas com erro" />
                </div>
                <UiAlert v-for="w in preview.warnings" :key="w" tone="info" class="mt-4">{{ w }}</UiAlert>
                <UiAlert v-if="preview.invalid" tone="warning" class="mt-4">As linhas com erro ficam de fora. Corrija a planilha e envie de novo, ou siga só com as linhas prontas.</UiAlert>
                <UiAlert v-if="overLimit" tone="danger" class="mt-4">
                    Seu plano permite mais {{ remainingNow }} {{ remainingNow === 1 ? 'envelope' : 'envelopes' }} neste mês, e há {{ preview.valid }} {{ preview.valid === 1 ? 'linha pronta' : 'linhas prontas' }}. Envie menos linhas<template v-if="admin"> ou mude de plano em <Link :href="route('settings.plan')" class="font-medium text-accent-600 hover:underline">Plano e cobrança</Link></template><template v-else> ou fale com o administrador da conta</template>.
                </UiAlert>
                <div class="relative mt-4 overflow-x-auto">
                    <table class="ods-table">
                        <thead><tr><th class="w-16">Linha</th><th>Pessoas</th><th class="hidden md:table-cell">Situação</th></tr></thead>
                        <tbody>
                            <tr v-for="r in shownRows" :key="r.line">
                                <td class="tabular-nums">{{ r.line }}</td>
                                <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                    <p v-for="p in r.people" :key="p.role" class="truncate text-sm" v-tooltip.truncated="`${p.role}: ${p.name} (${p.contact})`">
                                        <span class="text-ink-700">{{ p.role }}:</span> {{ p.name || '—' }}<span v-if="p.contact" class="text-ink-700"> · {{ p.contact }}</span>
                                    </p>
                                    <p v-if="r.subject" class="truncate text-xs text-ink-700">Assunto: {{ r.subject }}</p>
                                    <!-- Celular: erros e avisos da linha embaixo das pessoas (a coluna Situação fica escondida). -->
                                    <ul v-if="r.errors.length" class="mt-1 space-y-0.5 text-xs text-danger-600 md:hidden"><li v-for="e in r.errors" :key="e">{{ e }}</li></ul>
                                    <p v-for="w in r.warnings" :key="w" class="mt-1 text-xs text-ink-700 md:hidden">{{ w }}</p>
                                </td>
                                <td class="hidden md:table-cell">
                                    <UiBadge v-if="!r.errors.length" tone="success"><CircleCheck :size="16" filled aria-hidden="true" />Pronta</UiBadge>
                                    <ul v-else class="space-y-0.5 text-xs text-danger-600"><li v-for="e in r.errors" :key="e">{{ e }}</li></ul>
                                    <p v-for="w in r.warnings" :key="w" class="mt-1 text-xs text-ink-700">{{ w }}</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="hiddenRows" class="mt-2 text-xs text-ink-700">E mais {{ hiddenRows }} {{ hiddenRows === 1 ? 'linha' : 'linhas' }}, conferidas da mesma forma.</p>
                <div class="mt-5"><UiCheckbox v-model="saveContacts" label="Adicionar as pessoas aos contatos" description="Quem ainda não está na agenda da conta entra nela no envio." /></div>
                <template #footer>
                    <UiButton variant="accent" :loading="sending" :disabled="!preview.valid || overLimit" @click="send">
                        <Send :size="20" />Enviar {{ preview.valid }} {{ preview.valid === 1 ? 'envelope' : 'envelopes' }}
                    </UiButton>
                </template>
            </UiCard>
        </div>
    </AppLayout>
</template>
