# ODSign — notas para agentes

Assinatura eletrônica da Orvya Digital: app web com o login, a assinatura e os links curtos (`app.`, `/s/{token}`), Superadmin, verificação pública (`verificar.`, `routes/verify.php`), API v1 e os apps do iPhone (`ios/`) e do Android (`android/`). O site (`odsign.com.br`) e a central de ajuda ficam fora deste repositório, e nada deles volta para cá: o contrato é só a API pública (`PublicSiteController`, `SITE_API_KEY`, `/api/openapi.*`).

Aqui só as regras em vigor. O detalhe está no documento citado em cada uma, e o histórico, em `docs/decisoes.md`. Mudou uma regra: no mesmo commit, a linha daqui, o documento do assunto e a decisão nova no histórico. **O repositório é público**: nunca segredo, acesso ou endereço de servidor, nem dado de cliente, em código, documento, commit ou PR.

## Stack e portões
- Laravel 13 (PHP 8.5), Inertia 3, Vue 3 + TS, Tailwind 4 e PostgreSQL 19. pdf.js só pela build `pdfjs-dist/legacy` (a moderna quebra no Safari/iOS) e aberto só por `resources/js/lib/pdf.ts`, com os decodificadores que o build publica; FPDI + TCPDF 6 (fixo em ^6) + qpdf nos PDFs; DomPDF na trilha e no comprovante.
- Antes de concluir: `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e `vendor/bin/pint --test` (o CI `web.yml` roda os mesmos, também no PostgreSQL 19). Mudou a página de assinatura, o leitor do documento ou o build: `npm run e2e` (`tests/Browser`). Mudou a API v1: `php artisan api:spec`. Mudou a API dos apps: as fixtures do núcleo do iOS, que o Android também lê. Mudou o app Android: `android/scripts/docker-gradle.sh :core:test :app:testDebugUnitTest` (no GitHub, o `android.yml` faz o mesmo e envia o AAB ao Google Play, sem chave de conta de serviço guardada).
- Telas dos clientes por `npm run build`. HMR ao vivo só para o superadmin (`docker compose --profile hmr up -d vite`, cookie `ods_hmr` conferido pelo nginx do host; `docs/instalacao.md`), nunca com `public/hot`.
- Nada de `//` literal em placeholder de template Vue (quebra o vue-tsc). Data pura ("aaaa-mm-dd") por `Dates::date`.
- Lista paginada termina a ordem pelo `id` (sem ele, o PostgreSQL repete e pula registros entre as páginas); pesquisa por nome só por `NameSearch`; planilha só por `App\Support\Csv`. Dentro de uma transação, o que pode falhar sem impedir o resto vai num `DB::transaction` próprio: no PostgreSQL, uma falha engolida desfaz tudo em silêncio. Lista de tela por `App\Support\ListPage` (a página que não existe mais abre a última), CPF e CNPJ (também com letras) só por `App\Support\TaxId` e `lib/taxId.ts`, número no endereço por `HasNumericKey`, e erro ou recusa sempre com a frase do `App\Support\ErrorPage`. O limite por minuto (`throttle:20,1`) conta só a própria rota (`ThrottleEachRoute`).

## Regras que não se quebram

