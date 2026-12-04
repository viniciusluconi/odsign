# Concorrência e roadmap de produto (15/11/2026)

O ODSign comparado aos principais SaaS de assinatura eletrônica do Brasil e do exterior, com as lacunas e as
implementações sugeridas. A pesquisa foi feita em 15/11/2026, em páginas oficiais (preços, central de ajuda,
documentação da API, novidades, arquivos `llms.txt` publicados pelos próprios sites). Imprensa e comparativos de
terceiros entram só como apoio, marcados com **[T]** (não confirmado). Preços e recursos mudam rápido: confira antes de
usar em material público. O inventário do ODSign veio do código, do banco de produção (só leitura) e de
[`pendencias.md`](pendencias.md) na mesma data.

Legenda das tabelas: ✓ tem · ◐ parcial ou só em plano alto · ✗ não tem ou não aparece nas fontes oficiais · ? não
confirmado.

## 1. Resumo

**Onde o ODSign já está à frente ou empatado**
1. **Preço por envelope com usuários ilimitados.** Team a R$ 29 por 50 envelopes (40 até 23/11/2026), contra o Start
   da Clicksign a R$ 39 por 20 documentos e 5 usuários (R$ 69 com 50; ver a nota da seção 6), e D4Sign Básico e ZapSign
   Profissional a R$ 39,90 por 20.
2. **WhatsApp incluído em todos os planos** (convite, lembrete, concluído e códigos). A Clicksign só tem a partir do
   Plus (R$ 59 com 20 documentos), a D4Sign a partir do Avançado (R$ 59,90) e a ZapSign cobra R$ 0,50 por envio fora do plano Equipe. Só
   a Autentique também inclui.
3. **Provas em todo documento:** carimbo do tempo, selo ICP-Brasil da operadora e verificação pública por hash e link
   curto. D4Sign e Autentique não mostram carimbo do tempo nem verificação pública nas fontes oficiais; a ZapSign só tem
   carimbo no Enterprise.
4. **Documento pessoal e selfie com documento sem custo por uso.** Os concorrentes cobram de R$ 1,50 a R$ 5,00, mas
   com comparação facial e prova de vida, que o ODSign não tem: não venda a selfie como biometria.
5. **App nativo do iPhone.** Nenhum dos quatro brasileiros tem app próprio confirmado para enviar e acompanhar (a
   D4Sign tem um app para ler o chip do passaporte).
6. **Atendimento com IA** no WhatsApp, no app e no site (a D4Sign tem o Help.AI; os outros, não confirmado).

**Onde está atrás dos quatro brasileiros (Clicksign, D4Sign, ZapSign e Autentique)**
1. Papel na assinatura ("assinar como") e testemunha.
2. Rubrica.
3. Biometria com comparação facial, prova de vida e base oficial (Serpro).
4. Certificado ICP-Brasil de quem assina.
5. API com ambiente de testes (sandbox) e com incluir ou trocar signatário depois do envio; em três deles, também
   assinatura embutida.
6. Conectores sem código (Zapier, Make ou n8n). Servidor MCP em três (Clicksign, ZapSign e Autentique; a D4Sign
   anuncia para breve).
7. Marca própria em algum plano, inglês para quem assina e SSO nos planos altos.

**Onde ninguém no Brasil está forte (oportunidade)**
- **Cobrança no ato da assinatura** (Pix, boleto, cartão): nenhum dos quatro oferece (lá fora, Docusign, PandaDoc e
  DocuSeal têm).
- **App para quem envia**, com Android (75% a 79% dos celulares no Brasil).
- **Gestão de contratos com IA que extrai os dados**: só a D4Sign tem gestão de contratos, e ninguém preenche
  vigência e valores com IA.

**Ordem sugerida** (detalhes na seção 5)

| Onda | Foco | Itens |
|---|---|---|
| 1 | O básico que o mercado brasileiro já tem, com pouco esforço | papel na assinatura e testemunha, rubrica, corrigir envelope em andamento, envio em massa, documentos pedidos a quem assina, créditos e pacote de envelopes, ajustes rápidos na assinatura, 2FA, atividades e download em massa, antiabuso |
| 2 | Identidade forte, integração e automação | biometria por crédito, CPF conferido, ICP-Brasil feita fora e validada, modelos com variáveis, API completa com sandbox e assinatura embutida, MCP e conectores, marca própria, link público, cobrança no ato, campos opcionais |
| 3 | Contratos, IA e empresas maiores | ICP-Brasil em nuvem e A3, gestão de contratos, IA nos documentos, Pix, SSO e grupos, presencial com anfitrião, aprovação interna, idiomas, Android, provas mais fortes, aceite por clique, ISO 27001 |

**Ajustes comerciais sem código** (seção 6): lembretes automáticos em todos os planos pagos e modelos fora do Corporate
(os quatro brasileiros têm lembretes na entrada); SMS e identidade vendidos por crédito; atenção ao topo, onde a
Autentique dá documentos ilimitados por R$ 99.

## 2. Quem foi analisado

### Brasil

| Player | Perfil | Primeiro plano pago | Como cobra | O que se destaca em 2025–2026 |
|---|---|---|---|---|
| **Clicksign** | Líder brasileira, do pequeno negócio à grande empresa; ISO 27001 e 27701; 3 milhões de contratos por mês | Start R$ 69/mês (20 docs, 5 usuários, sem WhatsApp); Plus R$ 99; Automação R$ 135; Avançado sob proposta. As páginas antigas mostram R$ 39, R$ 59 e R$ 85 | Documentos por faixa, usuário extra R$ 15, autenticação por uso (R$ 1,50 a R$ 4,50), documento excedente R$ 2,40 a R$ 6,90 | 18 formas de autenticação (Pix, Serpro, prova de vida, documentoscopia); WhatsApp de ponta a ponta, com assinatura no chat; MCP Server (07/2026); ClickFlow (formulário, KYC e assinatura); Click.AI |
| **D4Sign** | Grupo Zucchetti; rebranding em 08/2026 como "muito mais que assinatura"; 80 mil clientes ativos | Básico R$ 39,90 (20 envios, usuários ilimitados); Avançado R$ 59,90 (WhatsApp); Profissional R$ 79,90 (gestão de contratos, IA, API Premium) | Documentos enviados por mês; SMS e biometria por créditos, sem preço público | Gestão de contratos (vencimentos, cofres, etiquetas, busca por OCR, minutas com versões); D4Sign.AI (resumo e chat); Pix, vídeo-selfie, D4Sign Score com a CNH/gov.br, NFC do passaporte; ISO 27001 e 27018 |
| **ZapSign** | Da Truora (Colômbia) desde 2022; autoridade certificadora ICP-Brasil própria desde 03/2026; pt, es e en | Grátis (3 docs); Profissional R$ 39,90 (20 docs, 10 usuários) a R$ 149,90 (ilimitado); Equipe com API R$ 69,90 a R$ 259,90 (30 usuários) | Documentos e usuários; extras com preço público: WhatsApp R$ 0,50, ICP R$ 0,50, comparação facial ou prova de vida R$ 1,50, identidade completa R$ 5,00, antecedentes R$ 8,90 | AC própria (certificado incluso no Equipe); MCP oficial de código aberto com mais de 25 ferramentas; SDKs TypeScript, Java e Go; modelos DOCX com formulário e link público; ISO 27001 |
| **Autentique** | Grátis para começar; forte no setor público (4 mil órgãos); NPS 87 divulgado | Grátis (10 docs/mês, usuários ilimitados, WhatsApp e SMS); Profissional R$ 99/mês ou R$ 999/ano (ilimitado); Corporativo a partir de R$ 2.000 | API por chamada em todos os planos (R$ 0,06 por documento criado); biometria por créditos | Documentos ilimitados a R$ 99; plano grátis para governo; MCP com OAuth e PKCE; Serpro e prova de vida (12/2025) |
| **Assinafy** | PME e integração por API | Standard R$ 39,90 (250 docs); Pro R$ 79,90 (500); grátis com 10 | Documentos por mês, usuários e signatários ilimitados, créditos avulsos (WhatsApp a 0,45 crédito) | O menor preço por documento do mercado; API grátis em todos os planos |
| **Contraktor** | Gestão de contratos (CLM) com assinatura; 2.500 clientes [T] | Sob consulta | — | CLM 3.0 e "primeiro MCP para contratos do Brasil" (06/2026) [T] |
| **SuperSign** | Desafiante em crescimento [T] | ? | ? | De ~200 para ~1.000 clientes em um ano, operação nos EUA, módulo de identidade com detecção de fraude em desenvolvimento [T] |
| ICP-Brasil: Lacuna, BRy, Certisign, Soluti (BirdID), Valid (VIDaaS), Safeweb (SafeID), Serpro (NeoSigner) | Infraestrutura para assinar com certificado | Sob proposta | Licença, mínimo mensal ou por assinatura | APIs para levar o certificado de quem assina a um SaaS, sempre por contrato; o A1 deve sumir até 2029 [T] |
| Identidade: Serpro Datavalid, unico, CAF, idwall | Biometria e dados oficiais | Por consulta | Faixas por volume | Datavalid v5 (06/2026: rosto, dados e QR Code da CNH numa requisição); unico IDCloud para pequenas empresas pela Didit (09/2026, US$ 0,20 a US$ 0,35 [T]); e-Notariado exige prova de vida desde 01/06/2026 |

### Exterior

