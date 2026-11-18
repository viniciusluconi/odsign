# Política de privacidade 2.11 — rascunho para revisão

**Situação:** rascunho de 18/11/2026, **não publicado**. A versão no ar continua a 2.10 (`App\Support\LegalInfo::VERSION`,
a página `/privacidade` do site, que fica fora deste repositório). Precisa da revisão do dono e do jurídico antes de ir ao ar.

**Por que muda:** a medição da origem dos clientes (`docs/modulos/medicao-e-atribuicao.md`) passa a guardar o
identificador do clique dos anúncios, a página de entrada, o domínio de onde a pessoa veio, o momento da chegada e os
códigos de parceiro, indicação e cupom, e pode enviar eventos de conversão ao Google, à Meta e à Microsoft. A 2.10 diz
que a origem "não é compartilhada com plataformas de anúncios"; a 2.11 descreve o envio, a base legal, a transferência
internacional e como se opor.

**Enquanto a 2.11 não for publicada:** o ajuste "Guardar os identificadores de clique" (Superadmin › Cobranças › Origem
dos clientes) e as integrações Google Ads, Meta e Microsoft Ads ficam desligados. As somas de visitas e cliques do site
não identificam ninguém e não dependem desta mudança.

## Pontos para o jurídico decidir

1. **Base legal do envio às plataformas.** O rascunho usa o legítimo interesse (art. 7º, IX), com o teste de
   balanceamento e o direito de oposição a qualquer momento, como a 2.10 já faz para o marketing pelo WhatsApp. Para o
   envio do e-mail e do celular em SHA-256 à Meta, avaliar se o legítimo interesse basta ou se é melhor (a) pedir
   consentimento ou (b) enviar só o identificador do clique (sem e-mail e celular), opção que a integração já permite
   ao manter "Só contas que vieram da Meta" e que pode ser restrita ainda mais.
2. **Papel das plataformas.** Para os eventos de conversão, Google, Meta e Microsoft atuam como controladoras
   independentes ou como operadoras, conforme os termos de cada uma (termos de dados de clientes da Meta, termos de
   processamento de dados do Google Ads e da Microsoft). Conferir e ajustar a seção 6.
3. **Transferência internacional.** As três tratam dados nos Estados Unidos e em outros países; confirmar a hipótese do
   art. 33 e as cláusulas-padrão (Resolução CD/ANPD nº 19/2024) de cada uma.
4. **Prazo de guarda** dos marcos do funil e do registro de envio (proposta abaixo: enquanto a conta existir e, depois,
   pelo prazo da seção 9 para os registros de cobrança; o registro de envio, 12 meses).
5. **Comunicação da mudança** aos administradores das contas (seção 16), antes de entrar em vigor.

## Mudanças, seção por seção

### Resumo no topo (substitui o parágrafo "Não vendemos dados pessoais…")

> Não vendemos dados pessoais e não usamos cookies de publicidade. Para saber quais anúncios trazem clientes, informamos
> ao Google, à Meta e à Microsoft só o evento (como o cadastro ou o pagamento), a data, o valor, o identificador do clique
> no anúncio e, quando há, o e-mail e o celular em código (hash SHA-256), nunca os documentos; você pode se opor em Meu
> perfil › Comunicações › Medição de anúncios. Ofertas por e-mail, só com a sua autorização; pelo WhatsApp, até você
> pedir para parar, respondendo SAIR. Quem só recebeu documentos para assinar não recebe ofertas e não entra em nenhuma
> lista de anúncios.

### 3.1 Clientes e usuários — "Origem do cadastro" (substitui o item)

> **Origem do cadastro e da contratação:** a campanha do link que trouxe você (os parâmetros UTM, como o nome do
> anúncio), o identificador do clique no anúncio, quando você chega por um anúncio do Google (gclid, gbraid ou wbraid),
> da Meta (fbclid) ou da Microsoft (msclkid), a primeira página que você abriu no site (só o domínio e o caminho), o
> domínio do site de onde você veio (como google.com), o momento da chegada, o código do parceiro, da indicação ou do
> cupom que estava no link e o endereço da página de onde você chegou ao cadastro (só o domínio e o caminho). Esses dados
> seguem de uma página para outra no próprio endereço dos links, sem cookie nem armazenamento no navegador, e ficam com
> o cadastro, a conta e o pedido de contratação. Servem para sabermos quais anúncios, páginas, parceiros e links trazem
> clientes, para atribuir a conta ao parceiro que a indicou e, se você não se opuser, para informar às plataformas de
> anúncio as conversões dos cliques que elas trouxeram (seção 13.4).

> **Sobre você (opcional):** o ramo de atividade e como conheceu o ODSign, se você responder em Primeiros passos, usados
> para adaptar as mensagens da conta e para os relatórios de origem.