### Contas, planos e dados
- Multi-tenant: `BelongsToAccount` + `App\Support\Tenant`; `SetTenant` antes do route model binding; as rotas públicas de assinatura limpam o tenant em `SigningService::resolve()`. Quem não tem conta não tem tenant: tela com dados de conta recusa com `Concerns\NeedsAccount` (`TenantIsolationTest`).
- Funcionalidade por `feature('chave')`/`useFeature()` (usuário > conta > plano > global). Fora do plano: cadeado com o plano mais barato que tem, nunca escondida. As de base (`FeatureManager::BASE`) valem em todo plano. Situação de cada uma na produção: `docs/pendencias.md` (em 22/12/2026, só `login.sms` e `auth.firebase.mfa` desligadas).
- Recurso ou integração externa nova nasce desligada. Credencial lida na hora das integrações do Superadmin, nunca no código nem em log; chamada externa em serviço próprio e na fila; falha dela nunca interrompe cadastro, envio, assinatura ou pagamento.
- Planos, preços e limites só pelo Superadmin › Planos; o plano Interno nunca muda; testes de plano usam `Tests\Concerns\TestPlans`. O gratuito (Starter) vale 365 dias por conta, com 5 envelopes por mês; WhatsApp e SMS sem limite nos cinco planos (`docs/estrategia-comercial.md`).
- Indique e ganhe, cupons, parceiros, inadimplência e cancelamento do plano (que se desfaz até o último dia): `docs/modulos/contratacao-online.md`.
- Cobrança (`docs/integracoes/asaas.md`): falta de resposta do Asaas nunca é recusa nem confirmação (o registro fica, com a referência, e é conferido antes de criar outro); pagamento feito sempre vale ou vira aviso para a equipe; o que muda pagamento, pedido, plano ou suspensão trava a conta antes (`Account::lockForBilling`).
- Excluir é definitivo: sem lixeira, soft delete, Restaurar, Desfazer nem Arquivar; sempre com confirmação e por `App\Services\Erasure` (envelope com os arquivos; os do usuário passam a quem o excluiu; a conta cancela o Asaas). O envio excluído segue contando no limite do mês (`EnvelopeQuota`). Dado de pessoa em tabela nova: ou sai com a exclusão (`PersonalTraces`) ou entra, com o motivo, na lista do `ErasureLeftoversTest`.
- Glossário: Excluir (nunca Eliminar), Situação (nunca Estado), Duplicar, Código, Comprovante, Trilha de assinaturas, Assinatura na tela (nunca manuscrita).
- Textos legais ficam no site e só vão ao ar com a revisão do dono; dado novo do cadastro ou da origem pede Política de privacidade nova. Dados da empresa só por `App\Support\LegalInfo`.
- Origem da visita só pela URL (`SignupOrigin`), sem cookie, armazenamento, tag nem pixel. Google Ads só pelo arquivo de cliques (`ConversionFeeds`, com a oposição em Meu perfil); somas do site sem IP, navegador nem pessoa (`SiteMetrics`); marcos por `ConversionTracker::safely` (`docs/modulos/medicao-e-atribuicao.md`).
- Registros de acesso do Marco Civil só por `RecordAccess` (IP, porta, rota e usuário, 200 dias; nunca o endereço, que leva token).

### Envio e assinatura
- Simplicidade: enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. **Enviar documento** faz o envio padrão, sem janela; o **Aceite via WhatsApp** tem página própria (`docs/modulos/envelopes-send.md`).
- Destinatário novo nasce com WhatsApp (e-mail quando ele não está disponível ou a cota acabou) e Link pessoal. Forma de autenticação indisponível não aparece; a que falta só no plano aparece com o nome dele. O link só vale sozinho; as outras se somam e são feitas em sequência (`docs/modulos/auth-document.md`).
- **O que a pessoa vê antes de assinar é o que fica no documento assinado:** todo PDF passa por `PdfService::prepare` no envio (campos, anotações e camadas), e o `DocumentInvariantTest` compara as páginas ponto a ponto. Documento já concluído nunca muda (`docs/modulos/provas-do-envelope.md`).
- Situação do envelope: concluído, recusado, anulado e expirado são finais; toda troca trava a linha antes (`Envelope::lockStatus`; conta, usuário e envelope só por `RowLock`, que não espera quem copia um modelo), o prazo vale o dia inteiro de Brasília (`Envelope::deadline`), e o link de quem assina sempre diz o que houve. O que quem assina manda (foto, documento pedido, desenho, CPF e campo) só entra na vez dele, com o envelope travado antes da pessoa (`SigningService::whileSigning`).
- Versão lida e imagens recebidas: toda ação da página de assinatura passa por `SigningController::acting`, que confere a versão aberta na tela da pessoa; imagem que alguém envia só é aberta por `App\Support\Raster`, que confere as medidas antes.
- A conclusão e os avisos dela saem pela fila (`CompleteEnvelope`, `AnnounceCompletion`): nada de montar documento num processo do site. Todo job diz o próprio `$timeout`, abaixo do `retry_after` e do `stop_grace_period`.
- O link do convite não morre com reenvio, lembrete, aviso de expiração ou correção que não mudou a pessoa (`Recipient::repeatToken`).
- Sugestão de destinatário pelo nome, sem acento e em qualquer ordem (`NameSearch`): contatos e, depois, quem já recebeu envelopes (o administrador, da conta toda; os demais, dos próprios envios) (`docs/modulos/contacts.md`).
- Documento pessoal: câmera só pela página (`idCapture.ts`, nunca `<input type="file">`). O servidor confere o mínimo, sem ler o documento: volta a foto escura, sem a forma de um documento ou borrada, com limites tolerantes (`IdDocumentService`; a forma e o desfoque afrouxam depois de 2 recusas do lado, e a moldura verde da página é sempre foto aceita). Selfie: um rosto e um documento identificados, sem dizer qual documento é (o limite do documento afrouxa depois de 2 recusas); nunca vendida como biometria. Telas, molduras e mensagens não mudam sem nova decisão (`docs/modulos/auth-document.md`, `auth-selfie.md`).
- Assinatura pelo WhatsApp (`whatsapp_sign`, `WhatsAppSigning`): vale sozinha ou com o documento pessoal, que nela é **uma** foto pela câmera do WhatsApp (Flow `odsign_confirmar_documento_foto`); só na Cloud API (com o QR Code em uso, o item some do menu), com um documento e nada a preencher; falha da Meta cai no convite com link.
- Provas: participante nunca assina com ICP-Brasil; a marca ICP-Brasil só com a opção `icp_brand`; PFX e senha só pelo `SealVault`; carimbo do tempo da FreeTSA, com a DigiCert de reserva. Trilha, comprovante e carimbo das páginas minimalistas, com todo endereço como link; rubricas na margem, uma por linha, sem fundo e só em espaço em branco.
- Links de teste do documento pessoal e da selfie: `signing:test-links`. Nos envelopes dos clientes, nada muda por causa deles.

