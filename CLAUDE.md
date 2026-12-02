# ODSign — notas para agentes

Assinatura eletrônica: app (`app.`, com o login), verificação pública (`verificar.`, `routes/verify.php`), links
curtos (`ods.li`) e os apps do iPhone (`ios/`) e do Android (`android/`). Roda na VPS (Docker Compose e PostgreSQL 19) ou na hospedagem compartilhada da Hostinger
(`HOSTING=shared`, instância em `odsign.io`). O site (`odsign.com.br`) e a central de ajuda (`docs.`) ficam fora deste
repositório, na Hostinger, e só consomem a API pública (`/api/public/site*`, `/api/openapi.*`). Aqui fica só o essencial; os detalhes estão nos documentos do índice no fim.
Ao mudar uma regra, atualize esta linha e o documento do assunto no mesmo commit.

## Stack e portões
- Laravel 13 (PHP 8.5), Inertia 3, Vue 3 + TS, Tailwind 4. pdf.js sempre pela build `pdfjs-dist/legacy` (a moderna quebra no Safari/iOS); FPDI + TCPDF 6 (fixo em ^6) + qpdf nos PDFs; DomPDF na trilha e no comprovante. Design system do preset shadcn-vue `a3yk6PkB` (Luma, Reka UI, 01/12/2026) no app, Superadmin, assinatura e páginas públicas: cores e formas por `resources/css/preset.css` (primary = ultramar do logotipo, 02/12/2026), componentes do shadcn-vue só como base dos `Ui*` (`docs/design-system.md`).
- Antes de concluir: `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vendor/bin/pint --test` (o CI `.github/workflows/web.yml` roda os mesmos a cada push). Mudou a API v1: `php artisan api:spec`. Mudou a API do app: fixtures do núcleo do iOS (o do Android lê as mesmas). Mudou o app Android: `android/scripts/docker-gradle.sh :core:test :app:testDebugUnitTest` (tudo no Linux, sem GitHub Actions).
- Ajuste de design ao vivo (HMR) no app e no Superadmin, só para quem entra como superadmin e com o resto em produção: `docker compose --profile hmr up -d vite` (`SuperadminViteDevServer`, cookie `ods_hmr` com a `HMR_KEY` conferido pelo Caddy); nunca `public/hot`; para os clientes, `npm run build` (`docs/instalacao.md`).

