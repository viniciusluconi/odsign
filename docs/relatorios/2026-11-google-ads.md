# Google Ads, conversões, Perfil da Empresa e SEO (25/11/2026)

Análise e configuração pedidas pelo dono em 25/11/2026. Decisões dele nesta rodada:

- a campanha do ODSign roda na conta Google Ads **404-317-3603**, a mesma do Orvya (os dois são da Orvya Digital;
  a regra de independência saiu em 01/12/2026);
- as conversões ficam preparadas e só ligam depois da Política de privacidade 2.11 publicada (a 2.10, no ar, diz que a
  origem não vai a plataformas de anúncio);
- o telefone do ODSign é **(45) 3189-0029** (o do Perfil da Empresa).

## SEO do site (odsign.com.br, fora deste repositório)

Conferido no ar: título e descrição próprios, `canonical`, Open Graph e Twitter com imagem 1200 × 630, `robots`
index/follow, `robots.txt` com o sitemap, sitemap com 45 páginas (soluções, recursos, modelos, guias, blog e
comparativos), `www` → raiz por 301, e dados estruturados Organization, WebSite, SoftwareApplication (ofertas com preço)
e FAQPage. `app.` e `secure.` seguem `noindex` (`AppHeaders`).

A corrigir no site (Hostinger):

1. ~~**Organization com os dados do escritório**~~ (corrigido em 25/11/2026, ver o item 4): o JSON-LD da página inicial traz o telefone `+554532262108` e o endereço
   Rua Cuiabá, 4624 (os do Frutuoso e Luconi Advogados no Perfil da Empresa). Trocar o telefone por `+554531890029` e
   tirar o endereço (o ODSign é atendimento online, "sem local físico" no Perfil da Empresa). Nome, telefone e site
   iguais no site e no Perfil ajudam o painel do Google.
2. ~~Verificar `odsign.com.br` por DNS no Search Console e enviar o sitemap~~ (feito em 25/11/2026): propriedade de
   domínio `sc-domain:odsign.com.br` na conta do dono, verificada pelo TXT `google-site-verification` que já estava na zona
   da Hostinger (não remover); sitemap `https://odsign.com.br/sitemap.xml` enviado e aprovado no teste ao vivo; a página
   inicial já está indexada. A CDN da Hostinger (`hcdn`) devolve 403 a quem se diz Googlebot/bingbot fora dos IPs deles:
   para testar, use a Inspeção de URL, não o `curl`.
3. Indexação conferida página a página (25/11/2026, Inspeção de URL): 36 das 42 páginas do sitemap (fora as três legais)
   já estavam no Google, incluindo todas as dos anúncios e sitelinks (`/`, `/recursos/assinatura-eletronica`, `/planos`,
   `/modelos`, `/seguranca`, `/solucoes/contabilidade`). Indexação **solicitada** para as 6 que faltavam: os cinco
   `/comparar/*` ("Detectada, mas não indexada") e `/blog` ("Rastreada, mas não indexada": a listagem tem só 5 posts; mais
   conteúdo ajuda). A URL final do anúncio é `https://odsign.com.br/`; `assinatura/eletronica` é só o caminho de exibição.
4. O site é um app Laravel fora de git em `~/odsign-site` na conta `u949417175` (o `public_html` de `odsign.com.br` é um
   link para `~/odsign-site/public`). O JSON-LD Organization (item 1) vem de `app/Support/SiteSchema.php`, linhas 19 a 28.
   Corrigido com a autorização do dono (25/11/2026): telefone `+554531890029` e sem `address` (cópia do original em
   `~/SiteSchema.php.bak-20261125`); conferido no ar (JSON-LD válido) e reindexação da página inicial solicitada. Como
   o site não tem git, a correção só existe no servidor.

## Perfil da Empresa (ODSign, confirmado, "Empresa de Software", área de cobertura Brasil)

Feito em 25/11/2026: descrição nova (697 de 750 caracteres; em revisão do Google por cerca de 10 minutos), sem
"Uma solução da Orvya Digital", com "selo eletrônico ICP-Brasil da plataforma" no lugar de "certificado ICP-Brasil"
(quem assina não usa ICP-Brasil), sem "foto do documento" (não há conferência) e sem SMS (cota zero nos planos):

> O ODSign é uma plataforma de assinatura eletrônica com validade jurídica (MP 2.200-2/2001 e Lei 14.063/2020) para
> enviar, assinar e guardar documentos em minutos. Quem assina abre um link pessoal enviado por e-mail ou WhatsApp, sem
> precisar de conta nem de aplicativo, e confirma por código, assinatura na tela ou selfie com o documento. Ao final, o
> documento recebe o selo eletrônico ICP-Brasil da plataforma, carimbo do tempo e trilha com IP, data e hora de cada
> etapa. Usuários, WhatsApp e armazenamento ilimitados, com modelos, envio em massa, lembretes automáticos e API. Atende
> autônomos, advocacia, contabilidade, imobiliárias, RH e vendas. Comece grátis por 30 dias, sem cartão de crédito.

