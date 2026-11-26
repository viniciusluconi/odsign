# ODSign — notas para agentes

Assinatura eletrônica: app (`app.`, com o login), links
curtos (`ods.li`) e app do iPhone (`ios/`). Roda na VPS (Docker Compose e PostgreSQL 19) ou na hospedagem compartilhada da Hostinger
(`HOSTING=shared`, instância em `odsign.io`). O site (`odsign.com.br`) e a central de ajuda (`docs.`) ficam fora deste
repositório, na Hostinger, e só consomem a API pública (`/api/public/site*`, `/api/openapi.*`). Aqui fica só o essencial; os detalhes estão nos documentos do índice no fim.
Ao mudar uma regra, atualize esta linha e o documento do assunto no mesmo commit.

## Stack e portões
- Laravel 13 (PHP 8.5), Inertia 3, Vue 3 + TS, Tailwind 4. pdf.js sempre pela build `pdfjs-dist/legacy` (a moderna quebra no Safari/iOS); FPDI + TCPDF 6 (fixo em ^6) + qpdf nos PDFs; DomPDF na trilha e no comprovante.
- Antes de concluir: `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vendor/bin/pint --test` (o CI `.github/workflows/web.yml` roda os mesmos a cada push). Mudou a API v1: `php artisan api:spec`. Mudou a API do app: fixtures do núcleo do iOS.
- Ajuste de design ao vivo (HMR), só para o superadmin e com o resto em produção: `docker compose --profile hmr up -d vite`; nunca `public/hot`; para os clientes, `npm run build` (`docs/instalacao.md`).

