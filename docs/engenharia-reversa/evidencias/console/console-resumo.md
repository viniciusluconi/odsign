# Console — resumo por área (mascarado)

Coletado com `list_console_messages` (erros e avisos, ~770 mensagens em 3 navegações preservadas). Nenhuma mensagem continha token ou dado pessoal.

| Área | Tipo | Mensagem (resumida) | Leitura |
|---|---|---|---|
| Todas | warn | `[platformProps.utils.widgets.get] widgets.get is deprecated … Called by @1ds/shell for @admin/radmin` | [observado] shell de micro-frontends (`@1ds/shell`) carrega widgets por nome (`@ds/send`, `@admin/radmin`, `@nom/notification-center`, `@ai/suggestion-palette`, `@ipg/*`, `@navigator/agreement-studio`). |
| Todas | warn | `Error with Permissions-Policy header: Unrecognized feature …` | Ruído de cabeçalho HTTP; irrelevante para a reprodução. |
| Todas | warn | `Warning: missing translation for key "…" in locale "pt"` (dezenas) | [observado] i18n por chaves com fallback; locale `pt` (pt-PT) com chaves faltantes. Nossa app: pt-BR completo, sem fallback para chave crua. |
| Todas | error | `translations-warehouse error [object Object]` | [observado] serviço de traduções remoto falhando ocasionalmente. |
| Todas | warn | `[OPTIMIZELY] Invalid eventBatchSize …` | [observado] Optimizely (feature flags/experimentos). Telemetria — **não replicar**. |
| Admin | warn | `components logging not configured … KazMon` | [observado] logging de componentes enviado ao console por falta de configuração. |
| Admin | error | `Failed to load resource: 401` (2x) | [observado] chamada `GET /restapi/v1.0/accounts/{id}/users/{id}` retornou 400/401 sem impacto visível. |
| Assinatura | — | Sem erros relevantes durante assinar/concluir. | — |

Telemetria observada (apenas registrada, não replicada): `telemetry.docusign.net/api/v1/TelemetryWrapper`, `logx.optimizely.com/v1/events` (bloqueado por extensão do navegador), Mixpanel (`mp_*` em sessionStorage), `services.docusign.net/dx-ecom-datacollector`.
