# Estado da produção e pendências (23/12/2026)

Duas partes: o **estado da produção** (o que está no ar) e as **pendências abertas**. O que fica pronto sai daqui e vai ao
`CHANGELOG.md`, na troca de versão. O repositório é público: aqui não entram endereço de servidor, conta, porta, nome de
bucket, chave, senha nem dado de cliente; a operação está em [`instalacao.md`](instalacao.md) e [`backup.md`](backup.md).

## Estado da produção

Conferido em 22/12/2026, no commit `1829e2fc`, antes da versão 1.6.0 (a revisão completa, `CHANGELOG.md`). O que muda com ela
está na própria linha.

| Assunto | Situação |
|---|---|
| Aplicativo | PHP 8.5 no servidor embutido do PHP (`php -S`), com 4 processos, 30 s por pedido e 512 MB de memória |
| Banco | PostgreSQL 19 |
| Fila | Um processo só, para as filas `default` e `slow`. Com a 1.6.0, dois: `queue` e `queue-fast` (só a `default`), os dois com a `codes` na frente desde 25/12/2026 |
| Arquivos enviados | 25 MB por arquivo e 30 MB por requisição; 100 MB por envelope com a 1.6.0 |
| Contêineres | `odsign-prod-app`, `-queue`, `-scheduler`, `-postgres`, `-gotenberg`, `-waf` e `-waha`. O nginx do host termina o TLS e encaminha ao WAF. Caddy (profile `caddy`) e Vite (profile `hmr`) ficam desligados |
| Versão | 1.5.0, de 12/12/2026, com o que veio depois. A 1.6.0 junta tudo isso e a revisão |
| Documentos legais | Versão 2.18.5, de 25/12/2026, no site (fim do Firebase Authentication; SMS só pela SMS Mais) |
| Cadastro público | Ligado, com o Starter |
| Cobrança em atraso | Conta suspensa depois de 7 dias. Com as decisões de 23/12/2026: só o envio para, 15 dias depois, com aviso por e-mail antes |
| Atendimento | Chat e assistente ligados em 23/12/2026 por decisão do dono, com acesso completo à conta, também aos envelopes, antes dos textos legais (item 1) |

### Planos

| Plano | Preço por mês | Com os 16% de desconto | Envelopes por mês |
|---|---|---|---|
| Starter | grátis por 365 dias | — | 5 |
| Team | R$ 23,80 | R$ 19,99 | 20 |
| Business | R$ 59,51 | R$ 49,99 | 60 |
| Enterprise | R$ 226,19 | R$ 190,00 | 300 |

O Pague pelo uso, sem mensalidade, está à venda para todos, e o Corporate saiu de venda sem nenhuma conta nele (23/12/2026).
WhatsApp e SMS sem limite em todos. Ações em lote em todos. Quem manda é o Superadmin › Planos, já com o que o dono
decidiu em 23/12/2026.

### Funcionalidades e integrações

- **Funcionalidades:** todas ligadas, inclusive Indique e ganhe (`referral`), duas etapas pelo WhatsApp
  (`two_factor.whatsapp`) e Preencher com IA (`envelopes.ai_recipients`).
  Entrar com o celular (`login.phone`, `docs/modulos/login-telefone.md`) ligada em 24/12/2026, e a Assinatura pelo WhatsApp
  (`whatsapp_signing`), de novo em 25/12/2026. A página Links curtos (`short_links`), ligada para todos em 26/12/2026 (item 11).
  Desligadas: Receber código por SMS pelo e-mail (`login.sms`), desde 25/12/2026, documentos pedidos a quem assina
  (`signer_attachments`), desde 24/12/2026, e a CLI (`superadmin.cli`), ligada por pessoa.
- **Confirmação do celular:** opcional desde 25/12/2026, com o convite no Início (`docs/modulos/cadastro-publico.md`).
- **Integrações:** ligadas o e-mail, o WhatsApp (Cloud API), a SMS Mais, o Asaas, o S3, o Google, a Apple, a FreeTSA, a DigiCert, o
  selo ICP-Brasil, a Anthropic, o Google Ads, o GitHub, os webhooks e, desde 26/12/2026, o Google Web Risk (item 11). Desligado: o
  WhatsApp por QR Code. A linha `codex_personal_10` está desligada e não tem código nenhum (item 16).