## Regras que não se quebram
- Multi-tenant: `BelongsToAccount` + `App\Support\Tenant`; `SetTenant` roda antes do route model binding; as rotas públicas de assinatura limpam o tenant em `SigningService::resolve()`.
- Funcionalidades por `feature('chave')`/`useFeature()` (usuário > conta > plano > global). Fora do plano: cadeado com o plano mais barato que tem, nunca escondido. As de base (`FeatureManager::BASE`) valem em todo plano.
- Recurso ou integração externa nova nasce desligada; credenciais lidas na hora das integrações do Superadmin, nunca no código nem em log; chamada externa num serviço próprio e na fila; falha nunca interrompe cadastro, envio, assinatura ou pagamento.
- Excluir é definitivo (02/12/2026): sem lixeira, soft delete, Restaurar, Desfazer nem Arquivar; sempre com confirmação e por `App\Services\Erasure` (envelope com os arquivos; usuário passa os envelopes a quem excluiu; conta cancela o Asaas); o envio excluído segue contando no limite do mês (`EnvelopeQuota`). Glossário: Excluir (nunca Eliminar), Situação (nunca Estado), Duplicar, Código, Comprovante.
- Simplicidade (15/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas.
- E-mail só pelo `Notifier` (um layout); SMS só por `SmsService`, WhatsApp só por `WhatsAppService`, celular sempre por `App\Support\Phone`. Nenhum aviso novo pelo celular sem decisão de produto; nunca oferta por WhatsApp ou SMS a quem só assina.
- Visual: aplicativo e Superadmin usam o mesmo layout inset do Sidebar do Luma (menu lateral na altura toda, cabeçalho no painel do conteúdo; 01/12/2026), menu lateral com ícones alinhados, abas de página na trilha em pílula do Luma (`UiPageTabs`, 01/12/2026) acima do painel branco da lista (`UiFilterBar`, `UiDataTable`/`UiListPanel`; sublinhadas, `UiTabs`, só em janela, menu e painel lateral), páginas na largura do Início (22/11/2026) e campos com rótulos uniformes, borda de foco e halo contínuo (o mesmo foco nas páginas públicas `.ods-auth`, 23/11/2026), filtros e tabelas com ações em lote no rodapé, linhas de lista, tabela e menu com o raio das linhas das notificações (`--ui-radius-row`, `rounded-row`, 02/12/2026), com tema e escala de texto por navegador (`WorkspaceLayout.vue`, `resources/css/workspace.css`, `docs/design-system.md`). Só as cores do preset shadcn-vue, pelos nomes de `resources/css/tokens.css` ligados a ele em `resources/css/preset.css` (01/12/2026; e-mails e PDFs com a paleta de `tokens.json`; nada de hex solto), Inter (27/11/2026, licença OFL; Inter no texto e Inter Display nos títulos) servida pelo próprio app, com métricas verticais fixas que centram o texto nos botões (`resources/css/fonts.css`, `resources/fonts`), no app, Superadmin, assinatura e páginas públicas, nos e-mails (com a Arial de reserva) e em tudo o que o ODSign gera em PDF (DomPDF e TCPDF por `App\Services\Pdf\PdfFont`; as fontes do arquivo enviado nunca mudam) e nas imagens geradas, sem Amazon Ember nem Roboto; fonte do sistema com Dynamic Type no iPhone e Inter em sp no Android; manuscritas só na assinatura digitada), ícones de `@/icons` na escala `IconSize`: Lucide nas telas web (01/12/2026; marcas no Bootstrap Icons) e Bootstrap Icons nos e-mails, PDFs e apps, em contorno; foco, cursor e tooltips já definidos (sem `focus:`, `cursor-pointer` nem `title`); tudo cabe em 390 px. Marca sempre **ODSign**, com os logotipos de `public/brand`.
- Senha mínima 6. Trocar o e-mail de login ou o celular confirmado pede a senha atual e nunca vale no "acessar como"; o e-mail novo só vale pelo link (`EmailChanges`).
- Login só no app (sem o `secure.`, 26/11/2026): toda entrada por `LoginHandoffs::complete` (nunca `Auth::login`); nos apps do celular, pelas telas deles e `DeviceSessions::open` (30/11/2026, `docs/modulos/app-login.md`); o Superadmin também entra com o Google e a Apple (01/12/2026), sem o código por SMS; para outro host, `<a>` ou `UiButton external` (nunca `<Link>`); nunca `SESSION_DOMAIN` compartilhado.
- API v1: contrato só em `App\Services\Docs\OpenApiSpec`; erros em português, sem nomes internos.
- Documento pessoal (02/12/2026): câmera só pela página (`idCapture.ts`, nunca `<input type="file">`); o servidor confere só o mínimo, sem ler o documento: foto escura, sem a forma de um documento ou borrada volta, com limites tolerantes (`IdDocumentService`; o de desfoque afrouxa depois de 2 recusas do lado); a tela, a moldura e as mensagens não mudam sem nova decisão.
- Provas: participantes nunca assinam com ICP-Brasil; a marca ICP-Brasil só com a opção `icp_brand` (autorização do ITI); PFX e senha só pelo `SealVault`. A selfie não é vendida como biometria.
- Planos, preços e limites só pelo Superadmin › Planos; o plano Interno nunca é alterado; testes de plano usam `Tests\Concerns\TestPlans`.
- Textos legais ficam no site (fora deste repositório; os dados do prestador vêm de `App\Support\LegalInfo` pela API pública) e só vão ao ar com a revisão do dono; dado novo do cadastro ou da origem pede Política de privacidade nova.
- Origem da visita só pela URL (`SignupOrigin`), sem cookie nem armazenamento no navegador; somas do site (pela API pública, com a chave do site) sem IP, navegador nem pessoa (`SiteMetrics`); marcos do funil só por `ConversionTracker::safely`.
- ODSign e Orvya (01/12/2026): produtos independentes da mesma empresa, a Orvya Digital, sem regra de separação entre eles; podem dividir servidor, infraestrutura e contas (Google Ads, Google Play, Codemagic). A marca continua só **ODSign**. Dados da pessoa jurídica só pelo `LegalInfo` (`docs/identidade-visual/README.md`).
- O app leva `X-Robots-Tag: noindex` fora de `AppHeaders::INDEXABLE`. Site e central de ajuda: nada deles volta para este repositório; o contrato com eles é só a API pública (`PublicSiteController`, chave `SITE_API_KEY`); da central, o app só monta os links (`App\Services\Help\HelpCenter::url`).
- Em placeholders de templates Vue, nada de `//` literal (quebra o vue-tsc). Data pura ("aaaa-mm-dd") por `Dates::date`.
- Hospedagem compartilhada (18/11/2026, `docs/hostinger.md`): nada que dependa de processo permanente, Docker ou root
  sem o par do `HOSTING=shared` (filas, agendador e agentes pelo cron do agendador); binário externo por caminho no
  `.env` (`Hosting::binary`) e o PHP de linha de comando por `Hosting::php()`, nunca `'php'` solto num `Process`.

