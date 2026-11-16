# API: tokens de acesso e webhooks de saída

## Para que serve

Esta área conecta o ODSign aos sistemas da empresa, como ERP ou portal do cliente. O texto do topo da página diz: "Conecte o ODSign aos sistemas da sua empresa: com os tokens, eles usam a API REST para criar, enviar e acompanhar envelopes; com os webhooks, são avisados na hora do que acontece com cada envelope."

- **Tokens**: permitem que um sistema use a API REST em nome de quem criou o token.
- **Webhooks**: fazem o ODSign avisar automaticamente um endereço do seu sistema quando algo acontece com os envelopes.

## Onde fica

- Menu **Configurações › API**. É uma área para **administradores** da conta.
- A página tem duas abas: **Tokens** e **Webhooks**. Cada uma mostra ao lado do nome quantos itens tem.
- A aba **Webhooks** só aparece se o plano da conta incluir webhooks. Sem ela, a página mostra apenas os tokens, sem barra de abas, e o texto do topo não menciona webhooks.
- O botão principal fica no cabeçalho da página e muda conforme a aba: **Novo token** na aba Tokens e **Novo webhook** na aba Webhooks.

## Aba Tokens

### O que aparece

- Um aviso fixo: "Os tokens são pessoais: cada um age em seu nome, com o seu papel, e aqui aparecem só os que você criou."
- Sem tokens, aparece **Nenhum token**, com o texto "Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente." e o botão **Novo token**.
- Com tokens, aparece uma lista com as colunas:
  - **Nome**
  - **Criado em**
  - **Último uso**: mostra a data e hora da última chamada feita com o token, ou **Nunca usado**.
- No celular, as datas aparecem abaixo do nome do token.
- Cada linha tem o botão **Revogar**.

### Criar um token

1. Clique em **Novo token**, no cabeçalho ou no aviso de lista vazia.
2. Na janela **Novo token**, preencha **Nome do token**:
   - O campo é obrigatório e aceita até 60 caracteres.
   - O exemplo é "ex.: ERP". A dica diz: "Identifique o sistema que vai usar o token, como ERP ou Portal do cliente."
3. Clique em **Criar token**. O botão **Cancelar** fecha a janela sem criar nada.

**O que acontece depois:**

- Aparece a mensagem "Token criado. Copie agora: ele não será exibido de novo."
- A página volta ao topo e mostra o aviso **Copie seu token agora**, com o texto: "Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API."
- Use o campo com botão de copiar para pegar o token.
- O token é exibido **uma única vez**. Depois que você sai ou recarrega a página, não há como vê-lo de novo.

### Revogar um token

1. Clique em **Revogar** na linha do token.
2. Leia a confirmação **Revogar token**: "O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer."
3. Clique em **Revogar token** para confirmar, ou em **Cancelar** para desistir.

**O que acontece depois:**

- Aparece a mensagem "Token "[nome]" revogado. Ele não acessa mais a API."
- O token some da lista.
- Não existe **Desfazer**. Para voltar a integrar, crie um token novo e atualize o sistema que usava o antigo.

### Cartão "Como conectar"

- **Endereço da API**: o endereço base da API, com botão de copiar.
- **Autenticação**: "Envie o token em todas as chamadas, no cabeçalho:" `Authorization: Bearer ods_...`
- Orientações exibidas no cartão:
  - O token tem o mesmo alcance de quem o criou. O de um administrador chega a todos os envelopes da conta.
  - Use o token só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Quando disponíveis, há links que abrem em outra aba: **Referência da API**, **Início rápido da API** e **Criar e usar um token de API**.

## Aba Webhooks

### O que aparece

- Um aviso fixo: "Os webhooks valem para toda a conta: cada um recebe só os eventos escolhidos, como envelope enviado, assinado ou concluído."
- Diferente dos tokens, os webhooks são da conta inteira. Todos os administradores veem e gerenciam os mesmos webhooks.
- Sem webhooks, aparece **Nenhum webhook**, com o texto "Crie um para notificar seu sistema quando envelopes forem assinados." e o botão **Novo webhook**.
- Cada webhook aparece num cartão com:
  - a URL;
  - a etiqueta **Ativo** ou **Inativo**;
  - os eventos escolhidos;
  - o botão **Testar**;
  - o menu **⋮**, com **Editar** e **Excluir**.

### Últimas entregas

Cada cartão mostra as **Últimas entregas**, até as 10 mais recentes, com as colunas:

- **Quando**
- **Evento**
- **Situação**: **Entregue**, **Falhou** ou **Pendente**.
- **HTTP**: o código de resposta do seu sistema, ou "—" se não houve resposta.
- **Tentativas**
- **Erro**

Em telas menores, algumas colunas ficam escondidas. O número de tentativas (quando houver mais de uma) e o erro aparecem logo abaixo da situação.

Sem entregas, aparece: "Nenhuma entrega ainda. Use **Testar** para enviar um evento test.ping agora."

### Criar um webhook

