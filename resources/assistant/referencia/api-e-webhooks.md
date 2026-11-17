# API: tokens de acesso e webhooks de saída

## Para que serve
Conecta o ODSign aos sistemas da empresa, como ERP ou portal do cliente:
- **Tokens**: permitem que um sistema use a API REST para criar, enviar e acompanhar envelopes.
- **Webhooks**: avisam o seu sistema na hora sobre o que acontece com cada envelope. Só aparecem se o plano incluir webhooks.
- **Aplicativos conectados**: mostram os sistemas de outras empresas conectados à conta pelo botão "Conectar com o ODSign" do próprio aplicativo. Disponível em qualquer plano.

## Onde fica e quem acessa
- Caminho: **Configurações › API**.
- A página é destinada aos **administradores** da conta.
- A página tem três abas: **Tokens**, **Webhooks** e **Aplicativos conectados**. Cada aba mostra a quantidade de itens.
- O botão principal fica no alto da página e muda conforme a aba:
  - **Novo token** na aba Tokens.
  - **Novo webhook** na aba Webhooks.
  - A aba Aplicativos conectados não tem botão. A conexão é feita pelo próprio aplicativo.

## Aba Tokens

### O que aparece
- Aviso da tela: "Os tokens são pessoais: cada um age em seu nome, com o seu papel, e aqui aparecem só os que você criou."
- Uma lista com as colunas **Nome**, **Criado em** e **Último uso**. Um token que nunca foi usado mostra **Nunca usado**. No celular, as datas aparecem abaixo do nome.
- Sem tokens, aparece **Nenhum token**, com a orientação "Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente." e o botão **Novo token**.

### Cartão "Como conectar"
- **Endereço da API**: o endereço que o sistema deve usar, com botão para copiar.
- **Autenticação**: o token deve ir em todas as chamadas, no cabeçalho `Authorization: Bearer ods_...`.
- Orientações da tela:
  - O token tem o mesmo alcance de quem o criou. O de um administrador chega a todos os envelopes da conta.
  - O token deve ser usado só no servidor do sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Links de ajuda, que abrem em outra aba quando disponíveis:
  - **Referência da API**
  - **Início rápido da API**
  - **Criar e usar um token de API**

### Criar um token
1. Clique em **Novo token**.
2. Preencha **Nome do token**. O campo é obrigatório e aceita até 60 caracteres. Exemplo: "ERP". Use um nome que identifique o sistema que vai usar o token.
3. Clique em **Criar token**. Para desistir, clique em **Cancelar**.
4. A página volta ao topo e mostra a mensagem "Token criado. Copie agora: ele não será exibido de novo."
5. Aparece também o aviso **Copie seu token agora**, com o texto: "Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API." Use o botão de copiar desse aviso.

Se o nome ficar vazio ou passar do limite, uma mensagem aparece embaixo do campo. Corrija o nome e clique de novo em **Criar token**.

### Revogar um token
1. Na linha do token, clique em **Revogar**.
2. A confirmação **Revogar token** avisa: "O token X deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer."
3. Clique em **Revogar token** para confirmar ou em **Cancelar** para desistir.
4. Aparece a mensagem: Token "X" revogado. Ele não acessa mais a API.

Regras:
- Não há **Desfazer**. Um token revogado não volta.
- Cada pessoa só vê e só revoga os tokens que ela mesma criou.

## Aba Webhooks (depende do plano)

### Quando a aba aparece
A aba só aparece se o plano da conta incluir webhooks. Sem isso, a aba fica oculta e um link direto para ela abre a aba **Tokens**.

### O que aparece
- Aviso da tela: "Os webhooks valem para toda a conta: cada um recebe só os eventos escolhidos, como envelope enviado, assinado ou concluído."
- Cada webhook aparece num cartão com:
  - a URL;
  - a etiqueta **Ativo** ou **Inativo**;
  - os eventos escolhidos;
  - o botão **Testar**;
  - o menu **⋮**, com **Editar** e **Excluir**.
- **Últimas entregas**: mostra as 10 entregas mais recentes, com as colunas **Quando**, **Evento**, **Situação**, **HTTP**, **Tentativas** e **Erro**.
  - A **Situação** pode ser **Entregue**, **Falhou** ou **Pendente**.
  - Em telas menores, as tentativas e o erro aparecem abaixo da situação.
  - Sem entregas, aparece: "Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora."
- Sem webhooks, aparece **Nenhum webhook**, com a orientação "Crie um para notificar seu sistema quando envelopes forem assinados." e o botão **Novo webhook**.

### Cartão "Como funciona"
- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL do webhook. A chamada leva dois cabeçalhos:
  - `X-Event`: o nome do evento, por exemplo `envelope.completed`.
  - `X-Signature`: a assinatura HMAC-SHA256 do corpo, calculada com o segredo do webhook.
- O sistema precisa responder com um código 2xx dentro do número de segundos indicado no cartão. Sem essa resposta, a entrega é repetida, em até 3 tentativas.
- **Testar** envia na hora um evento `test.ping`, assinado da mesma forma, e mostra o resultado.
- Links de ajuda, quando disponíveis:
  - **Webhooks de saída**
  - **Validar a assinatura dos webhooks**
  - **Eventos na referência da API**

