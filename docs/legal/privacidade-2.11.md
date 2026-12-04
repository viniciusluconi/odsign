# Política de privacidade 2.11 — rascunho para revisão

**Situação:** rascunho de 18/11/2026, revisto em 01/12/2026, em 03/12/2026 (a volta da Anthropic pelo chat de ajuda,
os registros de acesso com a porta e a verificação em duas etapas) e em 04/12/2026 (duas etapas só por SMS, o Google
pelo Firebase nos códigos por SMS e a saída da Comtele), **não publicado**. A versão no ar continua a 2.10
(`App\Support\LegalInfo::VERSION`, a página `/privacidade` do site, que fica fora deste repositório). Precisa da revisão
do dono e do jurídico antes de ir ao ar.

**Por que muda:**

1. **Origem do cadastro.** A medição da origem dos clientes (`docs/modulos/medicao-e-atribuicao.md`) passa a guardar o
   identificador do clique dos anúncios, a página de entrada, o domínio de onde a pessoa veio, o momento da chegada e os
   códigos de parceiro, indicação e cupom. Esses dados ficam só no ODSign: **nada vai às plataformas de anúncio**. As
   integrações Google Ads, Meta (Conversions API) e Microsoft Ads e o ajuste "Medição de anúncios" de Meu perfil saíram
   do app em 01/12/2026, então a frase da 2.10 de que a origem "não é compartilhada com plataformas de anúncios" continua
   verdadeira e fica como está.
2. **Fim do assistente virtual e dos chats antigos (01/12/2026) e o chat de ajuda novo (02/12/2026).** Saíram o
   assistente de IA do WhatsApp, o painel Ajuda do app e o chat do site. Em 02/12/2026 entrou o **chat de ajuda do app
   web** (`docs/modulos/chat-de-ajuda.md`): um agente de IA nos Managed Agents da **Anthropic** (Estados Unidos)
   responde e resolve como a própria pessoa, e a equipe assume quando preciso. A Anthropic continua suboperadora, agora
   pelo chat de ajuda: recebe o nome e o e-mail de quem conversa, as mensagens, os assuntos dos envelopes e os nomes e
   e-mails dos destinatários que o agente consulta. Nada de IA no WhatsApp, no site, na central, nos apps do celular nem
   na assinatura. A integração `anthropic` só pode ser ligada para os clientes depois desta versão publicada e do aviso
   prévio do Acordo de tratamento de dados (item 7.2).
3. **Registros de acesso com a porta de origem (03/12/2026).** Cada acesso ao app passa a ser registrado com data e hora,
   IP, **porta de origem**, a rota (nunca o endereço), a resposta, o usuário e a conta, por 200 dias (Marco Civil, art.
   15, com a porta exigida pelo Decreto 8.771/2016 alterado pelo Decreto 12.975/2026; `docs/instalacao.md`).
4. **Verificação em duas etapas (03/12/2026; só por SMS desde 04/12/2026).** Quem ativar recebe um código por SMS no
   celular confirmado a cada entrada; guardamos só os códigos de recuperação (o resumo criptográfico) e o uso fica no
   registro de atividades. O app autenticador saiu em 04/12/2026 e o segredo dele foi apagado.
5. **Google (Firebase Authentication) nos códigos por SMS e a saída da Comtele (04/12/2026).** Os códigos digitados no
   site (cadastro, confirmação do celular, duas etapas e token do signatário) passam a ser enviados e conferidos pelo
   Google, que recebe o número do celular e os sinais do reCAPTCHA (IP, navegador e interação com a página); o cadastro
   que o Firebase cria para o número é excluído logo depois da conferência. A SMS Mais segue com os demais SMS e é a
   reserva. A Comtele deixou de ser fornecedora. Contexto técnico: `docs/integracoes/sms.md` e
   `docs/relatorios/2026-12-firebase-privacidade.md`.

**Enquanto a 2.11 não for publicada:** o ajuste "Guardar os identificadores de clique" (Superadmin › Cobranças › Origem
dos clientes) fica desligado. As somas de visitas e cliques do site não identificam ninguém e não dependem desta
mudança.

## Pontos para o jurídico decidir

