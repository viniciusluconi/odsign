# API: tokens de acesso e webhooks de saída

## Para que serve
Conecta o ODSign aos sistemas da empresa, como ERP ou portal do cliente:
- **Tokens**: o sistema usa a API REST para criar, enviar e acompanhar envelopes.
- **Webhooks**: o sistema é avisado na hora do que acontece com cada envelope (enviado, aberto, assinado, recusado, anulado ou concluído).

## Onde fica e quem pode usar
- Caminho: **Configurações › API**.
- A área é de **administradores**.
- A página tem duas abas: **Tokens** e **Webhooks**. Cada aba mostra a quantidade de itens.
- A aba **Webhooks** só aparece se o plano da conta incluir webhooks. Sem ela, a página mostra apenas os tokens, sem abas. Para ter webhooks, é preciso um plano que inclua essa funcionalidade.
- Depois de salvar algo nos webhooks, a página volta já na aba **Webhooks**.

## Aba Tokens

### O que aparece
- O texto explica que os tokens são **pessoais**: cada pessoa vê só os tokens que ela mesma criou. Um administrador não vê nem revoga os tokens de outro usuário.
- A lista de tokens tem as colunas:
  - **Nome**
  - **Criado em**
  - **Último uso**: mostra **Nunca usado** se o token ainda não foi usado.
- No celular, as datas aparecem abaixo do nome.
- Sem tokens, aparece **Nenhum token**, com a sugestão de criar um token para cada sistema e o botão **Novo token**.

### Criar um token
1. Clique em **Novo token**.
2. Preencha **Nome do token**. O campo é obrigatório e aceita até 60 caracteres. Use um nome que identifique o sistema, como "ERP" ou "Portal do cliente".
3. Clique em **Criar token**. Para desistir, clique em **Cancelar**.

Depois de criar:
- Aparece a mensagem **"Token criado. Copie agora: ele não será exibido de novo."**
- No topo da página surge o aviso **Copie seu token agora**, com o botão de copiar.
- O token **não será exibido de novo**, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API.

### Revogar um token
1. Clique em **Revogar** na linha do token.
2. Na janela **Revogar token**, confirme em **Revogar token**.

Depois de revogar:
- O token deixa de funcionar **na hora**. Os sistemas que o usam passam a receber o erro **401** da API.
- Aparece a mensagem **"Token "nome" revogado. Ele não acessa mais a API."**
- **Não é possível desfazer.** Se precisar de acesso de novo, crie outro token.

### Cartão "Como conectar"
- **Endereço da API**: o endereço da API, com botão para copiar.
- **Autenticação**: envie o token em todas as chamadas, no cabeçalho `Authorization: Bearer ods_...`.
- Orientações do cartão:
  - O token tem o mesmo alcance de quem o criou. O token de um administrador chega a todos os envelopes da conta.
  - Use o token só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Links de ajuda, que abrem em outra aba quando disponíveis: **Referência da API**, **Início rápido da API** e **Criar e usar um token de API**.

## Aba Webhooks

### O que aparece
- Os webhooks **valem para toda a conta**: todos os administradores veem os mesmos webhooks.
- Cada webhook aparece num cartão com:
  - a URL;
  - a etiqueta **Ativo** ou **Inativo**;
  - os eventos escolhidos;
  - os botões **Testar**, **Editar** e **Excluir**.
- Sem webhooks, aparece **Nenhum webhook** e o botão **Novo webhook**.

### Criar ou editar um webhook
1. Clique em **Novo webhook** ou em **Editar**. Abre um painel lateral: **Novo webhook** ou **Editar webhook**.
2. Preencha **URL**. O campo é obrigatório e aceita até 255 caracteres. Precisa ser um endereço público http ou https. Endereços internos, como localhost e IPs privados, são recusados.
3. Marque os **Eventos**. Eles ficam em dois grupos, **Envelope** e **Destinatário**, e cada um tem uma descrição. Em um webhook novo, `envelope.completed` já vem marcado. É obrigatório escolher **pelo menos um** evento.
4. Na edição, aparece também a chave **Ativo**, para ligar ou desligar o webhook. Todo webhook novo é criado ativo.
5. Clique em **Salvar**. Para desistir, clique em **Cancelar**.

