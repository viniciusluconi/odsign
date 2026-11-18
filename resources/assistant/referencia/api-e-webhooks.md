# API: tokens de acesso e webhooks de saída

## Para que serve

Esta área liga o ODSign aos sistemas da empresa, como o ERP ou o portal do cliente:

- Com os **tokens**, esses sistemas usam a API REST para criar, enviar e acompanhar envelopes.
- Com os **webhooks**, os sistemas recebem um aviso na hora sobre o que acontece com cada envelope. Os webhooks dependem do plano.
- Em **Aplicativos conectados** ficam os sistemas de outras empresas que foram ligados à conta pelo botão **Conectar com o ODSign** do próprio aplicativo.

## Onde fica

- Menu **Configurações › API**. A página é destinada aos administradores da conta.
- A página tem três abas, cada uma com um contador ao lado:
  - **Tokens**
  - **Webhooks**: só aparece se o plano da conta incluir webhooks.
  - **Aplicativos conectados**: disponível em qualquer plano.
- O botão principal fica no topo da página e muda conforme a aba:
  - **Novo token** na aba **Tokens**.
  - **Novo webhook** na aba **Webhooks**.
  - A aba **Aplicativos conectados** não tem botão. A conexão é feita pelo próprio aplicativo.
- A aba aberta fica guardada no endereço da página. Depois de salvar algo, ou ao abrir um link compartilhado, a página volta na mesma aba.

## Aba Tokens

### O que é um token

- O token é **pessoal**: ele age em nome de quem o criou e tem o mesmo papel dessa pessoa. O token de um administrador alcança todos os envelopes da conta.
- Na lista aparecem **só os tokens que você criou**. Um administrador não vê nem revoga os tokens de outras pessoas.
- O ideal é criar um token para cada sistema que vai usar a API.

### Lista de tokens

As colunas da lista são:
- **Nome**
- **Criado em**
- **Último uso**: mostra **Nunca usado** se o token ainda não foi usado.

No celular, as datas aparecem embaixo do nome.

Quando não há nenhum token, a tela mostra **Nenhum token** com o texto "Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente." e o botão **Novo token**.

### Criar um token

1. Clique em **Novo token**.
2. Na janela **Novo token**, preencha **Nome do token**. O campo é obrigatório, aceita até 60 caracteres e traz o exemplo "ex.: ERP". A dica do campo diz: "Identifique o sistema que vai usar o token, como ERP ou Portal do cliente."
3. Clique em **Criar token**. Para desistir, clique em **Cancelar**.

Depois de criar:
- Aparece a mensagem "Token criado. Copie agora: ele não será exibido de novo."
- No topo da aba surge o aviso **Copie seu token agora**, com o texto "Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API." e um campo com botão para copiar o token.
- **Importante:** depois que a pessoa sair da página, o token não pode mais ser visto, nem pelo suporte. Se ele se perder, revogue o token antigo e crie outro.

### Revogar um token

1. Clique em **Revogar** na linha do token.
2. Confirme em **Revogar token**. A janela avisa: "O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer."

Depois de revogar:
- Aparece a mensagem "Token "[nome]" revogado. Ele não acessa mais a API."
- **Não existe Desfazer.** Para voltar a integrar o sistema, crie um token novo e coloque-o no sistema.

### Cartão "Como conectar"

Ao lado da lista fica o cartão **Como conectar**, com:
- **Endereço da API**, com botão para copiar.
- **Autenticação**: "Envie o token em todas as chamadas, no cabeçalho:" `Authorization: Bearer ods_...`
- Três orientações:
  - O token tem o mesmo alcance de quem o criou.
  - Use o token só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Links que abrem em outra aba: **Referência da API**, **Início rápido da API** e **Criar e usar um token de API**. Esses links podem não aparecer.

### Quando o token para de funcionar

A API responde **401** com a mensagem "Não autenticado." quando:
- o token foi digitado errado, está incompleto ou foi revogado;
- a pessoa que criou o token foi bloqueada ou excluída;
- o acesso da conta está suspenso.

Como resolver:
- Confira se o token foi copiado inteiro e se está no cabeçalho indicado no cartão **Como conectar**.
- Se o problema for a pessoa que criou o token, um administrador pode reativá-la. Outra saída é alguém ativo criar um token novo.

## Aba Webhooks

### Disponibilidade

- A aba só aparece se o plano da conta incluir webhooks.
- Sem essa funcionalidade, a aba some, e um link direto para ela abre a aba **Tokens**.
- Para ter webhooks, é preciso um plano que os inclua.

### O que é um webhook

- Os webhooks valem para **toda a conta**, não só para quem os criou.
- Cada webhook recebe só os eventos marcados para ele, como envelope enviado, assinado ou concluído.

### Lista de webhooks

Cada webhook aparece num cartão com:
- a URL;
- o selo **Ativo** ou **Inativo**;
- os eventos escolhidos;
- o botão **Testar**;
- o menu ⋮ com **Editar** e **Excluir**.

Embaixo de cada cartão fica **Últimas entregas**, com as 10 entregas mais recentes:
- **Quando**
- **Evento**
- **Situação**: **Entregue**, **Falhou** ou **Pendente**
- **HTTP**: o código que o sistema respondeu
- **Tentativas**
- **Erro**

Em telas menores, as tentativas e o erro aparecem embaixo da situação.

Se ainda não houve entregas, aparece: "Nenhuma entrega ainda. Use **Testar** para enviar um evento `test.ping` agora."