| Player | Perfil | Entrada | Como cobra | O que se destaca em 2025–2026 |
|---|---|---|---|---|
| **Docusign** | Líder global (1,8 milhão de clientes); plataforma IAM (Navigator, Maestro, Iris), com cerca de 40 mil clientes | Personal R$ 45/mês (5 envelopes); Standard R$ 105/usuário; Business Pro R$ 170/usuário (envio em massa, Web Forms, PowerForms, Payments); IAM a partir de US$ 40/usuário | Por usuário com cota (100 envelopes por usuário por ano); SMS a partir de R$ 2 por entrega; verificação de identidade a partir de US$ 2,40; WhatsApp como complemento; ICP-Brasil só no Enhanced, por vendas | IA para quem assina em português (04/2026), detecção de campos por IA (01/2026), Web Forms com IA (06/2026), MCP para todos (30/09/2026), agentes e Agent Studio (EUA), IAM com envio ilimitado pelo app |
| **Adobe Acrobat Sign** | Assinatura dentro do Acrobat; forte em governo, Microsoft 365, Salesforce e Workday | Acrobat Standard R$ 88/licença; Pro R$ 125 (envio em massa, formulários web, modelos, logo); Studio R$ 155 | Por licença, sem cota de uso nos planos de equipe; autenticações "premium" (telefone, WhatsApp, documento) medidas | Código pelo WhatsApp (04/2025), resumo por IA compartilhado com quem assina (09/2026, só no Sign Solutions), novo editor de campos (09–10/2026), o Reader como validador universal (com a ICP-Brasil) |
| **Dropbox Sign** | Assinatura simples e API forte | Essentials US$ 15/mês; Standard US$ 25/usuário; API a partir de US$ 75/mês | Por usuário; API por volume | API com modo de teste grátis, assinatura embutida, escolha de onde guardar os documentos (09/2026) |
| **PandaDoc** | Propostas e documentos de venda com assinatura | Grátis (5 docs); Starter US$ 19/assento; Business US$ 49 | Por assento, mais créditos para API e automação | Cotações com catálogo de produtos, pagamento no ato, caixa de entrada de quem assina, CLM para PMEs (09/2025), MCP (09/2025), app no ChatGPT (07/2026) |
| **SignNow** | Barato e com automação (airSlate) | ~US$ 8/usuário [T] | Por usuário, com limite de convites por ano [T] | MCP (03/2026), app no ChatGPT, API de geração de documentos (04/2026) |
| **Zoho Sign** | Ecossistema Zoho | Grátis (5 envelopes) | Por usuário, mais créditos (SMS, identidade, carimbo) | WhatsApp para compartilhar e autenticar (2025), SignForms, delegação, comentários, retenção e descarte (beta) |
| **Yousign (virando Youtrust)** | Europa, eIDAS | Grátis (2); One 9 €; Plus 23 €/usuário | Por usuário, créditos de identidade, assinatura qualificada a partir de 10 € | Avançada e qualificada como adicionais, Document Trust (IA contra documento falso, 06/2026), coleta de documentos, conector MCP (06/2026) |
| **SignWell** | Barato com API | Grátis (3 docs); Light US$ 10 | Por remetente; API de US$ 0,85 a US$ 0,20 por documento | Documentos ilimitados e assinatura embutida em todos os planos |
| **DocuSeal** (código aberto, AGPL) | Formulários PDF com assinatura e API | Grátis; Pro US$ 20/usuário | API a US$ 0,20 por documento; SMS e identidade por uso | DOCX com variáveis (03/2026), detecção de campos por visão computacional (11/2025), links públicos com QR, Stripe e PayPal, MCP (03/2026), apps iOS (10/2026) e Android (11/2026) |
| **Documenso** (código aberto, AGPL) | "Docusign aberto" | Grátis (5 docs); Teams US$ 40; Platform US$ 250 | Por plano; Platform ilimitado com marca própria | Prazo por destinatário, marca na página de assinatura, certificado qualificado externo por CSC 2.0 (06/2026), antiabuso em contas grátis (10/2026) |

**Movimentos do mercado em 2026**
- **Consolidação:** D4Sign no Grupo Zucchetti, ZapSign na Truora (e virando autoridade certificadora), Clicksign com
  diretor de receita novo (09/2026) [T].
- **Preços subindo no líder:** a Clicksign foi de R$ 39 para R$ 69 no Start; D4Sign (11/2026), ZapSign (09/2026) e
  Autentique (09/2026) refizeram as tabelas.
- **Onda do MCP:** Clicksign (07/2026), ZapSign e Autentique já têm; D4Sign anuncia; lá fora, PandaDoc (09/2025),
  SignNow e DocuSeal (03/2026), Yousign (06/2026) e Docusign (para todos desde 30/09/2026); a Contraktor (06/2026) leva o
  MCP aos contratos.
- **Identidade forte e barata:** comparação facial e prova de vida a R$ 1,50, base do Serpro a R$ 4,50 ou R$ 5,00, e a
  unico chegando a pequenas empresas.
- **Da assinatura para o contrato:** D4Sign, Contraktor, PandaDoc e o IAM da Docusign vendem gestão de contratos com IA.
- **IA para quem assina:** resumo e perguntas durante a assinatura na Docusign (em português desde 04/2026) e resumo na
  Adobe (09/2026); aqui, na Clicksign e na D4Sign.

## 3. O ODSign hoje

| Módulo | O que já existe | O que falta (boa parte já está em `pendencias.md`) |
|---|---|---|
| Envio e fluxo | Envelope com vários documentos (PDF; Word convertido pelo Gotenberg). Ordem de assinatura. Papéis **Assinatura obrigatória**, **Assinatura presencial**, **Apenas cópia** e **Apenas visualização**. Mensagem, prazo, lembretes e expiração. Reenviar, corrigir (só antes da primeira assinatura), anular e recusar com motivo, copiar, **Assinar agora**. Modelos com papéis. Agenda de contatos com CPF/CNPJ e empresa. Envio sem posicionar campos: a assinatura vai para a trilha. | Papel na assinatura (testemunha, fiador...), rubrica, envio em massa, delegar, comentários, documentos pedidos a quem assina, assinatura presencial com anfitrião, corrigir depois de alguém assinar, campos preenchíveis no fluxo novo |
| Canais | E-mail no layout próprio. WhatsApp da plataforma (convite, lembrete, concluído e códigos; ilimitado nos planos à venda). SMS com dois provedores e reserva automática, mas com **cota 0 nos planos à venda** (o cliente não usa hoje). Links curtos no próprio app (`/s/{token}`). | SMS vendido por crédito |
| Autenticação | Link pessoal, assinatura manuscrita desenhada, token por e-mail, SMS ou WhatsApp, documento pessoal (frente e verso pela câmera, OCR no próprio servidor), selfie com documento (detecção de rosto local), código de acesso, CPF ou CNPJ antes de assinar (com o CNPJ alfanumérico). | Combinar formas (ex.: token + selfie), comparação facial com prova de vida, base oficial, CPF na Receita, geolocalização, certificado ICP-Brasil de quem assina (hoje a regra é "participantes nunca assinam com ICP-Brasil") |
| Provas | Trilha A4 anexada ao PDF no padrão da Clicksign. Carimbo do envelope em cada página. SHA-256. Carimbo do tempo RFC 3161 (FreeTSA). Selo eletrônico ICP-Brasil da operadora (PAdES AD-RB) no documento assinado e no comprovante. Verificação pública por hash (`verificar.odsign.com.br`). ZIP com a trilha completa. | Carimbo do tempo de ACT ICP-Brasil, validação de longo prazo, PDF/A, `.p7s` |
| Gestão | Pastas, busca global, filtros, ações em lote, CSV, exclusão definitiva com confirmação (02/12/2026; antes, lixeira com Desfazer), relatórios (enviados, concluídos, taxa e tempo médio), central de notificações. | Etiquetas, vigência e vencimentos, busca no conteúdo do PDF, download em massa, exclusão definitiva pelo cliente, log de atividades para o administrador |
| Equipe e acesso | **Administrador**, **Remetente** e **Visualizador**. Usuários ilimitados nos planos à venda. Login no app com senha, Google ou código por SMS. | 2FA, SSO, grupos/departamentos, perfis personalizados |
| Desenvolvedores | API REST v1 com 7 rotas (listar, criar, ver, enviar, reenviar e anular envelope; eventos; downloads). Webhooks com 9 eventos e assinatura. OpenAPI 3.1 com console no navegador. | Modelos e destinatários pela API, assinatura embutida, contatos, sandbox, SDKs, idempotência, servidor MCP, Zapier/Make/n8n |
| Celular | App do iPhone: lista, detalhes, **Assinar agora**, reenviar, anular, enviar pela câmera ou pelo "Abrir com", push. | Android |
| Atendimento | Assistente de IA (Claude) no WhatsApp, no app e no site, com a equipe assumindo no Atendimento. Central de ajuda com ~75 artigos. | — |
| Comercial | Starter grátis por 30 dias (10 envelopes), Team R$ 29 (50), Business R$ 69 (150), Corporate R$ 149 (400) e Enterprise R$ 349 (1.000), com 16% de desconto sobre a tabela (catálogo de 23/11/2026; antes, 5, 40, 140 e 300 envelopes, sem o Enterprise). Usuários, WhatsApp e armazenamento ilimitados. Cupons, teste grátis por plano, cancelamento pelo próprio cliente. Pix, boleto e cartão pelo Asaas. | Envelope avulso/pacote extra, créditos (SMS, biometria, ICP, IA) |

**Recursos por plano hoje** (Superadmin › Planos, conferido no site): pastas, relatórios, ações em lote e conversão de
Word só a partir do Business; modelos, webhooks, código de acesso e lembretes automáticos com validade só no Corporate.
A seção 6 volta a isso.

## 4. Comparativo com os brasileiros

