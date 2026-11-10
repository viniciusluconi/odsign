# Cobertura da engenharia reversa

Conta: própria, plano *Business Pro Trial* (27 dias restantes), 1 usuário administrador, idioma pt-PT. Coleta em 09–10/11/2026 via Chrome DevTools MCP na aba autenticada. Ações reais executadas: 1 envelope criado/enviado (2 destinatários, ambos e-mails do próprio titular), 1 assinatura em sessão, 1 reenvio, 1 anulação, 1 exclusão, 1 modelo criado, 1 rascunho a partir de modelo (descartado).

## Telas
| Tela | Status | Confiança |
|---|---|---|
| Início | ✅ mapeada (estados carregando/com dados/vazio de tarefas) | observado |
| Acordos — todas as pastas, filtros, pesquisa, lote, paginação | ✅ | observado |
| Detalhes do envelope (concluído e em curso) + Histórico | ✅ | observado |
| Preparar — configurar envelope + opções avançadas | ✅ | observado |
| Editor de campos (paleta, barra, propriedades, zoom, miniaturas) | ✅ | observado |
| Assinatura em sessão + adoção (estilo/desenho/upload) | ✅ | observado |
| Assinatura por link de e-mail (destinatário externo, consentimento ERSD, código de acesso) | ❌ não acessível — exige abrir a caixa de e-mail de teste | inferido + doc |
| Modelos (lista, criar, utilizar) | ✅ | observado |
| Relatórios (painéis, catálogo, relatório individual) | ✅ (não executado "Executar relatório") | observado |
| Preferências do usuário (8 seções) | ✅ | observado |
| Admin (menu, utilizadores, perfis, envio, assinatura, lembretes, faturação, segurança, auditoria, Connect) | ✅ leitura; nada alterado | observado |
| Cobrança/upgrade (Ver planos, Magento) | ⚠️ apenas links identificados; não navegado para não iniciar compra | observado |
| PowerForms, Enviar em massa | ⚠️ bloqueados no plano (ícone de cadeado) | observado |
| Contactos (lista e "Adicionar contacto") | ✅ lista; criação não executada | observado |

## Fluxos
| Fluxo | Status |
|---|---|
| Criar → upload → destinatários (papéis, ordem) → campos → mensagem → enviar | ✅ executado |
| Assinar (em sessão), adotar assinatura, concluir | ✅ executado |
| Assinar por e-mail / consentimento | ❌ não acessível |
| Recusar | ⚠️ observado em envelope pré-existente + menu "Outras ações" |
| Anular | ✅ executado |
| Reenviar | ✅ executado |
| Corrigir | ⚠️ opção não exibida neste plano/estado → [doc] |
| Lembrete / expiração | ⚠️ configurações observadas; disparo não observado (exige dias) |
| Encaminhar (Reencaminhar) | ⚠️ opção observada, não executada |
| Assinatura em ordem | ✅ executado (1 → 2) · paralelo: [inferido/doc] |
| Usar e criar modelos | ✅ executado |
| Duplicar (Copiar) | ⚠️ opção observada |
| Baixar PDF final e certificado | ✅ (pré-visualização autenticada; estrutura do certificado documentada) |
| Histórico/auditoria | ✅ executado |
| Pesquisar, filtrar, ordenar, paginar, lote, lixeira | ✅ executado · mover para pasta: opção observada |

## Rede, frontend, console, design
- Rede: 70+ combinações método/rota catalogadas (`API-OBSERVADA.md`); corpos de **PUT/POST** do app Send não foram capturados porque o cliente envia `Request` (corrigido no hook só depois) — completados com [doc].
- Sem WebSocket/SSE observados.
- Frontend: frameworks, armazenamento (finalidades), flags, editor SVG — ✅.
- Console: ✅ resumido em `evidencias/console/console-resumo.md`.
- Design: cores, tipografia, espaçamentos, raios, componentes principais — ✅; estados hover/focus não medidos por CSS computado (avaliados visualmente) — ⚠️.

## Privacidade das evidências
- Screenshots tirados após mascarar o DOM (nomes → "Remetente Teste"/"Teste", e-mails → `usuario@exemplo.com`, IPs → `0.0.0.0`, GUIDs zerados, imagens de assinatura e inputs com e-mail desfocados). As três capturas iniciais não mascaradas foram apagadas e refeitas.
- JSON de rede mascarado já no navegador (hook) e revalidado por `scripts/sanitize-evidence.mjs --check`.
- PDFs reais (documento final/certificado) **não** foram salvos no projeto.

## Nível de confiança
- **Alto**: lista, detalhes, preparar, editor, assinatura em sessão, modelos, estados `created/sent/completed/declined/voided`, coordenadas de campo, certificado.
- **Médio**: corpos de requisição de escrita (doc pública), lembretes/expiração em execução, correção.
- **Baixo**: experiência do destinatário externo (consentimento, e-mails).
