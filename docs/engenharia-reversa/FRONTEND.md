# Frontend — arquitetura observada e decisões da reprodução

## Observado na referência
| Tema | Evidência | Leitura |
|---|---|---|
| Shell de micro-frontends | globais `System`, `importMapOverrides`, `importWithRetries`, script `systemjs 6.14`, `remoteEntry.js` (Module Federation), avisos `@1ds/shell … widgets.get` | [observado] app composto por "widgets" independentes (`@ds/send`, `@ds/prepare`, `@admin/radmin`, `@sign/plugin`, `@iam/task-management`…) carregados por import map. |
| Framework | chaves `__react*` no DOM, `_react`, `_reactDom`, `__reactRouterVersion` | [observado] React + React Router no Send/Admin. |
| Estado | `__mobxGlobals`, `__mobxInstanceCount` (prepare), `__APOLLO_CLIENT__` (GraphQL em widgets auxiliares) | [observado] MobX no editor; Apollo para alguns serviços. |
| Validação | `__zod_globalConfig` | [observado] Zod. |
| Legado | `$`, `jQuery`, `Mousetrap` (atalhos de teclado) | [observado]. |
| App de assinatura | globais `DSSigning`, `tabCollection`, `documentCollection`, `envelopeNavigator`, `eventAggregator`, `Zone`/`__zone_symbol__*`, `signingConfig`, `participantToken` | [observado] app separado (`/sign/app`) com camada Zone.js (Angular) + modelos próprios de tabs/documentos e navegador de campos. |
| CSS | classes `css-xxxxxx` (Emotion/CSS-in-JS), design system **Olive** (`docucdn…/olive/images/2.127.0`, chaves `dsUi-logged-*-Olive-*`) | [observado]. |
| Ícones | fonte `olive-icons` + SVG 20/24 px, preenchidos (`fill` = cor do texto) | [observado]. |
| i18n | `translations/locale-pt.json` por widget, chaves "Ported.Legacy.*", avisos de chave ausente | [observado]; formato de data `dd/mm/aaaa | HH:mm` configurável (18 formatos). |
| Feature flags | Optimizely datafiles (`cdn.optimizely.com/datafiles/*.json`), `__settings.appConfig.featureFlags` | [observado] — não replicar Optimizely; usamos `feature('chave')`. |
| Telemetria | Mixpanel, telemetry.docusign.net, Optimizely events | apenas registrado. |

### Editor de PDF (preparação) [observado]
- Página renderizada como **`<image>` dentro de um `<svg>`** (`viewBox="0 0 660 1651"` para 2 páginas Letter + margens); campos, alças de redimensionamento (círculos r≈2.4), seleção por laço ("RubberBandView", "MultiSelectMarquee") e grupos são elementos SVG.
- Zoom por combobox (25–400 %, ajustar à largura); a escala altera o tamanho do SVG, não o PDF.
- Arraste da paleta usa *pointer events*; ao soltar, o campo nasce selecionado com barra flutuante (destinatário, Necessário, duplicar, excluir, propriedades).
- Coordenadas persistidas em **pontos PDF (72 dpi), origem superior-esquerda** (`xPosition`, `yPosition`), página `pageNumber`; o painel mostra "Pixeis da esquerda/topo" no mesmo sistema.
- Cada destinatário tem cor (ciano, verde, …); campos herdam a cor.
- Desfazer/refazer, copiar/colar, miniaturas laterais, rotação/remoção de página.
- Salvamento: tabs enviadas por destinatário ao sair do editor ou ao enviar (`POST …/recipients/{id}/tabs`), não a cada arraste.

### Assinatura [observado]
- Guia lateral "Iniciar/Assinar/Seguinte" posicionada na altura do próximo campo obrigatório.
- Cada interação salva o campo imediatamente (`POST Signing/tabs`).
- Modal de adoção com fontes cursivas web (8 estilos), canvas para desenho, upload de imagem (≤3 MB).

### Armazenamento no cliente (finalidade; valores não coletados)
| Chave | Finalidade |
|---|---|
| `@1ds/shell.auth_info`, cookies `__Host-@1ds/auth`, `__Secure-@1ds_auth_token`, `x-csrf-token` | sessão/autenticação |
| `USER_LOCALE_LANG`, `@1ds/shell.USER_LOCALE_POLICY` | idioma e formatos |
| `docusign-translations-*` | cache de traduções |
| `cache-first:POST:…settings…` | cache de configurações |
| `viewedTaggerOnBoardingModal`, `@ds/tutorials`, `TUTORIAL:PREPARE@@@…` | onboarding visto |
| `@ds/prepare.userHasExitedSimplifiedPrepare` | preferência de UI do editor |
| `routingLocationKey` | roteamento |
| `optimizely-vuid`, `fs_optly_pending_events`, `mp_*` | experimentos/telemetria |
| sessionStorage `@send/settings`, `FORMFIELDS/<id>`, `persist:@sign/plugin.config` | estado de sessão do envio/assinatura |

## Decisões da reprodução (nossa app)
- **Laravel 11 + Inertia 2 + Vue 3 (Composition API) + TypeScript + Vite**; uma SPA monolítica (sem micro-frontends — menos complexidade).
- Estado: props do Inertia + `ref/reactive` locais; editor com um *store* próprio (composable `useFieldEditor`).
- PDF: **pdf.js** (`pdfjs-dist`) renderiza cada página em `<canvas>`; campos são `<div>` absolutos sobre a página, em coordenadas PDF × escala. Mesma convenção de pontos/origem superior-esquerda.
- Arrastar/redimensionar: pointer events nativos (sem biblioteca), *snap* de 1 pt, teclado (setas) para mover.
- Autosave do editor: debounce de 800 ms + `PUT /envelopes/{id}/fields` (lote) — mais simples que "salvar ao sair".
- Assinatura: canvas próprio (pointer events, suavização), fontes cursivas OFL, upload ≤3 MB.
- Validação compartilhada: `resources/js/lib/validation.ts` (ex.: senha mín. 6) espelhando `Password::defaults()`.
- i18n: pt-BR fixo nesta fase (strings em `resources/js/lib/i18n.ts`), datas `dd/MM/yyyy HH:mm`.
- Feature flags: `page.props.features` (resolvidas no backend) + diretiva/composable `useFeature()`.
- Sem telemetria de terceiros.
