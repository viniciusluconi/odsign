<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, UploadFilled, Send, FileText } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiTableScroll from '@/Components/ui/UiTableScroll.vue';
import BatchPeople from '@/Components/Batches/BatchPeople.vue';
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
    /** Linhas com aviso (iguais a outra da planilha). */
    flagged: number;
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
const onlyIssues = ref(false);
const saveContacts = ref(true);
const SHOWN = 100;
const TYPE_LABELS: Record<string, string> = { signer: 'Assina', in_person_signer: 'Assina presencialmente', cc: 'Recebe uma cópia', viewer: 'Só visualiza' };
const CHANNEL: Record<string, string> = { email: 'e-mail', whatsapp: 'WhatsApp', sms: 'SMS' };

const issues = (r: PreviewRow) => r.errors.length + r.warnings.length > 0;
const filteredRows = computed(() => (preview.value?.rows ?? []).filter((r) => !onlyIssues.value || issues(r)));
const shownRows = computed(() => filteredRows.value.slice(0, SHOWN));
const hiddenRows = computed(() => Math.max(0, filteredRows.value.length - SHOWN));
/** O filtro só aparece quando separa: há linhas com erro ou aviso e há linhas sem nada. */
const canFilter = computed(() => !!preview.value && preview.value.rows.some(issues) && !preview.value.rows.every(issues));
const issuesLabel = computed(() => ['Só as linhas com', [preview.value?.invalid && 'erro', preview.value?.flagged && 'aviso'].filter(Boolean).join(' ou ')].join(' '));
const remainingNow = computed(() => preview.value?.remaining ?? props.remaining);
const overLimit = computed(() => !!preview.value && remainingNow.value !== null && preview.value.valid > remainingNow.value);
/** Acima do limite: o administrador vai a Plano e cobrança; os outros falam com ele. */
const admin = computed(() => usePage().props.auth.user?.role === 'admin');

