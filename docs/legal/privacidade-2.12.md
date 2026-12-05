# Política de privacidade 2.12

**Situação:** **publicada em 05/12/2026**, a pedido do dono, vigente desde 05/12/2026, sem aviso prévio por e-mail aos
administradores (decisão do dono). Substituiu a 2.11 (vigente desde 30/11/2026). A página `/privacidade` do site fica
fora deste repositório: na Hostinger (`ssh` porta 65002, usuário `u949417175`, servidor `89.117.7.123`), em
`~/domains/odsign.com.br/public_html/.odsign-runtime/resources/views/site/legal/privacy.blade.php`, com a versão e a
vigência em `.odsign-runtime/app/Support/LegalInfo.php` (valem para os Termos e o Acordo também). Cópias da 2.11 em
`~/backups-politica/`. O texto publicado segue as alterações abaixo; no "Em resumo", as duas frases novas ficaram num
item só, depois da frase dos cookies.

**Por que muda:** o ODSign volta a medir no Google Ads quais anúncios viram cadastro e cliente pagante
(`docs/modulos/medicao-e-atribuicao.md`, integração Google Ads em Superadmin › Integrações). A 2.11 diz que a origem do
cadastro "não é compartilhada com plataformas de anúncios". Com a medição ligada, essa frase deixa de ser verdade, então a
integração **só pode ser ligada depois desta versão publicada**.

**Como funciona (para conferir se o texto bate com o código):**

- Sem tag do Google, pixel, cookie nem armazenamento no navegador: a seção 8 (Cookies) **não muda**. O site e o app
  continuam sem cookies de publicidade.
- Quem clica num anúncio do Google chega com o `gclid` (um código aleatório gerado pelo Google) no endereço. Com
  "Guardar os identificadores de clique" ligado, o ODSign guarda esse código na origem do cadastro, como já faz com as UTMs.
- Quando a conta criada a partir daquele clique atinge um marco (cadastro, 1º envio, teste, contratação, 1º pagamento ou
  renovação, conforme os nomes configurados), até 90 dias depois do clique, o ODSign põe numa lista **só o código do
  clique, o nome do marco, a data e a hora e, no pagamento, o valor**. O Google Ads busca essa lista uma vez por dia por
  HTTPS, com usuário e senha. **Nada de nome, e-mail, celular, CPF, CNPJ, IP ou navegador vai ao Google**, nem dados de
  quem só assina documentos.
- A oposição vale na hora: em Meu perfil › Comunicações › **Medição de anúncios** (aparece quando o Google Ads está
  ligado) ou pelo canal de privacidade. Com a oposição de qualquer pessoa da conta, nenhum marco daquela conta vai ao Google.

## Alterações no texto

Os números das seções são os da 2.11 no ar. O texto entre aspas é o novo; o resto da Política fica igual.

### Topo

- Versão **2.12** e "Vigente desde" a data da publicação.
- Atualizar `App\Support\LegalInfo::VERSION` no mesmo dia (o app mostra a versão).

### Quadro "Em resumo"

Trocar "Não vendemos dados pessoais e não usamos cookies de publicidade." por:

> "Não vendemos dados pessoais e não usamos cookies de publicidade. Quando você chega por um anúncio do Google e cria
> uma conta, informamos ao Google só o código do clique e se ele virou cadastro ou pagamento, para medirmos os anúncios.
> Você pode se opor em Meu perfil › Comunicações."

### 3.1 (Origem do cadastro)

Trocar "Servem só para sabermos quais anúncios e links trazem novos clientes e não são compartilhados com plataformas de
anúncios." por:

> "Quando o link vem de um anúncio do Google, guardamos também o código do clique que o Google coloca no endereço
> (gclid). Esses dados servem para sabermos quais anúncios e links trazem novos clientes. Só o código do clique vai ao
> Google, como explicado na seção 13.4; os demais dados da origem não são compartilhados com plataformas de anúncios."

### 4 (Finalidades e bases legais), nova linha na tabela

> **Finalidade:** medir quais anúncios do Google trazem cadastros e clientes pagantes (conversões).
> **Dados:** código do clique do anúncio (gclid), o marco da conta (cadastro, primeiro envio, teste, contratação,
> pagamento ou renovação), a data e a hora e, nos pagamentos, o valor.
> **Base legal:** legítimo interesse (art. 7º, IX, da LGPD), com a possibilidade de oposição a qualquer momento
> (seção 13.4).

### 6 (Compartilhamento), novo item

> "Google (Google Ads): o código do clique do anúncio, o marco da conta, a data e a hora e, nos pagamentos, o valor, para
> medir o resultado dos nossos anúncios (seção 13.4). Não enviamos nome, e-mail, celular, CPF, CNPJ, endereço IP nem
> dados de quem só assina documentos."

### 7.1 (Transferência internacional), nova linha na tabela

| Fornecedor | Destino | Dados e finalidade | Duração |
|---|---|---|---|
| Google (Google Ads) | Estados Unidos e outros países onde o Google opera | O código do clique do anúncio (gclid), o marco da conta, a data e a hora e, nos pagamentos, o valor, para medir quais anúncios trazem cadastros e clientes (seção 13.4) | Conforme os termos de publicidade e a política de dados do Google Ads |

E no 7.2, acrescentar depois da primeira frase: "A medição dos anúncios no Google se baseia no legítimo interesse e nas
garantias contratuais do Google (cláusulas-padrão de proteção de dados)."

### 9 (Por quanto tempo guardamos)

