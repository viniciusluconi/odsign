# API: tokens de acesso e webhooks de saída

## Para que serve

A área **API** conecta o ODSign aos sistemas da sua empresa, como ERP ou portal do cliente:
- **Tokens**: permitem que o seu sistema crie, envie e acompanhe envelopes pela API REST, em nome de quem criou o token.
- **Webhooks**: avisam o seu sistema na hora em que um envelope é enviado, aberto, assinado, recusado, anulado ou concluído. Só aparecem se o plano da conta incluir webhooks.

## Onde fica e quem acessa

- Caminho: **Configurações › API**.
- É uma área para **administradores** da conta. Se um remetente ou visualizador não encontrar a opção, ele deve pedir ao administrador.
- Com webhooks no plano, a página tem duas abas, **Tokens** e **Webhooks**, cada uma com a quantidade de itens ao lado.
- Sem webhooks no plano, aparece apenas o conteúdo de tokens, sem abas. Para usar webhooks, é preciso um plano que inclua essa funcionalidade.

---

## Aba Tokens

### O que aparece
- O texto: "Com um token, o seu sistema cria, envia e acompanha envelopes pela API em seu nome. Os tokens são pessoais: aqui aparecem só os que você criou."
- O botão **Novo token**.
- A lista dos seus tokens, com as colunas:
  - **Nome**
  - **Criado em**
  - **Último uso**: mostra **Nunca usado** se o token ainda não foi usado.
  - No celular, as datas aparecem abaixo do nome.
- Sem tokens, aparece **Nenhum token**, com a dica de criar um token para cada sistema que vai usar a API, e o botão **Novo token**.

### Criar um token
1. Clique em **Novo token**.
2. Na janela **Novo token**, preencha **Nome do token**:
   - É obrigatório e aceita até 60 caracteres.
   - Use o nome do sistema que vai usar o token, como ERP ou Portal do cliente.
3. Clique em **Criar token**. **Cancelar** fecha a janela sem criar.

**O que acontece depois:**
- A página volta ao topo e mostra a mensagem "Token criado. Copie agora: ele não será exibido de novo."
- Aparece o aviso **Copie seu token agora**, com o texto "Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API."
- O aviso tem um campo com o token e a opção de copiar.
- **Importante:** o token aparece só nesse momento. Ao recarregar ou sair da página, não é possível vê-lo de novo.

### Revogar um token
1. Na linha do token, clique em **Revogar**.
2. A janela **Revogar token** avisa que o token deixa de funcionar na hora e que os sistemas que o usam passam a receber o erro **401** da API.
3. Confirme em **Revogar token** ou desista em **Cancelar**.

**O que acontece depois:**
- Aparece a mensagem "Token "(nome)" revogado. Ele não acessa mais a API."
- **Não é possível desfazer.** Para voltar a conectar o sistema, crie um novo token.

### Cartão "Como conectar"
- **Endereço da API**: o endereço usado nas chamadas, com opção de copiar.
- **Autenticação**: envie o token em todas as chamadas, no cabeçalho `Authorization: Bearer ods_...`.
- Orientações exibidas no cartão:
  - O token tem o mesmo alcance de quem o criou. O de um administrador chega a todos os envelopes da conta.
  - Use o token só no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Links de ajuda, que abrem em outra aba (quando disponíveis): **Referência da API**, **Início rápido da API** e **Criar e usar um token de API**.

### Regras dos tokens
- Os tokens são pessoais:
  - Cada pessoa vê e revoga só os tokens que ela mesma criou.
  - Nem o administrador vê os tokens de outros usuários.
- O token age com o mesmo papel (perfil) do usuário que o criou.
- O **Último uso** é atualizado a cada chamada aceita pela API.

---

## Aba Webhooks (somente com webhooks no plano)

### O que aparece
- O texto: "Os webhooks avisam o seu sistema na hora em que um envelope é enviado, aberto, assinado, recusado, anulado ou concluído. Valem para toda a conta."
- Os webhooks são da conta inteira, não de cada pessoa. Todos os administradores veem os mesmos.
- O botão **Novo webhook**.
- Sem webhooks, aparece **Nenhum webhook**, com a dica "Crie um para notificar seu sistema quando envelopes forem assinados."
- Cada webhook aparece num cartão com:
  - a URL;
  - a etiqueta **Ativo** ou **Inativo**;
  - etiquetas com os eventos escolhidos;
  - os botões **Testar**, **Editar** e **Excluir**.

