# App do iPhone — estratégia e decisões

Plano do aplicativo iOS do ODSign: o que ele faz, por que é nativo, como passa pela revisão da App Store e como é
construído, testado e publicado **sem um Mac** (GitHub Actions). A parte técnica (endpoints, login, push, código) fica
em [`docs/modulos/app-ios.md`](modulos/app-ios.md); os comandos, em [`ios/README.md`](../ios/README.md).

Plano de 14/11/2026, mantido como histórico. O app está na App Store e, desde 16/12/2026, segue o layout e os itens de menu do
app web (com pastas, modelos, contatos, relatórios e Plano e cobrança pela página do site): o que vale hoje está em
[`modulos/app-ios.md`](modulos/app-ios.md) e [`modulos/app-menu-e-configuracoes.md`](modulos/app-menu-e-configuracoes.md).

## 1. O que o app é

App **de quem envia**, complemento gratuito do serviço web. O signatário continua assinando pelo link (e-mail, WhatsApp
ou SMS), no navegador, sem instalar nada: é assim em todo o mercado brasileiro.

| No app (v1, 14/11/2026) | Ficava no site |
|---|---|
| Início com o que aguarda a sua assinatura e os números do momento (cada um abre a lista filtrada) | Contratação, plano, cobrança e teste grátis |
| Envelopes: filtros, busca por assunto, nome ou e-mail, páginas sob demanda | Modelos (criar e editar), pastas, lote, CSV |
| Detalhes: situação, documentos (prévia), destinatários com forma de envio, autenticação e cada etapa | Campos no documento (o envio do app é sem campos, como a tela Preparar) |
| **Assinar agora** a própria parte (página segura do ODSign dentro do app) | Fotos do documento pessoal e selfies dos signatários (sensíveis; cada visualização vai para a trilha) |
| Reenviar, anular (com motivo), histórico | Usuários, API, webhooks, integrações, Superadmin |
| Enviar documento: Arquivos, câmera (digitalização em PDF), Fotos e o **Abrir com/Compartilhar** de outros apps (WhatsApp, Mail, Arquivos) | |
| Destinatários da agenda (sem pedir acesso aos contatos) e dos recentes, forma de envio, autenticação e CPF/CNPJ | |
| Baixar e compartilhar o documento assinado, o original e o pacote com as provas | |
| Notificações (os avisos de envelopes do sino) e **push** | |
| Bloqueio com Face ID, ajuda, termos, privacidade, sair e **Excluir minha conta** | |

## 2. Por que nativo (SwiftUI) e não o site embrulhado

- **Revisão da Apple (regra 4.2):** app que é o site numa WebView é recusado por "funcionalidade mínima", mesmo com
  push e compartilhamento "colados" (casos públicos; ver §5).
- **Login com o Google** não funciona dentro de WebView (o Google bloqueia); no app nativo o login abre no navegador do
  sistema.
- **Experiência:** listas, gestos, câmera, Face ID, compartilhar e push do próprio iOS; o site continua o mesmo.
- **Custo:** a API do app reaproveita as regras do site (EnvelopeService, Presenter, NotificationCenter). As telas
  são poucas e o núcleo (modelos, cliente, PKCE, telefone) é testado no Linux.

React Native/Expo daria o melhor ciclo sem Mac, mas é outra pilha (React) e o pedido foi um app puramente iOS.

## 3. Referências (pesquisa de 13/11/2026)