Depois de salvar:
- **Ao criar**: aparece **"Webhook criado. Copie o segredo agora: ele não será exibido de novo."** No topo da página surge o aviso **Copie o segredo do webhook agora**, com o botão de copiar. Use o segredo para conferir a assinatura `X-Signature` das entregas.
- **Ao editar**: aparece **"Webhook atualizado."** O segredo continua o mesmo.

### Testar
- O botão **Testar** envia na hora um evento `test.ping`, assinado da mesma forma que os eventos reais.
- Se der certo, aparece **"Teste entregue (HTTP código)."**
- Se der errado, aparece **"Falha no teste: motivo"**, ou **"Falha no teste: sem resposta"**.
- O teste também entra em **Últimas entregas**.

### Excluir
- Clique em **Excluir**. Não há janela de confirmação.
- Aparece **"Webhook excluído."** com a opção **Desfazer**.
- Ao desfazer, aparece **"Webhook restaurado."**

### Últimas entregas
Cada webhook mostra as 10 últimas entregas, com as colunas:
- **Quando**
- **Evento**
- **Situação**:
  - **Entregue**: o sistema recebeu;
  - **Falhou**: houve erro;
  - **Pendente**: ainda sem resultado.
- **HTTP**: o código de resposta do seu sistema, ou "—".
- **Tentativas**
- **Erro**

No celular, algumas colunas ficam ocultas: o evento aparece abaixo da data e o erro abaixo da situação.

Sem entregas, aparece: **"Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora."**

### Cartão "Como funciona"
- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL do webhook.
- Cada entrega leva dois cabeçalhos:
  - `X-Event`: o nome do evento, como `envelope.completed`;
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- O seu sistema deve responder com um código **2xx** dentro do prazo em segundos indicado no cartão. Sem isso, a entrega é repetida, em **até 3 tentativas**.
- Links de ajuda, quando disponíveis: **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API**.

## Mensagens de erro e como resolver

| Situação | O que fazer |
|---|---|
| Erro no campo **Nome do token** | Preencha o nome, com até 60 caracteres. |
| Erro no campo **URL** | Use um endereço público começando com http ou https. Endereços internos (localhost, IPs privados) não são aceitos. |
| Erro em **Eventos** | Marque pelo menos um evento. |
| **Falha no teste: ...** | Confira se a URL está no ar e acessível pela internet, e se o sistema responde com um código 2xx dentro do prazo. O motivo aparece na mensagem e na coluna **Erro**. |
| API responde **401** ("Não autenticado.") | O token está errado, foi revogado, ou a pessoa que o criou foi bloqueada ou excluída. Crie um novo token com um usuário ativo. |

## Dúvidas comuns
- **Perdi o token ou não copiei a tempo.** Ele não pode ser exibido de novo. Revogue-o e crie outro.
- **Perdi o segredo do webhook.** Não há opção para ver o segredo de novo. Crie um novo webhook e exclua o antigo.
- **Não vejo o token que um colega criou.** Os tokens são pessoais: cada pessoa vê e revoga só os próprios.
- **Um colega saiu da empresa. Os tokens dele continuam funcionando?** Se o usuário for bloqueado ou excluído, os tokens dele param de funcionar.
- **Não aparece a aba Webhooks.** O plano da conta não inclui webhooks.
- **Meu sistema não recebe os avisos.** Faça estas verificações:
  - o webhook está **Ativo**;
  - o evento desejado está marcado;
  - a URL é pública;
  - o resultado de um **Testar** e a lista **Últimas entregas** não mostram erro.
- **Posso usar o token num site ou app de celular?** Não. Use-o só no servidor do seu sistema.
