# Estado da produção e pendências (atualizado em 18/11/2026)

Duas partes: o **estado da produção** (o que está no ar, com a data da conferência) e as **pendências abertas**, cada uma
com a data em que foi anotada. O que fica pronto sai daqui e vai ao `CHANGELOG.md` (na troca de versão, pelas notas da
versão; antes dela, na seção "Antes das versões numeradas"). Os itens de 10 a 17/11/2026 que já estavam prontos e os
resolvidos depois foram levados ao `CHANGELOG.md` em 18/11/2026.

## Estado da produção (app.odsign.com.br, desde 10/11/2026)

- `APP_ENV=production`, `APP_DEBUG=false`; assets de `public/build` (sem Vite/HMR); Caddy expõe só o app (Mailpit fora do ar público).
- Banco: serviço `mysql` (MySQL 8.4, volume `mysql_data`, porta só em 127.0.0.1). O banco de desenvolvimento (SQLite + dados de demonstração) foi apagado; foram mantidos a conta da operação e seu Superadmin, integrações, configurações, planos, funcionalidades, modelos e ações do WhatsApp e o histórico de versões. Cópia do ambiente dev em `/root/odsign-backups/` (fora do repositório).
- Documentos: integração S3 (bucket `odsign-s3-storage`, `sa-east-1`, usuário IAM `odsign-app` restrito a esse bucket). Backup: documentos replicados para `odsign-s3-bkp` e dump diário do banco em `odsign-backup-db` (ver `docs/backup.md`; restauração testada). Timer diário `odsign-backup-db` instalado e testado pelo systemd (06:00 UTC).
- Depois de mudar o `.env`, reinicie `scheduler`, `queue` e `queue-fast` (o `schedule:work` repassa o ambiente antigo aos processos filhos); depois de mudar código de jobs, `php artisan queue:restart` (espera o job em andamento).
- Firewall da VPS (19/11/2026): UFW ativo, regras para portas publicadas pelo Docker e WAF ModSecurity/OWASP CRS atrás do Caddy. Portas públicas: 22/TCP, 80/TCP, 443/TCP e 443/UDP. A política de login SSH segue a decisão do dono. Ver `docs/instalacao.md`.
- Conferido em 18/11/2026: 2 contas e 3 usuários; cadastro público ligado (Starter); integrações ativas: e-mail (Hostinger), S3, Asaas, WhatsApp, SMS (SMS Mais e Comtele), FreeTSA, selo ICP-Brasil, Google, GitHub e webhooks; um aplicativo OAuth cadastrado.
- Planos à venda: Starter, Team, Business e Corporate (`docs/estrategia-comercial.md`, "Catálogo à venda").
- O container `app` roda o servidor embutido do PHP direto (`php -S` com o roteador `docker/php/server.php`, 4 workers via `PHP_CLI_SERVER_WORKERS`), não o `artisan serve`; o plano para o PHP-FPM está em `docs/instalacao.md` (Produção atual).
- Mailpit e S3 de teste (18/11/2026): saíram do compose e da produção (`up -d --remove-orphans` na publicação do alinhamento). O e-mail depende da integração de e-mail: o `MAIL_HOST=mailpit` do `.env` deixa de ter serviço, então, sem a integração, o envio falha em vez de cair no Mailpit (ajuste o `.env` para um SMTP real se quiser uma reserva).

## Pendências abertas

### Entrada pelo Firebase Authentication (16/12/2026, `docs/integracoes/firebase-auth.md`)

- Feito em 16/12/2026: Fase 0 publicada (base, sem efeito para os clientes); console (e-mail e senha e Apple ligados,
  exclusão pelo cliente desligada, teste real da importação bcrypt); Política de privacidade 2.18 publicada
  (`docs/legal/textos-2.18.md`) com o aviso aos administradores. A Fase 1 está liberada.
- Feito em 16/12/2026: provedor Google ligado no Firebase (e-mail de suporte `vluconi@gmail.com`, por decisão do dono)
  e Fase 1 (espelho dos usuários no Firebase). Fases 2 e 3 (sessão pelo Firebase no site e nos apps) ligadas para todos em
  16/12/2026. Fase 3 (sessão do Firebase nos apps) feita no código
  em 16/12/2026: servidor publicado e `auth.firebase.apps` desligada; o iOS 1.4.0 (TestFlight) e o Android 1.3.0
  (testes internos do Play) saem pelo GitHub Actions (`ios.yml` e `android.yml`, 16/12/2026; o do Android depende dos
  secrets da assinatura, gravados pelo dono com `android/scripts/github-secrets.sh`), o Android 1.3.0 já está nos testes internos e no celular do dono, ligado ao Firebase. Fase 4 (versão mínima) publicada em
  16/12/2026 sem nenhuma versão exigida: exigir o iOS 1.4.0 e o Android 1.3.0 em Superadmin › Configurações › Apps do
  celular quando a maioria dos aparelhos em uso tiver atualizado (o próprio Superadmin mostra quantos seriam barrados).

### Envio com IA e assinatura pelo WhatsApp (11/12/2026, `docs/integracoes/anthropic.md`, `docs/integracoes/whatsapp.md`)

- Feito em 11/12/2026, por decisão do dono: Política de privacidade, Acordo de tratamento de dados e Termos 2.17
  publicados no site (`docs/legal/textos-2.17.md`, cópias dos de antes em `*.bak-20261211` na Hostinger), sem esperar os
  30 dias do aviso de suboperador; chat retirado do site; e, na publicação desta versão do app, a migração
  `2026_12_11_140000_go_live_ai_whatsapp_signing` liga `envelopes.ai_recipients` e `whatsapp_signing`, põe o Starter em 5
  envelopes (onde ainda estava em 10) e manda o aviso da 2.17 aos administradores (`php artisan legal:notify`, e-mail e
  sino, uma vez por pessoa).