### Criar ou editar um webhook
1. Para criar, clique em **Novo webhook**. Para editar, abra o menu **⋮** do webhook e escolha **Editar**. Abre um painel lateral com estes campos:
   - **URL**: obrigatória, até 255 caracteres. Exemplo: "seu-sistema.com.br/webhooks/odsign". Precisa ser um "Endereço público http ou https (endereços internos, como localhost e IPs privados, são recusados)."
   - **Eventos**: separados nos grupos **Envelope** e **Destinatário**, cada um com sua descrição. É preciso marcar pelo menos um evento. Num webhook novo, `envelope.completed` já vem marcado.
   - **Ativo**: só aparece na edição. Todo webhook novo já é criado ativo.
2. Clique em **Salvar**. Para desistir, clique em **Cancelar**.
3. O resultado depende da ação:
   - Ao criar, aparece "Webhook criado. Copie o segredo agora: ele não será exibido de novo." e o aviso **Copie o segredo do webhook agora**, com o texto "Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas." e o botão de copiar.
   - Ao editar, aparece "Webhook atualizado."

Se a URL for recusada ou nenhum evento estiver marcado, uma mensagem aparece no próprio painel. Ajuste o campo indicado e salve de novo.

### Testar
Clique em **Testar** no cartão do webhook. O resultado aparece em seguida:
- "Teste entregue (HTTP código)." quando o sistema respondeu.
- "Falha no teste: motivo" quando deu erro. Se não houve resposta, aparece "Falha no teste: sem resposta".

O teste também entra em **Últimas entregas**.

### Excluir
1. Abra o menu **⋮** e escolha **Excluir**.
2. O webhook é excluído na hora e aparece "Webhook excluído." com o botão **Desfazer**.
3. Se clicar em **Desfazer**, aparece "Webhook restaurado."

## Aba Aplicativos conectados

### O que aparece
- Aviso da tela: "Aplicativos que um administrador conectou à conta pelo próprio aplicativo, com o botão "Conectar com o ODSign". Cada um age em nome de quem autorizou e só com as permissões aceitas."
- Uma lista com as colunas:
  - **Aplicativo**: logo, nome e "Conectado em" com data e hora.
  - **Conectado por**.
  - **Permissões**.
  - **Último uso**: um aplicativo que nunca acessou a conta mostra **Nunca usado**.
- A lista mostra todos os aplicativos conectados à conta, não só os que você conectou.
- Sem aplicativos, aparece **Nenhum aplicativo conectado**, com a orientação "Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo."

### Desconectar
1. Na linha do aplicativo, clique em **Desconectar**.
2. A confirmação "Desconectar X?" explica: "O X perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo."
3. Clique em **Desconectar** para confirmar ou em **Cancelar** para desistir.
4. Aparece a mensagem "X desconectado. Ele não acessa mais a conta."

Não há **Desfazer**. Para voltar a usar o aplicativo, conecte de novo pelo próprio aplicativo.

## Dúvidas comuns
- **Não vejo a aba Webhooks.** O plano da conta não inclui webhooks. É preciso um plano com essa funcionalidade.
- **Perdi o token ou o segredo do webhook.** Eles não aparecem de novo, nem para o suporte.
  - Token: crie um novo, atualize o sistema e revogue o antigo.
  - Segredo: não há opção para exibi-lo de novo. Crie um novo webhook e exclua o antigo.
- **O sistema recebe erro 401 ("Não autenticado.").** Confira se:
  - o token está no cabeçalho `Authorization: Bearer`;
  - o token foi copiado corretamente;
  - o token não foi revogado.

  Se o token for de alguém que foi bloqueado ou excluído da conta, ele deixa de funcionar. Nesse caso, crie um novo token.
- **Não vejo os tokens de outro administrador.** Os tokens são pessoais. Cada um aparece e pode ser revogado só por quem o criou. Para cortar o acesso de quem saiu da empresa, bloqueie ou exclua a pessoa em Usuários. O acesso dela pela API também para.
- **Uma entrega aparece como "Falhou".** Veja a coluna **Erro** e confira se:
  - a URL é pública (http ou https);
  - o sistema responde com código 2xx dentro do prazo indicado em **Como funciona**.

  Depois, use **Testar** para conferir.
- **Excluí um webhook por engano.** Use **Desfazer** na mensagem que aparece logo após excluir.
- **Um aplicativo conectado parou de funcionar.** Possíveis motivos:
  - o aplicativo foi desconectado;
  - quem o autorizou deixou de ser administrador ou não está mais ativo na conta.

  Nesses casos, um administrador precisa conectar de novo pelo próprio aplicativo. O aplicativo também pode receber estas mensagens:
  - "A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API." Contrate um plano para liberar o acesso.
  - "O acesso a esta conta está suspenso no momento. Fale com um administrador da conta." Fale com um administrador da conta.
- **Desconectar um aplicativo apaga meus envelopes?** Não. Os envelopes e documentos continuam no ODSign.