### Mensagens (e-mail, WhatsApp, SMS e push)
- E-mail só pelo `Notifier` (um layout: fundo cinza claro, cartão branco, sem ícones nem fundo escuro); SMS só por `SmsService`; WhatsApp só por `WhatsAppService`; celular sempre por `App\Support\Phone`. Nenhum aviso novo pelo celular sem decisão de produto. Push do Android só com o tipo do aviso; o do iPhone leva o texto do sino (`PushNotifications`).
- Aviso de envelope na fila é conferido na hora de sair (`QueuedNotices`: envelope encerrado, pessoa que já assinou e repetido não saem), entra na trilha quando o canal o aceita e, se não chega, avisa o remetente no sino (`EnvelopeAlerts`), sem o erro técnico do provedor.
- Só o funcionamento do aplicativo (convites, lembretes, códigos e avisos de envelopes, conta e cobrança), nada promocional. O convite a quem assinou sem conta fica só na tela depois de assinar, nunca em mensagem (`SignerInvite`).
- Códigos por SMS (`SmsCodes`): Firebase na confirmação do celular e, a partir de 07/01/2027 (aviso de 30 dias do Acordo), no código do signatário, pedido pelo navegador e conferido pelo token do Firebase; a SMS Mais é a reserva e faz o resto. Nunca SMS nas duas etapas (`docs/integracoes/sms.md`).
- WhatsApp pela Cloud API da Meta **ou** pelo número do QR Code (WAHA, `App\Services\WhatsApp\Qr`), um por vez. O texto comum de cada ação (`PlainTexts`), editado num lugar só, sai pelo QR e, na Cloud API, com a conversa aberta. Freios, limites e reservas do número do QR em `docs/integracoes/whatsapp.md`.
- O que a pessoa responde não é lido nem guardado, com duas exceções estreitas: o clique e o Flow das nossas mensagens de assinatura, casados pelo `context.id` (ID, hora, número, nome do perfil, botão e CPF com o aceite); e, para o texto comum, o número em hash e a hora, por 24 h (`ConversationWindows`). No QR, só a situação da sessão e das enviadas. O webhook da Meta fica no ODSign e nada é repassado a outro sistema. Sem atendimento pelo WhatsApp.