- **DocuSign** ([App Store BR](https://apps.apple.com/br/app/id474990205), 4,9★ com ~70 mil avaliações) é o único grande
  com app de remetente no Brasil: barra inferior com "+" central, cartões "Ação necessária"/"Aguardando outros",
  envio por câmera, Fotos, Arquivos e nuvens, campos arrastáveis, lembrar, anular, corrigir, compartilhar; push quando
  alguém assina; Face ID; **vende assinaturas pela compra no app** (R$ 64,90 a 1.259,90).
- **Adobe Acrobat Sign** ([App Store](https://apps.apple.com/br/app/adobe-acrobat-sign/id481082197), 2,2–2,9★): listas
  "Aguardando você/outros", envio com autenticação por destinatário, campos só por uma tela web; sem compra no app.
  Reclamações: login em laço, cara de WebView, lista desatualizada ao chegar o push e **não aparece no "Abrir com"**.
- **Clicksign, ZapSign, D4Sign e Autentique não têm app** (busca na App Store BR e EUA): web responsiva e assinatura
  por link ou WhatsApp. Há espaço para o ODSign ser o app brasileiro de referência.
- Reclamações do DocuSign que o app evita: campos de texto e data no celular (o ODSign envia sem campos), contagens do
  início diferentes das listas (aqui os números saem das mesmas consultas da lista), filtros que se perdem (o filtro
  fica guardado), erro ao negar o acesso aos contatos (o seletor do sistema não pede acesso), download sem o
  certificado (o "Documento assinado" já leva a trilha) e "use um computador".

O que ficou para depois, de propósito: campos no celular, criar/editar modelos, lote, assinatura presencial, telas
nativas do signatário, ver fotos de documento, IA, widgets e iPad.

## 4. Revisão da App Store: as regras que o ODSign precisa atender

| Regra | Risco para o ODSign | Como o app atende |
|---|---|---|
| **3.1.1 / 3.1.3** compra no app | O ODSign vende planos pelo Asaas. A 3.1.3(f) ("app grátis complemento de serviço web") foi reescrita em 2025 com **"i.e. VoIP, armazenamento, e-mail ou hospedagem"** e **não cobre mais assinatura eletrônica** ([diretrizes atuais](https://developer.apple.com/app-store/review/guidelines/), [caso de abr/2025](https://developer.apple.com/forums/thread/781935)). Sobra a **3.1.3(c)** (serviço vendido a empresas). | Nenhuma compra, preço, nome de plano ou teste grátis no app (o cadastro nas telas do app, desde 30/11/2026, cria a conta no plano do cadastro sem dizer qual é; [`modulos/app-login.md`](modulos/app-login.md)); mensagens de limite e de conta suspensa sem caminho de contratação ("fale com o administrador"; `MobileApp::neutral`); o app é igual para todos os planos. Nas notas para a revisão, a justificativa da 3.1.3(c) (`ios/metadata/revisao.md`). |
| **4.8** login de terceiros | Com "Continuar com o Google" no app, a Apple exige uma opção equivalente com privacidade (na prática **Iniciar sessão com a Apple**). | Desde 30/11/2026 o login é nas telas do app, com **Iniciar sessão com a Apple** junto do Continuar com o Google ([`modulos/app-login.md`](modulos/app-login.md)). O login antigo pelo navegador (versões já publicadas) segue escondendo o Google no iPhone. |
| **5.1.1(v)** excluir a conta | Exigida até de app sem cadastro ([caso](https://developer.apple.com/forums/thread/801768)); pode ser um pedido atendido pela equipe ([Apple](https://developer.apple.com/support/offering-account-deletion-in-your-app/)). | **Configurações › Excluir minha conta**: o pedido avisa a equipe no sino (`platform.account_deletion`), confirma por e-mail e diz o prazo (até 15 dias). |
| **4.2** funcionalidade mínima | Recusa de "site embrulhado". | App nativo com câmera, Face ID, push, compartilhar, "Abrir com" e telas próprias. |
| **5.1.1(ix)** setores regulados | Assinatura eletrônica com documento de identidade. | Publicar pela **conta de organização** (a empresa que opera o ODSign, com D-U-N-S), não pessoa física. |
| **2.1** conta de demonstração | O revisor não recebe SMS. | Conta de demonstração com senha, celular já confirmado e envelopes de exemplo (roteiro em `ios/metadata/revisao.md`). |
| **4.5.4** push | Push não pode ser obrigatório nem para marketing. | Só avisos de envelopes, pedidos depois do login, app funciona sem. |
| Privacidade | Manifesto e "etiquetas" da página do app. | `PrivacyInfo.xcprivacy` (sem rastreamento; UserDefaults CA92.1) e respostas em `ios/metadata/privacidade.md`. |

**Se a Apple recusar pela 3.1.1 mesmo assim** (há relatos de recusa de SaaS B2B sem nenhuma tela de compra), as saídas,
em ordem: (1) recorrer explicando que contas são de empresas e contratadas por contrato; (2) oferecer os planos também
pela compra no app (StoreKit 2, com as notificações do App Store Server ativando o plano no ODSign; a Apple fica com
15% a 30%); (3) no Brasil, desde o iOS 26.5 (acordo com o CADE), dá para mandar ao pagamento no site **desde que a
compra no app apareça na mesma tela**, com comissão de 15% sobre a venda no site em até 7 dias
([Apple](https://developer.apple.com/support/payment-options-on-the-app-store-in-brazil/)). Não construir antes de
precisar.

## 5. Como fica sem Mac

| Etapa | Onde roda |
|---|---|
| Código do app e do núcleo | Aqui (Linux). O projeto do Xcode sai do `ios/project.yml` (XcodeGen). |
| Testes do núcleo (ODSignCore) | Linux, num contêiner `swift:6.2` (local e no GitHub Actions, a cada push). |
| Compilar, testes no simulador e capturas da loja | GitHub Actions `macos-26` (Xcode 26.6, iPhone 17 Pro e Pro Max), disparado à mão. |
| Certificado e perfil de distribuição | `php ios/scripts/asc.php` no Linux, pela API do App Store Connect. |
| Assinar, enviar ao TestFlight | GitHub Actions (`xcodebuild archive` e `-exportArchive` com destino upload). |
| Testar no aparelho | TestFlight no iPhone (testador interno não passa por revisão). |
| Página do app, privacidade, envio para revisão | App Store Connect, no navegador. |

Custo estimado: US$ 99/ano da Apple. No GitHub, o repositório é público e o minuto de macOS dos executores comuns não é cobrado
(privado, sairia por ~US$ 0,06; um ciclo completo, com testes, capturas e TestFlight, leva ~25–35 minutos). O Codemagic (500 min/mês grátis em
conta pessoal) é a alternativa se o volume crescer. Para um problema que só o Xcode mostre, aluga-se um Mac na nuvem por
um dia (AWS e Scaleway cobram no mínimo 24 h).

Limitações aceitas: sem prévia do SwiftUI nem simulador local, cada ajuste visual leva uns 20–30 min até o iPhone
(CI + processamento do TestFlight); por isso a lógica fica no núcleo testável no Linux e as telas usam só APIs estáveis
do iOS 17. **Nada de macOS virtualizado em PC ou VPS** (fora da licença da Apple).

## 6. Prazos da Apple que afetam o app

- Desde 28/04/2026, envios só com Xcode 26 e SDK do iOS 26 (o CI usa o 26.6).
- **A partir de abril de 2027, SDK do iOS 27** (Xcode 27; no GitHub, hoje só na imagem de prévia `xcode-27`). A opção
  `UIDesignRequiresCompatibility` (desligar o Liquid Glass) deixa de valer com esse SDK: o app já usa o visual padrão.
- Capturas: enviar 6,9" (1320×2868) e 6,3" (1206×2622); a página de especificações da Apple se contradiz desde out/2026.
  Capturas do "iPhone Duo" passam a ser exigidas em abril de 2027 para apps com o SDK 27.1+.
- Classificação etária: questionário novo (desde 31/01/2026) e os descritores de localização compartilhada e namoro
  (atualizações desde 16/11/2026).

## 7. Decisões tomadas e as que ficam com o produto

Tomadas em 14/11/2026 (as que mudaram depois dizem o que vale):

1. App nativo, só iPhone, iOS 17+, português; claro e escuro pela escolha do iPhone; o Liquid Glass de 05/12/2026 deu
   lugar ao layout do app web em 16/12/2026 ([`modulos/app-ios.md`](modulos/app-ios.md) › Design).
2. Login pelo navegador do sistema com PKCE e token por aparelho, até 30/11/2026: hoje o login é nas telas do app (item 3).
3. Sem compra no app (3.1.3(c)). Desde 30/11/2026, login, cadastro e nova senha nas telas do app, com Google e Apple
   (decisão do dono; [`modulos/app-login.md`](modulos/app-login.md)).
4. **Push = o mesmo aviso do sino**, só os de envelopes, para o aparelho com o push permitido, seguindo a preferência
  "no app" de cada tipo. Não é aviso novo pelo celular no sentido do WhatsApp/SMS (CLAUDE.md), mas vale confirmar.
5. Exclusão de conta por pedido à equipe (não automática): documentos e trilhas seguem o prazo legal.

Ficam com o produto: a conta de desenvolvedor (organização, D-U-N-S), a plataforma de CI (GitHub Actions recomendado),
o nome e o texto da página do app, a conta de demonstração, a chave do push (APNs) e o plano B da 3.1.1.

## 8. Próximas versões

- v1.1: enviar a partir de um modelo; corrigir destinatário e estender prazo; extensão de compartilhamento própria
  (hoje o app aparece no "Abrir com" pelos tipos de documento); integração **Apple (push)** em Superadmin ›
  Integrações (hoje a chave vai no `.env`); **Aparelhos conectados** em Meu perfil (desconectar um celular perdido).
- v1.2: login, cadastro e nova senha nas telas do app, com Iniciar sessão com a Apple e Continuar com o Google
  (30/11/2026); depois, widgets e iPad.
- Android: feito em 30/11/2026 com o mesmo backend, as mesmas telas e regras (`docs/modulos/app-android.md`).