Falta (o editor do Google travou na aba Contato): redes sociais (Instagram `https://www.instagram.com/odsign.com.br` e
YouTube `https://www.youtube.com/@od-sign`), serviços (Assinatura eletrônica de contratos, Envio em massa, Modelos de
documentos, API de assinatura), uma publicação de apresentação e o link de avaliação para os primeiros clientes.

## Conta Google Ads 404-317-3603

Estado em 25/11/2026: aviso "Faça o processo de confirmação para pagar" (o dono confirma a forma de pagamento; sem isso
os anúncios podem parar); a campanha do Orvya "Software para Advogados" (Performance Max, R$ 10/dia, Maximizar
conversões) roda **sem nenhuma ação de conversão principal**, e o Google pede a tag em orvya.net. Nenhuma ação de
conversão do ODSign.

### Ações de conversão do ODSign (importação de cliques)

**Não criadas em 25/11/2026**: o assistente do Google exige marcar que os dados do cliente "foram coletados e estão sendo
compartilhados com o Google em conformidade" com as políticas dele, o que só vale depois da Política de privacidade 2.11
publicada; esse aceite é do dono. Criar como abaixo quando a 2.11 estiver no ar.

Metas › Conversões › Nova ação › Importar › Outras fontes de dados ou CRMs › Acompanhar conversões de cliques. Todas
**secundárias** na criação, para não mudar a otimização da campanha do Orvya (que usa as metas da conta); a campanha do
ODSign usa metas próprias da campanha quando as conversões começarem a chegar. Contagem "Uma", janela de 90 dias.

| Nome no Google Ads (= campo da integração) | Marco | Categoria | Valor |
|---|---|---|---|
| ODSign - Cadastro (`name_cadastro`) | `cadastro` | Inscrição | sem valor |
| ODSign - Ativacao (`name_ativacao`) | `ativacao` | Lead qualificado | sem valor |
| ODSign - Teste (`name_teste_iniciado`) | `teste_iniciado` | Inscrição | sem valor |
| ODSign - Checkout (`name_checkout_iniciado`) | `checkout_iniciado` | Iniciar finalização da compra | valor do arquivo |
| ODSign - Pagamento (`name_pagamento_1`) | `pagamento_1` | Compra | valor do arquivo |
| ODSign - Renovacao (`name_renovacao`) | `renovacao` | Compra (secundária sempre) | valor do arquivo |

Depois da 2.11 publicada: Superadmin › Cobranças › Origem dos clientes › ligar "Guardar os identificadores de clique";
Superadmin › Integrações › Google Ads com os seis nomes acima e ligar; no Google Ads, Uploads › Programações › arquivo por
HTTPS em `https://app.odsign.com.br/conversoes/google.csv`, usuário `odsign` e a senha gerada na integração, todo dia.
Campanha do ODSign: metas da campanha = Cadastro e Pagamento (principais); com 15 a 30 cadastros em 30 dias, trocar o
lance para Maximizar conversões.

### Campanha "ODSign | Pesquisa | Assinatura eletrônica" (no ar desde 25/11/2026, ID 24542708778)

Publicada e ativada em 25/11/2026 ("Qualificada (aprendizado)"), com um grupo de anúncios só (com R$ 10/dia, um grupo
concentra os dados) e as 13 palavras-chave dos dois grupos abaixo; AI Max desligado; a meta da conta "Compras" (tag do
site do Orvya) saiu da campanha e "Inscrições" ficou porque o Google não aceita campanha sem meta (sem efeito com o
lance por cliques); recurso de local **desativado na campanha** (o da conta traz o endereço do escritório); a frase de
destaque "Sem cartão de crédito" é da conta e as outras quatro foram criadas para o ODSign. Nome da empresa e logotipo
pedem a verificação do anunciante no Google Ads (o dono, com documentos). A estimativa do Google para R$ 10/dia é de cerca
de 34 cliques por semana a R$ 2,06 (ele recomenda R$ 15,60/dia).

- Pesquisa, só a Rede de Pesquisa (sem parceiros e sem Display); Brasil, "presença" no local; português.
- Orçamento **R$ 10,00 por dia**; lance Maximizar cliques com CPC máximo de R$ 2,50 até haver conversões.
- URL final `https://odsign.com.br/`; sufixo da URL final
  `utm_source=google&utm_medium=cpc&utm_campaign=pesquisa-assinatura-eletronica&utm_term={keyword}&utm_content={creative}`
  (aceito pelo `SignupOrigin::clean`; o relatório Origem agrupa por `google`). Gasto do mês em Origem dos clientes, fonte
  `google`.
- Grupo **Assinatura eletrônica**: [assinatura eletrônica], "assinatura eletrônica online", "plataforma de assinatura
  eletrônica", "assinatura eletrônica de documentos", "assinatura eletrônica de contratos", "sistema de assinatura
  eletrônica".
- Grupo **Assinar documento online**: "assinar documento online", "assinar pdf online", "assinar contrato online",
  "assinatura digital online", "assinar documento pelo celular".
