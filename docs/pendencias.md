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
| Lint/typecheck/testes | 25/25 testes, vue-tsc, eslint e pint sem erros |

## Interrompido no meio (retomar na VPS)
1. **Teste das integrações pelo painel** (S3 via s3mock, e-mail via Mailpit) — estava rodando quando foi pausado; o código está pronto, falta executar e ver o resultado em Superadmin › Integrações.
2. **Asaas sandbox real**: cliente, assinatura, cobrança e webhook estão implementados e cobertos com HTTP simulado; falta testar com uma **API key sandbox** sua.
3. **DOCX → PDF**: implementado via Gotenberg; testar com um .docx real.
4. **Validação lado a lado** com a referência (item 2.3) — feita parcialmente nesta sessão (fluxo de envio/assinatura); registrar diferenças restantes.

## Pendências conhecidas
- `docs/openapi.yaml` cobre apenas os endpoints atuais de `/api/v1`.
- Desempenho no Windows (bind mount) é lento (~5 s/req); em Linux/VPS isso some. Em produção use Nginx + PHP-FPM.
- O `php artisan serve` não repassa variáveis do docker-compose: `MAIL_HOST`/`GOTENBERG_URL` devem estar no `.env`.
- Não implementados nesta fase: atribuir/delegar a outra pessoa, campos de anexo/aprovar/recusar/rádio, comentários, PowerForms, envio em massa, assinatura presencial guiada (o papel existe, mas sem fluxo de anfitrião), MFA opcional, i18n além de pt-BR, rotação de página no editor, Docker/atualizações pelo painel (fase 2).
- Correção de envelope só é permitida enquanto ninguém assinou (regra simplificada).
- Rótulos de acessibilidade: alguns inputs do formulário de destinatários não têm `id` vinculado ao `label`.
- Fontes/ícones proprietários substituídos (Inter, fontes cursivas OFL, Lucide) — ver DESIGN-SYSTEM.md.