- Falta, e só o dono pode fazer: (1) publicar esta versão no servidor (a migração roda nela); (2) colar a chave da API da
  Anthropic em Superadmin › Integrações › Anthropic e ligar a integração (sem ela a IA não aparece) e rodar
  `php artisan ai:test-recipients` com uns 30 documentos reais (Haiku se passar; senão, o modelo `claude-sonnet-5-5` na
  integração); (3) na Meta, a verificação da empresa e o nome do número, e Superadmin › WhatsApp › Modelos › Criar
  recomendados (sem os modelos aprovados e o Flow, a assinatura pelo WhatsApp não aparece) e um teste com um celular de
  verdade; (4) com a chave colada, publicar o artigo do blog (`docs/relatorios/2026-12-blog-envio-com-ia.md`) e um artigo
  na central de ajuda.
- Fase 2: apps do iPhone e do Android (envio com IA e assinatura pelo WhatsApp), opção na API v1, preenchimento em tempo
  real (streaming), segunda tentativa no Sonnet se o teste pedir e o "identity change check" da Meta (número reciclado).

### WhatsApp por QR Code (15/12/2026, `docs/integracoes/whatsapp.md` › Método QR Code)

- Feito na branch `feat/whatsapp-qr`: o método QR Code (WAHA, motor GOWS) no lugar da Cloud API, um por vez, desligado
  até o dono ligar, com o freio do número, os limites e a reserva dos códigos (Cloud API e SMS).
- Falta, e só o dono pode fazer: (1) decidir e publicar; (2) no `.env`, `WAHA_API_KEY=sha512:<hash>` e
  `docker compose --profile waha up -d waha`; (3) conectar um número **dedicado** e ligar o método; (4) a Política de
  privacidade: a mensagem comum não tem os Termos de Tratamento de Dados da Meta da plataforma comercial (revisão do
  dono antes de ligar); (5) aquecer o número (poucas mensagens por dia nas primeiras semanas).

### Avisos por e-mail, WhatsApp e SMS (22/12/2026, `docs/integracoes/mail.md`, `whatsapp.md`, `sms.md`)

- Feito: conferência na hora de sair, trilha no aceite, aviso ao remetente do que não chega, ritmo do QR Code, SMS que
  sempre cabe, verbo de cada pessoa e intervalo do Reenviar e do Lembrar.