1. **Aviso da Anthropic pelo chat de ajuda.** O aviso de 30 dias publicado em 13/11/2026 (para valer em 13/12/2026)
   descrevia o assistente antigo, que mascarava assuntos, nomes e empresas; o chat de ajuda manda esses dados sem
   máscara. Decidir se o aviso de 13/11/2026 cobre o uso novo ou se é preciso um aviso novo aos administradores das
   contas, com mais 30 dias, antes de ligar a integração `anthropic` para os clientes. Confirmar também a base da
   transferência internacional (cláusulas-padrão da ANPD, Res. CD/ANPD 19/2024) com a Anthropic e o prazo de guarda das
   conversas do chat de ajuda.
2. **Dados que o assistente e os chats trataram até 01/12/2026.** As conversas do chat do app e do site, as mensagens e
   o registro de uso da IA foram apagados na saída (migração `2026_12_01_120000_remove_ai_modules`). Ficam os contatos
   de quem conversou pelo chat do site (nome, e-mail, WhatsApp e a resposta às ofertas) porque guardam o consentimento e
   a oposição ao marketing pelo WhatsApp. Confirmar o prazo de guarda desses contatos (proposta na seção 9).
3. **Prazo de guarda** dos marcos do funil (proposta abaixo: enquanto a conta existir e, depois, pelo prazo da seção 9
   para os registros de cobrança).
4. **Comunicação da mudança** aos administradores das contas (seção 16), antes de entrar em vigor.
5. **Aviso do Google como suboperador no token do signatário.** O celular de quem assina é Dado do Cliente; o Acordo
   de tratamento de dados avisa suboperador novo com 30 dias (como a Apple, `LegalInfo::APPLE_SUBPROCESSOR_FROM`). O
   Firebase já está ligado nesse fluxo desde 04/12/2026: decidir se fica ou se sai até a data do aviso + 30 dias.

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

### 3.1 Clientes e usuários — chat de ajuda (acrescentar)

> **Chat de ajuda do app:** as mensagens que você troca no chat do app web, respondidas por um assistente de
> inteligência artificial e, quando preciso, pela nossa equipe. Para ajudar, o assistente consulta, como você, os seus
> envelopes (assunto, situação e os nomes e e-mails dos destinatários) e pode reenviar convites, gerar links e
> reprocessar provas a seu pedido. Ele nunca exclui, anula nem mexe em plano, cobrança ou login.

### 3.1 Clientes e usuários — segurança da conta (acrescentar)

> **Verificação em duas etapas:** se você ativar, enviamos um código por SMS ao seu celular confirmado a cada entrada e
> guardamos os códigos de recuperação (só um resumo criptográfico, que não permite recuperá-los), além do registro de
> quando ativou, desativou ou usou um código de recuperação.

### Registros de acesso (substitui o item da 2.10 sobre os registros de acesso, na seção em que estiver)

> **Registros de acesso:** a data e a hora de cada acesso ao app, com o fuso, o endereço IP e a porta de origem da sua
> conexão, a área do app acessada, a resposta e, se você estiver conectado, o seu usuário e a sua conta. Guardamos esses
> registros por 200 dias, em ambiente controlado, como exige o Marco Civil da Internet (Lei 12.965/2014, art. 15), e só
> os entregamos por ordem judicial. Não guardamos neles o endereço completo das páginas, o navegador nem o conteúdo.

### 4. Finalidades e bases legais

Trocar a linha "Medir quais anúncios…" pelas duas abaixo e tirar as linhas do atendimento pelo assistente virtual e dos
chats do app e do site:

| Para quê | Base legal (LGPD) |
|---|---|
| Medir quais anúncios, páginas, parceiros e links trazem visitas, cadastros e clientes pagantes (origem do cadastro, somas do site e marcos da conta, como o primeiro envio e o pagamento) | Legítimo interesse (art. 7º, IX) |
| Atribuir a conta ao parceiro que a indicou e calcular a comissão dele | Legítimo interesse (art. 7º, IX) e execução do contrato com o parceiro (art. 7º, V) |
| Responder no chat de ajuda do app, com o assistente de IA e a equipe | Execução do contrato (art. 7º, V) |
| Guardar os registros de acesso ao app (IP, porta, data e hora) | Cumprimento de obrigação legal (art. 7º, II; Marco Civil, art. 15) |
| Proteger a conta com a verificação em duas etapas | Execução do contrato (art. 7º, V) e legítimo interesse na segurança (art. 7º, IX) |
| Enviar e conferir os códigos por SMS do site pelo Google (Firebase), com o reCAPTCHA contra robôs | Execução do contrato e procedimentos preliminares (art. 7º, V) e legítimo interesse na segurança (art. 7º, IX) |