## Regras que não se quebram
- Multi-tenant: `BelongsToAccount` + `App\Support\Tenant`; `SetTenant` roda antes do route model binding; as rotas públicas de assinatura limpam o tenant em `SigningService::resolve()`.
- Funcionalidades por `feature('chave')`/`useFeature()` (usuário > conta > plano > global). Fora do plano: cadeado com o plano mais barato que tem, nunca escondido. As de base (`FeatureManager::BASE`) valem em todo plano.
- Recurso ou integração externa nova nasce desligada; credenciais lidas na hora das integrações do Superadmin, nunca no código nem em log; chamada externa num serviço próprio e na fila; falha nunca interrompe cadastro, envio, assinatura ou pagamento.
- Excluir = soft delete + flash `undo` ("Desfazer"). Glossário: Excluir/Lixeira (nunca Eliminar), Situação (nunca Estado), Duplicar, Código, Comprovante.
- Simplicidade (15/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas.
- E-mail só pelo `Notifier` (um layout); SMS só por `SmsService`, WhatsApp só por `WhatsAppService`, celular sempre por `App\Support\Phone`. Nenhum aviso novo pelo celular sem decisão de produto; nunca oferta por WhatsApp ou SMS a quem só assina.
- Visual: aplicativo e Superadmin no design do Windows 11 (26/11/2026, pedido do dono): Fluent 2/WinUI com a moldura do Explorador (barra de título com a aba, barra de endereço com Voltar, Avançar, Acima, Atualizar, o caminho e a pesquisa, painel de navegação em árvore, barra de status), controles de 32 px com cantos de 4 px, painéis e janelas de 8 px, foco de dois traços e traço de destaque nos campos, abas com o traço de destaque, listas como o modo Detalhes com ações em lote no rodapé, tema e escala de texto por navegador e páginas na largura da janela (`WorkspaceLayout.vue`, `resources/css/workspace.css`, `docs/design-system.md#windows-11`); a assinatura e as páginas públicas `.ods-auth` seguem com a identidade do ODSign (campos com borda de foco e halo contínuo, 23/11/2026). Só a paleta e os tokens (`resources/css/tokens.css`, com os `--win-*` do Windows 11; nada de hex solto). Fontes: no app e no Superadmin, a Segoe UI Variable do Windows (sem arquivo servido) e, fora dele, a Selawik (SIL OFL) servida pelo app; na assinatura e nas páginas públicas, nos e-mails (com a Arial de reserva), em tudo o que o ODSign gera em PDF (DomPDF e TCPDF por `App\Services\Pdf\PdfFont`; as fontes do arquivo enviado nunca mudam) e nas imagens geradas, a Amazon Ember (25/11/2026, decisão do dono, que assumiu a licença; Amazon Ember Display nos títulos), servida pelo próprio app com métricas verticais fixas (`resources/css/fonts.css`, `resources/fonts`), sem Roboto; fonte do sistema com Dynamic Type no iPhone; manuscritas só na assinatura digitada. Ícones de `@/icons` na escala `IconSize`: Fluent UI System Icons de 20 × 20, regular, na web; Bootstrap Icons nos e-mails, no iPhone e nos PDFs (`scripts/icons/map.json`); foco, cursor e tooltips já definidos (sem `focus:`, `cursor-pointer` nem `title`); tudo cabe em 390 px. Marca sempre **ODSign**, com os logotipos de `public/brand`.
- Senha mínima 6. Trocar o e-mail de login ou o celular confirmado pede a senha atual e nunca vale no "acessar como"; o e-mail novo só vale pelo link (`EmailChanges`).
- Login só no app (sem o `secure.`, 26/11/2026): toda entrada por `LoginHandoffs::complete` (nunca `Auth::login`); para outro host, `<a>` ou `UiButton external` (nunca `<Link>`); nunca `SESSION_DOMAIN` compartilhado.
- API v1: contrato só em `App\Services\Docs\OpenApiSpec`; erros em português, sem nomes internos.
- Documento pessoal (16/11/2026): câmera só pela página (`idCapture.ts`, nunca `<input type="file">`); a tela, a moldura e as mensagens não mudam sem nova decisão.
- Provas: participantes nunca assinam com ICP-Brasil; a marca ICP-Brasil só com a opção `icp_brand` (autorização do ITI); PFX e senha só pelo `SealVault`. A selfie não é vendida como biometria.
- Planos, preços e limites só pelo Superadmin › Planos; o plano Interno nunca é alterado; testes de plano usam `Tests\Concerns\TestPlans`.
- Textos legais ficam no site (fora deste repositório; os dados do prestador vêm de `App\Support\LegalInfo` pela API pública) e só vão ao ar com a revisão do dono; dado novo do cadastro ou da origem pede Política de privacidade nova.
- Origem da visita só pela URL (`SignupOrigin`), sem cookie nem armazenamento no navegador; somas do site (pela API pública, com a chave do site) sem IP, navegador nem pessoa (`SiteMetrics`); marcos do funil só por `ConversionTracker::safely`.
- Independência do Orvya (18/11/2026): nenhuma ligação visual, de texto, técnica, de infraestrutura ou de credenciais; a única é a conexão OAuth 2.0 + API v1 + webhooks, em que ele é um aplicativo conectado como os outros; exceção do dono (25/11/2026): a campanha do ODSign roda na conta Google Ads do Orvya (`docs/relatorios/2026-11-google-ads.md`). Dados da pessoa jurídica só pelo `LegalInfo` (`docs/identidade-visual/README.md`).
- O app leva `X-Robots-Tag: noindex` fora de `AppHeaders::INDEXABLE`. Site e central de ajuda: nada deles volta para este repositório; o contrato com eles é só a API pública (`PublicSiteController`, chave `SITE_API_KEY`) e o `artigos.json` da central (`App\Services\Help\HelpCenter`).
- Em placeholders de templates Vue, nada de `//` literal (quebra o vue-tsc). Data pura ("aaaa-mm-dd") por `Dates::date`.
- Hospedagem compartilhada (18/11/2026, `docs/hostinger.md`): nada que dependa de processo permanente, Docker ou root
  sem o par do `HOSTING=shared` (filas, agendador e agentes pelo cron do agendador); binário externo por caminho no
  `.env` (`Hosting::binary`) e o PHP de linha de comando por `Hosting::php()`, nunca `'php'` solto num `Process`.

- Revisões de IA › Configurações seleciona conexão e modelo por área, e o esforço das revisões. As ações de Git e versão (commit, push, pull e textos da versão) seguem a conexão e o modelo das revisões (`AiRouting::operator`), com o esforço da integração; com Codex, a assinatura de quem pede. O atendimento usa API da plataforma (`docs/superadmin.md`, `docs/integracoes.md`).

- Na VPS, o Caddy termina o TLS e encaminha ao WAF. O aplicativo verifica uploads pelo socket local do ClamAV. Operação, alertas e recuperação em `docs/instalacao.md` e `docs/backup.md`.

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
| 26/11/2026 | Windows 11 (Fluent 2, Explorador de Arquivos) no app e no Superadmin: Segoe UI Variable com a Selawik, Fluent UI System Icons, barra de título e de endereço, painel de navegação em árvore e barra de status; assinatura, páginas públicas, e-mails e PDFs seguem com a identidade do ODSign | `docs/design-system.md`, `resources/fonts/README.md` |
| 26/11/2026 | Fim do endereço próprio do login (`secure.odsign.com.br`): entrar, cadastro e senha só no app, sem o `AUTH_DOMAIN` nem o repasse de uso único | `docs/estrategia-login.md` |

## Antes de mexer em X, leia Y
| Assunto | Leia |
|---|---|
| Preparar, envio, assinatura, correção, modelos, envio em massa, links curtos | `docs/modulos/envelopes-send.md` |
| Formas de autenticação e pedidos a quem assina | `docs/modulos/auth-document.md`, `auth-selfie.md`, `access-code.md`, `signer-attachments.md` |
| Trilha em PDF, downloads, carimbo do tempo e selo ICP-Brasil | `docs/modulos/provas-do-envelope.md`, `docs/integracoes/freetsa.md`, `selo-icp-brasil.md` |
| Planos, contratação, cupons, parceiros, teste grátis, cancelamento e cadeados | `docs/modulos/contratacao-online.md`, `docs/estrategia-comercial.md`, `docs/integracoes/asaas.md` |
| Login, cadastro, senha, Google e código por SMS | `docs/estrategia-login.md`, `docs/modulos/login-google.md`, `login-sms.md` |
| Contatos e central de notificações | `docs/modulos/contacts.md`, `central-de-notificacoes.md` |
| Atendimento: chat do WhatsApp, do app e do site, assistente de IA | `docs/modulos/superadmin-support.md`, `docs/estrategia-suporte-ia.md` |
| WhatsApp e SMS da plataforma | `docs/integracoes/whatsapp.md`, `docs/estrategia-whatsapp.md`, `docs/integracoes/sms.md` |
| API v1, webhooks e aplicativos conectados | `docs/integracoes.md`, `docs/integracoes/webhooks.md`, `oauth.md` |
| API pública do site e da central de ajuda (que ficam fora daqui) | `docs/site-e-ajuda.md` |
| Medição e atribuição: origem, visitas, funil, relatório Origem e conversões | `docs/modulos/medicao-e-atribuicao.md` |
| Cores, marca, tipografia, ícones, e-mails, celular e componentes | `docs/design-system.md`, `docs/interface/README.md`, `docs/identidade-visual` |
| Superadmin e Revisões de IA | `docs/superadmin.md` |
| App do iPhone | `docs/modulos/app-ios.md`, `docs/estrategia-app-ios.md`, `ios/README.md` |
| Instalação, agentes do host e backup | `docs/instalacao.md`, `docs/backup.md` |
| Hostinger (hospedagem compartilhada): filas pelo agendador, agente, scripts e publicação | `docs/hostinger.md` |
| Estado da produção e pendências | `docs/pendencias.md` |