- Negativas (na campanha, amplas salvo as entre aspas): gov.br, govbr, gov, certificado digital, e-cpf, ecpf, e-cnpj,
  ecnpj, token, a1, a3, curso, vaga, emprego, word, gerador, "assinatura de email", "assinatura de e-mail", netflix,
  revista, jornal, streaming, spotify, odsign.info, android.
- Anúncio responsivo, títulos (até 30): Assinatura Eletrônica Online · Comece Grátis no ODSign · Grátis por 30 Dias ·
  Sem Cartão de Crédito · Com Validade Jurídica · Assine Contratos no Celular · Planos a Partir de R$ 29/mês · Usuários
  Ilimitados · Convite por WhatsApp e E-mail · Quem Assina Não Cria Conta · Trilha e Carimbo do Tempo · Modelos e Envio
  em Massa · Para Contadores e Advogados · Armazenamento Ilimitado · Assine PDF em Minutos.
- Descrições (até 90): "Envie, assine e guarde documentos em minutos. Comece grátis por 30 dias, sem cartão." · "Quem
  assina recebe o link por WhatsApp ou e-mail e assina no celular, sem criar conta." · "Validade jurídica (MP 2.200-2 e
  Lei 14.063), trilha com IP, data, hora e carimbo do tempo." · "Modelos, lembretes automáticos, envio em massa e API.
  Planos a partir de R$ 29 por mês."
- Sitelinks: Planos e preços (`/planos`), Modelos de contrato (`/modelos`), Segurança (`/seguranca`), Para contabilidade
  (`/solucoes/contabilidade`). Frases de destaque: Grátis por 30 dias · Sem cartão de crédito · Usuários ilimitados ·
  WhatsApp ilimitado · Armazenamento ilimitado. Snippet "Tipos": Contratos, Procurações, Propostas, Admissão, Locação.

Todos os textos vêm do site e da API pública em 25/11/2026 (Starter grátis por 30 dias sem cartão, Team a R$ 29, usuários,
WhatsApp e armazenamento ilimitados). Mudou o catálogo, revise os anúncios.

### Ajuste para a primeira página (25/11/2026, noite)

Pedido do dono: aparecer na primeira página para as palavras-chave da campanha. Primeiro dia (até ~19h): 385 impressões,
6 cliques, R$ 12,17, CPC médio R$ 2,03, CTR 1,56%; parcela de impressões **< 10%**, perdida por **classificação > 90%**
(lance e qualidade, não orçamento); parte superior < 10%. Índice de qualidade e estimativas de lance ainda sem dados.

Encontrado no ar, diferente do registrado acima: redes com **Parceiros de pesquisa e Display** ligados; 25 palavras-chave
(cada frase também em ampla, mais "plataforma de assinatura digital" e "assinatura digital de documentos"); força do
anúncio "Médio", URL final `odsign.com.br/assinatura/eletronica`. Os termos de pesquisa eram quase todos informativos
("como assinar…", "como fazer assinatura…") ou de concorrentes e órgãos (ZapSign, Clicksign, Autentique, DocuSign, SEI,
e-Notariado, Adobe, ICP, transferência de veículo).

Feito:

- Redes: só a Rede de Pesquisa do Google (Parceiros e Display desligados).
- 29 negativas novas na campanha: como, fazer, faço, tutorial, zapsign, clicksign, autentique, docusign, d4sign, adobe,
  acrobat, sei, notariado, enotariado, "e notariado", icp, transferência, transferencia, veículo, veiculo, detran,
  "não aparece", golpe, papel, criar, [assina], [assine], [assinatura i], [assinatura].
- As 12 palavras-chave em correspondência ampla **pausadas** (0 impressões; seguem as 13 em frase e exata).
- Lance: **Parcela de impressões desejada**, parte superior da página, 70%, CPC máximo R$ 6,00 (antes Maximizar cliques
  com teto de R$ 2,50, abaixo do lance de topo das principais).

Lance de topo de página no Planejador (Brasil, nov/2025 a out/2026; menor a maior): assinatura eletrônica (33.100/mês)
R$ 2,01 a 6,93; assinar documento online (6.600) R$ 1,65 a 8,31; assinar pdf online (3.600) R$ 0,97 a 4,29; plataforma de
assinatura digital (1.600) R$ 4,83 a 31,15; assinatura digital online (1.000) R$ 1,40 a 6,54; assinatura digital de
documentos (880) R$ 2,47 a 11,80; assinar contrato online (880) R$ 2,68 a 11,39; assinatura eletrônica de documentos (320)
R$ 2,97 a 13,18; plataforma de assinatura eletrônica (90) R$ 6,04 a 29,33. Plano salvo no Planejador (ID 1446227106).