| Recurso | ODSign | Clicksign | D4Sign | ZapSign | Autentique |
|---|---|---|---|---|---|
| **Envio e fluxo** | | | | | |
| Vários documentos por envelope | ✓ | ✓ | ✓ | ✓ (até 10) | ✗ |
| Ordem de assinatura | ✓ | ✓ | ✓ | ✓ | ✓ |
| Papel na assinatura e testemunha | ✗ | ✓ (mais de 80) | ✓ (13 e próprios, quórum) | ✓ (texto livre) | ✓ (4) |
| Quem só acompanha ou recebe cópia | ✓ | ✓ | ✓ | ✓ | ✓ |
| Presencial com anfitrião | ◐ (papel sem fluxo) | ✓ | ✓ | ✗ | ✗ |
| Assinar vários envelopes de uma vez | ✗ | ✓ | ◐ | ◐ (Equipe) | ✗ |
| Envio em massa por planilha | ✗ | ◐ (Automação) | ✓ | ✓ (CSV, 50 linhas) | ✗ |
| Lembretes automáticos | ◐ (só Corporate) | ✓ | ✓ | ✓ | ✓ |
| Rubrica | ✗ | ✓ | ✓ | ✓ (por âncora) | ◐ |
| Documentos pedidos a quem assina | ✗ | ◐ (Automação) | ✓ | ✗ | ✗ |
| Incluir ou trocar signatário depois do envio | ◐ (antes da 1ª assinatura) | ✓ | ✓ | ✓ | ✓ |
| Delegar a assinatura | ✗ | ✗ | ✗ | ◐ (Equipe) | ✗ |
| Leitura obrigatória | ✗ | ? | ✓ (assinatura guiada) | ✗ | ✓ |
| Aceite por clique | ✗ | ✓ (API e WhatsApp, pago) | ✗ | ✓ (OneClick) | ✗ |
| **Modelos e formulários** | | | | | |
| Modelos | ◐ (só Corporate) | ◐ (Automação) | ✓ | ✓ | ✓ |
| Modelo com variáveis e formulário | ✗ | ◐ (Automação) | ✓ (Word e HTML) | ✓ (DOCX) | ◐ |
| Link ou formulário público | ✗ | ◐ (Automação) | ◐ (Power Form) | ✓ | ✗ |
| Campos preenchidos por quem assina | ◐ (editor fora do fluxo) | ? | ◐ | ✓ | ◐ |
| **Canais** | | | | | |
| WhatsApp (convite e token) | ✓ (todos os planos) | ◐ (Plus) | ◐ (Avançado) | ◐ (R$ 0,50 por envio) | ✓ |
| Assinar dentro do WhatsApp | ✗ | ✓ | ? | ✗ | ✗ |
| SMS | ◐ (cota 0 nos planos) | ✓ | ◐ (pago) | ◐ (planos com API) | ✓ |
| **Autenticação e identidade** | | | | | |
| Token por e-mail, SMS ou WhatsApp | ✓ | ✓ | ✓ | ✓ | ✓ |
| Combinar formas (ex.: token + selfie) | ✗ (uma por signatário) | ✓ | ? | ◐ | ◐ |
| Documento e selfie com documento | ✓ (sem custo, sem comparação) | ✓ (Plus) | ✓ | ✓ | ✓ |
| Comparação facial e prova de vida | ✗ | ✓ (R$ 1,50) | ✓ | ✓ (R$ 1,50) | ✓ (créditos) |
| Base oficial (Serpro, CNH, gov.br) | ✗ | ✓ (R$ 4,50) | ✓ | ✓ (R$ 5,00) | ✓ |
| CPF conferido na Receita | ✗ | ? | ✗ | ✓ | ✗ |
| Pix | ✗ | ✓ | ✓ | ✗ | ✗ |
| Certificado ICP-Brasil de quem assina | ✗ | ✓ | ✓ (A1, A3, nuvem) | ✓ (AC própria, R$ 0,50) | ✓ (A1, A3, nuvem) |
| Geolocalização | ✗ | ✓ | ✓ | ✗ | ✗ |
| **Provas** | | | | | |
| Trilha anexada ao PDF | ✓ | ✓ | ✓ | ✓ | ✓ |
| Carimbo do tempo | ✓ (todos os planos) | ✓ | ✗ | ◐ (Enterprise) | ✗ |
| Verificação pública | ✓ (hash e link curto) | ✓ (inclusive impresso) | ✗ | ✗ | ✗ |
| PDF/A | ✗ | ? | ✗ | ◐ | ✓ |
| **Gestão e contratos** | | | | | |
| Pastas | ◐ (Business e Corporate) | ✓ | ✓ (cofres) | ✓ | ✓ |
| Etiquetas e busca no conteúdo | ✗ | ? | ✓ (OCR) | ✗ | ✗ |
| Vigência e alertas de vencimento | ✗ | ✗ (parceira Netlex) | ✓ (Profissional) | ✗ | ◐ |
| Download em massa | ✗ | ✓ | ✗ | ✗ | ✗ |
| **IA** | | | | | |
| Resumo ou chat com o documento | ✗ | ✓ (Plus) | ✓ (Profissional) | ✗ | ✗ |
| Servidor MCP | ✗ | ✓ | ✗ (em breve) | ✓ | ✓ |
| Atendimento com IA | ✓ (WhatsApp, app, site) | ? | ✓ | ? | ? |
| **Desenvolvedores e integrações** | | | | | |
| API REST | ◐ (7 rotas) | ✓ | ✓ | ✓ (com SDKs) | ✓ (GraphQL) |
| Ambiente de testes (sandbox) | ✗ | ✓ | ✓ | ✓ | ✓ |
| Assinatura embutida | ✗ | ✓ | ✓ | ✓ | ✗ |
| Webhooks | ✓ | ✓ | ✓ | ✓ | ✓ |
| Zapier, Make ou n8n | ✗ | ✓ | ✓ | ✓ | ◐ (Make) |
| CRM nativo | ✗ | ✓ (Salesforce, HubSpot) | ✓ (HubSpot, Bitrix24) | ✓ (HubSpot) | ✗ |
| Marca própria | ✗ | ◐ (Plus) | ✓ | ✓ | ◐ |
| **Equipe, segurança e outros** | | | | | |
| Usuários ilimitados | ✓ | ✗ (5 ou 10) | ✓ | ✗ (10 ou 30) | ✓ |
| 2FA no login | ✗ | ✓ (aplicativo autenticador) | ✗ | ✗ | ✗ |
| SSO | ✗ | ◐ | ✓ | ◐ (Enterprise) | ◐ |
| ISO 27001 | ✗ | ✓ | ✓ | ✓ | ✗ |
| Idiomas para quem assina | pt | pt, en | pt, en, es | pt, en, es | pt, en |
| App próprio para enviar | ✓ (iPhone) | ✗ | ◐ | ✗ | ✗ |
| Cobrança no ato da assinatura | ✗ | ✗ | ✗ | ✗ | ✗ |
| **Entrada** | | | | | |
| Grátis | 30 dias, 10 envelopes (5 até 23/11/2026) | teste de 14 dias | teste de 30 dias | 3 docs por mês | 10 docs por mês |
| Primeiro plano pago | R$ 29: 50 envelopes (40 até 23/11/2026), usuários ilimitados | R$ 39: 20 docs, 5 usuários (página de 23/11/2026; o R$ 69 de antes é o preço com 50) | R$ 39,90: 20 envios, usuários ilimitados | R$ 39,90: 20 docs, 10 usuários | R$ 99: ilimitado |

### Docusign e Adobe: para onde o mercado vai

- **IA para quem assina virou padrão.** Resumo e perguntas durante a assinatura na Docusign (01/2026, em português desde
  04/2026) e resumo compartilhado na Adobe (09/2026), sempre com o remetente no controle e o aviso de que é informativo.
  No Brasil, Clicksign e D4Sign já têm.
- **Preparação automática.** A IA detecta os campos e o tipo de acordo (Docusign, 01/2026) e transforma o PDF num
  formulário guiado para o celular (AI-Assisted Web Forms, 06/2026).
- **Agentes e MCP.** O MCP da Docusign está aberto a todos desde 30/09/2026 (Claude, ChatGPT, Gemini, Copilot); agentes
  e Agent Studio seguem em acesso antecipado nos EUA.
- **Da assinatura para a gestão de acordos.** O IAM da Docusign (repositório com extração por IA, obrigações e fluxos)
  vende envio ilimitado pelo app; a Adobe faz o mesmo pelo lado do documento (PDF Spaces e AI Assistant).
- **Identidade como camada de confiança.** Documento com vídeo-selfie e prova de vida, mais de 70 provedores de
  identidade federados, verificação de e-mail e celular e o botão de denunciar abuso no WhatsApp (Docusign, 09/2026).
- **Mensageria cobrada à parte.** WhatsApp e SMS viraram complementos medidos (SMS a partir de R$ 2 por entrega na
  Docusign; o código pelo WhatsApp da Adobe gasta uma transação "premium").

**Fraquezas dos globais no Brasil, que viram argumento de venda:** preço por usuário (R$ 105 a R$ 170 na Docusign), cota
de 100 envelopes por usuário por ano, SMS a R$ 2 e WhatsApp como complemento, ICP-Brasil e autenticação por SMS só no
Enhanced e pela equipe de vendas, nenhuma base oficial brasileira confirmada e nenhuma região de dados no Brasil.

**O que vale trazer agora:** IA para quem assina (3.3), detecção de campos e PDF virando formulário (2.10 e 2.8), MCP
mínimo (2.6), conferir o documento selado no Acrobat Reader (3.10) e os papéis de aprovador e de quem preenche (1.1 e
3.7). **Não vale agora:** Agent Studio, CLM de grande empresa, FedRAMP, eIDAS, notário remoto e residência de dados em
várias regiões.

## 5. Implementações sugeridas