- **WhatsApp:** a conexão em uso é a Cloud API da Meta, desde 25/12/2026, e o texto comum com a conversa aberta está ligado. A
  Assinatura pelo WhatsApp depende dela: com o QR Code (WAHA) em uso, o item **Aceite via WhatsApp** some do menu, e o envelope que
  já estava nesse modo recebe o convite com link (item 9).
- **Carimbo do tempo:** o último teste da FreeTSA (14/12/2026) falhou; a DigiCert está ligada como reserva.

## Pendências abertas

### Esperando o dono

1. **Textos legais do assistente do atendimento** (`integracoes/atendimento.md`), ligado em 23/12/2026 antes deles. Falta uma versão que
   preveja o chat, o assistente, a Anthropic no atendimento e o cookie do widget, e o aviso de 30 dias do Acordo (7.2) aos
   administradores, porque ele consulta e corrige envelopes. Até lá, o chat está em desacordo com os textos publicados.
2. **Textos legais atrás do que já está ligado.** A proposta está em `legal/textos-2.19.md`, com cada trecho atual, o novo e o motivo.
   A Política e o Acordo 2.18 não citam: o WhatsApp por QR Code (número comum,
   sem os termos de tratamento de dados da plataforma comercial da Meta); o registro do número em hash e da hora da última
   mensagem recebida, por 24 h (conversa aberta, só quando a Cloud API está em uso); nem a foto do documento pessoal que passa
   pela Meta na Assinatura pelo WhatsApp. Os Termos (9.2) citam só a FreeTSA no carimbo do tempo.
3. **LGPD:** nomear o encarregado por ato formal, com substituto; cláusulas-padrão da ANPD com os fornecedores de fora;
   relatório de impacto (RIPD) do documento pessoal e da selfie. O Indique e ganhe já está na proposta 2.19 (B27).
4. **Fotos do documento pessoal** de quem recusou e de envelopes anulados ou expirados continuam guardadas: decidir por quanto
   tempo. E apagar os arquivos sem dono de antes de 12/11/2026 (`modulos/auth-document.md`).
5. **Marca ICP-Brasil** ligada desde 11/11/2026: falta a autorização expressa do ITI, que fica com a operadora
   (`integracoes/selo-icp-brasil.md`).
6. **Contratação de verdade:** a página de pagamento nunca foi percorrida de ponta a ponta em produção (cartão aprovado e
   recusado, Pix e boleto). Avaliar com o Asaas o questionário PCI, porque o cartão passa pelo servidor, sem ser guardado.
   No sandbox, conferir a troca de cartão pela página da cobrança (`integracoes/asaas.md`, Trocar o cartão) e a mudança de valor da
   mensalidade já gerada (`updatePendingPayments`).
7. **Indique e ganhe** foi ligado antes do teste no sandbox do Asaas: conferir que a mensalidade excluída não é gerada de novo
   e que a anuidade aceita o valor menor.
8. **Google Ads:** forma de pagamento da conta, verificação do anunciante e a conferência da primeira conversão importada
   (`relatorios/2026-11-google-ads.md`).
9. **Decisões de produto:** percentual padrão da comissão de parceiros; contador que atende várias contas (hoje um usuário
   pertence a uma só); pasta por pessoa ou por envelope (`modulos/bulk-actions.md`); o que fazer quando o código exigido
   para abrir o documento não pode ser enviado (modelo pausado, integração fora); e o Aceite via WhatsApp enquanto o número do QR
   Code estiver em uso (voltar à Cloud API ou deixar indisponível).
10. **Pague pelo uso e excedente** (`modulos/pague-pelo-uso.md`, Liberação), ligados para todos em 23/12/2026 antes dos textos legais: os
   Termos no ar dizem que nada acima do limite é cobrado, e a Política, que nenhum dado do cartão fica guardado. O site e a central
   de ajuda já explicam os dois. Faltam a revisão e a publicação da 2.20 (`legal/textos-2.20.md`), o pagamento real e a nota fiscal.