async function check(list: FileList | null) {
    const file = list?.[0];
    if (!file || checking.value || sending.value) return;
    preview.value = null;
    fileName.value = null;
    if (file.size > 2 * 1024 * 1024) {
        if (input.value) input.value.value = '';
        toast('A planilha passa de 2 MB. Escolha um arquivo menor.', 'error');
        return;
    }
    checking.value = true;
    fileName.value = file.name;
    const fd = new FormData();
    fd.append('file', file);
    try {
        preview.value = await http<Preview>(route('batches.preview', props.template.id), 'POST', fd);
        onlyIssues.value = false;
    } catch (e) {
        toast((e as Error).message, 'error');
        fileName.value = null;
    } finally {
        checking.value = false;
        if (input.value) input.value.value = '';
    }
}
function send() {
    if (!preview.value || sending.value) return;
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
        <div class="ods-page">
            <UiBackLink :href="route('templates.index')" label="Modelos" />
            <UiPageHeader title="Envio em massa">
                <template #description>
                    Modelo: <b class="font-medium text-on-surface">{{ template.name }}</b>. Cada linha da planilha vira um envelope com os documentos, as funções e as formas de envio e de autenticação do modelo. Cada envelope conta no limite do seu plano.
                </template>
            </UiPageHeader>

            <UiAlert v-if="!template.documents" tone="warning" class="mb-6">Este modelo não tem documento. Edite o modelo e adicione o documento antes de enviar em massa.</UiAlert>

            <!-- Passos 1 e 2 lado a lado na tela larga (até ela, um embaixo do outro: o botão do passo 2 não caberia); a conferência embaixo, na largura toda. -->
            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <!-- 1. Planilha do modelo -->
                <UiCard title="1. Baixe a planilha do modelo" class="min-w-0">
                    <p class="text-sm text-on-surface-variant">A planilha já vem com as colunas deste modelo. Preencha uma linha por envelope, com até {{ maxRows }} linhas, e salve em CSV (no Excel: Salvar como › CSV UTF-8).</p>
                    <UiTableScroll class="ods-list--bleed mt-4">
                        <table class="ods-table">
                            <thead><tr><th>Função</th><th class="hidden md:table-cell">Participação</th><th>O que preencher</th></tr></thead>
                            <tbody>
                                <tr v-for="r in roles" :key="r.label">
                                    <td class="font-medium">{{ r.label }}<p class="text-xs font-normal text-on-surface-variant md:hidden">{{ TYPE_LABELS[r.type] ?? r.type }}</p></td>
                                    <td class="hidden md:table-cell">{{ TYPE_LABELS[r.type] ?? r.type }}</td>
                                    <td>
                                        <template v-if="r.fixed">
                                            <span class="text-on-surface-variant">Fixo no modelo: <b class="font-medium text-on-surface">{{ r.name }}</b> ({{ r.contact }}). Deixe em branco para manter.</span>
                                        </template>
                                        <template v-else>Nome e {{ r.channel === 'email' ? 'e-mail' : `celular (${CHANNEL[r.channel]})` }}<span class="text-on-surface-variant"> · ou o {{ r.channel === 'email' ? 'celular' : 'e-mail' }}, se for o caso</span></template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </UiTableScroll>
                    <p class="mt-3 text-xs text-on-surface-variant">Colunas opcionais: <b>Assunto</b> e <b>Mensagem</b>, para trocar o assunto e a mensagem do modelo em cada linha. Célula vazia mantém o que o modelo já tem.</p>
                    <template #footer>
                        <UiButton variant="secondary" external :href="route('batches.sample', template.id)"><Download :size="18" />Baixar planilha de exemplo (.csv)</UiButton>
                    </template>
                </UiCard>

                <!-- 2. Planilha preenchida -->
                <UiCard title="2. Envie a planilha preenchida" class="min-w-0">
                    <p class="text-sm text-on-surface-variant">Conferimos cada linha antes de enviar: nada sai até você confirmar.</p>
                    <p v-if="fileName" class="mt-3 flex min-w-0 items-center gap-1.5 text-sm font-medium">
                        <FileText :size="18" class="shrink-0 text-on-surface-variant" aria-hidden="true" /><span class="min-w-0 truncate" v-tooltip.truncated="fileName">{{ fileName }}</span>
                    </p>
                    <input ref="input" type="file" class="hidden" accept=".csv,text/csv" aria-label="Planilha em CSV" @change="check(($event.target as HTMLInputElement).files)" />
                    <template #footer>
                        <UiButton :variant="preview ? 'secondary' : 'primary'" :loading="checking" :disabled="!template.documents || sending" @click="input?.click()"><UploadFilled :size="18" />{{ preview ? 'Enviar outra planilha' : 'Escolher planilha (.csv)' }}</UiButton>
                    </template>
                </UiCard>
            </div>

            <!-- 3. Conferência -->
            <UiCard v-if="preview" class="mt-6" title="3. Confira e envie">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge tone="success">{{ preview.valid }} {{ preview.valid === 1 ? 'linha pronta' : 'linhas prontas' }}</UiBadge>
                    <UiBadge v-if="preview.invalid" tone="danger">{{ preview.invalid }} com erro</UiBadge>
                    <UiBadge v-if="preview.flagged" tone="warning">{{ preview.flagged }} com aviso</UiBadge>
                    <UiSwitch v-if="canFilter" v-model="onlyIssues" class="ml-auto" :label="issuesLabel" />
                </div>
                <UiAlert v-for="w in preview.warnings" :key="w" tone="info" class="mt-4">{{ w }}</UiAlert>
                <UiAlert v-if="preview.invalid" tone="warning" class="mt-4">As linhas com erro ficam de fora. Corrija a planilha e envie de novo, ou siga só com as linhas prontas.</UiAlert>
                <UiAlert v-if="overLimit" tone="danger" class="mt-4">
                    Seu plano permite mais {{ remainingNow }} {{ remainingNow === 1 ? 'envelope' : 'envelopes' }} neste mês, e há {{ preview.valid }} {{ preview.valid === 1 ? 'linha pronta' : 'linhas prontas' }}. Envie menos linhas<template v-if="admin"> ou mude de plano em <Link :href="route('settings.plan')" class="font-medium text-accent-600 hover:underline">Plano e cobrança</Link></template><template v-else> ou fale com o administrador da conta</template>.
                </UiAlert>
                <UiTableScroll class="ods-list--bleed mt-4">
                    <table class="ods-table">
                        <thead><tr><th class="w-16">Linha</th><th class="max-md:pr-6 max-sm:pr-4">Pessoas</th><th class="hidden md:table-cell">Situação</th></tr></thead>
                        <tbody>
                            <tr v-for="r in shownRows" :key="r.line">
                                <td>{{ r.line }}</td>
                                <td class="w-full max-w-0 max-md:pr-6 max-sm:pr-4">
                                    <BatchPeople :people="r.people" />
                                    <p v-if="r.subject" class="truncate text-xs text-on-surface-variant">Assunto: {{ r.subject }}</p>
                                    <!-- Celular: erros e avisos da linha embaixo das pessoas (a coluna Situação fica escondida). -->
                                    <ul v-if="r.errors.length" class="mt-1 space-y-0.5 text-xs break-words text-danger-600 md:hidden"><li v-for="e in r.errors" :key="e">{{ e }}</li></ul>
                                    <p v-for="w in r.warnings" :key="w" class="mt-1 text-xs break-words text-on-surface-variant md:hidden">{{ w }}</p>
                                </td>
                                <td class="hidden md:table-cell">
                                    <UiBadge v-if="!r.errors.length" tone="success">Pronta</UiBadge>
                                    <ul v-else class="w-56 space-y-0.5 text-xs break-words text-danger-600 xl:w-96"><li v-for="e in r.errors" :key="e">{{ e }}</li></ul>
                                    <p v-for="w in r.warnings" :key="w" class="mt-1 w-56 text-xs break-words text-on-surface-variant xl:w-96">{{ w }}</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </UiTableScroll>
                <p v-if="hiddenRows" class="mt-2 text-xs text-on-surface-variant">E mais {{ hiddenRows }} {{ hiddenRows === 1 ? 'linha' : 'linhas' }}, conferidas da mesma forma.</p>
                <div class="mt-5"><UiCheckbox v-model="saveContacts" label="Adicionar as pessoas aos contatos" description="Quem ainda não está na agenda da conta entra nela no envio." /></div>
                <template #footer>
                    <UiButton variant="primary" :loading="sending" :disabled="!preview.valid || overLimit" @click="send">
                        <Send :size="18" />Enviar {{ preview.valid }} {{ preview.valid === 1 ? 'envelope' : 'envelopes' }}
                    </UiButton>
                </template>
            </UiCard>
        </div>
    </AppLayout>
</template>