Esforço no ritmo atual do projeto: **P** pequeno (dias) · **M** médio (uma a duas semanas) · **G** grande (um mês ou
mais). "Como" aponta o ponto de partida no código, não a lista completa de arquivos. A ordem dentro de cada onda é a de
prioridade.

### Onda 1 — o básico que o mercado brasileiro já tem

#### 1.1 Papel na assinatura ("assinar como") e testemunhas · P · todos os planos
- **Quem tem:** os quatro. Clicksign (mais de 80 papéis; a mesma pessoa pode entrar com papéis diferentes), D4Sign (13
  e os próprios, com quórum), ZapSign (texto livre: "Assinou como testemunha"), Autentique (assinar, testemunha,
  aprovar, reconhecer).
- **Por quê:** contrato brasileiro diz quem é quem. Imobiliárias (locador, locatário, fiador) e advocacia (partes,
  testemunhas, procurador) são dois dos cinco segmentos do site.
- **Como:** `recipients.sign_as` com a lista em `Recipient::SIGN_AS` (Parte, Contratante, Contratado, Testemunha,
  Fiador, Avalista, Locador, Locatário, Comprador, Vendedor, Procurador, Representante legal, Interveniente, Anuente,
  Aprovar, Acusar recebimento) e **Outro** com texto livre. Escolha em Preparar (`Envelopes/Prepare.vue`), ao lado da
  forma de autenticação, com o padrão vindo do papel do modelo. A página de assinatura diz "Você vai assinar como
  testemunha"; a trilha (`App\Support\Trail`) mostra o papel em Assinaturas e no Log, e "Aprovar" e "Acusar
  recebimento" trocam o verbo. Entra na API, nos webhooks e no `Presenter` (contrato + `api:spec`). Conferir em
  `EnvelopeService` a regra de destinatário repetido, para a mesma pessoa poder ser representante legal e fiadora.

#### 1.2 Rubrica em todas as páginas · P · todos os planos
- **Quem tem:** os quatro (D4Sign por posição; ZapSign por âncora, em todas as ocorrências) e a Assinafy.
- **Por quê:** "rubricar todas as folhas" ainda aparece em contratos de locação, honorários e RH.
- **Como:** opção do envelope e do modelo **Rubricar todas as páginas**, desligada por padrão. Na conclusão, o
  `PdfService` desenha na margem de cada página as iniciais adotadas de cada signatário, junto do carimbo do envelope
  que já sai em todas as páginas, antes do SHA-256. A trilha registra "Rubricas aplicadas em N páginas".

#### 1.3 Corrigir o envelope em andamento · M · todos os planos
- **Quem tem:** os quatro. Clicksign (**Editar envelope** em processo inclui signatário e edita os dados; só sai quem
  não assinou; prazo editável), D4Sign, ZapSign e Autentique (incluir, trocar e retirar), Docusign (corrigir sem gastar
  envelope) e Adobe (retirar destinatário sem cancelar, 2026).
- **Por quê:** hoje a correção só vale antes da primeira assinatura. Um e-mail errado do fiador obriga a anular e
  recomeçar, e quem já assinou assina de novo.
- **Como:** com alguém já tendo assinado, permitir incluir signatário, trocar o contato ou a forma de envio de quem
  ainda não assinou, retirar quem não assinou e estender o prazo. O documento não muda, então as assinaturas colhidas
  valem; quem já assinou recebe aviso da mudança, e cada mudança vai para a trilha. Na API, pelas rotas de
  destinatários da 2.5. O app do iPhone já prevê isso na v1.1.

#### 1.4 Envio em massa por planilha · M · Business e Corporate
- **Quem tem:** D4Sign (Excel, por e-mail e WhatsApp), ZapSign (CSV, até 50 linhas por lote), Clicksign (plano
  Automação, R$ 135), Docusign, Adobe, Zoho, Yousign e DocuSeal.
- **Por quê:** RH (aditivo ou termo para todos os funcionários), imobiliárias (renovações), escolas e associações.
- **Como:** botão **Enviar em massa** no modelo. Planilha CSV (XLSX com `openspout/openspout`) com uma linha por
  envelope e colunas por papel (nome, e-mail, celular, CPF, forma de envio e de autenticação) e, depois da 2.4, as
  variáveis. Prévia conferindo cada linha (`Phone`, `TaxId`, e-mail, repetidos) e o saldo do plano antes de enviar.
  Tabela `envelope_batches` (conta, modelo, usuário, total, criados, com erro, situação) e `envelopes.batch_id`; job na
  fila, em blocos, respeitando as cotas. Tela do lote com o progresso e os erros por linha, filtro **Lote** na lista,
  aviso no sino ao terminar, `POST /batches` na API e evento `batch.completed`.

#### 1.5 Documentos pedidos a quem assina · M · todos os planos
- **Quem tem:** D4Sign (`upload_allow`), Clicksign (plano Automação), Yousign (coleta de documentos), Docusign.
- **Por quê:** admissão no RH (RG, comprovante de residência), locação (comprovante de renda), procurações.
- **Como:** em Preparar, por signatário, **Pedir documentos** (itens com nome, instrução e obrigatório ou opcional, com
  listas prontas: admissão, locação). Na assinatura, um passo antes de assinar para enviar arquivo (PDF, JPG ou PNG) ou
  foto. Arquivos cifrados no disco de documentos, tabela `recipient_attachments` (item, arquivo, SHA-256, tamanho),
  vistos pelo remetente e pelos administradores com cada visualização na trilha, como o documento pessoal. A trilha
  lista o nome e o SHA-256 de cada anexo; os arquivos vão no ZIP. Decidir se as imagens entram na página Anexos, que
  todas as partes recebem.

#### 1.6 Pacote de envelopes extras e créditos · M · planos pagos
- **Quem tem:** Clicksign (documento excedente de R$ 2,40 a R$ 6,90), ZapSign (R$ 2,50 em créditos pré-pagos que não
  expiram; 50 créditos de boas-vindas), Autentique (créditos de validação que não expiram), Assinafy (créditos; WhatsApp
  a 0,45 crédito por signatário), Zoho, Yousign e DocuSeal (créditos de SMS e de identidade).
- **Por quê:** hoje quem estoura o limite só tem a troca de plano, e o que tem custo variável (biometria, ICP, SMS, IA)
  precisa de um jeito de cobrar por uso.
- **Como:** tabelas `account_credits` (tipo: envelope, sms, biometria, icp, ia; quantidade; validade; origem compra,
  cortesia ou plano) e `credit_usages`. Compra avulsa por Pix ou cartão no Asaas, em Plano e cobrança.
  `Account::limit()` soma o saldo ao limite do mês. Os avisos de 80% e 100% do limite (sino e jornada) ganham **Comprar
  envelopes** (o assistente de IA, que também ofereceria, saiu em 01/12/2026).

#### 1.7 Ajustes rápidos na assinatura · P cada · todos os planos
- **Leitura obrigatória** (Autentique; a D4Sign tem a "assinatura guiada", que obriga a revisar as cláusulas
  críticas): opção do envelope que só libera **Assinar** depois de rolar o documento até o fim, registrado na trilha.
- **Geolocalização** (Clicksign e D4Sign), opcional ou exigida por envelope: a permissão do navegador, com latitude,
  longitude e precisão na trilha.
- **Agendar o envio** (D4Sign): data e hora em Preparar, com o envio pela fila.
- **Esconder e-mail e celular na trilha** que vai às partes (ZapSign), mostrando-os mascarados.
- **Confirmar com o Google** (a Autentique aceita Google, Microsoft e Facebook): forma de autenticação que reaproveita o
  `GoogleOAuth` do login e confere o e-mail do Google com o do destinatário.
- **Endereço de volta depois de assinar** (ZapSign), para quem integra.

#### 1.8 Verificação em duas etapas (2FA) · M · todos os planos
- **Quem tem:** Clicksign (aplicativo autenticador no login: Google Authenticator, Microsoft Authenticator ou Authy).
  D4Sign, ZapSign e Autentique não anunciam; todos têm SSO nos planos altos.
- **Por quê:** é pergunta de todo questionário de segurança e protege contas que mandam documentos pelo número de
  WhatsApp que é de todos. Empata com a Clicksign e passa os outros três.
- **Como:** TOTP (aplicativo autenticador, RFC 6238) e, como alternativa, código pelo WhatsApp ou SMS
  (`VerificationCodes`), pedido no login depois da senha e antes do `LoginHandoffs::complete`. Códigos de
  recuperação; **Exigir 2FA de todos os usuários** em Configurações › Dados da empresa; obrigatório para o Superadmin, que hoje
  entra só com e-mail e senha. Entrar pelo Google pode dispensar o segundo fator (decisão).

#### 1.9 Atividades da conta, download em massa e exclusão definitiva · P a M · todos os planos
- **Quem tem:** Clicksign (download em massa em todos os planos; logs de auditoria e backup no Avançado), Documenso
  (ZIP em lote).
- **Por quê:** o administrador quer saber quem fez o quê, guardar cópia de tudo e, ao sair, levar os documentos. Fecha
  também duas lacunas de `pendencias.md`.
- **Como:** Configurações › Atividades com o `ActivityLog` da conta (só administradores, filtro por pessoa e ação,
  CSV). **Baixar em massa** na lista (seleção ou período): job gera o ZIP com os assinados e as trilhas e avisa no sino
  e por e-mail, com link válido por 7 dias. **Excluir para sempre** na lixeira, com confirmação e registro (decidir o
  que fica das provas e da verificação pública). Feito de outro jeito em 02/12/2026: a Lixeira saiu e todo Excluir
  apaga de vez, com as provas e os arquivos (`docs/modulos/envelopes-send.md`).