11. **Links curtos e `ods.li`** (`modulos/links-curtos.md`, Ordem para ligar): desde 26/12/2026, estão ligados a página dos clientes, com o artigo
   na central (`site-e-ajuda.md`), e o Google Web Risk. Faltam, com o ok do dono em cada passo: o interruptor dos links do app, que só vale depois
   de **Salvar alterações** e em 26/12/2026 ainda não tinha sido salvo (o envelope de teste desse dia saiu pelo endereço do app), com um convite
   de verdade por e-mail, SMS e WhatsApp; a revisão e a publicação dos textos legais dos links curtos (`legal/textos-2.18.6.md`), que não dependem
   da 2.19 nem da 2.20, porque os Termos ainda não citam o `ods.li`; os modelos do WhatsApp com o botão pelo `ods.li` (Criar recomendados, já com
   o interruptor ligado, e, aprovados, a troca em Mensagens); e, por último, o interruptor dos links grátis do site, com o encurtador no artigo da
   central.

### Perguntas da revisão de 12/2026

O dono aprovou todas em 23/12/2026, com a sugestão de cada uma (`docs/decisoes.md`). O que cabia no código já está feito. Dos documentos
concluídos antes das correções, nenhum é refeito: quem foi afetado recebe a oferta de um novo envio. O que falta é no servidor, no Superadmin,
no site, nas lojas e nos textos legais: o roteiro do servidor (fora do repositório desde 24/12/2026, porque ele voltou a ser público) e `docs/relatorios/2026-12-revisao-site.md` (site e artigos da central).

### Aprovado, para depois desta publicação

- **E-mail que volta por caixa inexistente** (decisão de 23/12/2026): hoje só a recusa na hora do envio avisa quem enviou
  (`MailFailure::ADDRESS`); a devolução que chega minutos depois, na caixa que envia, não é lida. Como fazer:
  1. Conferir na Mail API da Hostinger se ela lista e lê as mensagens recebidas pela caixa que envia, ou avisa por webhook, e se o envio
     devolve o ID da mensagem ou aceita um cabeçalho próprio. Sem isso, ler a caixa por IMAP.
  2. Guardar em cada e-mail de envelope o ID da mensagem com o envelope, a pessoa e o aviso (o que `EnvelopeNotification::about` já
     leva), por 30 dias.
  3. Uma rotina a cada 10 minutos, com a integração de e-mail ligada, lê só as mensagens de devolução (`multipart/report`,
     `report-type=delivery-status`) que chegaram desde a última leitura, casa cada uma pelo ID da mensagem original e descarta o resto
     sem ler nem guardar: o que as pessoas respondem não é lido.
  4. Só a falha definitiva (`Status` 5.1.x: caixa ou domínio que não existe) conta. Caixa cheia (5.2.2) e falhas 4.x.x, não.
  5. O aviso é o que já existe: `EnvelopeAlerts::mailFailed` com `MailFailure::ADDRESS`, que registra na trilha e avisa quem enviou no
     sino, uma vez por mensagem e só enquanto a pessoa ainda precisa do convite.
  6. Na primeira execução, começar da hora em que ela foi ligada, e não das devoluções antigas da caixa.
  7. Antes de ligar, a frase na Política de privacidade: as devoluções da caixa que envia são lidas só para avisar quem enviou.

### No servidor e nos painéis

12. **Fim do Firebase Authentication** (25/12/2026, `integracoes/firebase-auth.md`): as cópias dos usuários foram apagadas e os
    provedores, desligados no console; o projeto fica, por causa do push do Android. Falta trocar a chave da conta de serviço e apagar
    a anterior no Google Cloud. Depois de 08/01/2027, tirar o `RetiredFirebaseSession`, o `firebase:purge` e as colunas; e, na próxima
    versão dos apps, a sessão do Firebase, as rotas `/api/app/auth/firebase/*` e as fixtures.
13. **Códigos por SMS:** desde 25/12/2026, todo SMS sai só pela SMS Mais, sem provedor de reserva. Falta,
    com o dono: perguntar à SMS Mais o que mudou na conta em 03/12/2026, quando as confirmações passaram de segundos a minutos, em
    que rota ela está e se a Rota Premium pode ser ligada nos códigos, porque isso não se faz pela API nem pelo painel
    (`integracoes/sms.md`, Quanto o SMS demora); e medir com o `sms:test-code` em celulares das quatro operadoras.
