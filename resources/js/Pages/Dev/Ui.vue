<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ArrowDropDown, Building2, ChevronRight, CircleCheck, UploadFilled, Copy, FileText, MessageSquareText, Package, Plug, Plus, Star, TriangleAlert } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import ResourceCard from '@/Components/ResourceCard.vue';
import StatCard from '@/Components/StatCard.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs, { type PageTab } from '@/Components/ui/UiPageTabs.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiDateInput from '@/Components/ui/UiDateInput.vue';
import UiAutocomplete from '@/Components/ui/UiAutocomplete.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiCollapseHeading from '@/Components/ui/UiCollapseHeading.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiInfoTip from '@/Components/ui/UiInfoTip.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import HomeIllustration from '@/Components/HomeIllustration.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiStepper from '@/Components/ui/UiStepper.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import { useCountdown } from '@/composables/useCountdown';
import { toast } from '@/lib/toast';
import { usageTone } from '@/lib/tones';

/** Vitrine do kit (só no ambiente local): cada componente com as variações em uso nas telas. */
const roles = ['primary', 'primary-container', 'surface', 'canvas', 'surface-container-low', 'surface-container', 'surface-container-high', 'outline', 'outline-control', 'outline-variant', 'success-100', 'warning-100', 'danger-100', 'info-100', 'inverse-surface'];
const text = ref('');
const phone = ref('');
const dueDate = ref<string | null>(null);
const recipientName = ref<string | null>('');
const exampleContacts = [{ name: 'Ana Souza', email: 'ana@example.com', contact_id: 1 }];
function suggestContacts(query: string) {
    return Promise.resolve(exampleContacts.filter(({ name }) => name.toLocaleLowerCase('pt-BR').includes(query.toLocaleLowerCase('pt-BR'))));
}
const search = ref('');
const sel = ref<string | number | null>('a');
const chk = ref(true);
const rows = ref<number[]>([1]);
const cycle = ref('yearly');
const method = ref('Pix');
const days = ref<number[]>([3]);
const rad = ref<string | number | null>('1');
const sw = ref(true);
const tab = ref('a');
const period = ref<string | number | null | (string | number)[] | undefined>('30');
const situations = ref<string | number | null | (string | number)[] | undefined>(['sent']);
const modal = ref(false);
const sectionOpen = ref(true);
const drawer = ref(false);
const code = ref('');
const { wait, restart } = useCountdown(() => 30);
const rowMenu = [{ label: 'Editar' }, { label: 'Duplicar' }, { divider: true, label: '' }, { label: 'Excluir', danger: true }];
const view = ref('all');
const views: PageTab[] = [
    { key: 'all', label: 'Todos', count: 3 },
    { key: 'team', label: 'Equipe' },
    { key: 'link', label: 'Conexão', tone: 'success' },
];
const sortDir = ref<'asc' | 'desc' | null>('asc');
const people = [
    { id: 1, name: 'Ana Souza', email: 'ana@example.com', status: 'Ativa', tone: 'success' as const, updated_at: '2026-11-20T20:56:00-03:00' },
    { id: 2, name: 'João Lima', email: 'joao@example.com', status: 'Convite enviado', tone: 'warning' as const, updated_at: '2026-11-19T09:05:00-03:00' },
];
const cpu = [10, 24, 18, 32, 28, 41, 37].map((v, i) => ({ t: 1_763_600_000 + i * 60, v }));
</script>