#### 1.10 Antiabuso nas contas novas · P · Starter
- **Quem tem:** Documenso (avisos automáticos para contas grátis novas suspeitas, 10/2026), Docusign (botão para
  denunciar abuso nas mensagens do WhatsApp, 09/2026).
- **Por quê:** o número de WhatsApp é um só para todas as contas. Um cliente usando o Starter para golpe (convite falso
  com link) derruba a qualidade do número na Meta para todos.
- **Como:** limites nos primeiros dias (destinatários por envelope e por dia), conferência de links e palavras
  suspeitas na mensagem do envelope, retenção para revisão no Superadmin da conta nova com envio fora do padrão e aviso
  de plataforma quando a classificação de qualidade do número cair. **Denunciar abuso** no convite e na página de
  assinatura, para quem recebe um envelope que não esperava.

### Onda 2 — identidade forte, integração e automação

#### 2.1 Biometria facial com prova de vida, base oficial e formas combinadas · M a G · crédito
- **Quem tem:** os quatro. Clicksign (comparação facial R$ 1,50; Biometria Serpro R$ 4,50; documentoscopia R$ 4,50;
  selfie dinâmica; nada cobrado se o serviço cair), ZapSign (comparação ou prova de vida R$ 1,50; identidade completa
  com Serpro e CPF na Receita R$ 5,00; antecedentes R$ 8,90), D4Sign (vídeo-selfie, D4Sign Score contra a foto da
  CNH/gov.br com o limiar escolhido por quem envia, NFC do passaporte), Autentique (documento + selfie com comparação = 3
  créditos; com prova de vida = 8; aprovação manual quando a automática falha). O e-Notariado exige prova de vida desde
  01/06/2026. Lá fora, Docusign (documento com vídeo-selfie e prova de vida, a partir de US$ 2,40 por tentativa) e Adobe.
- **Por quê:** separa "tem a foto de um documento" de "é essa pessoa". Crédito, locação e RH pedem isso, e hoje o ODSign
  confere só a presença do documento e do rosto.
- **Fornecedores:** Serpro Datavalid v5 (rosto, dados e QR Code da CNH numa requisição; por validação, sem mensalidade;
  referência antiga de R$ 1,68 [T]; cobre cerca de metade dos CPFs [T]), unico IDCloud pela Didit (de US$ 0,20 a
  US$ 0,35 com prova de vida, só cobra resultado conclusivo [T]; base própria da unico), CAF e idwall (sob proposta).
- **Como:** forma nova **Biometria facial** em `Recipient::AUTH_METHODS` e em `SigningService::authenticate()`, com o
  CPF pedido antes. Captura com prova de vida pelo componente web do provedor. O resultado (aprovado ou reprovado,
  provedor, protocolo, nota) vai para a trilha e para o envelope, sem guardar a biometria além do necessário.
  `App\Services\Identity\BiometricProvider` com uma implementação por provedor e troca automática quando um falha (como
  `SmsProviders`), e aprovação manual por quem envia como saída (Autentique). Cobrança por crédito (1.6), sem cobrar
  quando o provedor falha. LGPD na seção 7.
- **Formas combinadas:** hoje cada signatário tem uma forma só (`recipients.auth_method`). A Clicksign combina um token
  com selfie, documento oficial ou biometria (só um token por vez; as biometrias não se somam à selfie nem ao
  documento). Guardar as formas extras numa lista (`recipients.extra_auth`), fazer o `SigningService::authenticate()`
  percorrê-la e mostrar cada uma na trilha. O caso mais pedido já cabe hoje: token pelo WhatsApp + selfie com
  documento.

#### 2.2 CPF conferido · P a M · todos os planos (a) e crédito (b)
- **Quem tem:** ZapSign (`validate_cpf`: CPF, nome e nascimento na Receita), Autentique (CPF travado no signatário).
- **Como:** (a) **CPF esperado** em Preparar, conferido com o digitado, sem terceiros (já anotado em `pendencias.md`);
  (b) situação e nome na Receita por um provedor (Serpro ou agregador), comparados ao nome do destinatário, com o
  resultado na trilha.

#### 2.3 Assinatura ICP-Brasil feita fora e validada pelo ODSign · M · todos os planos
- **Quem tem:** os quatro oferecem ICP-Brasil (D4Sign e Autentique com A1, A3 e nuvem; ZapSign com AC própria desde
  03/2026, a R$ 0,50 por assinatura).
- **Por quê:** advocacia e contratos com órgãos públicos pedem a assinatura qualificada, e esta é a fase barata, sem
  contrato com autoridade certificadora.
- **Como:** forma **Certificado digital (ICP-Brasil)**: quem assina baixa o PDF preparado, assina no Assinador do ITI,
  no gov.br ou no app do próprio certificado e devolve o arquivo. O ODSign confere que o conteúdo assinado é o mesmo,
  valida o PAdES, a cadeia e a LCR (como já faz com o selo; a cadeia do gov.br, de assinatura avançada, à parte) e
  segue o fluxo; a trilha mostra o certificado. **Cuidado técnico:** acrescentar páginas depois de uma assinatura
  ICP-Brasil aparece como alteração nos validadores. A trilha precisa entrar antes da primeira assinatura qualificada (e
  cada assinatura seguinte, como atualização incremental) ou seguir num arquivo à parte. Muda a regra atual
  "participantes nunca assinam com ICP-Brasil".

#### 2.4 Modelos com variáveis a partir do Word, com formulário · G · Business e Corporate
- **Quem tem:** ZapSign (DOCX e Markdown com variáveis e formulário, também pela API), D4Sign (Word e HTML pela API, com
  mais de um preenchedor; minutas com versões), Clicksign (plano Automação), DocuSeal (03/2026), SignNow (04/2026),
  PandaDoc.
- **Por quê:** quem manda o mesmo contrato todo dia (locação, honorários, prestação de serviço, admissão) quer preencher
  um formulário, não editar o Word.
- **Como:** modelo em Word com `{{nome_do_cliente}}`, preenchido pelo `TemplateProcessor` do `phpoffice/phpword` e
  convertido pelo Gotenberg que já existe (`DocumentConverter`). Ao subir, o ODSign lê as variáveis e monta o formulário
  (texto, número, moeda, data, CPF/CNPJ, lista, texto longo). Variáveis ligadas aos papéis (`{{locatario.nome}}`,
  `{{locatario.cpf}}` vêm da agenda de contatos). Ao usar: formulário, prévia do PDF e Preparar. Na API, `POST
  /envelopes` com `template_id` e `variables`; no envio em massa, colunas da planilha; no link público, a própria pessoa
  preenche.

#### 2.5 API completa, assinatura embutida e ambiente de testes · G, por partes · todos os planos
- **Quem tem:** os quatro têm sandbox. Clicksign (API 3.0 e widget), D4Sign (Embed e Embed Lote, webhooks v2), ZapSign
  (SDKs TypeScript, Java e Go, widget, webhooks com reprocessamento, API de parceiros que cria contas), Autentique
  (GraphQL com preço por chamada, OAuth para apps de terceiros); lá fora, DocuSeal (componentes React, Vue e Angular a
  US$ 0,20 por documento) e Documenso.
- **Por quê:** ERPs, CRMs e sistemas de imobiliária e de escritório escolhem o fornecedor pela API, e a nossa só cria,
  envia e acompanha.
- **Como, nesta ordem:** (a) modelos (`GET /templates`, `POST /envelopes` com `template_id`, papéis e variáveis);
  (b) destinatários (incluir, corrigir, retirar, reenviar a um); (c) sessão de assinatura embutida
  (`POST /envelopes/{id}/recipients/{rid}/signing-session`, endereço de uso único e curto; só essa rota troca o
  `X-Frame-Options: SAMEORIGIN` do `AppHeaders` por um `frame-ancestors` com os domínios cadastrados pela conta, e a
  página avisa o site por `postMessage` ao terminar); (d) contatos, pastas e webhooks pela API; (e) `Idempotency-Key`
  nos POST; (f) ambiente de testes com tokens `test_` (envelopes marcados TESTE, sem validade, sem WhatsApp ou SMS
  reais e fora do limite do plano); (g) SDKs PHP e JavaScript gerados do OpenAPI e coleção Postman. Contrato em
  `OpenApiSpec` e `api:spec` a cada passo.

#### 2.6 Servidor MCP e conectores sem código · M + M · todos os planos com API
- **Quem tem:** Clicksign (MCP Server desde 28/07/2026, para ChatGPT, Claude, Cursor e Codex, sem custo a mais), ZapSign
  (MCP oficial de código aberto, mais de 25 ferramentas, tutoriais para cinco assistentes), Autentique (MCP com OAuth e
  PKCE), D4Sign (anunciado), Contraktor. Zapier, Make ou n8n: os quatro (a Autentique só o Make). Lá fora: Docusign
  (para todos desde 30/09/2026, com Claude, ChatGPT, Gemini e Copilot), PandaDoc, SignNow, DocuSeal e Yousign.
- **Por quê:** virou item esperado em 2026 e é barato sobre a API: "manda o contrato do João para assinar" pelo ChatGPT
  ou pelo Claude.
- **Como:** MCP remoto (Streamable HTTP) em `/mcp`, com OAuth 2.1 e PKCE (o modelo é o `AppLogins` do app do iPhone) e
  escopos por permissão. Ferramentas sobre a API: buscar envelopes, ver a situação e quem falta, lembrar, criar a partir
  de modelo e enviar (com confirmação), baixar. Cada chamada vai para o log de atividades como "via MCP". O
  `ReviewMcpServer` interno, que serviria de base técnica, saiu com as Revisões de IA em 01/12/2026. Publicar nos diretórios de conectores do Claude e do ChatGPT. Depois,
  Zapier (gatilhos = webhooks, ações = API), Make, nó do n8n e Pluga (a Clicksign usa a Pluga para RD Station, Agendor,
  Pipefy e Google Drive).