1. Clique em **Novo webhook**. Abre o painel lateral **Novo webhook**.
2. Preencha a **URL**:
   - O campo é obrigatório e aceita até 255 caracteres.
   - O exemplo é "ex.: seu-sistema.com.br/webhooks/odsign".
   - A dica diz: "Endereço público http ou https (endereços internos, como localhost e IPs privados, são recusados)."
3. Em **Eventos**, marque os que o sistema deve receber:
   - Os eventos estão separados em **Envelope** e **Destinatário**, cada um com a sua descrição.
   - Num webhook novo, o evento `envelope.completed` já vem marcado.
   - É preciso marcar pelo menos um evento.
4. Clique em **Salvar**. O botão **Cancelar** fecha o painel sem salvar.

**O que acontece depois:**

- Aparece a mensagem "Webhook criado. Copie o segredo agora: ele não será exibido de novo."
- A página volta ao topo, na aba Webhooks, e mostra o aviso **Copie o segredo do webhook agora**: "Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas."
- O segredo tem botão de copiar e é exibido **uma única vez**.
- O webhook novo já começa **Ativo**.

### Editar um webhook

1. Abra o menu **⋮** e escolha **Editar**. Abre o painel **Editar webhook**.
2. Altere a **URL**, os **Eventos** e o interruptor **Ativo**. Esse interruptor só aparece na edição.
3. Clique em **Salvar**. Aparece "Webhook atualizado."

Desligar **Ativo** deixa o webhook marcado como **Inativo**, sem excluí-lo. A edição não mostra nem troca o segredo.

### Testar um webhook

- Clique em **Testar**. O ODSign envia na hora um evento `test.ping`, assinado da mesma forma que os eventos reais.
- Se der certo, aparece "Teste entregue (HTTP [código])."
- Se falhar, aparece "Falha no teste: [motivo]" ou "Falha no teste: sem resposta".
- O teste também aparece em **Últimas entregas**.

### Excluir um webhook

- No menu **⋮**, escolha **Excluir**. A exclusão é imediata, sem janela de confirmação.
- Aparece "Webhook excluído." com o botão **Desfazer**.
- Clicando em **Desfazer**, aparece "Webhook restaurado." e o webhook volta à lista.

### Cartão "Como funciona"

- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL do webhook, com dois cabeçalhos:
  - `X-Event`: o nome do evento, como `envelope.completed`.
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- O sistema deve responder com um código 2xx dentro do prazo em segundos indicado no próprio cartão.
- Sem essa resposta, a entrega é repetida, em até 3 tentativas.
- **Testar** envia na hora um `test.ping` e mostra o resultado.
- Quando disponíveis, há links que abrem em outra aba: **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API**.

## Mensagens de erro e como resolver

- **Campo obrigatório ou inválido** (nome do token, URL ou eventos): o erro aparece logo abaixo do campo. Preencha o nome do token, informe uma URL válida e marque pelo menos um evento.
- **URL recusada**: use um endereço público, começando com http ou https. Endereços internos, como localhost e IPs privados, não são aceitos.
- **"Falha no teste: ..."**: confira se a URL está correta e acessível pela internet. Confira também se o sistema responde com um código 2xx dentro do prazo indicado em **Como funciona**. O motivo aparece na mensagem e na coluna **Erro** das **Últimas entregas**.
- **Entrega com situação "Falhou"**: o sistema não respondeu com 2xx no prazo, mesmo após as tentativas. Veja as colunas **HTTP** e **Erro** e corrija o sistema de destino.
- **A API responde 401 com "Não autenticado."**: o token está errado, foi revogado ou não foi enviado no cabeçalho `Authorization: Bearer`. Isso também acontece se o usuário que criou o token estiver bloqueado ou tiver sido excluído. Nesses casos, confira o cabeçalho ou crie um token novo com um usuário ativo.

## Dúvidas comuns

- **Perdi o token ou não copiei a tempo.** Não há como exibi-lo de novo. Revogue o antigo e crie outro.
- **Perdi o segredo do webhook.** Ele não é exibido de novo. Uma saída é excluir o webhook e criar outro, que gera um segredo novo. Depois, atualize o segredo no seu sistema.
- **Não vejo os tokens de um colega.** Os tokens são pessoais: cada pessoa vê e revoga só os que criou.
- **Um funcionário que criou tokens saiu da empresa.** Se o usuário dele for bloqueado ou excluído, os tokens que ele criou param de funcionar. Crie novos tokens com um usuário ativo para os sistemas que continuam em uso.
- **O que o token consegue fazer?** O mesmo que a pessoa que o criou, com o mesmo papel. O token de um administrador alcança todos os envelopes da conta.
- **Não aparece a aba Webhooks.** O plano atual da conta não inclui webhooks. Para ter a funcionalidade, é preciso um plano que a inclua.
- **Posso usar o token num site ou aplicativo de celular?** Não. Use-o só no servidor do seu sistema.
- **Como saber se um token está em uso?** Veja a coluna **Último uso**. **Nunca usado** indica que nenhum sistema chamou a API com ele.