14. **WhatsApp:** rever os modelos recusados pela Meta e apagar o `confirmacao_cadastro`, sem uso desde 07/12/2026. Na mesma
    revisão, que pede nova aprovação: `odsign_convite` e `odsign_lembrete` com um texto que sirva a quem não assina; e criar e, depois
    de aprovados, escolher em Mensagens o `odsign_concluido_v2` e o `odsign_assinar_v3` (passo a passo em
    `integracoes/whatsapp.md`, Modelo de cada ação). Conexão pela tela da Meta:
    no ar e com o aplicativo preparado desde 24/12/2026; falta a primeira conexão de verdade (mesmo documento, Conectar pela
    tela da Meta).
15. **IA:** rodar `php artisan ai:test-recipients` com documentos reais, se ainda não foi feito (`integracoes/anthropic.md`).
16. **Integração sem código:** apagar a linha `codex_personal_10`, sobra das Revisões de IA encerradas em 01/12/2026.
17. **Servidor de aplicação:** plano para o PHP-FPM no lugar do servidor embutido (`instalacao.md`), sempre sem o JIT.
18. **Hospedagem compartilhada** (`HOSTING=shared`, `hostinger.md`): o código está pronto e testado, mas nenhuma instância foi
    instalada. Decidir se continua.

### Apps do celular

19. **Apps nas lojas** (24/12/2026), com o Preencher com IA, a entrada pelo celular e os blocos sem borda. **Android 1.6.0 (versão 10):**
    no Google Play desde 25/12/2026. **iPhone 1.7.0 (build 247):** na fila da revisão da Apple, no lugar da 1.6.0, que foi retirada;
    aprovada, sai sozinha para os clientes. A central de ajuda já fala da entrada pelo celular e do Preencher com IA nos apps, a partir
    dessas versões (25/12/2026): se o número da do iPhone mudar, corrigir os artigos. Falta testar o Preencher com IA com um documento
    real em produção. O Codemagic está parado, com a chave e o certificado revogados (`modulos/app-ios.md`, `modulos/app-android.md`).
20. **Lojas:** levar ao App Store Connect e ao Play Console o que já está em `ios/metadata` e `android/metadata`: os passos da
    revisão, as declarações de dados (com o CPF ou CNPJ dos contatos) e, no iPhone, a URL de suporte, que passa da central de ajuda
    para o Fale conosco.
21. **Falta nos apps:** no Superadmin, a tela das credenciais do push. Depois que as versões antigas saírem de uso, tirar `archive`/`unarchive` da API.

### Site e central de ajuda (fora deste repositório)

22. No site, trocar "Assinatura manuscrita" e "token" por **Assinatura na tela** e **código** nas páginas que faltam (a de planos e a
    central já estão certas); dizer que as duas etapas também são pelo WhatsApp; publicar o `security.txt`. Decidir se o app volta a
    apontar para a central (`DOCS_DOMAIN`, `site-e-ajuda.md`).

### Repositório

- **CI:** o GitHub Actions voltou em 24/12/2026, com o repositório público. Os ambientes `google-play` e `app-store` só aceitam envio das
  branches liberadas nas regras de proteção deles.

### Produto e técnica

23. **API v1:** chave de idempotência, ambiente de testes, escopos de contatos e webhooks, assinatura incorporada e tela de
    cadastro de aplicativos no Superadmin (`integracoes/oauth.md`, `estrategia-concorrencia.md`).
24. **Conta e segurança:** a conta criada pelo Orvya ainda não traz a versão dos Termos (o Orvya mostrar os Termos e mandar
    `terms_version`, `integracoes/oauth.md`); aviso de novo acesso e lista de
    sessões; CSP nas telas do app; rotação do segredo dos webhooks.
25. **Dívida técnica:** dividir `Prepare.vue`, `Signing/Show.vue`, `EnvelopeService.php` e `WhatsAppService.php`; copiar para
    dentro das migrations os valores que elas leem de classes do app; testes de navegador do cadastro.
26. **Não existe ainda:** pacote de envelopes extras, delegar a assinatura, assinatura presencial guiada, comentários e outros
    idiomas.