### 6.1 Com quem compartilhamos

Trocar a descrição da linha da **Anthropic** de "assistente virtual do atendimento" para "assistente de IA do chat de
ajuda do app web (nome e e-mail de quem conversa, as mensagens e os dados dos envelopes que o assistente consulta)".
Acrescentar o **Google (Firebase Authentication e reCAPTCHA)**: envio e conferência dos códigos de verificação por SMS
pedidos no site (cadastro, confirmação do celular, verificação em duas etapas e confirmação da assinatura por código),
com o número do celular e os sinais do reCAPTCHA; o cadastro criado no Firebase é excluído logo depois da conferência.
Ajustar a **SMS Mais** para "demais SMS da plataforma e reserva dos códigos do Google" e **tirar a Comtele**. A origem do
cadastro não vai a nenhum fornecedor.

### 7.1 Transferência internacional

Manter a linha da **Anthropic** (Estados Unidos), com a finalidade do chat de ajuda e a base da transferência que o
jurídico confirmar (ponto 1). Acrescentar o **Google** (Firebase Authentication e reCAPTCHA, Estados Unidos), com as
cláusulas-padrão (Resolução CD/ANPD nº 19/2024) ou a garantia que o Google oferecer.

### 8.5 Cookies (acrescentar)

> A medição da origem não usa cookies nem pixels de terceiros: a origem segue no endereço dos links.

### 9. Por quanto tempo guardamos (acrescentar)

> Os marcos da conta no funil (cadastro, primeiro envio, primeiro documento concluído, teste, pedido, pagamentos e
> cancelamento) ficam enquanto a conta existir e, depois, pelo prazo dos registros de cobrança. As somas de visitas e
> cliques do site não identificam ninguém e podem ser guardadas sem prazo. Os contatos de quem conversou pelo chat do
> site (até 01/12/2026) ficam enquanto valer a escolha sobre as ofertas pelo WhatsApp, ou até o pedido de exclusão.
> Os registros de acesso ao app ficam 200 dias e são apagados depois.

### 16. Alterações

Versão **2.11**, vigente desde a data da publicação (atualizar `LegalInfo::VERSION` e `LegalInfo::EFFECTIVE`). Registrar:
a origem do cadastro com o identificador do clique, sem compartilhamento; o fim do assistente virtual e dos chats antigos;
o chat de ajuda do app web com a Anthropic como suboperadora; os registros de acesso com a porta de origem; a verificação
em duas etapas por SMS; o Google (Firebase) nos códigos por SMS e a saída da Comtele.

## Acordo de tratamento de dados (página `/dpa` ou equivalente no site)

Manter a Anthropic na lista de suboperadores com a finalidade nova (chat de ajuda do app web, sem máscara dos dados) e
publicar o aviso prévio que o jurídico decidir (ponto 1). Acrescentar o Google (Firebase Authentication: envio e
conferência do código de confirmação da assinatura por SMS), com o aviso do ponto 5, e tirar a Comtele.

## Para publicar (depois da revisão)

1. Aplicar os textos acima na página `/privacidade` e no Acordo de tratamento de dados do site (fora deste repositório)
   e subir `LegalInfo::VERSION` para `2.11` (com `EFFECTIVE` na data), ajustando o
   `SignupOriginTest::test_privacy_policy_explains_the_signup_origin`.
2. Avisar os administradores das contas (seção 16) antes da vigência.
3. Ligar, em Superadmin › Cobranças › Origem dos clientes, "Guardar os identificadores de clique".
4. Depois do aviso prévio da Anthropic, ligar a integração `anthropic` (Superadmin › Integrações) para os clientes.