- Sem IA no produto (01/12/2026): saíram as Revisões de IA, as integrações OpenAI, Anthropic, Google Ads, Meta e Microsoft Ads, o chat do app (painel Ajuda), o chat do site e o assistente de IA do atendimento. O Atendimento é só o WhatsApp com a equipe e as respostas automáticas; o commit e o push da troca de versão são feitos no servidor (`docs/superadmin.md`, migração `2026_12_01_120000_remove_ai_modules`).

- Produção (01/12/2026) no servidor da Orvya Digital (`179.198.98.94`): o nginx do host termina o TLS de `app.odsign.com.br` e `verificar.odsign.com.br` (`docker/nginx/odsign-app.conf`, certbot) e encaminha ao WAF em `127.0.0.1:8090`; o Caddy fica desligado (profile `caddy`) e nada do ODSign mexe no nginx, no firewall ou nos containers do Orvya. O aplicativo verifica uploads pelo socket local do ClamAV. Operação, alertas e recuperação em `docs/instalacao.md` e `docs/backup.md`.

## Decisões de produto
| Data | Decisão | Onde |
|---|---|---|
| 11/11/2026 | Relacionamento pelo WhatsApp com usuários da plataforma | `docs/estrategia-whatsapp.md` |
| 13/11/2026 | Login em `secure.odsign.com.br`; Starter como plano gratuito de entrada; cancelar o plano e desfazer | `docs/estrategia-login.md`, `docs/modulos/contratacao-online.md` |
| 14/11/2026 | Contatos da conta; cupons; app do iPhone; origem do cadastro pela URL; funcionalidades de base | `docs/modulos/contacts.md`, `docs/modulos/contratacao-online.md`, `docs/estrategia-app-ios.md`, `docs/site-e-ajuda.md` |
| 15/11/2026 | Simplicidade; papel, testemunha, rubrica, documentos pedidos, correção com assinaturas e envio em massa | `docs/design-system.md`, `docs/modulos/envelopes-send.md` |
| 16/11/2026 | Documento pessoal sem reconhecimento; marketing pelo WhatsApp menos para quem pediu para parar; aplicativos conectados (OAuth) | `docs/modulos/auth-document.md`, `docs/estrategia-whatsapp.md`, `docs/integracoes/oauth.md` |
| 17/11/2026 | Convite e "criar senha" por link; nome do documento assinado; menu lateral curto | `docs/design-system.md`, `docs/estrategia-login.md`, `docs/modulos/provas-do-envelope.md` |
| 18/11/2026 | Revisões de IA num lugar só; catálogo à venda (Starter, Team, Business, Corporate); alinhamento para a divulgação; ícones Hugeicons no lugar dos Material Symbols; produção na hospedagem compartilhada da Hostinger (`app.odsign.com.br`); menu do Superadmin com o Dashboard (a antiga aba Configurações › Sistema), sem Hoje, WhatsApp e SMS (abertos por Integrações) | `docs/superadmin.md`, `docs/estrategia-comercial.md`, `docs/relatorios/2026-11-alinhamento.md`, `docs/design-system.md`, `docs/hostinger.md` |
| 19/11/2026 | Bootstrap Icons no app, Superadmin, site, ajuda, iPhone, e-mails e campos de PDF | `docs/design-system.md` |
| 22/11/2026 | Roboto no app, Superadmin, assinatura, e-mails, imagens e PDFs gerados | `docs/design-system.md`, `resources/fonts/README.md` |
| 23/11/2026 | SF Pro (kit do dono) no app, Superadmin, assinatura e páginas públicas; Roboto segue nos e-mails e PDFs; catálogo com o Enterprise (1.000 envelopes), mais envelopes nos mesmos preços, lembretes, Word e pastas em todos os planos e modelos desde o Team | `docs/design-system.md`, `resources/fonts/README.md`, `docs/estrategia-comercial.md` |
| 25/11/2026 | Amazon Ember (Display nos títulos) no app, Superadmin, assinatura, páginas públicas, e-mails, imagens e todo PDF gerado pelo ODSign, com a licença assumida pelo dono, e fim da Roboto; campanha do ODSign na conta Google Ads do Orvya | `docs/design-system.md`, `resources/fonts/README.md`, `docs/relatorios/2026-11-google-ads.md` |
| 26/11/2026 | Volta ao design anterior no app e no Superadmin (fim do Windows 11 do mesmo dia): cabeçalho, menu lateral, Amazon Ember e Bootstrap Icons, como em 25/11/2026 | `docs/design-system.md` |
| 26/11/2026 | Fim do endereço próprio do login (`secure.odsign.com.br`): entrar, cadastro e senha só no app, sem o `AUTH_DOMAIN` nem o repasse de uso único | `docs/estrategia-login.md` |
| 27/11/2026 | Inter (Display nos títulos) no app, Superadmin, assinatura, páginas públicas, e-mails, imagens e todo PDF gerado pelo ODSign, no lugar da Amazon Ember | `docs/design-system.md`, `resources/fonts/README.md` |
| 28/11/2026 | Várias formas de autenticação por destinatário (desenho, documento, selfie e um código; o link só sozinho), feitas em sequência na assinatura | `docs/modulos/auth-document.md`, `docs/modulos/envelopes-send.md` |
| 30/11/2026 | Plano gratuito (Starter) por 1 ano, com 10 envelopes por mês, só envio por e-mail e autenticação só por link pessoal, assinatura manuscrita e código por e-mail (documento pessoal e selfie deixam de ser de base) | `docs/estrategia-comercial.md`, `docs/modulos/contratacao-online.md` |
| 30/11/2026 | Login, cadastro e nova senha nas telas dos apps do iPhone e do Android, sem abrir o navegador; Iniciar sessão com a Apple e Continuar com o Google no iPhone; nenhum plano, preço ou compra no app; boas-vindas com o fundo do topo do site, painel de opções e telas de e-mail em pílula, iguais nos dois apps | `docs/modulos/app-login.md` |
| 30/11/2026 | App do Android (Kotlin + Compose) com as telas, regras e o design system do app do iPhone, compilado, testado e assinado no Linux; login no Android com e-mail e senha ou Google, sem o código por SMS; push pelo Firebase desligado até a configuração e sempre só com o tipo do aviso; App Links pelo `assetlinks.json` | `docs/modulos/app-android.md`, `android/README.md` |
| 01/12/2026 | Fim das Revisões de IA, das integrações OpenAI, Anthropic, Google Ads, Meta e Microsoft Ads, do chat do app, do chat do site e do assistente de IA; Atendimento só pelo WhatsApp com a equipe; commit e push fora do painel | `docs/superadmin.md`, `docs/modulos/superadmin-support.md` |
| 01/12/2026 | Superadmin também entra com o Google e com a Apple (mesmas regras de vínculo; sem o código por SMS) | `docs/estrategia-login.md`, `docs/modulos/login-google.md` |
| 01/12/2026 | Fim da regra de independência do Orvya: os dois são produtos da Orvya Digital e podem dividir servidor, infraestrutura e contas | `docs/identidade-visual/README.md` |
| 01/12/2026 | Design system do preset shadcn-vue `a3yk6PkB` (Luma) no app, Superadmin, assinatura e páginas públicas: cores do preset, controles em pílula de 36 px, cartões de 36 px, layout inset do Sidebar (menu lateral na altura toda e o cabeçalho no painel do conteúdo) e ícones Lucide nas telas (e-mails, PDFs e apps sem mudança) | `docs/design-system.md` |
| 02/12/2026 | Cor primária do app, Superadmin, assinatura e páginas públicas igual ao ultramar do logotipo (`#2f4be3`); botão que cria o envelope chamado "Enviar documento", só o texto, sem ícone nem carregamento (o ícone só no menu recolhido) | `docs/design-system.md` |
| 02/12/2026 | Documento pessoal com conferência mínima no servidor, sem ler o documento: volta a foto escura, sem a forma de um documento ou borrada (limites tolerantes; outro objeto retangular passa); a foto sai do quadro mais nítido de uma rajada e, no computador, a recusada oferece Continuar no celular | `docs/modulos/auth-document.md` |
| 02/12/2026 | Exclusão definitiva em todo o app e no Superadmin (envelopes, inclusive assinados, modelos, pastas, contatos, usuários, contas, planos, cupons, parceiros, webhooks e notificações): fim da Lixeira, do Desfazer e do Arquivar; o envio excluído segue contando no limite; os envelopes do usuário excluído passam para quem excluiu | `docs/design-system.md`, `docs/modulos/bulk-actions.md`, `docs/modulos/envelopes-send.md` |
| 02/12/2026 | Verificação pública em `https://verificar.odsign.com.br` (QR e texto dos PDFs, rodapé da assinatura, pacote de provas, links do app e `links.verify_url` da API pública para o site, os termos e a privacidade); o `app.odsign.com.br/verificar` antigo redireciona com 301 | `docs/instalacao.md`, `docs/modulos/provas-do-envelope.md` |

