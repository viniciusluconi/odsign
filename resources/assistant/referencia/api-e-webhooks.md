# API: tokens de acesso e webhooks de saída

## Para que serve
Esta área conecta o ODSign aos sistemas da empresa, como um ERP ou o portal do cliente:
- **Tokens**: permitem que o sistema do cliente use a API REST para criar, enviar e acompanhar envelopes.
- **Webhooks**: avisam o sistema do cliente na hora em que algo acontece com um envelope. Só aparecem se o plano da conta incluir webhooks.

## Onde fica
- Caminho: **Configurações › API**.
- A área é destinada aos administradores da conta.
- Se o plano inclui webhooks, a página tem duas abas: **Tokens** e **Webhooks**. Cada aba mostra ao lado do nome a quantidade de itens.
- Se o plano não inclui webhooks, não há abas. A página mostra só o conteúdo de tokens.

---

## Aba Tokens

### Como funcionam os tokens
- Com um token, o sistema do cliente cria, envia e acompanha envelopes pela API em nome da pessoa que criou o token.
- **Os tokens são pessoais.** Cada pessoa vê na lista só os tokens que ela mesma criou. Um administrador não vê nem revoga os tokens de outros usuários.
- O token tem o mesmo alcance de quem o criou. O token de um administrador chega a todos os envelopes da conta.
- A recomendação da tela é criar um token para cada sistema que vai usar a API.

### Lista de tokens
Colunas:
- **Nome**
- **Criado em**
- **Último uso**: mostra **Nunca usado** enquanto o token não for usado. A data é atualizada a cada uso.

No celular, as datas aparecem abaixo do nome.

Sem nenhum token, a tela mostra **Nenhum token** e o botão **Novo token**.

### Criar um token
1. Clique em **Novo token**.
2. Na janela **Novo token**, preencha **Nome do token**.
   - É obrigatório.
   - Aceita até 60 caracteres.
   - Use um nome que identifique o sistema, como "ERP" ou "Portal do cliente".
3. Clique em **Criar token**. Para desistir, clique em **Cancelar**.

**Depois de criar:**
- Aparece a mensagem "Token criado. Copie agora: ele não será exibido de novo."
- A página volta ao topo e mostra o aviso **Copie seu token agora**, com um campo para copiar o token.
- **O token é exibido uma única vez**, nem a equipe do ODSign consegue vê-lo depois. Oriente o cliente a guardá-lo no cofre de segredos do sistema que vai usar a API.

### Revogar um token
1. Clique em **Revogar** na linha do token.
2. Na janela **Revogar token**, confirme em **Revogar token**. Para desistir, clique em **Cancelar**.

**Depois de revogar:**
- Aparece a mensagem: Token "nome" revogado. Ele não acessa mais a API.
- O token deixa de funcionar na hora. Os sistemas que o usam passam a receber o erro **401** da API.
- **Não é possível desfazer.** Não existe **Desfazer** para tokens. Para voltar a conectar, crie um token novo.

### Cartão "Como conectar"
- **Endereço da API**: o endereço base da API, com botão para copiar.
- **Autenticação**: o token deve ir em todas as chamadas, no cabeçalho `Authorization: Bearer ods_...`, com o token completo no lugar de `ods_...`.
- Orientações da tela:
  - O token tem o mesmo alcance de quem o criou.
  - Use o token só no servidor do sistema, nunca em páginas web ou aplicativos de celular.
  - Se um token vazar, revogue-o e crie outro.
- Quando disponíveis, há links de ajuda que abrem em outra aba:
  - **Referência da API**
  - **Início rápido da API**
  - **Criar e usar um token de API**

---

## Aba Webhooks (depende do plano)

### Como funcionam os webhooks
- Os webhooks avisam o sistema do cliente quando um envelope é enviado, aberto, assinado, recusado, anulado ou concluído.
- **Valem para toda a conta.** Diferente dos tokens, todos os administradores veem e gerenciam os mesmos webhooks.

### Cartão de cada webhook
Cada webhook aparece em um cartão com:
- A **URL** cadastrada.
- O selo **Ativo** ou **Inativo**.
- Um selo para cada evento escolhido.
- Os botões **Testar**, **Editar** e **Excluir**.
- A seção **Últimas entregas**, com as 10 entregas mais recentes.

Colunas de **Últimas entregas** (no celular, algumas ficam escondidas):
- **Quando**
- **Evento**
- **Situação**:
  - **Entregue**: o sistema do cliente recebeu.
  - **Falhou**: houve erro.
  - **Pendente**: ainda sem resultado.
- **HTTP**: o código de resposta do sistema do cliente, ou "—".
- **Tentativas**
- **Erro**

Se o webhook ainda não teve entregas, a tela mostra: "Nenhuma entrega ainda. Use **Testar** para enviar um evento `test.ping` agora."

Sem nenhum webhook, a tela mostra **Nenhum webhook** e o botão **Novo webhook**.