### Login e conta
- Login só no app: toda entrada por `LoginHandoffs::complete`, que abre também o cookie de sessão do Firebase (nunca `Auth::login`, fora o "acessar como"); nos apps, nas telas deles, por `DeviceSessions::open` e `X-Firebase-Token` (`FirebaseDeviceSessions`). O Superadmin também entra com o Google e a Apple. Versão mínima dos apps por `EnsureAppVersion` (`docs/estrategia-login.md`, `docs/integracoes/firebase-auth.md`).
- Duas etapas pelo app autenticador (`Totp`) **ou** pelo código no WhatsApp do celular confirmado (`WhatsAppCodes`, fora da cota), uma forma por vez, trocada com o código atual e com os mesmos códigos de recuperação. Opcional para todos e obrigatória para o Superadmin.
- Cadastro sem celular: e-mail, dados e o código de 6 dígitos só por e-mail (`EmailCodes`); pelo Google ou pela Apple, sem senha e sem código (`docs/modulos/cadastro-publico.md`).
- Senha mínima 6. Trocar o e-mail de login ou o celular confirmado pede a senha atual e nunca vale no "acessar como"; o e-mail novo só vale pelo código enviado a ele e, trocado pelo administrador, pelo link (`EmailChanges`). Toda troca de senha termina em `UserSessions`: os outros navegadores e os aparelhos entram de novo, e os tokens da API seguem valendo.
- Para outro host, `<a>` ou `UiButton external` (nunca `<Link>`); nunca `SESSION_DOMAIN` compartilhado. O app leva `X-Robots-Tag: noindex` fora de `AppHeaders::INDEXABLE`.
- Aplicativos conectados (OAuth): só cria conta pelo `/oauth/provision` o que tem `can_provision`; o ODSign nunca cria conta em outro sistema (`docs/integracoes/oauth.md`).
- API v1: contrato só em `App\Services\Docs\OpenApiSpec`; erros em português, sem nomes internos. Na API dos apps, o envio repetido com a mesma `Idempotency-Key` devolve o envelope que já saiu (`SendOnce`).
- Superadmin: cada membro vê e faz só o que os módulos dele liberam, também no menu; quem é da equipe é gerenciado só em Equipe; toda ação da equipe fica em Atividades, sem o valor de senha, chave ou token (`docs/superadmin.md`).

### Visual (`docs/design-system.md`)
- Material 3 com as medidas do console do Firebase (e as do M3 oficial onde ele não tem) no app, Superadmin, assinatura e páginas públicas. Só os componentes `Ui*` e as classes `ods-*`: nada de caixa, lista, rádio ou chip escrito à mão, nem biblioteca de componentes (shadcn-vue, Reka UI).
- Cores só pelos papéis de `resources/css/palette.css` e os demais tokens de `tokens.css`, claro e escuro, sem hex solto; primary no ultramar do logotipo, tons derivados em azul (nunca lilás), texto, foco e traço no primary por `--accent-600`; linha e cartão em `--outline-variant`, contorno de botão, chip e filtro em `--outline-control`; formas em `--shape-*` e sombras em `--elevation-*`. E-mails e PDFs usam a paleta de `resources/js/tokens.json`.
- Estrutura (`WorkspaceLayout.vue`, `workspace.css`): menu lateral de 256 px (68 recolhido, itens de 36 em pílula), barra superior de 54 px (abaixo de 1024, 56 e o menu em gaveta), notificações numa folha à direita e páginas na largura toda do conteúdo. Peças: `UiPageHeader`; `UiPageTabs` na página e `UiTabs` em janela e painel; `UiFilterBar` com `UiDataTable`/`UiListPanel` ou `.ods-list-item`; ações em lote na `UiBulkBar`; campos contornados com 24 px entre eles. Foco, cursor e tooltips já vêm prontos (sem `focus:`, `cursor-pointer` nem `title`). Tema e escala de texto ficam por navegador. Tudo cabe em 390 px.
- Fontes: HubSpot Sans nas telas e Roboto Mono nos códigos; Inter nos e-mails; Arial em todo PDF gerado (`PdfFont`; as fontes do arquivo enviado nunca mudam); manuscrita só na assinatura digitada (`resources/fonts/README.md`).
- Ícones de `@/icons` na escala `IconSize` (Material Symbols, `scripts/icons/build.mjs`); Bootstrap Icons só nas marcas e nos PDFs. Marca sempre **ODSign**, com os logotipos de `public/brand`.
- Apps do celular: o layout e os itens de menu do app web, com a gaveta que empurra a página, na composição nativa de cada um (Compose com Google Sans Flex; SwiftUI com SF Pro, iOS 26 só em `if #available`), sem o Superadmin; Plano e cobrança só como a página do site, para o administrador (`docs/modulos/app-menu-e-configuracoes.md`).

