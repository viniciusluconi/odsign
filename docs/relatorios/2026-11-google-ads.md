# Google Ads, conversões, Perfil da Empresa e SEO (25/11/2026)

Análise e configuração pedidas pelo dono em 25/11/2026. Decisões dele nesta rodada:

- a campanha do ODSign roda na conta Google Ads **404-317-3603**, a mesma do Orvya (exceção à independência do Orvya,
  só nesta conta de anúncios; nada mais é compartilhado);
- as conversões ficam preparadas e só ligam depois da Política de privacidade 2.11 publicada (a 2.10, no ar, diz que a
  origem não vai a plataformas de anúncio);
- o telefone do ODSign é **(45) 3189-0029** (o do Perfil da Empresa).

## SEO do site (odsign.com.br, fora deste repositório)

Conferido no ar: título e descrição próprios, `canonical`, Open Graph e Twitter com imagem 1200 × 630, `robots`
index/follow, `robots.txt` com o sitemap, sitemap com 45 páginas (soluções, recursos, modelos, guias, blog e
comparativos), `www` → raiz por 301, e dados estruturados Organization, WebSite, SoftwareApplication (ofertas com preço)
e FAQPage. `app.` e `secure.` seguem `noindex` (`AppHeaders`).

A corrigir no site (Hostinger):

1. **Organization com os dados do escritório**: o JSON-LD da página inicial traz o telefone `+554532262108` e o endereço
   Rua Cuiabá, 4624 (os do Frutuoso e Luconi Advogados no Perfil da Empresa). Trocar o telefone por `+554531890029` e
   tirar o endereço (o ODSign é atendimento online, "sem local físico" no Perfil da Empresa). Nome, telefone e site
   iguais no site e no Perfil ajudam o painel do Google.
2. Verificar `odsign.com.br` por DNS no Search Console e enviar o sitemap (pendência de 18/11/2026).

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