## Antes de mexer em X, leia Y
| Assunto | Leia |
|---|---|
| Preparar, envio, assinatura, correção, modelos, envio em massa, links curtos, lembretes automáticos | `docs/modulos/envelopes-send.md`, `reminders.md` |
| Formas de autenticação e pedidos a quem assina | `docs/modulos/auth-document.md`, `auth-selfie.md`, `access-code.md`, `signer-attachments.md` |
| Trilha em PDF, downloads, carimbo do tempo e selo ICP-Brasil | `docs/modulos/provas-do-envelope.md`, `docs/integracoes/freetsa.md`, `selo-icp-brasil.md` |
| Planos, contratação, cupons, parceiros, teste grátis, cancelamento e cadeados | `docs/modulos/contratacao-online.md`, `docs/estrategia-comercial.md`, `docs/integracoes/asaas.md` |
| Login, cadastro, senha, Google e código por SMS | `docs/estrategia-login.md`, `docs/modulos/login-google.md`, `login-sms.md` |
| Contatos e central de notificações | `docs/modulos/contacts.md`, `central-de-notificacoes.md` |
| Atendimento: chat do WhatsApp com a equipe | `docs/modulos/superadmin-support.md` |
| WhatsApp e SMS da plataforma | `docs/integracoes/whatsapp.md`, `docs/estrategia-whatsapp.md`, `docs/integracoes/sms.md` |
| API v1, webhooks e aplicativos conectados | `docs/integracoes.md`, `docs/integracoes/webhooks.md`, `oauth.md` |
| API pública do site e da central de ajuda (que ficam fora daqui) | `docs/site-e-ajuda.md` |
| Medição e atribuição: origem, visitas, funil e relatório Origem | `docs/modulos/medicao-e-atribuicao.md` |
| Cores, marca, tipografia, ícones, e-mails, celular e componentes | `docs/design-system.md`, `docs/interface/README.md`, `docs/identidade-visual` |
| Superadmin | `docs/superadmin.md` |
| App do iPhone | `docs/modulos/app-ios.md`, `docs/estrategia-app-ios.md`, `ios/README.md` |
| Login, cadastro e senha nos apps; Google e Apple nos apps | `docs/modulos/app-login.md` |
| App do Android | `docs/modulos/app-android.md`, `android/README.md`, `android/metadata` |
| Instalação, agentes do host e backup | `docs/instalacao.md`, `docs/backup.md` |
| Hostinger (hospedagem compartilhada): filas pelo agendador, agente, scripts e publicação | `docs/hostinger.md` |
| Estado da produção e pendências | `docs/pendencias.md` |