### Criar um webhook
1. Clique em **Novo webhook**. Abre o painel lateral **Novo webhook**.
2. Preencha **URL**.
   - É obrigatória.
   - Aceita até 255 caracteres.
   - Precisa ser um endereço público http ou https. Endereços internos, como localhost e IPs privados, são recusados.
3. Em **Eventos**, marque os avisos desejados.
   - Os eventos estão separados nos grupos **Envelope** e **Destinatário**.
   - Cada evento traz uma descrição.
   - Em um webhook novo, `envelope.completed` já vem marcado.
   - É obrigatório marcar pelo menos um evento.
4. Clique em **Salvar**. Para desistir, clique em **Cancelar**.

**Depois de criar:**
- Aparece a mensagem "Webhook criado. Copie o segredo agora: ele não será exibido de novo."
- A página volta ao topo e mostra o aviso **Copie o segredo do webhook agora**, com um campo para copiar.
- O segredo serve para conferir a assinatura `X-Signature` das entregas.
- **O segredo é exibido uma única vez.**
- O webhook já é criado **Ativo**.

### Editar um webhook
1. Clique em **Editar**. Abre o painel **Editar webhook**.
2. Altere **URL** e **Eventos**, se quiser.
3. Use a chave **Ativo** para ligar ou desligar o webhook sem excluí-lo.
4. Clique em **Salvar**. Aparece a mensagem "Webhook atualizado."

Editar não gera um segredo novo e não mostra o segredo de novo.

### Testar um webhook
- Clique em **Testar**. O ODSign envia na hora um evento `test.ping`, assinado da mesma forma que os eventos reais.
- Se der certo, aparece: "Teste entregue (HTTP código)."
- Se der errado, aparece: "Falha no teste: " seguido do erro, ou "Falha no teste: sem resposta".
- O teste também aparece em **Últimas entregas**.

### Excluir um webhook
- Clique em **Excluir**. Não há janela de confirmação.
- Aparece a mensagem "Webhook excluído." com o botão **Desfazer**.
- Clicar em **Desfazer** restaura o webhook e mostra "Webhook restaurado."

### Cartão "Como funciona"
- A cada evento escolhido, o ODSign faz um `POST` com o JSON do evento para a URL do webhook.
- O envio leva dois cabeçalhos:
  - `X-Event`: o nome do evento, como `envelope.completed`.
  - `X-Signature`: o HMAC-SHA256 do corpo, calculado com o segredo do webhook.
- O sistema do cliente deve responder com um código 2xx dentro do prazo em segundos mostrado no cartão.
- Sem essa resposta, a entrega é repetida, em até 3 tentativas.
- Quando disponíveis, há links de ajuda que abrem em outra aba:
  - **Webhooks de saída**
  - **Validar a assinatura dos webhooks**
  - **Eventos na referência da API**

---

## Mensagens e como resolver

| Mensagem ou situação | O que fazer |
|---|---|
| Erro no campo **Nome do token** | Preencha o nome. Use até 60 caracteres. |
| Erro no campo **URL** do webhook | Use um endereço completo e público, começando com http:// ou https://. Não use localhost, IPs da rede interna nem usuário e senha no endereço. |
| Erro em **Eventos** | Marque pelo menos um evento. |
| "Falha no teste: ..." | Leia o erro mostrado. Confira se a URL está no ar, acessível pela internet, e se responde com código 2xx dentro do prazo indicado em **Como funciona**. |
| Entrega com **Falhou** | Veja as colunas **HTTP** e **Erro**. Corrija o sistema que recebe os avisos e use **Testar** para conferir. |
| A API responde **401** ("Não autenticado.") | Possíveis causas: o token foi revogado; está incompleto ou fora do cabeçalho `Authorization: Bearer`; ou a pessoa que criou o token foi bloqueada ou excluída. Resolva criando um token novo com um usuário ativo. |

## Dúvidas comuns
- **Perdi o token ou não copiei a tempo.** Ele não pode ser exibido de novo. Revogue o token antigo e crie outro.
- **Perdi o segredo do webhook.** Ele não pode ser exibido de novo, e não há opção para gerar outro. Crie um novo webhook com a mesma URL, guarde o novo segredo e exclua o antigo.
- **Não vejo o token que um colega criou.** Os tokens são pessoais: cada pessoa vê e revoga só os seus.
- **A aba Webhooks não aparece.** O plano atual da conta não inclui webhooks.
- **Os links de ajuda não aparecem.** Eles só são exibidos quando a central de ajuda está disponível.
- **Posso usar o token em um site ou app de celular?** Não. Use o token só no servidor do seu sistema.
- **Quero pausar os avisos sem apagar o webhook.** Em **Editar**, desligue a chave **Ativo** e clique em **Salvar**.
- **Excluí um webhook por engano.** Clique em **Desfazer** na mensagem que aparece logo após a exclusão.
