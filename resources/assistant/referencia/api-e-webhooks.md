# API e automações

Acesse **Configurações** › **API**. A página **API e automações** é exclusiva de administradores da conta. Remetentes e visualizadores não têm acesso a essa área.

## Qual aba usar?

| Aba | Para que serve | Disponibilidade |
|---|---|---|
| **Tokens** | Permite que seu sistema use a API para criar, enviar e acompanhar envelopes em seu nome. Você vê apenas os tokens que criou. | Em qualquer plano. É a aba inicial. |
| **Webhooks** | Envia avisos do ODSign para seu sistema quando acontecem os eventos que você escolheu. Os webhooks valem para toda a conta. | Somente quando o plano inclui o recurso. |
| **Aplicativos conectados** | Mostra os aplicativos que um administrador autorizou a acessar a conta e permite desconectá-los. | Em qualquer plano. |

Cada aba mostra a quantidade de itens. Se o plano não incluir webhooks, **Webhooks** aparece com indicação de bloqueio no cabeçalho, mas não como aba. Nesse caso, um link para essa aba abre **Tokens**.

## Tokens: criar e conectar seu sistema

1. Em **Tokens**, selecione **Novo token** no cabeçalho. Se a lista estiver vazia, o mesmo botão aparece em **Nenhum token**, com a orientação: **Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente.**
2. Preencha **Nome do token**. O campo é obrigatório, aceita até 60 caracteres e deve identificar o sistema, como ERP ou Portal do cliente.
3. Selecione **Criar token**. Para sair sem criar, use **Cancelar**. Ao criar, a janela fecha e a página volta ao topo com a mensagem **Token criado. Copie agora: ele não será exibido de novo.**
4. No aviso **Copie seu token agora**, use **Copiar**. A orientação é: **Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API.**

No cartão **Como conectar**, copie o **Endereço da API**. Em **Autenticação**, a tela orienta a enviar o token no cabeçalho de autorização, como Bearer, em todas as chamadas. Use-o somente no servidor do seu sistema, nunca em uma página web ou em um aplicativo de celular.

**Qual é o alcance do token?** Ele tem as mesmas permissões de quem o criou. O token de um administrador alcança todos os envelopes da conta, embora a lista **Tokens** mostre apenas os tokens pessoais desse administrador.

Quando disponíveis, **Referência da API**, **Início rápido da API** e **Criar e usar um token de API** abrem a ajuda em outra aba.

## Tokens: consultar e revogar

- A lista mostra **Nome**, **Criado em** e **Último uso**. **Nunca usado** indica que ainda não houve uso registrado. No celular, as datas aparecem abaixo do nome.
- Para interromper o acesso de um sistema, selecione **Revogar** ao lado do token. A janela **Revogar token** avisa: **O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer.**
- **Cancelar** mantém o token funcionando. **Revogar token** confirma a ação e exibe **Token "[nome]" revogado. Ele não acessa mais a API.**
- **Perdi o token ou ele vazou.** Não é possível consultá-lo novamente. Revogue o token, crie outro e atualize o sistema que o utiliza.

## Webhooks: escolher o destino e os eventos

1. Na aba **Webhooks**, selecione **Novo webhook**. Se não houver nenhum, o botão também aparece em **Nenhum webhook**, com a orientação **Crie um para notificar seu sistema quando envelopes forem assinados.**
2. Em **URL**, informe o endereço público do seu sistema que receberá os avisos. O campo é obrigatório, aceita até 255 caracteres e exige HTTP ou HTTPS. Endereços internos ou com usuário e senha não são aceitos.
3. Em **Eventos**, marque pelo menos uma opção. Os eventos disponíveis estão divididos em **Envelope** e **Destinatário**, com descrição quando disponível. Em um novo webhook, **envelope.completed** (envelope concluído) já vem marcado. O webhook só recebe os eventos escolhidos.
4. Selecione **Salvar**. Se houver erro em **URL** ou **Eventos**, corrija o campo indicado e salve novamente. **Cancelar** fecha o formulário sem salvar.
5. O novo webhook fica **Ativo**. A página volta ao topo da aba com a mensagem **Webhook criado. Copie o segredo agora: ele não será exibido de novo.** No aviso **Copie o segredo do webhook agora**, copie e guarde o segredo. A orientação é: **Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas.**

## Webhooks: testar e entender as entregas

Cada webhook mostra a URL, o estado **Ativo** ou **Inativo** e os eventos escolhidos. Em **Como funciona**, você encontra as regras para o sistema que recebe os avisos:

- O ODSign envia um POST para a URL com os dados do evento em JSON. **X-Event** identifica o evento; **X-Signature** permite conferir a assinatura HMAC-SHA256 do conteúdo com o segredo do webhook.
- O destino deve responder com um código HTTP 2xx dentro do prazo em segundos indicado em **Como funciona**. Sem essa resposta no prazo, a entrega é repetida, com **até 3 tentativas no total**.
- **Testar** envia imediatamente um evento **test.ping**, assinado da mesma forma que os demais. Você não precisa aguardar um envelope ser assinado para verificar a integração.

| Resultado do teste | O que fazer |
|---|---|
| **Teste entregue (HTTP [código]).** | O destino respondeu com sucesso. O código recebido aparece na mensagem. |
| **Falha no teste: [motivo]** | Consulte o motivo exibido e os dados em **Últimas entregas**. Confira a **URL** e corrija o destino para que responda com HTTP 2xx no prazo indicado. Depois, selecione **Testar** novamente. |
| **Falha no teste: sem resposta** | Confira se o endereço público está acessível e se o sistema responde dentro do prazo. Depois, teste novamente. |

**Últimas entregas** mostra até 10 entregas por webhook. Sem histórico, aparece **Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora.**

- **Quando** e **Evento** identificam a entrega. **Situação** indica **Entregue**, **Falhou** ou **Pendente**. Uma entrega pendente ainda não tem confirmação de entrega nem erro registrado.
- **HTTP** mostra o código de resposta, ou **—** quando não há código. **Tentativas** mostra a contagem e **Erro** traz o motivo, quando disponível.
- Em telas menores, o evento pode aparecer abaixo da data; o erro e a contagem, quando há mais de uma tentativa, aparecem abaixo da situação.

Quando disponíveis, **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API** abrem a ajuda em outra aba.

## Webhooks: editar, desativar ou excluir

- **Editar:** abra o menu **⋮** do webhook e selecione **Editar**. Em **Editar webhook**, você pode alterar **URL** e **Eventos**. O controle **Ativo** aparece somente na edição: desligue-o para deixar o webhook **Inativo** sem excluí-lo, ou ligue-o para reativar. **Salvar** aplica a mudança e exibe **Webhook atualizado.** **Cancelar** mantém a configuração anterior. A edição não exibe novamente o segredo.
- **Excluir:** no mesmo menu, selecione **Excluir**. O webhook sai da lista e aparece **Webhook excluído.** Para recuperá-lo, selecione **Desfazer** no aviso. A confirmação é **Webhook restaurado.** Essa opção de desfazer não existe para a revogação de tokens.

## Aplicativos conectados

**Para conectar**, um administrador deve usar **Conectar com o ODSign** dentro do próprio aplicativo, não nesta página. Cada aplicativo age em nome de quem autorizou e somente com as permissões aceitas. Se a lista estiver vazia, aparece **Nenhum aplicativo conectado**, com a orientação **Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo.**

- **Consultar:** em **Aplicativo**, veja o nome e a data e hora em **Conectado em**. **Conectado por** identifica quem autorizou; **Permissões** lista o acesso concedido; **Último uso** mostra a data ou **Nunca usado**. Em telas menores, essas informações podem aparecer abaixo do nome.
- **Desconectar:** selecione **Desconectar** na linha do aplicativo. A janela **Desconectar [nome do aplicativo]?** avisa: **O [nome do aplicativo] perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo.**
- **Cancelar** mantém a conexão. Confirmar em **Desconectar** retira o aplicativo da lista, interrompe o acesso imediatamente e exibe **[Nome do aplicativo] desconectado. Ele não acessa mais a conta.** Não há **Desfazer**.

## Mensagens de acesso: como resolver

| Mensagem | Orientação |
|---|---|
| **A API e os webhooks pertencem a uma conta.** | Acesse a área com um usuário administrador vinculado à conta. |
| **Não autenticado.** (401) | Em uma integração pessoal, confira se o sistema envia o token correto em todas as chamadas e se o usuário e a conta estão ativos. Se o token foi revogado, substitua-o por um novo. Para um aplicativo conectado, confira se a autorização continua válida e se quem autorizou ainda é administrador; se necessário, conecte novamente pelo próprio aplicativo. |
| **A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API.** (403) | O aplicativo conectado não pode usar a API enquanto a conta aguarda a contratação. Um administrador deve contratar o plano; esse bloqueio não desfaz a conexão. |
| **O acesso a esta conta está suspenso no momento. Fale com um administrador da conta.** (403) | Peça ao administrador que verifique a situação da conta e do usuário que autorizou o aplicativo. A suspensão impede o uso, mas não desconecta o aplicativo. |