### IA e atendimento
- IA só para ler o documento e sugerir os destinatários (**Preencher com IA**, em Preparar; Anthropic, `App\Services\Ai`), por escolha de quem envia; o envio sem IA é o padrão. Nada sai sem conferir, o administrador desliga a da conta e só as sugestões ficam guardadas, até o envio, nunca o texto. Só aparece com `envelopes.ai_recipients` e a integração `anthropic` ligadas (`docs/integracoes/anthropic.md`).
- Chat, assistente e central de ajuda (Libredesk) **desligados por decisão de 22/12/2026**, por configuração (`support:atende --off` e `DOCS_DOMAIN` vazio; o passo no servidor está em `docs/pendencias.md`), com o código mantido para religar: a ajuda é o Fale conosco do site, e link da central só por `HelpCenter`, que some sem ela. Se voltarem, o assistente lê só os artigos do ODSign e age na conta só por `App\Services\Support\SupportTools`, como a pessoa identificada, sem shell, comando livre nem acesso ao código (`docs/integracoes/atendimento.md`).

### Servidor
- Produção dividida com o Orvya, da mesma empresa: são produtos independentes que podem dividir infraestrutura e contas, mas nada do ODSign mexe no nginx, no firewall ou nos contêineres dele. O nginx do host termina o TLS e encaminha ao WAF; o Caddy fica desligado (profile `caddy`). Uploads verificados pelo ClamAV do host, por socket local. Todo pedido passa pelo WAF: campo novo de texto livre, senha, imagem ou arquivo entra em `docker/waf/teste.py`, que o CI roda. O PHP fica sem o JIT (`docker/php/php.ini`): com ele, o QR Code do comprovante falha e nenhum envelope conclui. A troca de versão, com o commit e o push, é feita no servidor (`docs/instalacao.md`, `docs/superadmin.md`).
- Hospedagem compartilhada (`HOSTING=shared`): nada que dependa de processo permanente, Docker ou root sem o par dela; binário externo por `Hosting::binary` e PHP por `Hosting::php()`, nunca `'php'` solto num `Process` (`docs/hostinger.md`).

## Antes de mexer em X, leia Y
Nomes sem pasta ficam em `docs/modulos/`.

| Assunto | Leia |
|---|---|
| Estado da produção e pendências; decisões antigas | `docs/pendencias.md`; `docs/decisoes.md` |
| Preparar, envio, correção, modelos, envio em massa, pastas, lembretes | `envelopes-send.md`, `templates.md`, `bulk-send.md`, `bulk-actions.md`, `reminders.md`, `docx-conversion.md` |
| Autenticação e pedidos a quem assina | `auth-document.md`, `auth-selfie.md`, `access-code.md`, `signer-attachments.md` |
| Trilha, downloads, carimbo do tempo e selo | `provas-do-envelope.md`, `docs/integracoes/freetsa.md`, `selo-icp-brasil.md`, `s3.md` |
| Planos, contratação e cobrança | `contratacao-online.md`, `docs/estrategia-comercial.md`, `docs/integracoes/asaas.md` |
| Login, cadastro, senha e duas etapas | `docs/estrategia-login.md`, `cadastro-publico.md`, `login-google.md`, `login-sms.md`, `docs/integracoes/firebase-auth.md` |
| Contatos e notificações | `contacts.md`, `central-de-notificacoes.md` |
| WhatsApp, SMS e e-mail | `docs/integracoes/whatsapp.md`, `sms.md`, `mail.md` |
| IA e atendimento | `docs/integracoes/anthropic.md`, `atendimento.md` |
| API v1, webhooks e OAuth | `docs/integracoes.md`, `docs/integracoes/webhooks.md`, `oauth.md` |
| Site, central de ajuda e medição | `docs/site-e-ajuda.md`, `medicao-e-atribuicao.md` |
| Telas, marca, fontes e ícones | `docs/design-system.md`, `docs/identidade-visual/README.md` |
| Superadmin | `docs/superadmin.md` |
| Apps do celular | `app-ios.md`, `app-android.md`, `app-login.md`, `app-menu-e-configuracoes.md`, `ios/README.md`, `android/README.md` |
| Servidor, backup, segurança e Hostinger | `docs/instalacao.md`, `docs/backup.md`, `docs/iso-27001.md`, `docs/hostinger.md` |