<template>
    <Head title="Catálogo de UI" />
    <AppLayout>
        <div class="ods-page space-y-6">
            <UiPageHeader title="Catálogo de componentes (somente local)" description="Material Design 3 espelhado no console do Firebase: cada componente com as variações em uso nas telas."><UiButton variant="primary">Ação principal</UiButton></UiPageHeader>
            <UiPageTabs v-model="view" :tabs="views" label="Visões de exemplo" />
            <UiCard title="Cores" description="Os papéis do Material 3 de palette.css, no tema em uso.">
                <div class="flex flex-wrap gap-3">
                    <div v-for="r in roles" :key="r" class="w-32 text-xs"><div class="mb-1 h-12 rounded-sm border border-outline-variant" :style="{ background: `var(--${r})` }" />{{ r }}</div>
                </div>
            </UiCard>
            <UiCard title="Botões" description="Uma ação principal por área; desabilitado com a razão no UiTooltip.">
                <div class="flex flex-wrap items-center gap-3">
                    <UiButton variant="primary">Preenchido</UiButton><UiButton variant="tonal">Tonal</UiButton><UiButton>Contornado</UiButton><UiButton variant="secondary-danger">Contornado de perigo</UiButton><UiButton variant="ghost">Texto</UiButton><UiButton variant="danger">Perigo</UiButton><UiButton variant="link">Link</UiButton>
                    <UiButton variant="primary"><Plus :size="18" aria-hidden="true" />Com ícone</UiButton><UiButton size="sm">Pequeno</UiButton><UiButton size="lg" variant="primary">Grande</UiButton><UiButton loading variant="primary">Carregando</UiButton>
                    <UiButton disabled variant="primary">Desativado</UiButton><UiButton disabled>Desativado</UiButton><UiButton disabled variant="ghost">Desativado</UiButton>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <UiButton v-tooltip="'Copiar'" variant="icon" aria-label="Copiar"><Copy :size="24" /></UiButton>
                    <UiButton v-tooltip="'Ligado'" variant="icon" aria-label="Ligado" aria-pressed="true"><Star :size="24" /></UiButton>
                    <UiButton v-tooltip="'Adicionar'" variant="primary" icon aria-label="Adicionar"><Plus :size="24" /></UiButton>
                    <UiButton v-tooltip="'Adicionar'" icon aria-label="Adicionar (contornado)"><Plus :size="24" /></UiButton>
                    <UiButton v-tooltip.left="'Dica à esquerda'" variant="icon" size="sm" aria-label="Pequeno"><Copy :size="20" /></UiButton>
                    <UiTooltip text="Salve antes de testar: o teste usa as credenciais salvas."><UiButton disabled variant="primary">Desabilitado com a dica</UiButton></UiTooltip>
                    <span class="inline-flex items-center gap-1.5 text-sm">Explicação ao lado do rótulo<UiInfoTip label="Sobre a explicação" text="O ⓘ do UiInfoTip: a dica abre no foco e no toque, e o leitor de tela lê o texto como descrição." /></span>
                    <UiRowMenu :items="rowMenu" label="Mais ações (cabeçalho)" />
                    <div class="rounded-md bg-inverse-surface p-1"><UiRowMenu :items="rowMenu" label="Mais ações na barra de assinatura" inverse /></div>
                </div>
            </UiCard>
            <UiCard title="Formulário" description="Rótulo, ajuda e erro ligados ao campo (aria-describedby); ids gerados quando a tela não passa.">
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 md:grid-cols-3">
                    <UiInput v-model="text" label="Campo" required help="Texto de ajuda" />
                    <UiInput model-value="x" label="Com erro" error="Mensagem de erro" />
                    <UiInput model-value="Desativado" label="Desativado" disabled />
                    <UiInput model-value="ana@example.com" label="Só leitura" readonly />
                    <UiInput model-value="minha-loja" label="Com começo fixo" prefix="ods.li/" />
                    <UiSelect v-model="sel" label="Seleção com erro" size="sm" error="Escolha uma opção" :options="[{ value: 'a', label: 'Opção A' }, { value: 'b', label: 'Opção B' }]" />
                    <UiSelect v-model="sel" label="Seleção" :options="[{ value: 'a', label: 'Opção A' }, { value: 'b', label: 'Opção B' }, { value: 'c', label: 'Indisponível', disabled: true }]" />
                    <UiPhoneInput v-model="phone" label="Celular" help="Para outro país, comece com +." />
                    <UiDateInput v-model="dueDate" label="Vencimento" />
                    <UiAutocomplete v-model="recipientName" label="Destinatário" placeholder="Digite Ana para buscar" required :fetcher="suggestContacts" @select="recipientName = $event.name" />
                    <UiTextarea v-model="text" label="Área de texto" :counter="200" />
                    <UiSearchInput v-model="search" placeholder="Pesquisar" />
                    <div class="space-y-3">
                        <UiCheckbox v-model="chk" label="Caixa de seleção" description="Descrição ligada à caixa" />
                        <div class="flex items-center gap-6"><UiCheckbox v-for="id in [1, 2]" :key="id" v-model="rows" :value="id" :aria-label="`Selecionar a linha ${id}`" /><span class="text-xs text-on-surface-variant">Linhas marcadas: {{ rows.join(', ') || 'nenhuma' }}</span></div>
                        <UiSegmented v-model="cycle" :options="[{ value: 'yearly', label: 'Anual', hint: '−20%' }, { value: 'monthly', label: 'Mensal' }]" label="Periodicidade" />
                        <UiSegmented v-model="cycle" size="sm" :options="[{ value: 'yearly', label: 'Padrão' }, { value: 'monthly', label: 'Incluída' }]" label="Periodicidade compacta" />
                        <UiCheckbox :model-value="false" indeterminate label="Indeterminada" />
                        <UiSwitch v-model="sw" label="Interruptor" description="Salva a cada mudança" />
                        <UiTooltip text="Só o administrador muda esta opção."><UiSwitch :model-value="false" label="Desabilitado" disabled /></UiTooltip>
                    </div>
                    <UiRadio v-model="rad" name="r" aria-label="Exemplo de opções" :options="[{ value: '1', label: 'Um' }, { value: '2', label: 'Dois', description: 'Com descrição' }]" />
                    <form class="space-y-6 md:col-span-2" @submit.prevent>
                        <UiAlert tone="accent" :icon="MessageSquareText">Enviamos um código por SMS para <b>(11) •••••-4321</b>.</UiAlert>
                        <UiCodeInput v-model="code" help="O código vale por 10 minutos." />
                        <UiCodeSubmit :code="code" :wait="wait" @resend="restart(30)">
                            Confirmar
                            <template #aside><UiButton variant="link" class="min-h-11">Usar outro número</UiButton></template>
                        </UiCodeSubmit>
                    </form>
                </div>
            </UiCard>
            <UiCard title="Filtros e menus" description="Teclado: Enter ou ↓ abre, ↑ ↓ andam, Esc fecha e devolve o foco.">
                <UiFilterBar>
                    <UiSearchInput v-model="search" placeholder="Pesquisar envelopes" />
                    <UiFilterMenu v-model="period" label="Data" default-value="180" :options="[{ value: '30', label: 'Últimos 30 dias' }, { value: '180', label: 'Últimos 6 meses' }]" />
                    <UiFilterMenu v-model="situations" label="Situação" multiple :options="[{ value: 'sent', label: 'Em curso' }, { value: 'completed', label: 'Concluídos' }]" />
                    <UiChip removable remove-label="Remover o filtro do envio em massa">Envio em massa: Lote 3</UiChip>
                    <UiDropdown :items="rowMenu" label="Menu de exemplo"><UiButton>Menu<ArrowDropDown :size="18" aria-hidden="true" /></UiButton></UiDropdown>
                    <UiRowMenu :items="rowMenu" label="Ações para Ana Souza" />
                </UiFilterBar>
                <!-- UiTogglePill: escolhas rápidas lado a lado (aria-pressed), num grupo com nome. -->
                <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Dias antes do vencimento">
                    <UiTogglePill v-for="d in [1, 3, 7]" :key="d" :pressed="days.includes(d)" @click="days = days.includes(d) ? days.filter((x) => x !== d) : [...days, d]">{{ d }} dia{{ d > 1 ? 's' : '' }}</UiTogglePill>
                </div>
                <!-- UiChip sem o X: a sugestão que entra com um clique (documentos pedidos em Preparar). -->
                <div class="mt-4 flex flex-wrap gap-2"><UiChip><Plus :size="18" aria-hidden="true" />RG ou CNH</UiChip><UiChip><Plus :size="18" aria-hidden="true" />Comprovante de residência</UiChip><UiChip selected>Escolhida</UiChip></div>
                <!-- UiCollapseHeading: o botão dentro do título, para a seção logo abaixo (Preparar, Plano e cobrança). -->
                <UiCollapseHeading v-model:open="sectionOpen" class="mt-2" title="Adicionar mensagem" controls="vitrine-secao" />
                <UiCollapse id="vitrine-secao" :open="sectionOpen"><p class="pb-2 text-sm text-on-surface-variant">Conteúdo da seção.</p></UiCollapse>
            </UiCard>
            <UiCard title="Estados e rótulos">
                <div class="flex flex-wrap items-center gap-4">
                    <UiBadge>Neutro</UiBadge><UiBadge tone="success">Sucesso</UiBadge><UiBadge tone="danger">Perigo</UiBadge><UiBadge tone="warning">Aviso</UiBadge><UiBadge tone="info">Info</UiBadge><UiBadge tone="accent">Destaque</UiBadge><UiBadge tone="selo">Concluído</UiBadge><UiBadge tone="rascunho">Rascunho</UiBadge>
                    <UiStatus status="completed" label="Concluído" /><UiStatus status="declined" label="Recusado" /><UiStatus status="expired" label="Expirado" /><UiStatus status="voided" label="Anulado" /><UiStatus status="created" label="Rascunho" /><UiStatus status="correct" label="A corrigir" /><UiStatus status="sent" label="Em curso" /><UiStatus status="sent" label="Em curso" :progress="50" :signed-count="1" :total-count="3" :waiting-names="['Maria', 'João']" />
                    <UiAvatar name="Ana Souza" /><UiAvatar name="João" :color-index="1" />
                    <UiIconAvatar :icon="Building2" :color-index="2" /><UiIconAvatar :icon="Plug" tone="accent" /><UiIconAvatar :icon="CircleCheck" tone="success" /><UiIconAvatar :icon="TriangleAlert" tone="warning" /><UiIconAvatar :icon="Package" tone="neutral" /><UiIconAvatar :icon="Plug" tone="accent" size="lg" />
                    <UiSpinner size="sm" /><UiSpinner /><UiSpinner size="lg" />
                    <UiCount :value="3" label="aguardando você" /><UiCount :value="1204" tone="neutral" /><UiCount :value="140" :max="99" />
                </div>
                <!-- UiProgress: consumo com o usageTone (70% aviso, 90% perigo), sem medida (null) e o progresso de uma tarefa. -->
                <div class="mt-5 grid grid-cols-1 gap-4 text-xs text-on-surface-variant sm:grid-cols-2 lg:grid-cols-4">
                    <div>45% usado<UiProgress class="mt-1.5" :value="45" :tone="usageTone(45)" /></div>
                    <div>78% usado<UiProgress class="mt-1.5" :value="78" :tone="usageTone(78)" /></div>
                    <div>Ilimitado<UiProgress class="mt-1.5" :value="null" /></div>
                    <div>Enviando: 3 de 8<UiProgress class="mt-1.5" size="lg" :value="38" label="Enviando" /></div>
                </div>
            </UiCard>
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <UiCard title="Detalhes (UiDetail)">
                    <dl class="space-y-2.5 text-sm">
                        <UiDetail label="Plano"><span class="font-medium">Business</span></UiDetail>
                        <UiDetail label="Situação"><UiBadge tone="success">Ativa</UiBadge></UiDetail>
                        <UiDetail label="ID"><span class="font-medium">1042</span></UiDetail>
                        <UiDetail label="Origem do cadastro" value="Página de preços, campanha de novembro com um texto longo que quebra à direita" />
                    </dl>
                    <!-- Linhas de recibo (Pagamento): o rótulo com a cor da linha. -->
                    <dl class="mt-4 space-y-2 border-t border-outline-variant pt-4 text-sm">
                        <UiDetail inherit label="Plano Selo anual"><span class="tabular-nums">R$ 1.188,00</span></UiDetail>
                        <UiDetail inherit class="text-success-600" label="Cupom BEMVINDO (10%)"><span class="tabular-nums">−R$ 118,80</span></UiDetail>
                    </dl>
                    <!-- Grade de detalhes (stacked): rótulo de 12 px em cima, valor embaixo. -->
                    <dl class="mt-4 grid grid-cols-1 gap-x-8 gap-y-4 border-t border-outline-variant pt-4 text-sm sm:grid-cols-2">
                        <UiDetail stacked label="Enviado" value="17/11/2026 às 21:22" />
                        <UiDetail stacked label="Categoria" value="Contratos" />
                        <UiDetail stacked class="sm:col-span-2" label="Identificador"><span class="text-xs leading-5 font-medium break-all">9F2C1E7A-4B6D-8E0F-3A5C-7B9D1E3F5A7C</span></UiDetail>
                    </dl>
                </UiCard>
                <UiCard title="Valor para copiar">
                    <div class="space-y-3">
                        <UiCopyField label="Token" value="ods_9f2c1e7a4b6d8e0f3a5c7b9d1e3f5a7c" what="Token" />
                        <UiCopyField label="URL do webhook" :value="null" what="Endereço" compact />
                    </div>
                </UiCard>
                <div class="grid grid-cols-2 content-start gap-3">
                    <StatCard label="Envelopes no mês" :value="128" detail="de 200 do plano" />
                    <StatCard label="Integração" value="Com erro" detail="falha no último teste" tone="danger" />
                    <StatCard label="Na fila" :value="12" />
                    <StatCard label="Conexão" value="Não conectado" detail="configure na aba Conexão" />
                    <ResourceCard class="col-span-2" label="vCPUs" :value="37" detail="4 núcleos" :points="cpu" />
                </div>
            </div>
            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                <UiCard title="Propriedades (UiDetail property)">
                    <dl class="ods-properties">
                        <UiDetail property label="Nome do envelope" value="Contrato de prestação de serviços" />
                        <UiDetail property label="IPv4">
                            <span class="min-w-0">203.0.113.42</span>
                            <UiButton icon size="sm" variant="ghost" aria-label="Copiar o IPv4" v-tooltip="'Copiar'"><Copy :size="20" /></UiButton>
                        </UiDetail>
                    </dl>
                </UiCard>
                <!-- Linha de lista (.ods-list-item): com ícone ou avatar, uma ou duas linhas de texto, o valor e a seta de quem abre algo. -->
                <UiCard title="Lista (.ods-list-item)" :padded="false">
                    <ul class="divide-y divide-outline-variant">
                        <li><a :href="route('home')" class="ods-list-item"><FileText :size="20" aria-hidden="true" /><span class="ods-list-text">Rascunhos</span><span class="ods-list-value">3</span><ChevronRight :size="20" aria-hidden="true" /></a></li>
                        <li class="ods-list-item"><UiAvatar name="Ana Souza" /><span class="ods-list-text"><span class="block font-medium">Ata de reunião da diretoria</span><span class="ods-list-detail">De Ana Souza · ontem</span></span><UiButton variant="primary">Assinar</UiButton></li>
                    </ul>
                </UiCard>
                <!-- Cartão de escolha (.ods-choice-card) e área de soltar arquivos (.ods-dropzone). -->
                <UiCard title="Cartão de escolha (.ods-choice-card)">
                    <div class="ods-choice-grid" role="radiogroup" aria-label="Forma de pagamento de exemplo">
                        <label v-for="m in ['Pix', 'Boleto']" :key="m" class="ods-choice-card">
                            <input v-model="method" type="radio" name="catalogo-pagamento" :value="m" class="ods-radio-input" />
                            <span class="ods-choice-card-text"><span class="ods-choice-card-title">{{ m }}</span><span class="ods-choice-card-detail">Aprovação {{ m === 'Pix' ? 'na hora' : 'em até 2 dias úteis' }}</span></span>
                        </label>
                    </div>
                    <!-- Com ícone, e o indisponível esmaecido: o mesmo cartão sem a escolha por rádio. -->
                    <div class="ods-choice-grid mt-3">
                        <button type="button" class="ods-choice-card">
                            <span class="ods-choice-card-icon" aria-hidden="true"><Star :size="20" /></span>
                            <span class="ods-choice-card-text"><span class="ods-choice-card-title">Modelo pronto</span><span class="ods-choice-card-detail">Comece de um modelo da conta e ajuste os destinatários.</span></span>
                        </button>
                        <button type="button" class="ods-choice-card" disabled>
                            <span class="ods-choice-card-icon" aria-hidden="true"><Package :size="20" /></span>
                            <span class="ods-choice-card-text"><span class="ods-choice-card-title">Envio em massa</span><span class="ods-choice-card-detail">Disponível nos planos com envio em massa.</span></span>
                        </button>
                    </div>
                </UiCard>
                <label class="ods-dropzone ods-dropzone--center">
                    <span class="ods-dropzone-icon" aria-hidden="true"><UploadFilled :size="24" /></span>
                    <span class="ods-dropzone-title">Arraste os documentos até aqui</span>
                    <input type="file" class="sr-only" />
                </label>
            </div>
            <section>
                <!-- Listagem do Firebase: o rótulo acima, a barra de filtros como topo do cartão e a tabela com a paginação no pé. -->
                <h2 class="ods-section-label">Listagem (UiFilterBar + UiDataTable, ordenação, linha escolhida e o ⋮ da linha)</h2>
                <UiFilterBar clearable>
                    <UiSearchInput v-model="search" placeholder="Pesquisar pessoas" />
                    <UiFilterMenu v-model="period" label="Data" default-value="180" :options="[{ value: '30', label: 'Últimos 30 dias' }, { value: '180', label: 'Últimos 6 meses' }]" />
                </UiFilterBar>
                <UiDataTable :meta="{ current_page: 1, last_page: 3, total: 60, per_page: 25 }" :per-page-options="[10, 25, 50]">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <UiSortHeader label="Nome" :direction="sortDir" @sort="sortDir = sortDir === 'asc' ? 'desc' : 'asc'" />
                                <th class="hidden md:table-cell">Situação</th>
                                <th class="hidden lg:table-cell">Última alteração</th>
                                <th class="w-0"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in people" :key="p.id" :data-selected="rows.includes(p.id) ? 'true' : undefined">
                                <td class="w-full max-w-0">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <UiAvatar :name="p.name" :color-index="p.id" />
                                        <div class="min-w-0">
                                            <p class="truncate font-medium">{{ p.name }}</p>
                                            <p class="truncate text-xs text-on-surface-variant">{{ p.email }}</p>
                                            <UiBadge class="mt-1 md:hidden" :tone="p.tone">{{ p.status }}</UiBadge>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden whitespace-nowrap md:table-cell"><UiBadge :tone="p.tone">{{ p.status }}</UiBadge></td>
                                <td class="hidden whitespace-nowrap lg:table-cell"><UiDateCell :value="p.updated_at" /></td>
                                <td><UiRowMenu :items="rowMenu" :label="`Ações para ${p.name}`" /></td>
                            </tr>
                        </tbody>
                    </table>
                </UiDataTable>
            </section>
            <UiCard title="Navegação e feedback">
                <UiBackLink :href="route('home')" label="Envelopes" />
                <UiStepper :steps="[{ label: 'Configurar envelope' }, { label: 'Adicionar campos' }, { label: 'Enviar' }]" :current="1" />
                <UiTabs v-model="tab" class="mt-4" label="Abas de exemplo" :tabs="[{ key: 'a', label: 'Destinatários', count: 2 }, { key: 'b', label: 'Detalhes' }, { key: 'c', label: 'Histórico' }]" />
                <div class="mt-4 space-y-2">
                    <UiAlert tone="info">Informação</UiAlert><UiAlert tone="accent" title="Em correção">Quem já assinou fica como está.</UiAlert><UiAlert tone="warning" title="Aguardando pagamento">O plano muda ao pagar.</UiAlert><UiAlert tone="danger" title="Erro">Algo deu errado.</UiAlert>
                </div>
                <div class="mt-4 flex flex-wrap gap-3">
                    <UiButton @click="modal = true">Modal</UiButton><UiButton @click="drawer = true">Drawer</UiButton>
                    <UiButton @click="toast('3 notificações marcadas como lidas.', 'success', { label: 'Desfazer', run: () => toast('Marcadas como não lidas.') })">Toast com Desfazer</UiButton>
                    <UiButton @click="toast('Seu progresso foi salvo.', 'info')">Toast informativo</UiButton>
                    <UiButton @click="toast('Não foi possível salvar.', 'error')">Toast de erro</UiButton>
                </div>
                <UiPagination :meta="{ current_page: 1, last_page: 3, total: 60, per_page: 25 }" :per-page-options="[5, 10, 25, 50]" />
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <UiEmptyState title="Nenhum contato ainda" description="Nada por aqui ainda."><UiButton variant="primary">Adicionar</UiButton></UiEmptyState>
                    <UiEmptyState compact title="Vazio no painel" description="A variação compacta, para o sino e as gavetas." />
                    <UiEmptyState compact class="ods-home-empty" title="Nada em andamento" description="Os envelopes enviados ficam aqui até todos assinarem."><template #icon><HomeIllustration name="progress" /></template></UiEmptyState>
                    <UiEmptyState compact class="ods-home-empty" title="Nenhum envelope por aqui ainda" description="Os envelopes concluídos aparecem aqui."><template #icon><HomeIllustration name="recent" /></template></UiEmptyState>
                </div>
            </UiCard>
        </div>
        <UiModal v-model:open="modal" title="Modal de exemplo">
            Conteúdo.
            <template #footer><UiButton variant="ghost" @click="modal = false">Cancelar</UiButton><UiButton variant="primary" @click="modal = false">Confirmar</UiButton></template>
        </UiModal>
        <UiDrawer v-model:open="drawer" title="Drawer de exemplo">
            <UiInput v-model="text" label="Formulário curto" />
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" @click="drawer = false">Salvar</UiButton></template>
        </UiDrawer>
    </AppLayout>
</template>