Quando não há nenhum webhook, a tela mostra **Nenhum webhook** com o texto "Crie um para notificar seu sistema quando envelopes forem assinados." e o botão **Novo webhook**.

### Criar ou editar um webhook

1. Clique em **Novo webhook**, ou em ⋮ › **Editar** num webhook existente. Abre um painel lateral chamado **Novo webhook** ou **Editar webhook**.
2. Preencha a **URL**. O campo é obrigatório, aceita até 255 caracteres e traz o exemplo "ex.: seu-sistema.com.br/webhooks/odsign". A dica do campo diz: "Endereço público http ou https (endereços internos, como localhost e IPs privados, são recusados)."
3. Em **Eventos**, marque pelo menos um evento. Os eventos ficam em dois grupos, **Envelope** e **Destinatário**, e cada um traz uma descrição. Num webhook novo, `envelope.completed` já vem marcado.
4. Só na edição aparece a chave **Ativo**, para ligar ou desligar o webhook.
5. Clique em **Salvar**. Para desistir, clique em **Cancelar**.

Depois de criar:
- Aparece a mensagem "Webhook criado. Copie o segredo agora: ele não será exibido de novo."
- No topo da aba surge o aviso **Copie o segredo do webhook agora**, com o texto "Ele não será exibido de novo. Use-o para conferir a assinatura `X-Signature` das entregas." e um campo para copiar o segredo.

Depois de editar:
- Aparece a mensagem "Webhook atualizado."
- Editar **não troca o segredo**.

Se houver erro, o aviso aparece embaixo do campo **URL** ou da lista de **Eventos**. Os casos mais comuns são:
- URL vazia ou sem http/https;
- endereço interno, como localhost ou IP privado;
- nenhum evento marcado.

### Testar

- Clique em **Testar** no cartão do webhook. Na hora, o ODSign envia à URL um evento `test.ping`, assinado como as entregas normais.
- Se der certo, aparece "Teste entregue (HTTP [código])."
- Se der errado, aparece "Falha no teste: [motivo]" ou "Falha no teste: sem resposta".
- O teste também passa a aparecer em **Últimas entregas**.

Quando o teste falhar:
- Confira se a URL está certa e acessível pela internet.
- Confira se o sistema responde com um código 2xx dentro do prazo informado no cartão **Como funciona**.

### Excluir

- Use ⋮ › **Excluir**. A exclusão é feita sem pedir confirmação.
- Aparece a mensagem "Webhook excluído." com o botão **Desfazer**.
- Clicar em **Desfazer** traz o webhook de volta e mostra "Webhook restaurado."

### Cartão "Como funciona"

Este cartão explica como as entregas chegam:
- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL, com dois cabeçalhos:
  - `X-Event`: o nome do evento, como `envelope.completed`.
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- O sistema deve responder com um código 2xx dentro do número de segundos indicado no cartão. Sem essa resposta, a entrega é repetida, com **até 3 tentativas** no total.
- O cartão também traz links que abrem em outra aba: **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API**. Esses links podem não aparecer.

## Aba Aplicativos conectados

### O que aparece

- São aplicativos que um administrador conectou à conta pelo botão **Conectar com o ODSign** dentro do próprio aplicativo.
- Cada aplicativo age em nome de quem autorizou e só com as permissões aceitas.
- Esta aba vale em qualquer plano.

A lista mostra:
- **Aplicativo**: logo, nome e "Conectado em [data e hora]".
- **Conectado por**
- **Permissões**
- **Último uso**: mostra **Nunca usado** se o aplicativo ainda não acessou a conta.
- Botão **Desconectar**.

Quando não há nenhum aplicativo, a tela mostra **Nenhum aplicativo conectado** com o texto "Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo."

### Desconectar

1. Clique em **Desconectar** na linha do aplicativo.
2. Confirme em **Desconectar**, na janela "Desconectar [aplicativo]?". A janela avisa: "O [aplicativo] perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo."

Depois de desconectar:
- Aparece a mensagem "[aplicativo] desconectado. Ele não acessa mais a conta."
- **Não existe Desfazer.**

### Quando o aplicativo não consegue acessar

- O aplicativo só funciona enquanto a pessoa que o autorizou continuar **administradora** da conta. Se ela perder esse papel, um administrador precisa conectar o aplicativo de novo.
- Se a conta estiver aguardando a contratação de um plano, o aplicativo recebe: "A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API." Para resolver, um administrador contrata um plano.
- Se o acesso estiver suspenso, o aplicativo recebe: "O acesso a esta conta está suspenso no momento. Fale com um administrador da conta."
- Nesses dois casos a conexão não é desfeita: o acesso volta quando a situação da conta for regularizada.

## Dúvidas comuns

**Perdi o token. Dá para ver de novo?**
Não. O token só aparece uma vez. Revogue o antigo e crie outro.

**Perdi o segredo do webhook.**
O segredo também só aparece uma vez, e editar o webhook não gera um segredo novo. Para ter um segredo novo, crie outro webhook e exclua o antigo.

**Não vejo a aba Webhooks.**
O plano da conta não inclui webhooks.

**Não vejo o token que um colega criou.**
Os tokens são pessoais. Cada pessoa vê e revoga só os próprios tokens.

**Revoguei ou desconectei por engano.**
Não existe Desfazer. Crie um token novo, ou conecte o aplicativo de novo pelo próprio aplicativo. Só a exclusão de webhook tem **Desfazer**.

**Onde coloco o token?**
Só no servidor do sistema que vai usar a API, no cabeçalho indicado em **Como conectar**. Nunca coloque o token em páginas web ou aplicativos de celular.
