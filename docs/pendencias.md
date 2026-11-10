# Estado atual e pendências (pausado em 10/11/2026)

## Pronto e verificado
| Item | Como foi verificado |
|---|---|
| Etapa 1 — 9 documentos + evidências mascaradas (`docs/engenharia-reversa`) | `node scripts/sanitize-evidence.mjs --check` OK |
| Instalação única `/instalar` (404 depois) | teste automatizado + navegador |
| Senha `123456` aceita / 5 caracteres recusada; limite de tentativas no login | teste automatizado |
| Envelope completo: upload PDF → destinatários com ordem → editor (arrastar/redimensionar, autosave) → envio → convite por e-mail → assinatura pelo link sem login (consentimento, adoção estilo/desenho/upload) → PDF final com campos, carimbo de ID e assinaturas → certificado com IP, data/hora, e-mail, SHA-256 → verificação pública por hash | teste automatizado **e** execução real no navegador (Mailpit) |
| Reenviar, anular (motivo), recusar, código de acesso, correção, cópia, modelos (criar/usar), lixeira com Desfazer, pastas, busca/filtros/ordenação/paginação/lote, CSV | testes automatizados (parte) + telas |
| Lembretes e expiração (comando agendado) | teste automatizado |
| Multi-tenant (escopo por conta antes do binding) | teste de isolamento |
| Superadmin: painel, contas, usuários (acessar como / voltar), planos, cobranças (local + webhook Asaas + suspensão automática), funcionalidades (usuário > conta > plano > global, backend e frontend), integrações (cifradas/mascaradas), sistema (ações predefinidas), log de atividades | testes automatizados + renderização das 22 telas sem erro |
| API REST própria `/api/v1` com token | teste automatizado |
| Superadmin > Configurações (gerais + Detalhes da VPS com nome do host/DNS editáveis via agente de host) | `tests/Feature/SuperadminSettingsTest.php`; agente testado em simulação (`HOST_AGENT_DRY_RUN`) — **falta instalar o agente na VPS e testar de verdade** |
| Foto de perfil (Meu perfil: clicar no avatar envia/troca, (x) remove; recorte 256×256 JPEG sem EXIF; visível à mesma conta e superadmins) usada em todos os avatares de usuário e no menu do cabeçalho (app e superadmin) | `tests/Feature/AvatarTest.php` |
| WhatsApp da plataforma (Cloud API da Meta, só Superadmin): conexão, números, modelos (criar/editar/excluir/sincronizar/recomendados), modelo de cada ação (com associação automática pelo texto), webhook assinado, confirmação obrigatória do celular, recuperação de senha e código do signatário pelo WhatsApp, convites/lembretes/avisos, avisos ao remetente, cota por plano | `tests/Feature/WhatsAppIntegrationTest.php` (Http simulado) + conexão real analisada (conta Orvya Digital: 12 ações ligadas a modelos aprovados) — **falta**: modelo para as ações de código e envio real de ponta a ponta (ver `docs/integracoes/whatsapp.md`) |
| Lint/typecheck/testes | 25/25 testes, vue-tsc, eslint e pint sem erros |

## Interrompido no meio (retomar na VPS)
1. **Teste das integrações pelo painel** (S3 via s3mock, e-mail via Mailpit) — estava rodando quando foi pausado; o código está pronto, falta executar e ver o resultado em Superadmin › Integrações. O S3 foi revisado em 10/11/2026 (`docs/integracoes/s3.md`) e coberto com `Storage::fake`; falta o teste contra o s3mock/bucket real.
2. **Asaas sandbox real**: cliente, assinatura, cobrança e webhook estão implementados, revisados (10/11/2026, `docs/integracoes/asaas.md`) e cobertos com HTTP simulado; falta testar com uma **API key sandbox** sua (conferir `GET /myAccount` no teste de conexão e a `externalReference` das mensalidades). Contas suspensas automaticamente antes da revisão não reativam sozinhas (sem a marca `billing_suspended_at`).
3. **DOCX → PDF**: implementado via Gotenberg; testar com um .docx real.
4. **Validação lado a lado** com a referência (item 2.3) — feita parcialmente nesta sessão (fluxo de envio/assinatura); registrar diferenças restantes.

## Pendências conhecidas
- Revisão de módulo pela IA: o agente de verificações do host (`scripts/install-check-agent.sh`) precisa ser instalado como root antes do primeiro uso. Ainda não houve uma revisão completa de ponta a ponta com a API real; as partes foram verificadas separadamente (testes automatizados com modelo simulado, o script do host executado à mão, os testes PHP no ambiente limpo e chamadas reais à API).
- Anthropic pela assinatura (Claude Code CLI): coberta só com o CLI simulado; falta recriar a imagem do container (`docker compose build app`) e testar com um token real de `claude setup-token`. A revisão de módulos pela assinatura (Claude Code + servidor MCP `odsign:review-mcp`) foi testada com o CLI simulado e com o handshake MCP real do `claude` no container (servidor conectado, ferramentas listadas); falta uma revisão de ponta a ponta com token real.
- `docs/openapi.yaml` cobre apenas os endpoints atuais de `/api/v1`.
- Webhooks de saída (revisados em 10/11/2026, `docs/integracoes/webhooks.md`): sem rotação de segredo (perdeu o segredo → excluir e recriar); falta testar a entrega contra um receptor externo real (os testes usam HTTP e DNS simulados).
- Desempenho no Windows (bind mount) é lento (~5 s/req); em Linux/VPS isso some. Em produção use Nginx + PHP-FPM.
- O container `app` roda o servidor embutido do PHP direto (`php -S` com o `server.php` do Laravel, 4 workers via `PHP_CLI_SERVER_WORKERS`), não o `artisan serve`; ainda assim `MAIL_HOST`/`GOTENBERG_URL` devem estar no `.env`.
- Não implementados nesta fase: atribuir/delegar a outra pessoa, campos de anexo/aprovar/recusar/rádio, comentários, PowerForms, envio em massa, assinatura presencial guiada (o papel existe, mas sem fluxo de anfitrião), MFA opcional, i18n além de pt-BR, rotação de página no editor, atualização de código pelo painel (git pull) — a troca de versão com redeploy dos containers já existe (Painel > Sistema > Alterar versão).
- Correção de envelope só é permitida enquanto ninguém assinou (regra simplificada).
- Rótulos de acessibilidade: alguns inputs do formulário de destinatários não têm `id` vinculado ao `label`.
- Fontes/ícones proprietários substituídos (Inter, fontes cursivas OFL, Lucide) — ver DESIGN-SYSTEM.md.