Acrescentar: "Registro de cada conversão informada ao Google (o marco, a data e a situação do envio): enquanto a conta
existir. Só vão ao Google os marcos dos 90 dias seguintes ao clique."

### 11.1 (Seus direitos)

Sem mudança no texto. Em 11.2, depois de "(inclusive as comunicações)", acrescentar: "e a oposição à medição de
anúncios".

### 13 (Comunicações e marketing), novo item 13.4

> "13.4. Medição de anúncios. Se você chegou ao ODSign por um anúncio do Google e criou uma conta, informamos ao Google,
> uma vez por dia, quando aquele clique virou cadastro, primeiro envio, teste, contratação, primeiro pagamento ou
> renovação, até 90 dias depois do clique. Vai só o código do clique gerado pelo próprio Google, o marco, a data e a hora
> e, nos pagamentos, o valor: nunca nome, e-mail, celular, CPF, CNPJ ou endereço IP. Isso não usa cookies nem
> ferramentas de rastreamento no site ou no app. Você pode se opor a qualquer momento em Meu perfil › Comunicações ›
> Medição de anúncios ou pelo canal de privacidade: com a oposição de qualquer pessoa da conta, deixamos de informar os
> marcos daquela conta a partir do pedido."

## Depois de publicar (passo a passo)

1. ~~Publicar a 2.12 no site (Hostinger) e trocar `LegalInfo::VERSION`.~~ Feito em 05/12/2026, sem aviso prévio.
**Situação dos passos 2 a 6 em 05/12/2026:**

- Código publicado em produção nesse dia (main em `b7ece65`, migração `2026_12_05_120000` aplicada, build feito, backup
  `/root/odsign-backups/odsign-2026-12-05-google-ads.sql.gz`).
- Passo 2 feito: **ODSign - Cadastro** (Inscrição, sem valor) e **ODSign - Pagamento** (Compra, valor de cada conversão),
  as duas secundárias, contagem "Uma", janela de 90 dias, fonte "conectar depois" (o assistente novo não pediu a
  declaração de conformidade).
- Passos 3 e 4 feitos: identificadores de clique ligados, integração Google Ads ligada com `name_cadastro` e
  `name_pagamento_1` (os outros marcos ficam sem nome e não vão ao Google); o feed responde com a senha (só o cabeçalho
  por enquanto).
- Passo 5 feito: no Google Ads a programação passou para **Ferramentas › Central de dados › Conectar produto › HTTPS**
  (ou, na ação, **Conectar fonte de dados › Conectar um novo produto › HTTPS**). A Central liga cada conexão a uma única
  ação e ignora a coluna do nome, então são duas conexões, usuário `odsign` e a senha da integração:
  **ODSign - Cadastro** (`/conversoes/google-cadastro.csv`, data/hora e gclid, todo dia entre 12h e 13h) e
  **ODSign - Pagamento** (`/conversoes/google-pagamento_1.csv`, data/hora, gclid, valor e moeda, todo dia entre 11h e
  12h), sem conversões otimizadas. Ajustes feitos para isso: a linha `Parameters:TimeZone=` saiu (a Central lê a primeira
  linha como cabeçalho; o fuso vai na hora, `-03:00`); a Central recusa arquivo sem linha de dados, então sem conversões
  vai a linha `ODSIGN_SEM_DADOS`, que o Google recusa como gclid inválido (uma linha com erro no histórico nesses dias; a
  origem HTTPS não tem filtro); regra 11030 do WAF (o robô do Google manda `Content-Type: text/csv` no GET e a 920420 do
  CRS recusava com 403). Mudar o arquivo do WAF pelo git troca o inode e o container, montado só para leitura, continua
  vendo o antigo: depois de mudá-lo, `docker restart odsign-hostinger-waf-1`.
- Passo 6 adiado: as metas da campanha são por categoria e origem e só usam ações principais; tornar as do ODSign
  principais na conta muda as metas das campanhas do Orvya que usam as metas padrão. Fazer junto com a troca para
  Maximizar conversões, quando houver de 15 a 30 cadastros medidos em 30 dias, e conferir antes as metas das campanhas
  do Orvya.

Passos originais:

2. Google Ads › Metas › Conversões › Nova ação de conversão › Importar › Outras fontes de dados ou CRMs › Acompanhar
   conversões de cliques. Criar **ODSign - Cadastro** (Inscrição) e **ODSign - Pagamento** (Compra, valor de cada
   conversão), contagem "Uma", janela de 90 dias, **secundárias** (para não mudar a otimização das campanhas do Orvya). O
   assistente pede a declaração de que os dados foram coletados em conformidade: é do dono, depois da 2.12 no ar.
3. Superadmin › Cobranças › Origem dos clientes › ligar **Guardar os identificadores de clique**.
4. Superadmin › Integrações › Anúncios e conversões › Google Ads: preencher os nomes exatamente como no passo 2, salvar
   (gera a senha), Testar e ligar.
5. Google Ads › Metas › Conversões › Uploads › Programações › Nova programação › HTTPS:
   `https://app.odsign.com.br/conversoes/google.csv`, usuário `odsign` e a senha da integração, todo dia.
6. Campanha "ODSign | Pesquisa | Assinatura eletrônica | 2026-12" › Configurações › Metas: usar as metas da campanha
   com ODSign - Cadastro e ODSign - Pagamento como principais. Com 15 a 30 cadastros em 30 dias, trocar o lance para
   Maximizar conversões.