### Criar um webhook
1. Clique em **Novo webhook**. Abre um painel lateral.
2. **URL** (obrigatória, até 255 caracteres):
   - Deve ser um endereço público http ou https.
   - Endereços internos, como localhost e IPs privados, são recusados.
3. **Eventos**:
   - Ficam separados nos grupos **Envelope** e **Destinatário**.
   - Cada evento tem o nome e uma descrição.
   - Vem marcado `envelope.completed`, e é obrigatório escolher pelo menos um evento.
4. Clique em **Salvar**. **Cancelar** fecha o painel sem salvar.

**O que acontece depois:**
- O webhook é criado já ativo, e aparece a mensagem "Webhook criado. Copie o segredo agora: ele não será exibido de novo."
- Aparece o aviso **Copie o segredo do webhook agora**, com o texto "Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas." O aviso tem um campo com o segredo e a opção de copiar.
- **Importante:** o segredo aparece só nesse momento. Editar o webhook não mostra nem troca o segredo. Se o segredo se perder, exclua o webhook e crie outro, que vem com um segredo novo.

### Editar um webhook
- Clique em **Editar**. O painel **Editar webhook** permite mudar a **URL** e os **Eventos**.
- O botão **Ativo** marca o webhook como ativo ou inativo.
- Ao salvar, aparece "Webhook atualizado."

### Testar
- **Testar** envia na hora um evento `test.ping`, assinado da mesma forma que os eventos reais, e mostra o resultado:
  - Sucesso: "Teste entregue (HTTP código)."
  - Falha: "Falha no teste: " seguido do erro, ou "Falha no teste: sem resposta".
- O teste também aparece em **Últimas entregas**.

### Excluir
- **Excluir** remove o webhook na hora, sem janela de confirmação, e mostra "Webhook excluído." com o botão **Desfazer**.
- **Desfazer** traz o webhook de volta e mostra "Webhook restaurado."

### Últimas entregas
Cada webhook mostra suas 10 entregas mais recentes, com as colunas:
- **Quando**
- **Evento**
- **Situação**:
  - **Entregue**
  - **Falhou**
  - **Pendente**
- **HTTP**: o código de resposta do seu sistema, ou "—" se não houve resposta.
- **Tentativas**
- **Erro**

Em telas menores, algumas colunas ficam escondidas. O evento aparece abaixo da data e o erro abaixo da situação.

Sem entregas, aparece: "Nenhuma entrega ainda. Use **Testar** para enviar um evento `test.ping` agora."

### Cartão "Como funciona"
- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL do webhook, com dois cabeçalhos:
  - `X-Event`: o nome do evento, como `envelope.completed`.
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- O seu sistema deve responder com um código 2xx dentro do prazo em segundos indicado no cartão. Sem isso, a entrega é repetida, em até 3 tentativas.
- Links de ajuda, que abrem em outra aba (quando disponíveis): **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API**.

---

## Mensagens e como resolver

- **Erro abaixo de "Nome do token"**: o nome está vazio ou passou de 60 caracteres. Preencha um nome curto.
- **Erro abaixo de "URL"**: o endereço não é http/https válido ou é um endereço interno, como localhost ou IP privado. Use o endereço público do seu sistema.
- **Erro abaixo de "Eventos"**: nenhum evento foi marcado. Escolha pelo menos um.
- **"Falha no teste: …"**: o seu sistema não respondeu com 2xx a tempo. Confira se a URL está certa, acessível pela internet e respondendo dentro do prazo. Depois, clique em **Testar** de novo.
- **API responde 401 ("Não autenticado.")**: o token está errado, foi revogado, não foi enviado no cabeçalho `Authorization: Bearer`, ou o usuário que o criou foi bloqueado ou excluído. Confira o cabeçalho. Se o token foi revogado ou perdido, crie um novo.

## Dúvidas comuns

- **Perdi o token, dá para ver de novo?** Não. Revogue o token antigo e crie outro.
- **Perdi o segredo do webhook?** Ele não é exibido de novo. Exclua o webhook e crie outro para receber um segredo novo.
- **Não vejo os tokens de um colega.** É o esperado: os tokens são pessoais e cada um vê só os seus.
- **Não vejo a aba Webhooks.** O plano da conta não inclui webhooks.
- **Excluí um webhook sem querer.** Clique em **Desfazer** na mensagem que aparece logo após excluir.
- **Revoguei um token sem querer.** Não há como desfazer. Crie um novo token e atualize o sistema que o usava.