- Falta, na próxima revisão dos modelos da Meta (a mudança pede nova aprovação): `odsign_convite` e `odsign_lembrete`
  com um texto que sirva a quem não assina, e `odsign_concluido` sem "certificado de conclusão" ("a via assinada, com a
  trilha de assinaturas").
- Falta decidir: ler a devolução do e-mail que chega depois do aceite (caixa inexistente), que hoje fica na caixa que
  envia; e o ritmo do envio em massa pelo QR Code, que divide o limite por hora e por dia com os outros envios.

### Texto comum com a conversa aberta na Cloud API (15/12/2026, `docs/integracoes/whatsapp.md`)

- Feito: o mesmo texto do QR Code sai pela Cloud API para quem escreveu ao número nas últimas 24 h, com o modelo de
  reserva; edição num lugar só (Superadmin › WhatsApp › Mensagens); desligado até o dono ligar.
- Falta, e só o dono pode fazer: a Política de privacidade citar o registro do número (em hash) e da hora da última
  mensagem recebida, por 24 h, sem o conteúdo; depois, ligar o interruptor. Nenhum envio real foi feito ainda.

### Hostinger, hospedagem compartilhada (odsign.io, 18/11/2026, `docs/hostinger.md`)

- Pronto e testado aqui (suíte completa e `SharedHostingTest`): `HOSTING=shared` (filas, troca de versão e backup pelo
  agendador; verificações de frontend com o Node da pasta do usuário; host só para leitura), caminhos dos binários no
  `.env`, `public/.htaccess` para o LiteSpeed, `scripts/hostinger/` e o fluxo `.github/workflows/hostinger.yml`.
- Na conta da Hostinger (`u949417175`): banco `u949417175_odsign` criado pela API. O `public_html` do `odsign.io` segue
  com a página padrão e uma pasta `.odsign-deploy` (bloqueada para a web, sem nada que a execute) com arquivos da
  instalação. A zona do `odsign.io` passa pela CDN da Hostinger e tem `app.odsign.io` apontando para outro servidor
  (191.252.208.73), que não foi tocado.
- Falta: rodar o `scripts/hostinger/install.sh` no servidor (pelo SSH, pelo GitHub Actions com o secret
  `HOSTINGER_SSH_PASSWORD` ou por um cron temporário autorizado pelo dono), o cron do agendador, o `/instalar` e as
  integrações; conferir lá o qpdf, o Node, o `proc_open` e o `public_html` como link; decidir se a CDN da Hostinger
  fica ligada; depois do merge, deixar o checkout do servidor no `main`.

### Verificação em duas etapas pelo app autenticador (07/12/2026, `docs/estrategia-login.md`, seção 11)

- Pelo WhatsApp (11/12/2026): **ligado em 12/12/2026** (ação `two_factor_code` pronta e `two_factor.whatsapp` ligada no
  padrão global; aparece para quem tem o celular confirmado). Falta publicar as versões novas dos apps. Como foi ligado: em Superadmin
  › WhatsApp › Mensagens, associar o modelo de autenticação aprovado (`odsign_codigo`) à ação **Verificação em duas
  etapas** e ligar a funcionalidade `two_factor.whatsapp` em Planos › Funcionalidades; publicar o site (`npm run build`,
  `php artisan optimize`) e as versões novas dos apps (as publicadas já aceitam o código na tela do app autenticador).

- App Store: a descrição com o app autenticador sai com a 1.3.1, em revisão desde 08/12/2026 (`ios/metadata/pt-BR/textos.md`). No Google Play (1.2.1)
  e na página `/seguranca` do site já está no ar (07/12/2026).

### Interrompido no meio (retomar na VPS)

1. **Teste das integrações pelo painel** (S3 via s3mock, e-mail via Mailpit) — estava rodando quando foi pausado; o código está pronto, falta executar e ver o resultado em Superadmin › Integrações. O S3 foi revisado em 10/11/2026 e 11/11/2026 22:55 (`docs/integracoes/s3.md`) e coberto com `Storage::fake` (desde 11/11/2026 o `phpunit.xml` força `DOCUMENTS_DISK=local` e `AWS_*` vazios: a suíte nunca usa o bucket do `.env` da produção); falta o teste contra o s3mock/bucket real.
2. **DOCX → PDF**: implementado via Gotenberg (ou LibreOffice local sem `GOTENBERG_URL`), revisado em 15/11/2026 e 28/11/2026 (`docs/modulos/docx-conversion.md`) e coberto com HTTP e processo simulados; falta testar com um .docx real contra o Gotenberg do Docker.
3. **Validação lado a lado** com a referência (item 2.3) — feita parcialmente nesta sessão (fluxo de envio/assinatura); registrar diferenças restantes.

### Site separado do app (18/11/2026)

- O site e a central de ajuda saíram deste repositório e da VPS: ficam na Hostinger e consomem a API pública
  (`/api/public/site`, `/api/openapi.*` e, com `SITE_API_KEY`, contato e medição; `docs/site-e-ajuda.md`).
- O domínio próprio está no ar (conferido em 03/12/2026): `odsign.com.br` responde pela CDN da Hostinger e a produção
  usa `SITE_DOMAIN=odsign.com.br` e `DOCS_DOMAIN=ajuda.odsign.com.br`.

### Cadastro e contratação (11/11/2026)

- **Cadastro público** ligado em produção (conferido em 18/11/2026: `signup.enabled` e o Starter como plano do cadastro); desde 07/12/2026, sem celular e com o código só por e-mail.
- **Contratação online em produção não foi executada de ponta a ponta** (o Asaas está em modo produção; só testada com HTTP simulado). Fazer um teste real com valor baixo ou no sandbox, cobrindo as três formas da página de pagamento própria (11/11/2026): cartão aprovado e recusado, Pix (QR Code e copia e cola) e boleto (linha digitável e PDF).
- **Cartão sem tokenização passa pelo servidor do ODSign** (decisão de produto: nada é guardado, nem o token do Asaas). Isso coloca o app no escopo PCI-DSS de quem recebe dados de cartão: manter HTTPS, não registrar o corpo das requisições em proxies/logs e avaliar com o Asaas o questionário PCI aplicável. Alternativa sem dado de cartão no servidor: tokenização no navegador (`tokenizeCreditCard`), hoje recusada por decisão de produto.
- **Termos de uso e Política de privacidade** (`/termos-de-uso`, `/privacidade`, no site) foram escritos a partir do funcionamento real do app; falta revisão jurídica e a identificação da empresa (razão social, CNPJ, endereço, encarregado). O cadastro usa essas páginas quando não há link próprio em Configurações gerais.
- Sem pacote de envelopes extras (o cancelamento do plano pelo próprio cliente existe desde 13/11/2026, em Plano e cobrança).
- O Fale conosco do site (pela API pública) envia e-mail aos usuários Superadmin ativos (sem tela própria de mensagens).
- Pontos encontrados ao escrever a ajuda (comportamento atual do app, documentado como está): ~~erros de `errors.envelope` no editor, páginas 404/410 padrão do Laravel e mensagens de validação em inglês~~ (resolvidos: o editor mostra o erro e o limite do mês; desde 02/12/2026 as telas têm a página de erro em português `Pages/Error.vue` por `App\Support\ErrorPage` e há `lang/pt_BR`); cota de WhatsApp não é conferida antes do envio (SMS é); certificado não cita os códigos por WhatsApp/SMS; tokens de API não podem ser revogados pelo app; ações em lote aparecem mesmo sem a funcionalidade no plano (servidor responde 403); ~~o seletor de arquivos não oferece xls/xlsx/ppt/pptx, embora o servidor aceite~~ (resolvido em 15/11/2026: o servidor aceita só os formatos de texto da tela e da ajuda, `DocumentConverter::OFFICE`; ver `docs/modulos/docx-conversion.md`).

### Google Ads e Perfil da Empresa (25/11/2026, `docs/relatorios/2026-11-google-ads.md`)

- Feito: descrição nova do Perfil da Empresa do ODSign (sem "Orvya Digital", selo ICP-Brasil da plataforma, sem foto do
  documento nem SMS); campanha de pesquisa de R$ 10/dia no ar (ID 24542708778, Maximizar cliques com CPC máximo de
  R$ 2,50, 13 palavras-chave e negativas, um anúncio responsivo, quatro sitelinks, cinco frases de destaque, sem recurso
  de local; **removida em 26/11/2026** pelo painel; no lugar dela, a campanha nova ID 24579181578, R$ 10/dia, no ar desde
  01/12/2026 com a oferta de 1 ano grátis, ver o relatório). Falta: confirmar a forma de pagamento da conta (aviso do Google); verificação do anunciante (nome e
  logotipo nos anúncios); redes sociais e serviços no Perfil; no site, trocar o telefone e tirar o endereço do escritório
  do JSON-LD Organization.
- A integração Google Ads voltou em 05/12/2026, só o Google (a Meta e a Microsoft Ads seguem fora desde 01/12/2026), e
  está **ligada**: cadastro e primeiro pagamento vão por duas importações diárias, e a campanha mede os dois pela meta
  personalizada ODSign - Cadastro e pagamento (07/12/2026). Desde 07/12/2026 a campanha tem R$ 20/dia e a do Orvya está
  pausada. Esperando o dono: confirmar a forma de pagamento e pôr fundos na conta. Falta conferir a primeira conversão importada (08/12/2026).
- Revisão do conteúdo do site (07/12/2026, `docs/relatorios/2026-11-google-ads.md`). Os textos
  legais 2.13 foram publicados no mesmo dia, e a Política e o Acordo 2.14 em 08/12/2026. Esperando o dono: decidir os
  pontos que ficaram de fora: `docs/legal/textos-2.14.md`. Falta: na central, um artigo
  das duas etapas e "API e automações" no lugar de "Configurações › API"; trocar as imagens do site que mostram o código
  por SMS, fora dos planos à venda; e atualizar os limites de envelopes nos documentos (produção: Starter 5, Team 20,
  Business 60, Corporate 120, Enterprise 300).

### Alinhamento para a divulgação (18/11/2026, `docs/relatorios/2026-11-alinhamento.md`)

- Esperando o dono: o bloco `/orvya` no Caddy (item 3.1); ligar o Indique e ganhe (funcionalidade `referral`, pronta e
  desligada desde 02/12/2026; antes, conferir no sandbox do Asaas que a mensalidade excluída não é gerada de novo); o percentual padrão da comissão de parceiros; revisar e publicar a Política de privacidade 2.11
  (`docs/legal/privacidade-2.11.md`, revista em 01/12/2026: sem o envio de conversões) e só então ligar os
  identificadores de clique (`marketing.click_ids`); verificar o domínio no Bing (IndexNow fica como opção;
  o Search Console foi verificado e recebeu o sitemap em 25/11/2026, `docs/relatorios/2026-11-google-ads.md`). As páginas novas (soluções reescritas e de contabilidade, modelos, guias,
  comparativos e parceiros) foram publicadas em 18/11/2026 a pedido do dono; os comparativos usam dados de 15/11/2026 e
  precisam de nova conferência quando os concorrentes mudarem (a data aparece na página).
- ~~Textos do site atual a decidir~~ (resolvido em 02/12/2026, a pedido do dono: os textos do site, dos guias, do blog e da central foram alinhados ao app — exclusão definitiva, só mensal, SMS fora dos planos, login no app, sem IA e o documento pessoal sem leitura; 67 arquivos na Hostinger, cópia antes em `~/backups-site/`). Texto antigo: `resources/site/content.php` e o artigo **Forma de autenticação** dizem que o ODSign
  confere a foto do documento pessoal, o que não acontece desde 16/11/2026 (a tela segue igual de propósito, por decisão
  de produto); e o site cita o convite e o código por SMS, com a cota de SMS zerada em todos os planos à venda.
- Lacuna de produto (parceiros contadores): um usuário pertence a uma conta só, então o contador não alterna entre as
  contas dos clientes que indicou.
- VPS: os agentes do host foram reinstalados na publicação (cópias em `/usr/local/lib/odsign`; mudou um
  `scripts/*-agent.sh`, rode o instalador dele de novo). Falta levar `/root/odsign-arquivo` (engenharia reversa, vídeos,
  pacote da identidade visual e rodadas do hillclimb) ao Drive.

### Dívida técnica (depois da divulgação, anotada em 18/11/2026)

- Dividir os maiores arquivos: `WhatsAppChat.php`, `Prepare.vue` (998 linhas) e `Signing/Show.vue` (935); unir as
  duplicações (busca global, câmera da assinatura, cota de SMS e WhatsApp).
- Migrations que importam código do app (`2026_11_11_170000` com `WhatsAppActions`, `2026_11_12_100000` e
  `2026_11_12_200000` com `Phone`, `2026_11_17_110000` com `TaxId`): ao mudar essas classes, copie os valores usados para
  dentro da migration, como foi feito com a `2026_11_10_211000` (catálogo de lançamento) em 18/11/2026.
- Testes de navegador (Playwright) do cadastro com origem e da assinatura, além dos de feature.

### Pendências conhecidas

- Apps do iPhone e do Android depois da exclusão definitiva (02/12/2026): os dois apps já usam **Excluir** e **Excluir lidas** nas notificações (ação `delete`, com a confirmação antes), sem Arquivar nem a aba Arquivadas (03/12/2026). Builds novos (1.2.0: iPhone build 126 e Android versão 3) publicados nas duas lojas (conferido em 07/12/2026); depois que os antigos saírem de uso, tirar `archive`/`unarchive`/`archived` da API (`NotificationCenter`) e das fixtures do núcleo do iOS (o Android lê as mesmas).

- Aplicativos conectados (OAuth 2.0, 16/11/2026, `docs/integracoes/oauth.md`): publicado (tabelas `oauth_*` e um aplicativo cadastrado na produção, conferido em 18/11/2026). Falta: (1) as capturas da tela de consentimento e da aba Aplicativos conectados na central de ajuda; (2) fora desta entrega: tela de cadastro de aplicativos no Superadmin (hoje só o comando), `Idempotency-Key`, ambiente de testes e escopos para contatos e webhooks (`docs/estrategia-concorrencia.md` §2.5); (4) o limitador `api` é por IP para o token pessoal e o do aparelho, porque o `throttle` roda antes do `auth.token`: decidir se o pessoal também passa a ser por usuário.
- Documentos legais 2.8 (14/11/2026): faltam a revisão jurídica e incluir a versão no e-mail aos administradores sobre os documentos legais (pendente desde a 2.1), porque a cópia automática do CPF ou CNPJ para a agenda não se desliga e o cliente, como controlador, precisa saber para informar quem assina (item 2.4 do Acordo). Ainda desatualizados: o artigo **Proteção de dados e LGPD** da central (a tabela não tem o CPF ou CNPJ nem a selfie) e a frase "só para viabilizar a assinatura" do termo de assinatura (`resources/js/Pages/Signing/Show.vue`), que não cobre a cópia do CPF ou CNPJ para a agenda.
- App do iPhone (14/11/2026): (1) compilação e testes no macOS já verdes no GitHub Actions (trilha `testes`, disparo manual; cada rodada leva ~10 min); (2) conta Apple Developer de organização (a empresa que opera o ODSign, com D-U-N-S): aprovada (equipe Orvya Digital Ltda, Team ID `X23B5MZ5FB`); em 27/11/2026, Bundle ID `br.com.odsign.app` registrado (Push Notifications e Associated Domains) e o app "ODSign: Assinatura Eletrônica" criado no App Store Connect (Apple ID 6840188723, SKU `odsign-ios`); chave da API própria do ODSign `odsign-testflight` (ID `G22KN4K5AA`, o `.p8` em `ios/signing/`; nunca a chave `orvya-api` da mesma equipe; a `odsign-ci`, `BGJWU28T6B`, ficou sem o `.p8` e deve ser revogada), certificado Apple Distribution (até 27/11/2027), perfil "ODSign App Store" e os secrets do GitHub gravados por `php ios/scripts/asc.php`, e o build 105 no TestFlight em 27/11/2026 (processado pela Apple; o envio só passou com `TARGETED_DEVICE_FAMILY: "1"` no alvo do `ios/project.yml`, branch `ios/so-iphone`); chave do push "ODSign Push" (`6M4N5TMMVA`, só produção, restrita ao `br.com.odsign.app`) no `.env` com o `IOS_TEAM_ID` em 27/11/2026 (aceita pela Apple; o apple-app-site-association já sai com o Team ID); no mesmo dia o login do app passou a aceitar o Superadmin com conta (antes voltava com `erro=conta`); (3) **revisão da Apple, regra 3.1.1**: a 3.1.3(f) não cobre mais assinatura eletrônica; o app vai sem compra nem plano pela 3.1.3(c) e, se recusado, o plano B (compra no app pelo StoreKit ou link para o site com a compra no app ao lado, regra do Brasil) é decisão de produto; (4) documentos legais 2.7 (14/11/2026) com o app para iPhone (dados do aparelho, câmera, fotos, arquivos e contatos só quando escolhidos, biometria que não sai do iPhone, exclusão pelo app) e a Apple como suboperadora das notificações a partir de 14/12/2026 (até lá o push leva só o tipo do aviso, `LegalInfo::appleSubprocessor`); faltam a revisão jurídica e o e-mail aos administradores sobre a versão (decisão sua, como nas 2.1 a 2.6); (5) confirmar que o push dos avisos de envelopes segue a regra de "nada novo pelo celular" (é o mesmo aviso do sino, no app instalado pela pessoa); (6) web: o ícone `Trash2` do aviso de exclusão já está no `NotificationItem.vue`, mas só aparece depois do próximo `npm run build` (não publiquei o build para não levar junto mudanças de outras sessões); faltam a tela da integração Apple (push) no Superadmin e Aparelhos conectados em Meu perfil; (7) conta de demonstração para a revisão: `php artisan ios:review-account` (14/11/2026; rodar de novo antes de cada envio; ver `ios/metadata/revisao.md`), o endereço `revisao-apple@odsign.com.br` já recebe e-mail na Hostinger (conferido em 14/11/2026). (8) **Enviado para a revisão da Apple em 28/11/2026** (versão 1.0.0, build 105, nome na loja "ODSign", grátis e só no Brasil, sem Mac nem Apple Vision Pro, lançamento manual): depois da aprovação, liberar a versão no App Store Connect, pôr `IOS_APP_STORE_ID=6840188723` no `.env` e atualizar a central de ajuda; a senha da conta de demonstração foi trocada no mesmo dia (`ios/signing/revisao-apple.txt`). (9) 1.0.0 e 1.1.0 à venda; 1.2.0 (build 126) enviada para a revisão em 04/12/2026 pela API do App Store Connect (chave `G22KN4K5AA`) e à venda (conferido em 07/12/2026). (10) 1.3.0 (Liquid Glass, build 128) à venda (conferido em 07/12/2026). (11) 1.3.1 (build 130) enviada para a revisão em 08/12/2026 pelo Codemagic (`ios-preparar` e `ios-revisao`); depois da aprovação, liberar a versão no App Store Connect (lançamento manual).
- Login com Google e código por SMS (13/11/2026; o endereço próprio `secure.odsign.com.br` saiu em 26/11/2026 e o login fica no app): (1) **Google**: credenciais cadastradas e integração ligada em 13/11/2026 às 19:10 (teste do Superadmin aceito pelo Google; endereço de retorno aceito na autorização; botão no login conferido no Chromium). Falta conferir no Google Cloud que o público está **Em produção** (em Teste, só os usuários de teste entram) e a verificação da marca, e fazer a primeira entrada real com uma conta Google de um usuário que não seja Superadmin (o Superadmin é recusado de propósito). O cadastro público está desligado em produção: e-mail sem conta é recusado, sem criar conta. (2) A captura `login` da central de ajuda segue com a tela antiga (o botão Receber código por SMS ainda não aparece nela). (4) Próximos passos de segurança fora deste plano: CSP no app, aviso de novo acesso e sessões ativas (o segundo fator saiu em 03/12/2026: `docs/estrategia-login.md`, seção 11; falta a tela do código nos apps do iPhone e do Android, que hoje mostram a mensagem do servidor pedindo para atualizar). (5) ~~E-mail com maiúsculas~~ (resolvido em 02/12/2026: o e-mail de login, o pedido de troca e o do cadastro são gravados em minúsculas e sem espaços, o login e a nova senha procuram assim por `App\Auth\EmailUserProvider`, e a migração `2026_12_02_180000_lowercase_user_emails` passou os existentes; na produção não havia nenhum com maiúscula).
- Identidade visual v2 (12/11/2026): (1) os cabeçalhos dos modelos do WhatsApp (`public/whatsapp/*.png`) foram regerados em 19/11/2026 com a fonte do sistema (vão em mensagens reais; a amostra guardada pela Meta na aprovação segue a antiga). (2) As capturas da central de ajuda e do site mostram os componentes e as fontes antigos: refazer com `scripts/docs-screenshots/run.sh`. (3) A trilha não tem número fixo de páginas: com o histórico longo (as descrições reais são maiores que as do modelo) a certificação passa para a página seguinte, sempre inteira. (4) O DomPDF não aplica algarismos tabulares (OpenType): na trilha os números saem proporcionais. (5) O selo, o carimbo do tempo e o evento "trilha gerada" do modelo não entram na trilha porque acontecem depois dela (aparecem no comprovante). (6) Marca ICP-Brasil: segue dependendo do aval do jurídico/ITI, como na nota abaixo.
- Marca ICP-Brasil (11/11/2026): a opção de Superadmin › Integrações › Selo ICP-Brasil foi ligada em produção em 11/11/2026, por decisão da operadora. O uso da marca exige autorização expressa do ITI (Resolução CG ICP-Brasil nº 82/2010, art. 4º, § 2º), que fica com a operadora. Os PDFs concluídos com a opção ligada mantêm a logo (o arquivo é assinado e tem o SHA-256 fixado); desligar só muda os gerados depois, que voltam a mostrar o símbolo do ODSign, com o mesmo texto "assinado digitalmente com certificado ICP-Brasil". A assinatura do documento na conclusão não tem nova tentativa (o SHA-256 fica fixo): acompanhar o aviso "Documento assinado concluído sem a assinatura ICP-Brasil da operadora." no log.
- Fotos do documento pessoal na trilha (11/11/2026): seguindo o PDF de referência da Clicksign, elas vão na página Anexos do documento assinado, que todas as partes recebem. Antes ficavam só com o remetente; a política de privacidade foi ajustada, mas o texto jurídico precisa de revisão.
- Envelopes concluídos antes da trilha: o "Documento assinado" junta o documento final e o comprovante num PDF (sem prova emitida) ou entrega só o documento final (com carimbo ou selo, que mudariam se os arquivos fossem juntados); o resto fica no ZIP.
- Token por SMS/WhatsApp só aparece como disponível com a ação "Código do signatário" pronta e com cota no plano. SMS: ligada em produção em 11/11/2026 (texto padrão, 110 caracteres; cota da conta da operação 1000/mês). WhatsApp: a ação segue sem modelo aprovado e o plano da conta tem cota 0 de WhatsApp (Superadmin › WhatsApp e Superadmin › Planos).
- Rascunhos e modelos com "Exigir código pelo WhatsApp/SMS para abrir" viram "Token" quando abertos e salvos em Preparar (sem conversão em massa); envelopes já enviados mantêm o código para abrir.
- Central de ajuda: as capturas do editor de campos saíram dos artigos e do roteiro (18/11/2026, com a `assinatura-consentimento` refeita); faltam capturas novas da forma de autenticação e da captura do documento.
- A selfie com documento é conferida na requisição: rosto e documento em 1 a 1,5 s por foto (22/12/2026; não ligar o JIT do OPcache para ganhar tempo: com ele, o PHP 8.5 erra o QR Code do comprovante e nenhum envelope conclui) e, quando o Tesseract está instalado, mais o OCR (~1 a 2 s no servidor embutido do PHP com 4 workers): com muitos signatários ao mesmo tempo, considerar fila ou PHP-FPM. O documento pessoal não roda OCR desde 16/11/2026 (desde 02/12/2026, só a conferência mínima de luz, forma de documento e nitidez, ~150 ms por foto, só GD).
- Documento pessoal (revisão de 12/11/2026, `docs/modulos/auth-document.md`): (1) as fotos de quem recusou e as de envelopes anulados ou expirados continuam guardadas e visíveis ao remetente e aos administradores; apagá-las quando o processo termina sem assinatura é decisão de produto e jurídica (necessidade, LGPD art. 6º, III; entra no RIPD citado abaixo). (2) Antes desta revisão, retirar um destinatário numa correção apagava só o registro da foto: os arquivos cifrados desses casos continuam no armazenamento, sem dono (localizar comparando `envelopes/*/*/identity/` com `identity_documents.path` e apagar os que sobram). (3) A captura `assinatura-documento-pessoal` da central de ajuda é anterior à troca da dica "a foto sai sozinha" pela de tocar em "Tirar a foto": refazer com `scripts/docs-screenshots`.
- Conferência mínima do documento pessoal (02/12/2026, `docs/modulos/auth-document.md`): os limites foram calibrados com documentos fictícios do conjunto BID e conferidos, antes de publicar, nas 38 fotos reais aceitas desde 16/11/2026 (as 34 de documento passam, as 4 que não eram voltam; detalhes no módulo). Acompanhar as linhas "Documento pessoal recusado na assinatura." do log (motivo e medidas, sem imagem): recusas por `blur` ou `no_document` de documentos de verdade pedem afrouxar `BLUR_MAX`/`BLUR_MAX_RELAXED` ou o critério da forma em `IdDocumentService`. A câmera com a rajada e a moldura nova ainda não foi testada num celular de verdade.
- Planos (`docs/estrategia-comercial.md`, "Catálogo na produção"): em produção, conferido em 22/12/2026, Starter (grátis por 1 ano, só no cadastro, 5 envelopes por mês), Team (20, R$ 23,80), Business (60, R$ 59,51), Corporate (120, R$ 141,67) e Enterprise (300, R$ 226,19), só mensais e com 16% de desconto (R$ 19,99, R$ 49,99, R$ 119,00 e R$ 190,00), com usuários, WhatsApp e SMS sem limite em todos; lembretes, Word → PDF e pastas em todos os planos e modelos desde o Team. Com o dono: confirmar os limites de WhatsApp e SMS do Starter (a decisão de 02/12/2026 era de 30 mensagens de WhatsApp). Os nomes de lançamento (Rubrica, Firma, Selo e Chancela) e os anuais saíram de venda. A migration `2026_11_23_120000_expand_plan_catalog` aplicou o catálogo na produção em 23/11/2026 e leva o de 18/11 a ele nas instalações novas; o `PlanCatalogSeeder` repete esse catálogo e um `db:seed` na produção não cria nem muda nada. Armazenamento é ilimitado. Falta: (1) pacote de envelopes extras; (2) o build do Vite com a grade de cinco cartões em Plano e cobrança (até lá, o Enterprise fica sozinho numa segunda linha nas telas largas); (3) no site e na central de ajuda (fora deste repositório), conferir os cartões com cinco planos e o artigo "Planos disponíveis", que cita lembretes e pastas como exemplos do que muda de um plano para outro.
- SMS (10/11/2026): cota de SMS do catálogo de lançamento aplicada (Firma 10, Selo 50, Chancela 150, Rubrica 0; no catálogo à venda de 18/11/2026, 0 em todos); o plano Interno ficou com SMS em 0 (padrão da coluna, sem alteração comercial): libere em Superadmin › Planos se a equipe for usar a forma de envio SMS. O cadastro público, os lembretes de cobrança e a forma de envio SMS dependem da SMS Mais pronta e das ações ligadas em Superadmin › SMS › Mensagens (a Comtele saiu em 04/12/2026).
- Cadastro sem celular (07/12/2026, `docs/modulos/cadastro-publico.md`): publicar as versões novas dos apps (as publicadas ainda mostram o campo, que é ignorado, e pedem o código também no Google e na Apple, agora por e-mail); rever, fora daqui, o site e os Termos de uso (4.1) onde citam o celular no cadastro (a Política 2.14 e a central de ajuda foram corrigidas em 08/12/2026); e excluir na Meta o modelo `confirmacao_cadastro`.
- Chat e assistente do atendimento no Libredesk (11/12/2026, `docs/integracoes/atendimento.md`), ligado depois da publicação
  dos textos 2.17, que registram o fim do chat e do assistente. Falta, com o dono: (1) textos legais novos com o chat, o
  assistente (Anthropic no atendimento), a consulta e as ações na conta e o cookie do widget; até lá, o chat fica no ar
  por decisão do dono (risco aceito em 11/12/2026); (2) ferramentas de envelope fechadas
  (`--envelopes-from=nunca`) até um aviso novo de 30 dias; (3) o chat nos apps do iPhone e do Android (hoje só no app web,
  no site e na central); (4) pôr agentes na equipe Suporte ODSign do Libredesk se outras pessoas forem atender.
- Fim do atendimento pelo WhatsApp e do chat no app (11/12/2026), com a central de ajuda no Libredesk deste servidor (`docs/site-e-ajuda.md`). Política de privacidade e Acordo 2.17 publicados e chat retirado do site em 11/12/2026. Falta, com o dono: (3) tirar o número do WhatsApp do sistema de atendimento da equipe, se ainda estiver ligado lá; (4) rever os artigos da central contra o app atual (vieram da central do site, revisados até 08/12/2026).
- Assinatura pelo WhatsApp com a foto do documento (12/12/2026, `docs/integracoes/whatsapp.md`): a foto do documento (uma só desde 12/12/2026, o lado com a foto) passa pela Meta (câmera do WhatsApp e armazenamento temporário dela, até 20 dias) antes de chegarem ao ODSign. A Política e o Acordo 2.17 citam a Meta na assinatura pelo WhatsApp, mas não as fotos do documento: o dono precisa rever o texto (dado novo tratado pelo suboperador). O Flow `odsign_confirmar_documento_foto` (1 foto, 12/12/2026) substitui o `odsign_confirmar_documento` (frente e verso); falta conferir com celular de verdade a foto, a recusa da foto escura e a trilha.
- Carimbo do tempo (07/12/2026, `docs/integracoes/freetsa.md`): incluir a DigiCert na cláusula do carimbo dos Termos de uso (9.2), no site, com a revisão do dono (a Política e o Acordo 2.14, de 08/12/2026, já a citam).
- SMS pelo Firebase (04/12/2026, `docs/integracoes/sms.md`): Firebase ligado como principal dos códigos do site, com a SMS Mais de reserva; duas etapas conferida com celular de verdade e a chave da API Web restrita aos referenciadores do app. A Política e o Acordo 2.14 (08/12/2026, `docs/legal/textos-2.14.md`) citam o Google; no token do signatário, ele vale como suboperador a partir de 07/01/2027. até lá, o token sai só pela SMS Mais (`LegalInfo::googleSmsSubprocessor`). Falta: (1) conferir com celular a confirmação do celular e, depois dessa data, o token do signatário pelo Firebase; (2) conferir com celular os SMS de código da SMS Mais sem a linha `@endereço #código` (08/12/2026); (3) conferir a URL do webhook de entrega no painel da SMS Mais (último aviso em 12/11/2026).
- Revisões de IA e OpenAI saíram em 01/12/2026. Feito na VPS no mesmo dia: o agente de verificações do host desinstalado (`odsign-checks.path`/`.service` e a cópia em `/usr/local/lib/odsign`), os restos em `storage` (`app/review`, `app/reviews`, `codex-accounts`, `codex-bin`) apagados e a migração `2026_12_01_120000_remove_ai_modules` aplicada (com backup local antes).
- WhatsApp, código do signatário (decisão de produto pendente): se a ação "Código para abrir o documento" deixar de estar pronta depois do envio (modelo pausado/desativado pela Meta, ação desligada, integração desconectada), o signatário de um envelope com "Exigir código pelo WhatsApp" não consegue abrir o documento até o Superadmin corrigir. Hoje a segurança prevalece (o código não é dispensado sozinho); avaliar um aviso ao remetente ou a opção de dispensar o código por envelope.
- API e documentos legais (11/11/2026): contrato OpenAPI 3.1 gerado do código (`OpenApiSpec`, `php artisan api:spec`), referência interativa com console em `docs.odsign.com.br/api`, guias novos em `resources/docs/integracoes` e erros da API em português (403/404/405/429). Termos de uso, Política de privacidade e o novo Acordo de tratamento de dados (`/tratamento-de-dados`) reescritos (versão 2.0, `LegalInfo`); `/termos` redireciona para `/termos-de-uso` (o link do cadastro e dos e-mails apontava para uma página inexistente). **Decisões a confirmar** antes de divulgar: encarregado (DPO) com nome e e-mail (`LEGAL_DPO_NAME`, `LEGAL_DPO_EMAIL`; a razão social, o CNPJ e o endereço da sede foram gravados no `.env` da produção em 03/12/2026, conferidos no certificado do selo e na conta do Asaas), localização do servidor e do e-mail na Hostinger (os textos dizem Brasil: a VPS responde a São Paulo em ~15 ms; confirme no painel), prazos assumidos nos textos (30 dias para exportar após o encerramento, eliminação em até 90 dias, eliminação definitiva a pedido em até 15 dias, aviso de incidente ao cliente em até 48 h, 90 dias de convivência entre versões da API, 30 dias de aviso para mudanças relevantes) e o teto de responsabilidade (12 meses de pagamentos). Validar com o jurídico.
- Lacunas encontradas na revisão (fora do escopo desta entrega): ~~o app não tem exclusão definitiva de envelopes pelo cliente~~ (resolvido em 02/12/2026: Excluir apaga de vez, `docs/modulos/envelopes-send.md`); ~~o cadastro não registra a versão dos Termos aceita (data, IP)~~ (resolvido em 22/12/2026, `docs/modulos/cadastro-publico.md`; falta o Orvya mostrar os Termos do ODSign no cadastro dele e mandar `terms_version`, `docs/integracoes/oauth.md`); ~~o Caddy não grava log de acesso~~ (resolvido em 03/12/2026: registros de acesso com IP, porta, rota e usuário por 200 dias, `RecordAccess`, `docs/instalacao.md`); as mensagens de validação de formato da API vêm em inglês (não há `lang/pt_BR/validation.php`); não há ambiente de testes (sandbox) nem chave de idempotência na API; não há assinatura incorporada (URL de assinatura de uso único para o sistema do cliente).
- Conformidade apontada pelo benchmark jurídico de 11/11/2026 (a confirmar com o jurídico): formalizar as cláusulas-padrão da ANPD (Res. CD/ANPD 19/2024, obrigatórias desde 23/08/2025) com a Meta e o provedor de e-mail, ou registrar outra hipótese do art. 33; nomear o encarregado por ato formal, com substituto (Res. 18/2024); ~~guardar a porta lógica de origem nos registros de acesso~~ (resolvido em 03/12/2026: `X-ODSign-Client-Port` do nginx do host, repassado pelo WAF, `docs/instalacao.md`); oferecer o arrependimento de 7 dias pela mesma ferramenta da contratação (Decreto 7.962/2013, art. 5º: hoje é pelo Fale conosco); fazer o relatório de impacto (RIPD) da autenticação por documento pessoal (fotos podem exibir digital e dados de saúde); a ANPD virou Agência Nacional de Proteção de Dados (Lei 15.352/2026).
- Webhooks de saída (revisados em 10/11/2026 e 12/11/2026 19:47, `docs/integracoes/webhooks.md`; desde 12/11 as entregas seguem a funcionalidade `webhooks` da conta/plano): sem rotação de segredo (perdeu o segredo → excluir e recriar); falta testar a entrega contra um receptor externo real (os testes usam HTTP e DNS simulados).
- Não implementados nesta fase: atribuir/delegar a outra pessoa, campos de anexo/aprovar/recusar/rádio, comentários, PowerForms, assinatura presencial guiada (o papel existe, mas sem fluxo de anfitrião), i18n além de pt-BR, rotação de página no editor, atualização de código pelo painel (git pull) — a troca de versão com redeploy dos containers já existe (Painel > Sistema > Alterar versão). O envio em massa por planilha existe desde 15/11/2026.
- Pastas (anotado na revisão do módulo `bulk_actions` em 16/11/2026, `docs/modulos/bulk-actions.md`): as pastas são pessoais, mas cada envelope tem uma só (`envelopes.folder_id`); um administrador que move o envelope de um colega para a própria pasta o tira da pasta do colega. Decidir (produto) entre pasta por pessoa (tabela de ligação) ou limitar o mover aos envelopes que a pessoa enviou.
- Rótulos de acessibilidade: alguns inputs do formulário de destinatários não têm `id` vinculado ao `label`.
- App do Android (30/11/2026, `docs/modulos/app-android.md`): código, testes (núcleo, estado do app e telas pelo Robolectric) e o APK e o AAB assinados saem aqui no Linux; a chave de upload está em `android/signing/` (fora do git; guardar uma cópia num cofre de senhas). Versão 1.2.1 (versão 4: cadastro sem celular e duas etapas só pelo app autenticador) publicada em 07/12/2026, com a descrição nova de `android/metadata/pt-BR/textos.md`. Enviado em 30/11/2026 para a análise do Google pela conta Orvya Digital (Produção, Brasil; detalhes no módulo). Falta: (1) acompanhar a análise no Play Console; (2) Política de privacidade com a seção do app Android (hoje a 2.7 fala só do iPhone) e, se o push for ligado, o Google como suboperador das notificações; revisão do encarregado (DPO) do formulário de segurança dos dados (`android/metadata/seguranca-dos-dados.md`); (3) depois da primeira versão, `ANDROID_CERT_SHA256` no `.env` (assinatura de apps da Play e a chave de upload) para os App Links; (4) push: projeto do Firebase **ODSign** (`odsign-76992`) criado em 30/11/2026 com o app `br.com.odsign.app`; a conta de serviço está em `storage/app/private/fcm-service-account.json` (`FCM_SERVICE_ACCOUNT_PATH`, aceita pelo Google) e o build já sai com o push (`php artisan android:firebase-config`). A chave passou pelo chat ao ser enviada: gerar outra no Firebase (Contas de serviço), trocar o arquivo, `php artisan queue:restart` e excluir a antiga. Falta a tela da integração no Superadmin (a do APNs também não existe); (5) testar num aparelho de verdade (o VPS não tem emulador: login pela guia do navegador, digitalização, biometria, notificações e App Links).
- Fontes/ícones: DM Sans (OFL) servida pelo próprio app, a única família desde 18/11/2026 (WOFF2 variável no app, site, ajuda e e-mails; TTF estáticos na trilha em PDF, na TCPDF e no app do iPhone, que precisa de um build novo para levá-la); fontes cursivas OFL só na assinatura digitada; ícones Bootstrap Icons (MIT) no app, site, ajuda, e-mails, PDFs e iPhone desde 19/11/2026 (o iPhone também precisa de um build novo para levá-los) — ver `docs/design-system.md` e `resources/fonts/README.md`.
