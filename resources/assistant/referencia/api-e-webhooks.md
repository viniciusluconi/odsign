# API: tokens de acesso e webhooks de saída

## Para que serve
Esta área conecta o ODSign aos sistemas da sua empresa, como um ERP ou um portal do cliente:
- **Tokens**: permitem que seus sistemas usem a API REST para criar, enviar e acompanhar envelopes.
- **Webhooks**: avisam seu sistema na hora sobre o que acontece com cada envelope. Esta aba só aparece se o plano incluir webhooks.
- **Aplicativos conectados**: mostram os sistemas de outras empresas que foram ligados à conta pelo botão "Conectar com o ODSign" de cada aplicativo. Esta aba existe em qualquer plano.

## Onde fica
- Menu **Configurações › API**. A página é destinada a administradores da conta.
- No topo da página há três abas: **Tokens**, **Webhooks** e **Aplicativos conectados**. Cada aba mostra a quantidade de itens.
- O botão principal fica no cabeçalho da página e muda conforme a aba:
  - Na aba **Tokens**, aparece **Novo token**.
  - Na aba **Webhooks**, aparece **Novo webhook**.
  - Na aba **Aplicativos conectados**, não há botão, porque a conexão é feita pelo próprio aplicativo.

## Aba Tokens

### Como funcionam
- Os tokens são pessoais. Cada token age em nome de quem o criou e com o mesmo papel dessa pessoa.
- Cada pessoa vê nesta aba apenas os tokens que ela mesma criou. Um administrador não vê nem revoga os tokens de outras pessoas.
- O token de um administrador alcança todos os envelopes da conta.
- O recomendado é criar um token para cada sistema que vai usar a API.

### Criar um token
1. Clique em **Novo token**, no cabeçalho da página. Se ainda não houver tokens, o botão também aparece no centro da lista.
2. Preencha **Nome do token**:
   - O campo é obrigatório e aceita até 60 caracteres.
   - Exemplo: "ex.: ERP".
   - Use o nome para identificar o sistema que vai usar o token.
3. Clique em **Criar token**. Para desistir, clique em **Cancelar**.

O que acontece depois:
- A página volta ao topo e mostra a mensagem "Token criado. Copie agora: ele não será exibido de novo."
- Aparece o aviso **Copie seu token agora**, com o texto: "Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API."
- Use o botão de copiar do aviso para levar o token ao seu sistema.
- Se o campo de nome ficar vazio ou passar do limite, aparece um aviso logo abaixo dele. Corrija o nome e tente de novo.

### Lista de tokens
A lista tem as colunas:
- **Nome**
- **Criado em**
- **Último uso**: mostra "Nunca usado" quando o token ainda não foi usado.

No celular, as datas aparecem abaixo do nome. Quando ainda não há tokens, a tela mostra **Nenhum token** e a dica "Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente."

### Revogar um token
1. Clique em **Revogar** na linha do token.
2. Confirme em **Revogar token**. Para desistir, clique em **Cancelar**.

A janela de confirmação avisa: "O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer."

Depois de confirmar, aparece a mensagem: Token "[nome]" revogado. Ele não acessa mais a API.

### Cartão "Como conectar"
- **Endereço da API**: o endereço que seu sistema deve chamar, com botão de copiar.
- **Autenticação**: envie o token em todas as chamadas, no cabeçalho `Authorization: Bearer ods_...`.
- Orientações exibidas no cartão:
  - Use o token só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Links de ajuda, que abrem em outra aba (podem não aparecer):
  - **Referência da API**
  - **Início rápido da API**
  - **Criar e usar um token de API**

## Aba Webhooks (depende do plano)

### Como funcionam
- Os webhooks valem para toda a conta. Por isso, todos os administradores veem os mesmos webhooks.
- Cada webhook recebe só os eventos escolhidos, como envelope enviado, assinado ou concluído.
- Se o plano não inclui webhooks, a aba não aparece. Um link direto para essa aba abre a aba **Tokens**.

### Criar um webhook
1. Clique em **Novo webhook**, no cabeçalho da página. Se ainda não houver webhooks, o botão também aparece no centro da tela.
2. Preencha a **URL**:
   - O campo é obrigatório e aceita até 255 caracteres.
   - Exemplo: "ex.: seu-sistema.com.br/webhooks/odsign".
   - O endereço precisa ser público, com http ou https. Endereços internos, como localhost e IPs privados, são recusados.
3. Em **Eventos**, marque pelo menos um evento:
   - Os eventos estão separados nos grupos **Envelope** e **Destinatário**.
   - Cada evento tem uma descrição ao lado.
   - Num webhook novo, o evento `envelope.completed` já vem marcado.
4. Clique em **Salvar**. Para desistir, clique em **Cancelar**.

