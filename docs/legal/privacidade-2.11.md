# Política de privacidade 2.11 — rascunho para revisão

**Situação:** rascunho de 18/11/2026, revisto em 01/12/2026, **não publicado**. A versão no ar continua a 2.10
(`App\Support\LegalInfo::VERSION`, a página `/privacidade` do site, que fica fora deste repositório). Precisa da revisão
do dono e do jurídico antes de ir ao ar.

**Por que muda:**

1. **Origem do cadastro.** A medição da origem dos clientes (`docs/modulos/medicao-e-atribuicao.md`) passa a guardar o
   identificador do clique dos anúncios, a página de entrada, o domínio de onde a pessoa veio, o momento da chegada e os
   códigos de parceiro, indicação e cupom. Esses dados ficam só no ODSign: **nada vai às plataformas de anúncio**. As
   integrações Google Ads, Meta (Conversions API) e Microsoft Ads e o ajuste "Medição de anúncios" de Meu perfil saíram
   do app em 01/12/2026, então a frase da 2.10 de que a origem "não é compartilhada com plataformas de anúncios" continua
   verdadeira e fica como está.
2. **Fim do assistente virtual e dos chats (01/12/2026).** Saíram o assistente de IA do atendimento (WhatsApp, painel
   Ajuda do app e chat do site), o chat do app e o chat do site. A Anthropic deixa de ser suboperadora: o aviso de 30
   dias do Acordo de tratamento de dados (item 7.2), publicado em 13/11/2026 para valer em 13/12/2026, não chega a valer.
   O atendimento continua pelo WhatsApp da plataforma, respondido pela equipe, e pelo Fale conosco do site.

**Enquanto a 2.11 não for publicada:** o ajuste "Guardar os identificadores de clique" (Superadmin › Cobranças › Origem
dos clientes) fica desligado. As somas de visitas e cliques do site não identificam ninguém e não dependem desta
mudança.

## Pontos para o jurídico decidir

1. **Aviso da retirada da Anthropic.** Como o aviso de suboperador novo foi publicado e ela nunca chegou a receber Dados
   do Cliente (o assistente mascarava assuntos, nomes e empresas até 13/12/2026), confirmar se basta tirá-la da lista
   de suboperadores e do Acordo de tratamento de dados, com uma nota na seção 16, ou se é preciso um aviso próprio aos
   administradores das contas.
2. **Dados que o assistente e os chats trataram até 01/12/2026.** As conversas do chat do app e do site, as mensagens e
   o registro de uso da IA foram apagados na saída (migração `2026_12_01_120000_remove_ai_modules`). Ficam os contatos
   de quem conversou pelo chat do site (nome, e-mail, WhatsApp e a resposta às ofertas) porque guardam o consentimento e
   a oposição ao marketing pelo WhatsApp. Confirmar o prazo de guarda desses contatos (proposta na seção 9).
3. **Prazo de guarda** dos marcos do funil (proposta abaixo: enquanto a conta existir e, depois, pelo prazo da seção 9
   para os registros de cobrança).
4. **Comunicação da mudança** aos administradores das contas (seção 16), antes de entrar em vigor.

## Mudanças, seção por seção

### Resumo no topo

Sem mudança no parágrafo "Não vendemos dados pessoais…". Tirar dele qualquer menção ao assistente virtual, ao chat do
app ou ao chat do site, se houver.

### 3.1 Clientes e usuários — "Origem do cadastro" (substitui o item)

> **Origem do cadastro e da contratação:** a campanha do link que trouxe você (os parâmetros UTM, como o nome do
> anúncio), o identificador do clique no anúncio, quando você chega por um anúncio do Google (gclid, gbraid ou wbraid),
> da Meta (fbclid) ou da Microsoft (msclkid), a primeira página que você abriu no site (só o domínio e o caminho), o
> domínio do site de onde você veio (como google.com), o momento da chegada, o código do parceiro, da indicação ou do
> cupom que estava no link e o endereço da página de onde você chegou ao cadastro (só o domínio e o caminho). Esses dados
> seguem de uma página para outra no próprio endereço dos links, sem cookie nem armazenamento no navegador, e ficam com
> o cadastro, a conta e o pedido de contratação. Servem para sabermos quais anúncios, páginas, parceiros e links trazem
> clientes e para atribuir a conta ao parceiro que a indicou. Não são compartilhados com as plataformas de anúncio.