### 3.3 Visitantes — "Site e central de ajuda" (acrescentar ao fim do item)

> Somamos por dia as páginas vistas e os cliques nos botões principais do site e da central de ajuda, com a campanha do
> link, o tipo de anúncio e o domínio de origem, sem guardar o endereço IP, o navegador nem nada que identifique quem
> visitou. Robôs e pré-carregamentos não entram na conta.

### 4. Finalidades e bases legais (trocar a linha "Medir quais anúncios…" pelas três abaixo)

| Para quê | Base legal (LGPD) |
|---|---|
| Medir quais anúncios, páginas, parceiros e links trazem visitas, cadastros e clientes pagantes (origem do cadastro, somas do site e marcos da conta, como o primeiro envio e o pagamento) | Legítimo interesse (art. 7º, IX) |
| Informar ao Google, à Meta e à Microsoft as conversões dos cliques que elas trouxeram (evento, data, valor, identificador do clique e, quando há, e-mail e celular em SHA-256), para medir e melhorar as campanhas | Legítimo interesse (art. 7º, IX), com o direito de se opor a qualquer momento, sem custo (seção 13.4) |
| Atribuir a conta ao parceiro que a indicou e calcular a comissão dele | Legítimo interesse (art. 7º, IX) e execução do contrato com o parceiro (art. 7º, V) |

### 6.1 Com quem compartilhamos (novas linhas da tabela)

| Fornecedor | Para quê | Local |
|---|---|---|
| Google (Google Ads) | Receber as conversões dos cliques em anúncios do Google: o identificador do clique, o nome da conversão, a data e o valor | Estados Unidos e outros países |
| Meta (Conversions API) | Receber as conversões das contas que vieram da Meta: o evento, a data, o valor, o identificador do clique, o e-mail e o celular em SHA-256, o identificador da conta em SHA-256 e o IP e o navegador do cadastro | Estados Unidos e outros países |
| Microsoft (Microsoft Advertising) | Receber as conversões dos cliques em anúncios da Microsoft: o identificador do clique, o nome da conversão, a data e o valor | Estados Unidos e outros países |

### 7.1 Transferência internacional (novas linhas da tabela)

| Fornecedor | Destino | Dados e finalidade | Duração |
|---|---|---|---|
| Google, Meta e Microsoft (anúncios) | Estados Unidos e outros países onde operam | Os dados da linha correspondente da seção 6.1, para medir as conversões dos anúncios | Conforme as políticas de cada plataforma |

> 7.2 (acrescentar) A transferência dos eventos de conversão se baseia no art. 33 aplicável e nas garantias contratuais
> das plataformas (termos de processamento de dados e cláusulas-padrão, observada a Resolução CD/ANPD nº 19/2024).

### 8.5 Cookies (acrescentar)

> A medição da origem e dos anúncios não usa cookies nem pixels de terceiros: a origem segue no endereço dos links e os
> eventos saem do nosso servidor.

### 9. Por quanto tempo guardamos (acrescentar)

> Os marcos da conta no funil (cadastro, primeiro envio, primeiro documento concluído, teste, pedido, pagamentos e
> cancelamento) ficam enquanto a conta existir e, depois, pelo prazo dos registros de cobrança. O registro de cada envio
> às plataformas de anúncio (situação e resposta) fica por 12 meses. As somas de visitas e cliques do site não
> identificam ninguém e podem ser guardadas sem prazo.

### 13. Comunicações e marketing (novo item 13.4)

> 13.4. **Medição de anúncios.** Quando você chega por um anúncio, informamos à plataforma que o exibiu (Google, Meta ou
> Microsoft) se o clique virou cadastro, primeiro envio, teste, contratação ou pagamento, com a data e o valor, para
> medirmos o resultado das campanhas e as plataformas mostrarem os anúncios a quem tem mais chance de usar o ODSign. Para
> se opor, desligue Meu perfil › Comunicações › Medição de anúncios ou peça pelo canal de privacidade: a oposição vale na
> hora para os próximos envios da sua conta. Nenhum dado de quem só assina documentos vai às plataformas de anúncio.

### 16. Alterações

Versão **2.11**, vigente desde a data da publicação (atualizar `LegalInfo::VERSION` e `LegalInfo::EFFECTIVE`).

## Para publicar (depois da revisão)

1. Aplicar os textos acima na página `/privacidade` do site (fora deste repositório) e subir `LegalInfo::VERSION` para `2.11`
   (com `EFFECTIVE` na data), ajustando o `SignupOriginTest::test_privacy_policy_explains_the_signup_origin`.
2. Avisar os administradores das contas (seção 16) antes da vigência.
3. Ligar, em Superadmin › Cobranças › Origem dos clientes, "Guardar os identificadores de clique".
4. Ligar e configurar, em Superadmin › Integrações › Anúncios e conversões, cada plataforma que for usar.