Decisão do dono (mesma noite): **manter R$ 10/dia** por 7 dias como teste e concentrar a verba. Feito: pausadas as 4 de
menor intenção ("assinar documento online", "assinar pdf online", "assinatura digital online", "assinar documento pelo
celular"; seguem 9 em frase e exata) e programação de **segunda a sexta, 08:00 às 19:00** (horário de Brasília).
Esperado em 7 dias: 15 a 20 cliques no topo, CTR e CPC reais no topo, parcela perdida por orçamento × classificação e,
provavelmente, o Índice de qualidade de [assinatura eletrônica]; as informações do leilão só aparecem com parcela ≥ 10%.

Pendente: subir o orçamento conforme a parcela perdida por orçamento depois dos 7 dias; trocar dois títulos do anúncio por "Plataforma de
Assinatura" e "Assinar Documento Online" para subir a relevância (o anúncio editado volta à análise); com 7 dias de dados,
rever parcela perdida por orçamento × classificação, o Índice de qualidade e as informações do leilão.

### Conferência de 02/12/2026

- A campanha "ODSign | Pesquisa | Assinatura eletrônica" (ID 24542708778) foi **removida** em 26/11/2026 às 14:47, pelo
  painel (Cliente da Web, manual), na conta do dono, junto com uma mudança de orçamento (estava em R$ 15/dia). Rodou só
  em 25 e 26/11 (cerca de 6 cliques); não houve a semana de teste. Campanha removida não volta: para anunciar de novo é
  preciso criar outra.
- Os textos registrados acima estão desatualizados: o Starter passou a ser grátis por 365 dias com 10 envelopes por mês
  (30/11/2026) e o plano pago mais barato aparece no site a R$ 19,99/mês (antes "a partir de R$ 29"). Uma campanha nova
  usa a oferta atual do site.
- Na conta seguem a campanha do Orvya "Orvya | Pesquisa | Software Jurídico" (criada em 29/11/2026, ativa) e o aviso
  de confirmação da forma de pagamento.

### Campanha nova "ODSign | Pesquisa | Assinatura eletrônica | 2026-12" (ID 24579181578, no ar desde 01/12/2026, 21:52 de Brasília)

Criada a pedido do dono, com R$ 10/dia (campanha removida não pode ser copiada, então foi montada do zero). Status
"Ativada · Qualificada (limitada)": o "limitada" é o aviso do Google de poucas palavras-chave, esperado com só frase e
exata (as amplas traziam buscas informativas); não mexer sem dados.

- Pesquisa, só a Rede de Pesquisa do Google (Parceiros e Display desligados); Brasil, só "presença"; segunda a sexta,
  08:00 às 19:00 (Brasília); AI Max, personalização de texto e expansão de URL final desligados.
- Lance **Maximizar cliques com CPC máximo de R$ 3,50**; orçamento **R$ 10,00/dia** (estimativa do Google: 29
  cliques/semana a R$ 2,41). Meta da campanha: só "Inscrições" (a "Compras" do site do Orvya saiu; sem efeito com
  lance por cliques). A tag do Google oferecida no fim do assistente **não** foi instalada (cookies; a origem é só pela URL).
- URL final `https://odsign.com.br/`, caminho `assinatura/eletronica`, o mesmo sufixo de UTMs de antes.
- Um grupo de anúncios, 9 palavras-chave: [assinatura eletrônica], "assinatura eletrônica online", "plataforma de
  assinatura eletrônica", "assinatura eletrônica de documentos", "assinatura eletrônica de contratos", "sistema de
  assinatura eletrônica", "assinar contrato online", "plataforma de assinatura digital", "assinatura digital de
  documentos". 54 negativas na campanha (as duas listas de 25/11 juntas).
- Anúncio responsivo, títulos: Assinatura Eletrônica Online · Grátis por 1 Ano no ODSign · Comece Grátis, Sem Cartão ·
  Com Validade Jurídica · Plataforma de Assinatura · Assinar Contrato Online · Planos a Partir de R$ 19,99 · Assine
  Contratos no Celular · Usuários Ilimitados · Quem Assina Não Cria Conta · Trilha e Carimbo do Tempo · Modelos e Envio
  em Massa · Para Contadores e Advogados · 10 Envelopes Grátis por Mês · Acompanhe Cada Assinatura. Sem "WhatsApp" nos
  títulos e frases, porque o Starter grátis só envia por e-mail.
- Descrições: "Envie, assine e guarde documentos em minutos. Comece grátis por 1 ano, sem cartão." · "Quem assina
  recebe o link e assina pelo celular, sem criar conta nem baixar app." · "Validade jurídica (MP 2.200-2 e Lei 14.063),
  trilha com IP, data, hora e carimbo do tempo." · "Modelos, lembretes, envio em massa e API. Planos pagos a partir de
  R$ 19,99/mês."
- Sitelinks (em análise na criação): Planos e preços (`/planos`), Modelos de contrato (`/modelos`), Segurança
  (`/seguranca`), Para contabilidade (`/solucoes/contabilidade`). Frases de destaque: Grátis por 1 ano · Sem cartão de
  crédito · Usuários ilimitados · Com validade jurídica. Recurso de local: **Nenhum** nesta campanha (o da conta traz o
  Perfil da Empresa com o endereço do escritório). Nome e logotipo da empresa dependem da verificação do anunciante.
- Os R$ 19,99 são o preço com o desconto de 16% mostrado no site em 02/12/2026; mudou o preço ou o desconto, troque o
  título 7, a descrição 4 e o sitelink de planos.
- Pendente: o dono confirmar a forma de pagamento da conta (aviso no topo do painel; sem isso os anúncios podem parar);
  com 7 dias de dados, rever termos de pesquisa, parcela de impressões e Índice de qualidade antes de mexer no
  orçamento.


### Primeiro dia da campanha nova e ajustes (02/12/2026, 16:30)

Até 16:30: 58 impressões, 8 cliques (CTR 13,8%), CPC médio R$ 2,34, R$ 18,70 (o Google pode gastar até 2× o
orçamento diário num dia e compensa no mês). Anúncio e os 4 sitelinks qualificados (o cartão "Esta campanha não tem
sitelinks" do painel está desatualizado). Índice de qualidade de [assinatura eletrônica] 5/10: CTR esperado na média,
relevância do anúncio acima da média, **experiência na página de destino abaixo da média**. Termos de pesquisa quase
todos "assinatura digital" e variantes (casados como variante da exata/frase).

Encontrado: "assinatura eletrônica de contratos" não estava na campanha (8 palavras-chave no ar, não 9).

Feito com a autorização do dono:

- palavra-chave "assinatura eletrônica de contratos" (frase) adicionada; a campanha passou de "Qualificada
  (limitada)" para "Qualificada";
- 3 negativas novas (57 no total): corrompida, "assinar com br", "modelo de contrato";
- URL final do anúncio trocada de `https://odsign.com.br/` para `https://odsign.com.br/recursos/assinatura-eletronica`
  (caminho de exibição e sufixo de UTMs sem mudança); aprovado na hora pelo Google.

Não aplicar as recomendações do Google de ligar Parceiros de pesquisa e a Rede de Display. Com 7 dias: rever o Índice
de qualidade (efeito da nova página de destino), os termos "assinatura digital" e "assinar digitalmente" (misturam
gov.br e certificado) e a parcela perdida por orçamento antes de subir a verba.

## 02/12/2026: sitelinks do plano gratuito e da indicação

Na campanha 24579181578 (pelo navegador do dono), além dos sitelinks de 01/12/2026 (Modelos de contrato, Planos e
preços, Para contabilidade, Segurança e os demais), entraram três novos, em análise pelo Google no mesmo dia, todos
com o sufixo de UTMs da campanha:

- **Plano grátis por 1 ano** ("5 envelopes por mês, sem cartão" / "30 mensagens de WhatsApp por mês") →
  `https://odsign.com.br/ajuda/planos-e-cobranca/plano-gratuito`;
- **Indique e ganhe** ("Indique o ODSign a outra empresa" / "1 mês grátis para os dois") →
  `https://odsign.com.br/ajuda/planos-e-cobranca/indique-e-ganhe`;
- **Experimente grátis** ("Crie sua conta em poucos minutos" / "Sem cartão de crédito") → `https://odsign.com.br/cadastro`.

Um quarto, "Planos e preços", repetia o de 01/12/2026 e foi removido (fica o antigo, com histórico). O aviso "Esta
campanha não tem sitelinks" da tela de Recursos estava errado (a lista mostrava os de 01/12/2026). Segue o aviso da
conta para confirmar a forma de pagamento.


## 03/12/2026: aviso "Não há palavras-chave relevantes suficientes"

Pedido do dono: resolver o aviso e melhorar o desempenho da campanha 24579181578. Dados de 02/12/2026: 61 impressões,
8 cliques (CTR 13,1%), CPC médio R$ 2,34, R$ 18,70. Parcela de impressões < 10% em todas as palavras-chave, com só 15 a
29% perdidos por classificação: **o resto se perde por orçamento** (R$ 10/dia, segunda a sexta). Termos reais: quase todos
"assinatura digital" e variantes. Diagnóstico da campanha também mostra **"Há pouco fundo pré-pago na conta"** (os
anúncios param quando o saldo acaba; só o dono adiciona fundos) e segue o aviso de confirmação da forma de pagamento.

Feito (pelo navegador do dono):

- 20 palavras-chave novas em frase (29 no total), de intenção comercial e em geral com lance mais baixo que
  [assinatura eletrônica]: "assinar documento online", "assinar pdf online", "assinatura digital online",
  "assinatura eletrônica gratuita", "assinatura eletrônica grátis", "assinar documento online grátis", "assinar contrato
  digitalmente", "assinatura de contrato online", "software de assinatura eletrônica", "programa de assinatura
  eletrônica", "aplicativo de assinatura eletrônica", "app para assinar documentos", "site para assinar documentos",
  "assinatura eletrônica para empresas", "assinatura eletrônica com validade jurídica", "assinatura eletrônica de
  contrato", "assinatura eletrônica para imobiliárias", "assinatura eletrônica para contadores", "assinatura eletrônica
  para advogados", "coletar assinaturas online". As quatro pausadas em 25/11/2026 voltaram porque agora o orçamento é o
  limite e elas são as mais baratas (com o plano grátis por 1 ano, "grátis" passou a ser intenção certa).
- 18 negativas novas (75 no total): ilovepdf, smallpdf, canva, foxit, pdf24, sejda, baixar, download, png, "fundo
  transparente", imagem, "assinatura manual", desenhar, caligrafia, "o que é", significado, "para que serve", diferença.
- Anúncio: "10 Envelopes Grátis por Mês" (errado: o Starter no ar tem **5** envelopes) → "Assinatura Eletrônica Grátis";
  "Acompanhe Cada Assinatura" → "Assinar Documento Online". Força do anúncio de Médio para Bom; aprovado na hora.

Pendente: o dono adicionar fundos pré-pagos e confirmar a forma de pagamento; decidir o orçamento (a parcela perdida é
quase toda por orçamento); com 7 dias, rever os termos das 20 palavras novas e pausar as que gastarem sem cadastro.

## 03/12/2026: campanha do Orvya na mesma conta ("Orvya | Pesquisa | Software Jurídico", ID 24570058754)

Pedido do dono: a mesma revisão feita no ODSign. Registro aqui porque a conta é a mesma; o Orvya não tem relatório
de campanha no repositório dele.

Encontrado (19/11 a 01/12/2026): 77 impressões, 7 cliques, R$ 12,85, 0 conversão. Das 35 palavras-chave, **só
"sistema de acompanhamento processual" teve impressões**, e os 40 termos de pesquisa eram todos de gente consultando
o próprio processo ("consulta processual", "consultar processo por cpf gratuito", "jusbrasil", "pje andamento
processual"): nenhum advogado procurando software. Lance em Parcela de impressões desejada (70% na posição mais alta,
CPC máximo de R$ 8) com R$ 10/dia: o lance de topo no Planejador vai de R$ 5,38 a R$ 55 ("software juridico" 1.300
buscas/mês, "software jurídico" 390, "software para advogados" 260, "software advocacia" 260, "sistema para escritório
de advocacia" 210), então as palavras principais não entravam no leilão. Só 18 negativas, quase todas em frase.

Feito:

- "sistema de acompanhamento processual" **pausada**.
- 34 negativas amplas (52 no total): consulta, consultar, cpf, cnpj, "pelo nome", "por nome", "pelo número", "pelo
  numero", "por número", protocolo, código, criminal, gratis, grátis, gratuito, gratuita, jusbrasil, "jus br",
  escavador, pje, pjl, esaj, eproc, projudi, tjsp, "1 grau", "meu processo", "como ver", "ver processo", baixar, login,
  defensoria, "perto de mim", "pública".
- 16 palavras-chave novas em frase (51 no total): "software advocacia", "software advogado", "software jurídico para
  advogados", "melhor software jurídico", "melhores softwares jurídicos", "softwares jurídicos mais utilizados",
  "sistema escritório advocacia", "software gestão escritório advocacia", "sistema financeiro para escritório de
  advocacia", "software de gestão jurídica", "programa jurídico", "sistema jurídico para advogados", "app para
  advogados", "aplicativo para advogados", "monitoramento de publicações djen", "controle de publicações jurídicas".
- Lance: **Maximizar cliques com CPC máximo de R$ 7** (antes Parcela de impressões desejada 70% no topo, R$ 8).
- Anúncio 833148656816: "Experimente o Orvya" → "Sistema para Advocacia"; "Rotina Jurídica Organizada" → "Planos a
  Partir de R$ 119/mês" (o Autônomo no anual em orvya.net/planos, 03/12/2026; o preço filtra quem não é advogado).
  Aprovado na hora; força segue Médio.

Pendente: fundos pré-pagos e confirmação da forma de pagamento da conta (os dois avisos valem para as duas campanhas);
com 7 dias, rever os termos de pesquisa; com 15 a 30 cadastros em 30 dias (as ações "Orvya - Cadastro" etc. já existem),
trocar para Maximizar conversões.

**Marcas de concorrentes (decisão do dono, 03/12/2026, depois de avisado do risco):** o STJ já tratou a compra da marca
de concorrente como palavra-chave como concorrência desleal (Lei 9.279/96); o dono decidiu anunciar Astrea e Projuris
mesmo assim. Regra: a marca só como **palavra-chave**, nunca no texto do anúncio, e só buscas de avaliação, sem a marca
pura (como "projuris adv", 14.800 buscas/mês, quase todas de clientes deles entrando no sistema). Entraram 10 em frase
(61 no total): "astrea software jurídico", "astrea sistema jurídico", "software jurídico astrea", "aurum astrea",
"astrea preço", "alternativa ao astrea", "projuris software jurídico", "projuris sistema jurídico", "projuris preço",
"alternativa ao projuris" (as duas "alternativa ao" e "projuris sistema jurídico" ficaram "Não qualificada", sem
volume). 14 negativas contra quem já é cliente deles (66 no total): entrar, acessar, acesso, senha, "área do cliente",
suporte, telefone, contato, "fale conosco", "reclame aqui", cancelar, cancelamento, vagas, "trabalhe conosco". SAJ ADV
ficou de fora (não pedido). Se chegar notificação de uma das marcas, pausar as palavras dela na hora.

## 07/12/2026: revisão completa da campanha do ODSign (24579181578)

Pedido do dono: analisar e corrigir tudo (recursos, palavras-chave, vínculo com o site e os apps). Dados de 19/11 a
06/12/2026: 212 impressões, 26 cliques (CTR 12,26%), CPC médio R$ 1,99, R$ 51,77, 0 conversão no Google Ads. Parcela de
impressões < 10%, com 22,43% perdidos por classificação (o resto, por dedução, é orçamento). [assinatura eletrônica] segue
com Índice de qualidade 5/10 e a experiência na página de destino abaixo da média.

No ODSign, até 07/12/2026, a campanha trouxe 33 visitas, 5 cadastros iniciados e 3 contas criadas; nenhuma enviou o
primeiro envelope nem pagou. O zero do Google Ads tem duas causas: os cadastros com `gclid` são de 07/12/2026 (há uma
conversão na fila, para a importação do dia seguinte) e a campanha media a meta "Inscrições", que só tinha ações do Orvya.

Feito (pelo navegador do dono):

- **Meta:** criada a meta personalizada **ODSign - Cadastro e pagamento** (as ações ODSign - Cadastro e ODSign -
  Pagamento), única meta da campanha. As duas ações seguem secundárias na conta e as metas do Orvya não mudaram.
- **Palavras-chave:** 9 novas em frase (38 no total): "portal de assinatura eletrônica", "assinatura digital gratuita",
  "aplicativo para assinar documentos", "assinatura digital de contratos", "plataforma para assinar contratos", "api de
  assinatura eletrônica", "assinatura de documentos online", "assinatura digital para empresas", "assinar documento
  eletronicamente". "…para imobiliárias" e "…para contadores" estão "Não qualificada" (pouco volume de busca).
- **Negativas:** 48 novas e a saída de "android", porque o app já está no Google Play (127 no total). Marcas e portais de
  terceiros: vidaas, "vidas assinatura", birdid, "bird id", safeid, certisign, amigosign, "amigo sign", powersign, pdsign,
  "unico sign", "único sign", prosolution, orbenk, nube, soma, jucesc, jucesp, "junta comercial", assinarj, enot, autentic,
  cofen, coren, "d 4", "ipc brasil", "it br", https, "assina aqui", assinamos, "portal de assinaturas". Buscas de
  informação ou de outra coisa: validar, validador, "testar assinatura", "teste assinatura", treinar, digitalizada,
  "cartão de assinatura", "salvar assinatura", "pelo google", "oq e", "que significa", "tipos de assinatura", "tipos de
  assinaturas", diferenças, "tem validade", "perde a sua validade", posso.
- **Sitelinks:** 4 novos (11 no total): Para advogados (`/solucoes/escritorios-de-advocacia`), Para imobiliárias
  (`/solucoes/imobiliarias`), Envio pelo WhatsApp (`/recursos/whatsapp-e-sms`), Para autônomos e MEI
  (`/solucoes/autonomos-e-mei`).
- **Frases de destaque:** 4 novas (8 no total): Armazenamento ilimitado, App para iPhone e Android, Trilha e carimbo do
  tempo, Assine sem criar conta.
- **Outros recursos, todos novos:** snippet "Tipos" (Contratos, Procurações, Propostas comerciais, Admissão de
  funcionários, Contratos de locação); apps do iPhone e do Android; preços por mês de Team (R$ 19,99), Business
  (R$ 49,99), Corporate (R$ 119) e Enterprise (R$ 190), com link para `/planos`.

Dos 12 recursos novos, 8 já estavam qualificados no mesmo dia; os 2 de app, o de preços e "Para advogados" estavam em
análise. A qualidade do anúncio aparecia como "Excelente" no detalhe e ainda "Bom" na lista.

Conferido e sem mudança: os 15 títulos e as 4 descrições (todos qualificados), só a Rede de Pesquisa, local Brasil, AI Max
e recursos automáticos desligados, aplicação automática de recomendações desligada (0 de 20) e Maximizar cliques.

Recomendações do Google **não** aplicadas: Maximizar conversões (só com 15 a 30 cadastros medidos em 30 dias), Parceiros
de pesquisa, correspondência ampla e lista de clientes (mandaria dados dos clientes ao Google).

**Mudou o preço ou o desconto de um plano:** além do título 7, da descrição 4 e do sitelink de planos, troque o recurso de
preços.

Pendente:

- do dono: confirmar a forma de pagamento (aviso vermelho da conta) e pôr fundos (R$ 68,90 em 07/12/2026, divididos com
  o Orvya até a pausa dele, com a recarga automática desligada); verificação do anunciante (nome e logotipo);
- em 08/12/2026, depois das 13h: ver se a conversão do cadastro entrou em ODSign - Cadastro;
- ver se os 4 recursos e as 3 últimas palavras-chave saíram da análise, e se sumiu o "Qualificada (limitada)", que no dia
  ainda apontava falta de palavras-chave relevantes;
- com 7 dias, rever os termos de pesquisa e a página de destino;
- não investigado: o aviso "URGENTE" da Central de dados no Gerenciador de tags (destino AW-18584643238). O site do ODSign
  não usa tag do Google.

### Orçamento e pausa do Orvya (07/12/2026, decisão do dono)

- Campanha do ODSign (24579181578): de R$ 10 para **R$ 20/dia**.
- Campanha "Orvya | Pesquisa | Software Jurídico" (24570058754): **pausada**, com o orçamento de R$ 10/dia e o resto da
  configuração mantidos. Não há outra campanha do Orvya ativa na conta.
- Ao salvar, o Google previa só 9 cliques e R$ 16,62 a mais (os exemplos da mesma janela são por semana), numa simulação
  de 2 e 3/12/2026, anterior às palavras-chave novas. Ou seja, o orçamento pode não ser o maior limite, como se deduziu
  acima: com 7 dias, comparar o gasto com os R$ 20 (o CPC máximo e a página de destino foram revistos no mesmo dia, abaixo).

### Lance máximo e página de destino (07/12/2026, autorizado pelo dono)

**Lance:** limite máximo de CPC de R$ 3,50 para **R$ 5,00** (Maximizar cliques, R$ 20/dia). O CPC médio era R$ 1,99, mas o
teto ficava abaixo do menor lance de topo do Planejador para "plataforma de assinatura digital" (R$ 4,83) e "plataforma de
assinatura eletrônica" (R$ 6,04). Com 7 dias, voltar atrás se o CPC médio subir sem mais cadastros.

**Página** (`/recursos/assinatura-eletronica`): a velocidade não parecia ser o problema (primeira resposta em 0,10 a 0,17 s
e imagem principal de 45 KB, medidas do servidor; sem medida no celular, porque o PageSpeed estava sem cota). O que faltava
era repetir a promessa do anúncio: "grátis por 1 ano", o preço e "assinatura digital" não apareciam, e "sem cartão" só no
fim. Publicado no site (Hostinger, `.odsign-runtime/resources`):

- `site/content.php`: título "Assinatura eletrônica online para contratos e documentos", abertura mais curta (é também a
  descrição para os buscadores), a pergunta "Assinatura eletrônica e assinatura digital são a mesma coisa?" e a marca
  `'offer' => true`, só nesta página;
- `views/site/feature.blade.php`: com a marca, "Grátis por 1 ano, sem cartão de crédito. 5 envelopes por mês." embaixo dos
  botões e um bloco de preço depois do passo a passo ("a partir de R$ 19,99 por mês, com usuários ilimitados"). Prazo,
  envelopes e preço vêm da API pública; sem os dados, os dois trechos somem.

Cópias dos dois arquivos de antes ao lado deles, com o final `.bak-20261207`. Conferido no ar no computador e em 390 px; as
outras páginas de recurso, a inicial e a de planos seguem abrindo. A conferência deixou uma visita com
`utm_source=teste` na medição. O Índice de qualidade leva alguns dias para refletir a página nova: rever em 14/12/2026.

### Revisão do conteúdo do site e destino das palavras-chave (07/12/2026, pedido do dono)

**Destino por palavra-chave** (antes, todas iam para `/recursos/assinatura-eletronica`): "…para advogados" →
`/solucoes/escritorios-de-advocacia`, "…para imobiliárias" → `/solucoes/imobiliarias`, "…para contadores" →
`/solucoes/contabilidade` e "api de assinatura eletrônica" → `/integracoes`. As UTMs seguem pelo sufixo da campanha. As de
imobiliárias e de contadores continuam "Não qualificada" por pouco volume de busca.

**Publicado no site** (Hostinger, `.odsign-runtime`; cópias de antes com o final `.bak-20261207b` e `.bak-20261207c`):

- Saíram 10 posts curtos do blog, com 2 a 4 entradas cada e nenhuma vinda do Google, todos com 301 para a página que trata
  do assunto (`redirect:` no cabeçalho do post, `SiteContent::retiredPost`). O sitemap passou de 69 para 59 páginas.
- Oferta "Grátis por 1 ano, sem cartão de crédito" na inicial e no topo das páginas de solução, com o prazo e os envelopes
  da API pública. Em `/integracoes`, "Comece grátis" e "API em todos os planos, inclusive no gratuito" no topo.
- Texto vencido corrigido: `ods.li` e o endereço antigo da verificação, o post do app (agora iPhone e Android), o login com
  o Google e as duas etapas em `/seguranca`, várias autenticações por pessoa e Configurações › API e automações. De
  `/planos` saiu o bloco que comparava com outras plataformas.
- `/ajuda/api`, ligada no rodapé, respondia erro 500 e voltou a abrir (`ApiReference::literal`).

Mantidos: a frase da marca e a ordem da inicial (não é destino do anúncio), as comparações com concorrentes e os posts de
gov.br e de certificado A1 e A3.

Parcial do dia 07/12/2026, às 16h: 112 impressões, CTR de 8,04% e R$ 16,09; parcela de impressões de 10,48% e 81,52%
perdidas por classificação. O maior limite é o lance e a qualidade, não o orçamento: comparar em 14/12/2026.

Achados que ficaram para o dono ou para outra rodada: `docs/pendencias.md`.