O que acontece depois:
- Aparece a mensagem "Webhook criado. Copie o segredo agora: ele não será exibido de novo."
- Aparece o aviso **Copie o segredo do webhook agora**, com o texto: "Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas." O aviso tem botão de copiar.
- O webhook novo já é criado como **Ativo**.
- Se a URL não for aceita, ou se nenhum evento for marcado, aparece um aviso abaixo do campo com o problema. Corrija e salve de novo.

### Cada webhook na lista
- Mostra a URL, a situação (**Ativo** ou **Inativo**) e os eventos escolhidos.
- **Testar**: envia na hora um evento `test.ping`, assinado da mesma forma que os eventos reais. O resultado aparece em uma destas mensagens:
  - "Teste entregue (HTTP [código])."
  - "Falha no teste: [erro]", ou "Falha no teste: sem resposta".
- Menu **⋮**:
  - **Editar**: abre a gaveta **Editar webhook**. Nela você muda a URL e os eventos e liga ou desliga **Ativo**. Ao salvar, aparece "Webhook atualizado."
  - **Excluir**: remove o webhook e mostra "Webhook excluído." com o botão **Desfazer**. Ao desfazer, aparece "Webhook restaurado."

### Últimas entregas
Cada webhook mostra as 10 entregas mais recentes, com as colunas:
- **Quando**
- **Evento**
- **Situação**: **Entregue**, **Falhou** ou **Pendente**
- **HTTP**: o código que seu sistema respondeu
- **Tentativas**
- **Erro**

Em telas menores, as tentativas e o erro aparecem embaixo da situação. Quando ainda não houve entregas, a tela mostra: "Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora."

### Cartão "Como funciona"
- A cada evento escolhido, o ODSign envia um `POST` com o JSON do evento para a URL do webhook.
- O envio leva dois cabeçalhos:
  - `X-Event`: o nome do evento, por exemplo `envelope.completed`.
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- Seu sistema deve responder com um código 2xx dentro do prazo em segundos indicado no cartão. Sem essa resposta, a entrega é repetida, em até 3 tentativas.
- Links de ajuda, que abrem em outra aba (podem não aparecer):
  - **Webhooks de saída**
  - **Validar a assinatura dos webhooks**
  - **Eventos na referência da API**

## Aba Aplicativos conectados

### Como funcionam
- Aqui aparecem os aplicativos que um administrador conectou à conta pelo botão "Conectar com o ODSign" dentro do próprio aplicativo.
- Cada aplicativo age em nome de quem autorizou e só com as permissões aceitas.
- Quando não há nenhum, a tela mostra **Nenhum aplicativo conectado** e a dica "Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo."

### Lista de aplicativos
A lista tem as colunas:
- **Aplicativo**: nome, logotipo e "Conectado em [data e hora]".
- **Conectado por**
- **Permissões**
- **Último uso**: mostra "Nunca usado" quando o aplicativo ainda não acessou a conta.

Algumas colunas ficam escondidas em telas menores. No celular, quem conectou e o último uso aparecem abaixo do nome.

### Desconectar um aplicativo
1. Clique em **Desconectar** na linha do aplicativo.
2. Confirme em **Desconectar**. Para desistir, clique em **Cancelar**.

A janela de confirmação avisa: "O [aplicativo] perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo."

Depois de confirmar, aparece a mensagem "[aplicativo] desconectado. Ele não acessa mais a conta." Não há **Desfazer**.

### Mensagens que o aplicativo conectado pode receber da API
- "A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API."
  - Como resolver: um administrador contrata um plano.
- "O acesso a esta conta está suspenso no momento. Fale com um administrador da conta."
  - Como resolver: o acesso precisa ser reativado. Em nenhum dos dois casos a conexão é desfeita.
- O aplicativo também para de funcionar quando quem o autorizou deixa de ser administrador da conta.
  - Como resolver: um administrador conecta o aplicativo de novo.

## Dúvidas comuns
- **Perdi o token ou o segredo do webhook. Dá para ver de novo?** Não. Eles aparecem uma única vez, nem a equipe do ODSign consegue recuperá-los.
  - Token: revogue o antigo e crie outro.
  - Segredo: crie um novo webhook e exclua o antigo.
- **Meu sistema recebe "Não autenticado." (erro 401).** O token está errado ou foi revogado. Também acontece quando a pessoa que criou o token não está ativa ou a conta está suspensa. Confira o cabeçalho `Authorization` ou crie um token novo.
- **Não vejo o token que um colega criou.** É o esperado: cada pessoa vê só os próprios tokens.
- **Não aparece a aba Webhooks.** O plano atual não inclui webhooks.
- **O teste do webhook falhou.** Confira se a URL é pública e se seu sistema responde 2xx dentro do prazo. O motivo aparece na mensagem e na coluna **Erro** das **Últimas entregas**.
- **O "Último uso" do aplicativo não mudou na hora.** Ele é atualizado no máximo uma vez por minuto.