#### 2.7 Marca própria por conta · M · Business (logo e cor) e Corporate (domínio)
- **Quem tem:** os quatro, em algum plano: Clicksign (Plus; White Label no Avançado), D4Sign, ZapSign (logo, cor e
  "Empresa via ZapSign" por documento), Autentique (e-mail no Profissional; whitelabel no Corporativo), Assinafy (Pro).
- **Por quê:** quem assina confia mais quando vê a empresa que mandou, e revendedores e contadores querem a própria
  marca.
- **Como:** Configurações › Marca (logotipo, cor de destaque com conferência de contraste, nome exibido), usados no
  e-mail (`EnvelopeNotification`, com o `fromName` da empresa), no cabeçalho da página de assinatura (com "Assinatura
  eletrônica ODSign" no rodapé) e no cabeçalho da trilha (o selo e a validação do ODSign continuam). E-mail com domínio
  próprio (SPF e DKIM) e endereço de assinatura próprio (CNAME com TLS sob demanda no Caddy) no Corporate. É exceção à
  regra "só a paleta oficial", valendo só nas páginas públicas e nos e-mails: decisão de produto.

#### 2.8 Link público de assinatura com QR Code · M · Business e Corporate
- **Quem tem:** ZapSign (o link fixo do modelo funciona como formulário público), Clicksign (o fluxo com formulário do
  plano Automação gera um link; o documento chega depois pelo e-mail ou WhatsApp informado), D4Sign (Power Form),
  Docusign (PowerForms e Web Forms; desde 06/2026, a IA transforma o PDF num formulário guiado para o celular), Adobe,
  Zoho (SignForms), DocuSeal.
- **Por quê:** balcão de loja ou clínica, inscrição, autorização de pais, termo em evento, contrato pelo Instagram ou
  pelo WhatsApp, sem cadastrar cada pessoa antes.
- **Como:** a partir de um modelo com o papel de quem preenche. Endereço no app (`/f/{código}`) e QR Code. A pessoa informa
  nome, e-mail ou celular (confirmado por código), CPF e as variáveis do modelo, e assina; a empresa assina em seguida
  ou por auto-assinatura autorizada antes (a Clicksign tem `auto_signature`). Limites por link (usos, validade, por
  dia), campo isca e tempo mínimo (como no chat do site) e limitador por IP; cada uso conta no plano.

#### 2.9 Cobrança no ato da assinatura (Pix, boleto, cartão) · G · Business e Corporate
- **Quem tem:** nenhum dos quatro brasileiros (o Pix da Clicksign e da D4Sign só autentica). Lá fora: Docusign
  (Payments), PandaDoc (inclusive Pay by Bank, 06/2026), DocuSeal (Stripe e PayPal) e Zoho.
- **Por quê:** fecha a venda e o recebimento no mesmo link, com o Pix como vantagem local. Serve a vendas e serviços,
  honorários, taxas de imobiliária e ao autônomo.
- **Como:** Configurações › Pagamentos, onde o cliente conecta a própria conta Asaas (chave cifrada, como as
  integrações; depois Mercado Pago ou Efí). Em Preparar, **Cobrar de quem assina** (valor, forma, vencimento, parcelas).
  Depois de assinar, a página mostra o Pix (QR e copia e cola), o boleto ou o cartão; o webhook do Asaas do cliente marca
  pago, o envelope ganha a situação **Pago**, o sino avisa e sai o webhook `payment.received`. O dinheiro nunca passa
  pelo ODSign (seção 7).

#### 2.10 Campos opcionais e detecção automática · M · todos os planos
- **Quem tem:** os quatro posicionam ao menos assinatura e rubrica; a ZapSign tem âncora de texto e campos preenchidos
  por quem assina. Lá fora: Docusign (IA que detecta e posiciona os campos e reconhece o tipo de acordo, 01/2026), Adobe
  (marcadores no texto e detecção automática; editor novo em 09/2026), DocuSeal (visão computacional, 11/2025),
  Documenso (marcadores no PDF, 01/2026) e PandaDoc.
- **Por quê:** fichas, cadastros e propostas precisam de texto, data e caixas preenchidos por quem assina, e alguns
  clientes exigem a assinatura num lugar fixo.
- **Como:** **Posicionar campos (opcional)** em Preparar, reabrindo o editor de campos antigo (hoje fora do fluxo; a rota web `envelopes.fields` saiu em 18/11/2026), sem
  tirar o envio sem campos do padrão. Marcadores no PDF (`{{assinatura:1}}`, `{{cpf:2}}`) e `anchor` na API. Detecção
  automática de linhas de assinatura e rótulos ("Assinatura", "CPF", "Data", "____").

### Onda 3 — contratos, IA e empresas maiores

#### 3.1 ICP-Brasil em nuvem e A3 · G · crédito ou Corporate
- **Quem tem:** Clicksign (entrada com SafeID, BirdID e VIDaaS [T]), D4Sign (nuvem com BirdID), Autentique (SafeID,
  VIDaaS e BirdID); Lacuna, BRy e Certisign (APIs sob proposta).
- **Como:** (b) **nuvem** (BirdID, VIDaaS, SafeID, NeoID) por contrato com cada autoridade certificadora (OAuth e API de
  assinatura de hash): o ODSign prepara o PAdES, manda o hash, recebe a assinatura e monta o PDF, uma pessoa por vez e
  antes do selo da operadora; separar no `SealService` o "assinador", hoje preso à chave em software. (c) **A3** (token
  ou cartão) pelo Web PKI da Lacuna (licença), por último. A verificação pública mostra "assinado com certificado
  ICP-Brasil de Fulano (AC ...)". Revender certificados por uma autoridade de registro parceira é outro caminho (a
  ZapSign inclui o certificado no plano Equipe).

#### 3.2 Gestão de contratos: vigência, vencimentos e etiquetas · G · Business e Corporate
- **Quem tem:** D4Sign (no Profissional de R$ 79,90: prazos e valores com alertas, cofres, etiquetas, busca por OCR,
  minutas com versões), Autentique (aviso de vencimento no Profissional), Contraktor (CLM 3.0), PandaDoc (CLM para PMEs),
  Docusign (Navigator, com extração e busca por IA e obrigações). A Clicksign **não tem** gestão de contratos própria
  (usa a parceira Netlex).
- **Por quê:** depois de assinado, o cliente quer saber o que vence, quando renovar e onde está o aditivo. Repositório
  com vencimentos e alertas cobre a maior parte do valor de um CLM para PMEs, e é onde D4Sign e Contraktor estão
  apostando.
