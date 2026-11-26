<?php

namespace App\Services\Review;

/**
 * Revisões de interface (UI/UX) pela IA, transversais ao produto: aba Interface de Superadmin › Revisões de IA. Chave
 * "ui.<nome>", com o escopo de cada uma no prompt (arquivos e componentes, telas e o que conferir) e os arquivos de
 * `paths` listados como pontos de partida (no lugar da busca por termos). A "Revisão completa" põe todas na fila, na
 * ordem daqui: primeiro os componentes (o kit que as outras passam a usar), depois as áreas, com o Superadmin à frente,
 * e por último celular e acessibilidade, sobre o resultado das outras. O registro fica em docs/interface/<doc>.md.
 */
final class InterfaceReviewCatalog
{
    public const PREFIX = 'ui.';

    /** @var array<string, array{name: string, description: string, doc: string, paths: list<string>, guidance: string}> */
    public const TARGETS = [
        'components' => [
            'name' => 'Componentes e design system',
            'description' => 'Centralização dos componentes: o que se repete nas telas vira componente do kit, com tokens, ícones e tipografia da identidade visual.',
            'doc' => 'componentes-e-design-system',
            'paths' => ['resources/js/Components/ui', 'resources/js/Components/StatCard.vue', 'resources/js/Components/ResourceCard.vue', 'resources/js/composables/useAnchoredPopover.ts', 'resources/css/workspace.css', 'resources/js/Components/Superadmin/ViewPills.vue', 'resources/js/Components/Superadmin/SearchInput.vue', 'resources/js/Components/Superadmin/ConfirmDialog.vue', 'resources/js/Pages/Dev/Ui.vue', 'resources/js/lib/format.ts', 'resources/js/lib/tooltip.ts', 'resources/css/tokens.css', 'resources/css/theme.css', 'resources/css/app.css', 'resources/js/tokens.json'],
            'guidance' => <<<'TXT'
            Arquivos e componentes:
            - Kit em resources/js/Components/ui (UiButton, UiCard, UiModal, UiDrawer, UiDataTable, UiPagination, UiBadge, UiStatus, UiAvatar, UiIconAvatar, UiEmptyState, UiAlert, UiTabs, UiPageTabs, UiFilterBar, UiFilterMenu, UiDateInput, UiBulkBar, UiSearchInput, UiDropdown, UiTooltip, UiCopyField, UiSpinner, UiPageHeader e os campos UiField, UiInput, UiSelect, UiTextarea, UiCheckbox, UiRadio, UiSwitch, UiPhoneInput, UiAutocomplete), StatCard e ResourceCard, e os do Superadmin que embrulham o kit (ViewPills, SearchInput, ConfirmDialog + useConfirm).
            - Tokens e estilos: resources/css/tokens.css, theme.css e app.css (foco, cursor, .ods-table), resources/js/tokens.json; ícones em resources/js/icons (gerados: mude scripts/icons/map.json, que é só leitura aqui; se faltar um ícone, descreva no relatório); formatação em resources/js/lib/format.ts; dicas em resources/js/lib/tooltip.ts; a vitrine do kit em resources/js/Pages/Dev/Ui.vue.
            Telas e fluxos: todas as que usam o kit (app, Superadmin, assinatura e acesso). Procure as cópias com search em resources/js.
            O que conferir:
            - Padrões repetidos em duas ou mais telas viram um componente do kit ou uma variação (prop) de um que já existe, trocando todas as cópias: por exemplo o círculo de ícone escrito à mão (flex h-10 w-10 ... rounded-full bg-accent-100) no lugar do UiIconAvatar, o botão ⋮ do menu da linha (MoreVertical em rounded-sm p-2 com UiDropdown), a pílula de situação com a data embaixo, os mapas de situação → cor (tone) copiados em várias páginas, a lista de pares rótulo/valor (dl) e o cabeçalho de detalhe. Componentes duplicados com outro nome se unem num só do kit.
            - Ao centralizar, o visual das telas que já seguem o padrão continua o mesmo; mude só o que viola as regras.
            - APIs coerentes no kit: os mesmos nomes de props (size, tone, variant) e valores em todos, sem props nem slots mortos, comentário no topo de cada componente dizendo para que serve e como usar; componentes sem uso nenhum saem.
            - Nada fora dos tokens: hex soltos, bg-[#...], cores fora da paleta, tamanhos de ícone fora da escala IconSize, font-mono fora de código, cursor-pointer, focus:/focus-visible:/outline-none nos componentes, atributo title como dica (use v-tooltip), raios e sombras fora do design system.
            - Design: o app e o Superadmin seguem o Windows 11 (Fluent 2 e o Explorador de Arquivos, docs/design-system.md#windows-11), com os tokens --win-* mapeados em resources/css/workspace.css; a assinatura e as páginas de acesso seguem com a identidade do ODSign.
            - Tipografia: no app e no Superadmin, a Segoe UI Variable com a Selawik (--win-font-text e --win-font-display, rampa do Windows); na assinatura e no acesso, a Amazon Ember (pilha de resources/css/tokens.css, inclusive em font-mono) e a Amazon Ember Display nos títulos; números e dados técnicos com tabular-nums.
            - Estados de cada componente: desabilitado (com a dica pelo UiTooltip quando a razão não é óbvia), carregando, vazio e erro.
            - A vitrine Pages/Dev/Ui.vue mostra os componentes novos ou mudados.
            TXT,
        ],
        'superadmin' => [
            'name' => 'Painel Superadmin',
            'description' => 'Todas as telas do Superadmin: hierarquia visual, consistência entre páginas, tabelas, gavetas, menus e facilidade de uso.',
            'doc' => 'painel-superadmin',
            'paths' => ['resources/js/Layouts/SuperadminLayout.vue', 'resources/js/Pages/Superadmin', 'resources/js/Components/Superadmin'],
            'guidance' => <<<'TXT'
            Arquivos e componentes:
            - resources/js/Layouts/SuperadminLayout.vue (menu lateral aberto e recolhido, cabeçalho, busca global, celular), as páginas em resources/js/Pages/Superadmin (Hoje, Clientes com Contas e Usuários, Atendimento, Planos e Cupons, Cobranças, Funcionalidades, Integrações, WhatsApp, SMS, Revisões de IA, Equipe, Log de atividades e Configurações) e os componentes em resources/js/Components/Superadmin (gavetas, diálogos, abas, filtros, painéis, WhatsApp, SMS, provas).
            - As regras de cada tela estão em docs/superadmin.md; os controllers em app/Http/Controllers/Superadmin dão as props (mude o backend só se a tela precisar de um dado que falta, com teste).
            Telas e fluxos: abrir o painel e ver o que precisa de atenção (Hoje), achar uma conta ou um usuário, atender uma conversa, cobrar, criar e editar planos e cupons, ligar uma funcionalidade, configurar uma integração, revisar pela IA, acompanhar o log, ajustar as configurações; tudo no computador (inclusive 1534 × 694, a tela do dono, com o menu lateral aberto e recolhido) e no celular de 390 px.
            O que conferir:
            - A mesma estrutura em todas as páginas: indicadores (StatCard) no topo quando ajudam a decidir, PageTabs para as seções, UiFilterBar na ordem busca → filtros → Limpar filtros, UiDataTable com .ods-table, menu ⋮ por linha (UiDropdown), gaveta (UiDrawer) para criar e editar, página de detalhe com back, UiEmptyState com a ação certa e ConfirmDialog para o que não tem volta.
            - Hierarquia e facilidade de uso: uma ação principal por área, no lugar de sempre (rodapé [Cancelar] [Principal]); as tarefas frequentes com o menor número de cliques; nada importante escondido só no hover; carregamento, erro e sucesso visíveis (toast); filtros e abas no endereço quando o Voltar precisa deles; rótulos curtos no glossário (Situação, Excluir/Lixeira, Duplicar, Código, Comprovante); datas nas frases com formatDateTime.
            - Visual: espaçamento e alinhamento iguais entre páginas, títulos e cartões no padrão (UiCard com description e footer), avatares no padrão (UiAvatar para pessoas, UiIconAvatar para contas, planos e itens, tamanho md nas listas), situação em pílula com as cores de feedback, ícones da escala e neutros em ink-500.
            - Tabelas: colunas secundárias escondidas no celular e repetidas sob a primeira coluna (md:hidden), célula principal que encolhe, sem rolagem lateral a 1024 e 1280 px com o menu lateral aberto; menu lateral que cabe sem rolar a 694 px de altura.
            - Padrões repetidos entre as páginas do Superadmin vão para Components/Superadmin ou para o kit, trocando as cópias.
            TXT,
        ],
        'app' => [
            'name' => 'App dos clientes',
            'description' => 'Início, Envelopes, Preparar, Modelos, Contatos, Relatórios, Configurações, notificações e o menu do app.',
            'doc' => 'app-dos-clientes',
            'paths' => ['resources/js/Layouts/AppLayout.vue', 'resources/js/Layouts/SettingsLayout.vue', 'resources/js/Pages/Home.vue', 'resources/js/Pages/Envelopes', 'resources/js/Pages/Templates', 'resources/js/Pages/Batches', 'resources/js/Pages/Contacts', 'resources/js/Pages/Reports', 'resources/js/Pages/Settings', 'resources/js/Pages/Notifications', 'resources/js/Components/Settings', 'resources/js/Components/Batches', 'resources/js/Components/Notifications', 'resources/js/Components/Plans', 'resources/js/Components/Proofs', 'resources/js/Components/Support', 'resources/js/Components/GlobalSearch.vue', 'resources/js/Components/UserMenu.vue', 'resources/js/Components/CorrectDialog.vue', 'resources/js/Components/MoveDialog.vue', 'resources/js/Components/VoidDialog.vue', 'resources/js/Components/PdfDocument.vue'],
            'guidance' => <<<'TXT'
            Arquivos e componentes:
            - resources/js/Layouts/AppLayout.vue e SettingsLayout.vue (menu lateral com as pastas e os contadores, cabeçalho, busca, sino, Ajuda), as páginas Home, Envelopes (Index, Prepare, Show), Templates, Batches, Contacts, Reports, Settings e Notifications, e os componentes de Settings, Batches, Notifications, Plans, Proofs e Support, mais GlobalSearch, UserMenu e as janelas CorrectDialog, MoveDialog e VoidDialog.
            - As decisões de produto estão no CLAUDE.md e nos documentos que ele indica (docs/design-system.md, "Simplicidade e organização das telas"; docs/modulos/envelopes-send.md, para Preparar, Mais opções, correção e envio em massa; docs/modulos/contratacao-online.md, para os cadeados de plano): siga-as; não volte nada que elas tiraram.
            Telas e fluxos: enviar um documento (soltar o arquivo no Início, Preparar, Enviar para assinatura), acompanhar e lembrar quem falta, corrigir, usar um modelo e o envio em massa, achar um envelope pela busca e pelas abas, cadastrar contatos, ver relatórios, mudar as configurações da conta e o plano; no computador e no celular de 390 px.
            O que conferir:
            - Simplicidade: o mínimo de campos, decisões e janelas para enviar e corrigir; o essencial à vista e os extras em Mais opções com o resumo do que está ligado; padrões que não pedem decisão; uma ação principal clara em cada tela, específica da situação (ex.: Continuar correção).
            - Consistência com o kit: listas com UiDataTable e abas (UiPageTabs), filtros com UiFilterBar, cartões UiCard com footer, janelas UiModal com o rodapé [Cancelar] [Principal], toasts com Desfazer onde há exclusão, estados vazios com a próxima ação.
            - Recursos fora do plano com cadeado e o nome do plano (useFeature().locked), nunca escondidos; desligados pelo administrador seguem escondidos.
            - Celular: menu em tela cheia, barras fixas compactas com o botão principal na zona do polegar, tabelas sem rolagem lateral, janelas como folha.
            - Textos no glossário do produto e datas com formatDateTime; mensagens de erro e de sucesso claras.
            - Padrões repetidos entre as páginas do app vão para o kit ou para um componente compartilhado, trocando as cópias.
            TXT,
        ],
        'signing' => [
            'name' => 'Assinatura e acesso',
            'description' => 'Página de assinatura, verificação, entrar, cadastro e recuperação de senha: o mínimo de passos, campos e janelas.',
            'doc' => 'assinatura-e-acesso',
            'paths' => ['resources/js/Pages/Signing', 'resources/js/Pages/Verify.vue', 'resources/js/Pages/Auth', 'resources/js/Pages/OAuth', 'resources/js/Layouts/AuthLayout.vue', 'resources/js/Layouts/FocusLayout.vue', 'resources/js/Components/Signing', 'resources/js/Components/Auth', 'resources/js/Components/Signup', 'resources/js/Components/SignatureAdopt.vue'],
            'guidance' => <<<'TXT'
            Arquivos e componentes:
            - resources/js/Pages/Signing/Show.vue e os componentes de resources/js/Components/Signing (TaxIdDialog, SignerRequests, IdDocumentCapture, SelfieCapture, CameraErrorPanel, CaptureHandoff, InitialsNote) e SignatureAdopt; Pages/Verify.vue; Pages/Auth (entrar, código por SMS, Google, cadastro, recuperação e criação de senha, confirmação do celular), Pages/OAuth (consentimento) e os layouts AuthLayout e FocusLayout.
            - Câmera (resources/js/lib/idCapture.ts, selfieCapture.ts e faceDetect.ts): só a interface em volta; a tela, a moldura e as mensagens do documento pessoal são iguais de propósito (decisão de produto no CLAUDE.md: não volte o reconhecimento nem mude essa tela).
            Telas e fluxos: abrir o convite e assinar (com e sem código, CPF, documentos pedidos, rubrica, documento pessoal e selfie), aprovar ou acusar recebimento, recusar, baixar o documento assinado, verificar um documento, entrar (senha, Google e código por SMS), criar conta e recuperar a senha; principalmente no celular de 390 px.
            O que conferir:
            - Assinar com o menor número de passos, campos e janelas: o aviso no topo e a frase na barra dizem o que vem depois de Assinar, os passos abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto; sem janela "Antes de começar" (o termo é aceito ao assinar, com a frase e o link ao lado do botão).
            - Celular primeiro: barra fixa compacta com o botão principal só nela, áreas de toque de 44 px, nada cortado com o teclado aberto, câmera que orienta sem texto demais.
            - Clareza e confiança: o nome de quem enviou e o documento sempre à vista, mensagens de erro que dizem o que fazer, carregamento visível em cada envio, foco no primeiro campo só quando ajuda.
            - Acesso: os mesmos componentes e mensagens nas telas de entrar, cadastro e senha; LoginAlternatives com Google e código por SMS conforme as funcionalidades; link para outro domínio com <a> ou UiButton external (nunca Link).
            - Consistência com o kit e a identidade visual v2 (botões, campos, janelas como folha no celular), textos no glossário.
            TXT,
        ],
        'access' => [
            'name' => 'Celular e acessibilidade',
            'description' => 'Transversal, sobre todo o frontend: 390 px sem rolagem lateral, áreas de toque, teclado e foco, rótulos para leitores de tela e contraste.',
            'doc' => 'celular-e-acessibilidade',
            'paths' => ['resources/js/Layouts', 'resources/js/Components/ui', 'resources/js/composables', 'resources/css/app.css', 'resources/js/lib/tooltip.ts'],
            'guidance' => <<<'TXT'
            Arquivos e componentes:
            - Todo o frontend em resources/js (Layouts, Pages, Components), começando pelos layouts, pelo kit (resources/js/Components/ui) e pelos composables useMobileNav e useSidebar; estilos globais em resources/css/app.css (foco, cursor, .ods-table) e as dicas em resources/js/lib/tooltip.ts.
            - As regras de celular, foco, cursor e tooltips estão em docs/design-system.md (Regras do app); siga-as.
            Telas e fluxos: navegar só pelo teclado (Tab, Shift+Tab, Enter, Esc) e por um leitor de tela em todas as áreas (app, Superadmin, assinatura e acesso), no celular de 390 px e no computador.
            O que conferir:
            - Celular: nada mais largo que 390 px (grades com grid-cols-1 na base, tabelas com as colunas secundárias escondidas e a célula principal que encolhe, rolagem lateral só dentro de container relative overflow-x-auto, texto ao lado de botões com largura mínima), áreas de toque de pelo menos 40 px, janelas como folha.
            - Teclado e foco: todo controle alcançável e acionável pelo teclado, na ordem visual; janelas e gavetas com Esc, foco preso enquanto abertas e devolvido ao fechar; menus com as setas quando o componente prevê; o estilo único de foco do app.css, sem outline-none.
            - Leitores de tela: botões só com ícone com aria-label, ícones decorativos escondidos, campos ligados ao rótulo (id/for), erros ligados ao campo (aria-describedby), aria-current na navegação, aria-expanded e aria-controls nos que abrem algo, role e aria-live nos avisos que chegam sozinhos (toasts, situação que atualiza).
            - Contraste e cor: texto e ícones neutros em ink-500 ou mais escuro, nunca ink-300 para texto; a situação nunca só pela cor (ícone ou texto junto); respeito a prefers-reduced-motion nas animações.
            - Correções centralizadas: quando o problema vem de um componente do kit, corrija nele (vale para todas as telas) em vez de remendar cada uso.
            TXT,
        ],
    ];

    public static function target(string $name): ?ReviewTarget
    {
        $t = self::TARGETS[$name] ?? null;
        if (! $t) {
            return null;
        }

        return new ReviewTarget(
            key: self::PREFIX.$name,
            name: $t['name'],
            kind: 'interface',
            scope: 'revisão de interface (UI/UX), transversal ao produto: Superadmin › Revisões de IA › Interface',
            docPath: 'docs/interface/'.$t['doc'].'.md',
            terms: [],
            guidance: $t['guidance'],
            paths: $t['paths'],
        );
    }

    /** Lista para a aba Interface, na ordem da revisão completa. @return list<array{key: string, name: string, description: string}> */
    public static function list(): array
    {
        return collect(self::TARGETS)->map(fn ($t, $name) => ['key' => self::PREFIX.$name, 'name' => $t['name'], 'description' => $t['description']])->values()->all();
    }
}