> **Sobre você (opcional):** o ramo de atividade e como conheceu o ODSign, se você responder em Primeiros passos, usados
> para adaptar as mensagens da conta e para os relatórios de origem.

### 3.1 Clientes e usuários — atendimento (tirar)

Tirar os itens sobre as conversas do painel Ajuda do app e sobre o atendimento pelo assistente virtual. O atendimento
pelo WhatsApp da plataforma continua: as mensagens trocadas com a equipe e as respostas automáticas.

### 3.3 Visitantes — "Site e central de ajuda"

Tirar o chat do site (nome, WhatsApp, mensagens e a página em que a pessoa estava). Acrescentar ao fim do item:

> Somamos por dia as páginas vistas e os cliques nos botões principais do site e da central de ajuda, com a campanha do
> link, o tipo de anúncio e o domínio de origem, sem guardar o endereço IP, o navegador nem nada que identifique quem
> visitou. Robôs e pré-carregamentos não entram na conta.

> Quem conversou pelo chat do site até 01/12/2026 continua com o contato guardado (nome, e-mail, WhatsApp e a resposta
> às ofertas), para respeitarmos a escolha sobre as ofertas pelo WhatsApp. Para pedir a exclusão, use o canal de
> privacidade.

### 4. Finalidades e bases legais

Trocar a linha "Medir quais anúncios…" pelas duas abaixo e tirar as linhas do atendimento pelo assistente virtual e dos
chats do app e do site:

| Para quê | Base legal (LGPD) |
|---|---|
| Medir quais anúncios, páginas, parceiros e links trazem visitas, cadastros e clientes pagantes (origem do cadastro, somas do site e marcos da conta, como o primeiro envio e o pagamento) | Legítimo interesse (art. 7º, IX) |
| Atribuir a conta ao parceiro que a indicou e calcular a comissão dele | Legítimo interesse (art. 7º, IX) e execução do contrato com o parceiro (art. 7º, V) |

### 6.1 Com quem compartilhamos

Tirar a linha da **Anthropic** (assistente virtual do atendimento). Nenhuma linha nova: a origem do cadastro não vai a
nenhum fornecedor.

### 7.1 Transferência internacional

Tirar a linha da **Anthropic** (Estados Unidos).

### 8.5 Cookies (acrescentar)

> A medição da origem não usa cookies nem pixels de terceiros: a origem segue no endereço dos links.

### 9. Por quanto tempo guardamos (acrescentar)

> Os marcos da conta no funil (cadastro, primeiro envio, primeiro documento concluído, teste, pedido, pagamentos e
> cancelamento) ficam enquanto a conta existir e, depois, pelo prazo dos registros de cobrança. As somas de visitas e
> cliques do site não identificam ninguém e podem ser guardadas sem prazo. Os contatos de quem conversou pelo chat do
> site (até 01/12/2026) ficam enquanto valer a escolha sobre as ofertas pelo WhatsApp, ou até o pedido de exclusão.

### 16. Alterações

Versão **2.11**, vigente desde a data da publicação (atualizar `LegalInfo::VERSION` e `LegalInfo::EFFECTIVE`). Registrar:
a origem do cadastro com o identificador do clique, sem compartilhamento; o fim do assistente virtual e dos chats do app
e do site; a Anthropic fora da lista de suboperadores.

## Acordo de tratamento de dados (página `/dpa` ou equivalente no site)

Tirar a Anthropic da lista de suboperadores e o aviso de 13/11/2026 que a incluía a partir de 13/12/2026.

## Para publicar (depois da revisão)

1. Aplicar os textos acima na página `/privacidade` e no Acordo de tratamento de dados do site (fora deste repositório)
   e subir `LegalInfo::VERSION` para `2.11` (com `EFFECTIVE` na data), ajustando o
   `SignupOriginTest::test_privacy_policy_explains_the_signup_origin`.
2. Avisar os administradores das contas (seção 16) antes da vigência.
3. Ligar, em Superadmin › Cobranças › Origem dos clientes, "Guardar os identificadores de clique".