- **Como:** **Dados do contrato** no envelope concluído (tipo, valor, início, término, renovação automática, aviso
  prévio em dias, responsável, etiquetas). Tipo novo no `NotificationCatalog` ("vence em 30 dias", "o aviso prévio
  começa hoje"), com disparo diário e e-mail. Filtro **A vencer em 30, 60 ou 90 dias** e exportação. **Criar aditivo**
  ligado ao original (`envelopes.parent_id`). Subir contratos assinados fora do ODSign só para guardar e controlar
  vencimentos (marcados "externo", sem trilha), o que também ajuda quem migra de outro fornecedor. Busca no conteúdo
  (texto do PDF extraído na conclusão, índice FULLTEXT no MySQL). A IA sugere os dados (3.3).

#### 3.3 IA para quem envia e para quem assina · M a G · crédito de IA
- **Quem tem:** Clicksign (Click.AI a partir do Plus: resumo para quem assina em três idiomas, título e mensagem do
  envio, automação descrita em linguagem natural; não extrai dados nem responde perguntas), D4Sign (D4Sign.AI desde 2024,
  no Profissional: resumo para quem envia e quem assina e chat com o documento; análise de risco anunciada), Zoho
  (criação de contratos com IA), Yousign (Document Trust, IA contra documento falso), Docusign (resumo e perguntas durante a assinatura, em português
  desde 04/2026, e rascunho da mensagem) e Adobe (resumo compartilhado com quem assina, 09/2026). Lá fora, a IA para
  quem assina virou padrão, sempre com o remetente no controle e o aviso de que é informativa.
- **Como (depois de 13/12/2026, com a opção ligada pela conta):** resumo em Preparar (partes, objeto, valores, datas,
  multas, foro) e sugestão do título e da mensagem; **Entenda este documento** na página de assinatura (opcional por
  envelope, com o aviso); extração dos dados do contrato para a 3.2, conferidos por quem envia antes de salvar;
  perguntas ao documento; ajuda na detecção de campos (2.10). `App\Services\Ai` e o `AssistantUsageMeter`, que falavam com a
  Anthropic com tempo limite e medição, saíram em 01/12/2026: a IA aqui pede uma integração nova. Extrair dados e responder perguntas é onde dá
  para passar a Clicksign.

#### 3.4 Pix como autenticação · M · crédito
- **Quem tem:** Clicksign; D4Sign (R$ 0,01 de uma conta no nome de quem assina, desde 05/2021).
- **Como:** quem assina paga um Pix simbólico de uma conta no próprio CPF, e o documento do pagador informado pelo
  provedor precisa bater com o CPF digitado. Antes de tudo, confirmar qual provedor devolve o CPF de quem pagou
  (Asaas, Efí, Mercado Pago: ?) e se o valor é devolvido.

#### 3.5 SSO, grupos e perfis · G · Corporate
- **Quem tem:** D4Sign (SAML 2.0 com Azure e Google; cofres por departamento com permissões), Clicksign (SAML, limite
  por IP, tempo de sessão), ZapSign (Enterprise), Autentique (Corporativo), Docusign e Adobe.
- **Como:** SAML 2.0 e OIDC (Microsoft Entra, Google Workspace, Okta) no login, sempre pelo
  `LoginHandoffs::complete`, com domínio confirmado por DNS e a opção de exigir SSO. Grupos ou departamentos com
  visibilidade dos envelopes, modelos e pastas por grupo e limite de envelopes por grupo. Perfis com permissões por ação.
  Limite por IP e tempo de sessão por conta. SCIM depois.

#### 3.6 Assinatura presencial com anfitrião · M · todos os planos
- **Quem tem:** Clicksign, D4Sign, Docusign, Zoho, SignNow (modo quiosque).
- **Como:** o papel **Assinatura presencial** ganha o fluxo que falta: o usuário da conta abre **Assinar
  presencialmente** no tablet ou celular (web ou app) e entrega o aparelho; quem assina confirma a identidade (token no
  próprio celular, selfie com documento ou CPF) e assina; a tela volta travada para o anfitrião. A trilha registra o
  anfitrião, o aparelho e a forma. Imobiliárias, clínicas e lojas.

#### 3.7 Aprovação interna antes do envio · M · Business e Corporate
- **Quem tem:** o papel Aprovar (Clicksign, D4Sign, Autentique) e os papéis de aprovador e de quem preenche o
  formulário na Adobe; aprovações nos planos do meio da PandaDoc, Zoho e Yousign; Contraktor.
- **Como:** o papel **Aprovar** da 1.1 cobre a aprovação dentro do fluxo. Além dele, **Exigir aprovação antes de
  enviar** por conta ou por modelo: o envelope do Remetente fica **Aguardando aprovação**, um Administrador (ou o
  aprovador escolhido) aprova e o envio sai; a recusa volta com comentário. Log e sino.

#### 3.8 Idiomas para quem assina (inglês e espanhol) · M a G · todos os planos
- **Quem tem:** os quatro têm ao menos o inglês (D4Sign e ZapSign também o espanhol); Docusign (cerca de 44 idiomas) e
  Adobe.
- **Como:** `recipients.locale` em Preparar (padrão pt-BR). Página de assinatura, janelas (CPF, câmera), e-mails, SMS,
  modelos do WhatsApp (um por idioma na Meta) e trilha traduzidos com os JSON do Laravel (`lang/en.json`,
  `lang/es.json`) e uma função de tradução leve só nas telas públicas. Quem assina do exterior entra sem CPF (a
  Autentique faz assim). O app e o Superadmin seguem só em português.

#### 3.9 App Android · G · todos os planos
- **Quem tem:** nenhum dos quatro brasileiros; DocuSeal (Android em 11/2026), Docusign, Adobe.
- **Por quê:** 3 em cada 4 celulares no Brasil são Android, e o app do iPhone já está pronto.
- **Como:** Kotlin e Jetpack Compose sobre a mesma API do app (`/api/app/*`, com as fixtures do `MobileAppFixturesTest`
  como contrato), login pelo Custom Tabs com PKCE (o mesmo `AppLogins`), push pelo FCM ao lado do APNs em
  `PushNotifications`, câmera, "Compartilhar com" e App Links. As regras de "nada de plano ou compra no app" valem
  igual. Vale começar depois de o iPhone estar na loja e mostrar uso.

#### 3.10 Provas mais fortes · M · opcional
- **Quem tem:** Clicksign (download em PAdES e P7S, validação de documento impresso), ZapSign (carimbo do tempo no
  Enterprise, PDF/A), Autentique (PDF/A), Adobe (carimbo do tempo qualificado e o Reader como validador).
- **Já (P):** conferir que o documento selado aparece como válido no Acrobat Reader, que é o validador que o cliente
  usa (a Adobe valida a ICP-Brasil por acordo com o ITI de 2019 [T]), além do VALIDAR do ITI, ainda pendente em
  `pendencias.md`.
- **Como:** carimbo do tempo de ACT credenciada na ICP-Brasil como opção paga (além do FreeTSA); selo da operadora com
  carimbo na assinatura (PAdES AD-RT) e dados de validação de longo prazo; PDF/A para guarda longa; download `.p7s`; QR
  Code de verificação (`verificar.odsign.com.br`) na trilha, para quem confere o papel.

#### 3.11 Aceite por clique e pelo WhatsApp · M · crédito
- **Quem tem:** Clicksign (API de Aceite e Notificação; Aceite via WhatsApp para textos de até 1.500 caracteres, todo
  dentro do chat, pago), ZapSign (OneClick), Docusign (Click).
- **Como:** `POST /acceptances` (texto ou versão do termo com hash, pessoa, contato, IP, aparelho, data) e um script para
  o "Li e aceito" de sites e apps, com trilha e verificação. Aceite pelo WhatsApp com botão no modelo da Meta, para
  textos curtos, com o comprovante no chat; o custo da conversa vira crédito.

#### 3.12 Conformidade para vender a empresas · contínuo
- **Quem tem:** ISO 27001 na Clicksign (com a 27701), na D4Sign (com a 27018) e na ZapSign (Trust Center na Vanta).
- **Como:** fechar as pendências de conformidade de `pendencias.md` (seção 7), teste de invasão anual com resumo
  público, página de situação dos serviços, retenção configurável por conta e o caminho da ISO 27001 com escopo pequeno
  (app e infraestrutura).

## 6. Planos e cobrança

**O primeiro plano pago de cada um (15/11/2026)**

| | Preço | Documentos | Usuários | WhatsApp | Modelos | Lembretes automáticos |
|---|---|---|---|---|---|---|
| ODSign Team | R$ 29 | 50 (40 até 23/11/2026) | ilimitados | ✓ | ✓ (desde 23/11/2026; antes, só no Corporate) | ✓ (desde 23/11/2026; antes, só no Corporate) |
| Clicksign Start | R$ 69 | 20 | 5 | ✗ (Plus, R$ 99) | ✗ (Automação, R$ 135) | ✓ |
| D4Sign Básico | R$ 39,90 | 20 | ilimitados | ✗ (Avançado, R$ 59,90) | ? | ✓ |
| ZapSign Profissional | R$ 39,90 | 20 | 10 | R$ 0,50 por envio | ✓ | ✓ |
| Autentique Profissional | R$ 99 | ilimitados | ilimitados | ✓ | ✓ | ✓ |
| Assinafy Standard | R$ 39,90 | 250 | ilimitados | por crédito | ✓ | ? |

Sugestões (decisões de produto; o preço continua em Superadmin › Planos):
1. **Lembretes automáticos e validade em todos os planos pagos.** Os quatro brasileiros têm na entrada, o custo é quase
   nenhum (e-mail; o WhatsApp já é ilimitado) e reduz envelope parado.
2. **Modelos fora do Corporate**, no Team ou no Business: ZapSign, Autentique e Assinafy têm na entrada, e a Clicksign
   cobra R$ 135 por eles. O degrau para o Corporate passa a ser o que economiza tempo da empresa: modelos com variáveis,
   envio em massa, link público e cobrança no ato. Pastas também são básicas nos quatro.
3. **Créditos para o que tem custo variável** (1.6): envelope extra abaixo dos R$ 2,40 a R$ 6,90 da Clicksign e dos
   R$ 2,50 da ZapSign; SMS (hoje com cota 0 nos planos); biometria repassando o custo, como os R$ 1,50 a R$ 5,00 do
   mercado; ICP-Brasil (R$ 0,50 na ZapSign); aceite pelo WhatsApp; IA. Alguns créditos incluídos por plano ajudam a
   experimentar (Autentique e Yousign fazem assim).
4. **Atenção ao topo:** a Autentique dá documentos e usuários ilimitados por R$ 99, a ZapSign dá documentos ilimitados
   por R$ 149,90 (10 usuários) e, lá fora, o ilimitado virou o degrau de cima (o IAM da Docusign envia sem limite pelo
   app; a Adobe não tem cota nos planos de equipe), enquanto o Corporate tinha 300 envelopes por R$ 149. Ou o Corporate
   passa a valer pelo que só ele tem (envio em massa, modelos com variáveis, link público, cobrança no ato, API
   completa), ou o limite dele sobe.
5. **Plano para quem integra:** API e assinatura embutida com marca própria, cobradas por envelope (a Autentique cobra
   R$ 0,06 por documento criado; DocuSeal US$ 0,20; SignWell de US$ 0,85 a US$ 0,20), para ERPs e sistemas de gestão
   que revendem.
6. **Mensagem de venda:** "usuários e WhatsApp ilimitados desde R$ 29, com carimbo do tempo, selo ICP-Brasil e
   verificação pública em todo documento", contra 5 usuários e sem WhatsApp no Start de R$ 39 (20 documentos) da Clicksign e contra
   R$ 105 a R$ 170 por usuário, com 100 envelopes por usuário por ano, na Docusign.

**Atualização de 23/11/2026.** As sugestões 1, 2 e 4 entraram no catálogo: lembretes automáticos, Word → PDF e pastas
em todos os planos, modelos e código de acesso desde o Team, envio em massa, relatórios e ações em lote desde o
Business, o Corporate com 400 envelopes e o **Enterprise**, novo, com 1.000 envelopes por R$ 349 (tabela, pesquisa e
motivos em [`estrategia-comercial.md`](estrategia-comercial.md)). Na pesquisa de 23/11/2026, a página da Clicksign
mostra o Start por R$ 39, o Plus por R$ 59 e a Automação por R$ 85 com 20 documentos; os R$ 69, R$ 99 e R$ 135 citados
neste documento são os preços com 50 documentos (comparativo da Signatura, 30/10/2026) e o "De" da Black Friday.

## 7. Cuidados jurídicos e de conformidade

- **Testemunhas e título executivo.** A Lei 14.620/2023 (art. 34) incluiu o § 4º no art. 784 do CPC: no título
  executivo constituído por meio eletrônico vale qualquer assinatura eletrônica prevista em lei, e as testemunhas são
  dispensadas quando a integridade é conferida por provedor de assinatura. A trilha pode citar isso no bloco de
  validade, mas o texto precisa do jurídico (há leituras divergentes sobre a assinatura que não é ICP-Brasil). O papel
  de testemunha continua útil: muitos clientes e alguns juízes ainda pedem.
- **Biometria é dado sensível** (LGPD, art. 11). A comparação facial com base oficial pede base legal própria
  (prevenção à fraude e segurança do titular, art. 11, II, "g"), RIPD, retenção curta, contrato com o provedor e a
  Política de privacidade e o Acordo de tratamento atualizados. Antecedentes criminais (ZapSign) pedem ainda mais
  cuidado: fora do escopo sem análise jurídica.
- **IA sobre o conteúdo dos documentos** só com um suboperador novo publicado com o aviso de 30 dias do Acordo de
  tratamento (a Anthropic saiu da lista em 01/12/2026, junto com o assistente), com a opção ligada pela conta, sem treinar modelo e com o aviso de que o resumo
  não substitui a leitura nem é orientação jurídica. O MCP leva dados ao assistente que o próprio cliente escolheu: o
  Acordo de tratamento precisa dizer isso.
- **ICP-Brasil de quem assina** muda a regra atual do produto ("participantes nunca assinam com ICP-Brasil"). O A1 deve
  ser descontinuado até 2029 [T]: comece pela assinatura feita fora e pela nuvem.
- **Cobrança no ato da assinatura:** o dinheiro sai da conta de pagamentos do próprio cliente (Asaas, Mercado Pago),
  nunca passa pelo ODSign, para a operadora não virar subcredenciadora nem instituição de pagamento.
- **Marca ICP-Brasil e marcas de terceiros:** a regra do ITI (autorização expressa) vale para qualquer uso novo;
  logotipos de Google, Microsoft e CRMs nas telas de integração seguem as regras de cada marca.
- **Pendências de conformidade já registradas** que pesam na venda para empresas: registros de acesso do Marco Civil,
  cláusulas-padrão da ANPD com Meta e e-mail, encarregado nomeado formalmente, versão dos Termos aceita no cadastro.

## 8. Fontes

Lidas em 15/11/2026. As marcadas com [T] são de terceiros.

- **Clicksign:** [planos](https://www.clicksign.com/planos) · [ClickFlow](https://www.clicksign.com/clickflow) ·
  [Automação](https://www.clicksign.com/automacao) · [Click.AI](https://www.clicksign.com/click-ai) ·
  [WhatsApp](https://www.clicksign.com/whatsapp) · [integrações](https://www.clicksign.com/integracoes) ·
  [tipos de autenticação na API](https://developers.clicksign.com/docs/tipos-de-requisitos-de-autenticacao) ·
  [autenticações adicionais](https://ajuda.clicksign.com/article/615-como-utilizar-as-autenticacoes-adicionais) ·
  [editar envelope](https://ajuda.clicksign.com/editar-envelope) ·
  [fluxo com formulário](https://ajuda.clicksign.com/article/259-como-ativar-o-fluxo) ·
  [2FA](https://ajuda.clicksign.com/article/893-quais-os-aplicativos-utilizados-para-o-duplo-fator-de-autenticacao) ·
  [MCP Server (DPL News)](https://dplnews.com/clicksign-lanca-tecnologia-que-permite-gerenciar-contratos-por-conversa-com-a-inteligencia-artificial/) [T]
- **D4Sign:** [planos e preços](https://d4sign.com.br/planos-e-precos) · [llms.txt](https://d4sign.com.br/llms.txt) ·
  [D4Sign.AI](https://d4sign.com.br/d4sign-ai/) · [integrações](https://d4sign.com.br/integracoes) ·
  [rebranding](https://blog.d4sign.com.br/rebranding-da-d4sign/) · [API](https://docapi.d4sign.com.br/)
- **ZapSign:** [planos e preços](https://zapsign.com.br/planos-pre%C3%A7os) ·
  [tabela de funcionalidades](https://zapsign.com.br/tabela-funcionalidades-v2) ·
  [API (llms.txt)](https://docs.zapsign.com.br/llms.txt) · [ZapSign para agentes de IA](https://agents.zapsign.com.br/en/) ·
  [autoridade certificadora](https://blog.zapsign.com.br/en/autoridade-certificadora-credenciada/)
- **Autentique:** [planos](https://intercom.help/autentiqueqg/pt-BR/articles/2973249-planos) ·
  [preço da API](https://docs.autentique.com.br/api/pricing-for-api-use) ·
  [MCP](https://docs.autentique.com.br/api/autentique-mcp.md) ·
  [validações adicionais](https://ajuda.autentique.com.br/en/articles/10386714-additional-validations)
- **Outros brasileiros:** [Assinafy, planos](https://www.assinafy.com.br/planos) ·
  [Contraktor, MCP (Migalhas)](https://www.migalhas.com.br/quentes/458229/contraktor-lanca-mcp-para-contratos-do-brasil) [T] ·
  [SuperSign (Startups)](https://startups.com.br/negocios/legaltech/supersign-avanca-entre-pmes-e-abre-rodada-para-crescer-na-america-latina/) [T]
- **ICP-Brasil e gov.br:** [Lacuna](https://docs.lacunasoftware.com/en/) ·
  [Certisign, API do Portal de Assinaturas](https://desenvolvedor.portaldeassinaturas.com.br/how-tos/how-works) ·
  [Serpro NeoSigner](https://www.serpro.gov.br/menu/noticias/noticias-2025/neosigner-em-varios-provedores) ·
  [ITI, assinatura avançada gov.br](https://www.gov.br/iti/pt-br/assuntos/assinatura-eletronica-avancada) ·
  [Lei 14.063/2020](https://planalto.gov.br/ccivil_03/_ato2019-2022/2020/lei/l14063.htm)
- **Identidade:** [Serpro Datavalid v5](https://www.serpro.gov.br/menu/noticias/noticias-2026/datavalid-v5) ·
  [unico pela Didit (Biometric Update)](https://www.biometricupdate.com/202609/unico-opens-idcloud-biometrics-to-smaller-brazilian-businesses-through-didit) [T] ·
  [Didit, checagem biométrica no Brasil](https://docs.didit.me/api-reference/database-validation/brazil/biometric-identity-check.md) ·
  [CAF, prova de vida](https://docs.caf.io/caf-api/caf-api-pt-br/connect/transactions/services/face-liveness) ·
  [e-Notariado, prova de vida](https://www.notariado.org.br/e-notariado-passa-a-exigir-prova-de-vida-em-todas-as-assinaturas-digitais-a-partir-de-1o-de-junho/)
- **Docusign:** [planos e preços](https://www.docusign.com/blog/docusign-plans-and-pricing) ·
  [preços em reais](https://ecom.docusign.com/plans-and-pricing/esignature) ·
  [Momentum 2026](https://www.docusign.com/blog/momentum-2026) ·
  [MCP para todos os agentes](https://www.docusign.com/company/news-center/docusign-agreement-layer-for-the-agentic-enterprise-coming-to-every-agent) ·
  [novidades de 01/2026](https://www.docusign.com/en-ca/releases/january-2026) ·
  [notas de 04/2026](https://community.docusign.com/product-updates/docusign-esignature-26-1-01-00-release-notes-april-2026-26696) ·
  [WhatsApp](https://www.docusign.com/blog/whatsapp-joins-docusign-multi-channel-delivery)
- **Adobe:** [preços em reais](https://www.adobe.com/br/acrobat/pricing/business.html) ·
  [resumo por IA](https://helpx.adobe.com/sign/web/users/send-agreements/ai-summaries.html) ·
  [formas de autenticação](https://helpx.adobe.com/sign/config/signer-authentication-methods.html) ·
  [WhatsApp](https://helpx.adobe.com/sign/web/settings-configuration/send-settings/whatsapp.html) ·
  [validade no Brasil](https://helpx.adobe.com/sign/using/legality-brazil.html)
- **Desafiantes globais e código aberto:** [Dropbox Sign](https://sign.dropbox.com/products/dropbox-sign/pricing) ·
  [Dropbox Sign API](https://sign.dropbox.com/products/dropbox-sign-api) · [PandaDoc](https://www.pandadoc.com/pricing/) ·
  [PandaDoc, 06/2026](https://www.pandadoc.com/blog/whats-new-on-pandadoc-june-2026/) ·
  [SignNow, MCP](https://www.signnow.com/developers/mcp-server) · [Zoho Sign](https://www.zoho.com/sign/pricing.html) ·
  [Zoho Sign, novidades](https://help.zoho.com/portal/fr/community/topic/zoho-sign-2025%E2%80%932026-whats-new-and-whats-next) ·
  [Yousign/Youtrust](https://youtrust.com/pricing) · [Yousign, conector de IA](https://yousign.com/ai-connector) ·
  [SignWell](https://www.signwell.com/pricing/) · [DocuSeal](https://www.docuseal.com/pricing) ·
  [DocuSeal, mudanças](https://www.docuseal.com/changelog) · [Documenso](https://documenso.com/pricing) ·
  [Documenso, mudanças](https://documenso.com/changelog)
- **Apoio:** [Lei 14.620/2023 e a dispensa de testemunhas (Demarest)](https://www.demarest.com.br/lei-14-620-2023-flexibilizacao-da-assinatura-eletronica-e-dispensa-de-testemunhas/) [T] ·
  [StatCounter, sistemas de celular no Brasil](https://gs.statcounter.com/os-market-share/mobile/brazil)
