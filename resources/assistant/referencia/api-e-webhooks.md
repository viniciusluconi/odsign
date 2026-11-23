# API: tokens de acesso e webhooks de saída

## Onde fica e quem pode usar

Acesse **Configurações** › **API**. A página é exclusiva do **administrador** da conta. Remetentes e visualizadores não podem gerenciar as integrações por aqui.

Cada aba mostra a quantidade de itens e atende a uma necessidade diferente:

- **Tokens**: use quando um sistema da empresa, como o ERP, precisar criar, enviar ou acompanhar envelopes pela API REST. É a aba inicial e mostra somente os tokens pessoais que você criou.
- **Webhooks**: use quando o ODSign precisar avisar seu sistema de que algo aconteceu com um envelope ou destinatário. Os webhooks valem para toda a conta. Se o plano não incluir o recurso, **Webhooks** aparece bloqueado no cabeçalho, a aba não é exibida e um link para ela abre **Tokens**.
- **Aplicativos conectados**: consulte os aplicativos autorizados a acessar a conta. A aba está disponível em qualquer plano. A conexão começa no próprio aplicativo, não nesta página.

## Tokens: criar e conectar um sistema

1. Na aba **Tokens**, selecione **Novo token**. Se a lista estiver vazia, o mesmo botão aparece em **Nenhum token**, com a orientação: **Crie um token para cada sistema que vai usar a API, como o ERP ou o portal do cliente.**
2. Na janela **Novo token**, preencha **Nome do token**. O nome é obrigatório, aceita até 60 caracteres e deve identificar o sistema, por exemplo, ERP ou Portal do cliente. Se o campo indicar erro, confira o preenchimento e o tamanho do nome.
3. Selecione **Criar token**. A janela fecha e a página volta ao topo. **Cancelar** fecha a janela sem criar o token.
4. Ao ver **Token criado. Copie agora: ele não será exibido de novo.**, use **Copiar** no aviso **Copie seu token agora**. A orientação é: **Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API.**

No cartão **Como conectar**, copie o **Endereço da API**. Em **Autenticação**, a tela orienta a enviar o token em todas as chamadas, no cabeçalho **Authorization**, como credencial **Bearer**. Use-o somente no servidor do seu sistema, nunca em páginas web ou aplicativos de celular.

O token age em seu nome e com o seu papel: o de um administrador alcança todos os envelopes da conta. Quando disponíveis, os links **Referência da API**, **Início rápido da API** e **Criar e usar um token de API** abrem em outra aba.

## Tokens: consultar, revogar ou substituir

A lista mostra **Nome**, **Criado em** e **Último uso**. **Nunca usado** indica que o token ainda não foi utilizado. No celular, as datas aparecem abaixo do nome. A lista não permite consultar novamente o valor do token nem revogar tokens de outra pessoa.

- **Para revogar:** selecione **Revogar** na linha do sistema. A janela **Revogar token** avisa, com o nome escolhido: **O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer.**
- **Para confirmar ou desistir:** **Cancelar** mantém o token funcionando; **Revogar token** encerra o acesso imediatamente. A confirmação é **Token "[nome]" revogado. Ele não acessa mais a API.**
- **Se você perdeu o valor ou houve vazamento:** não é possível recuperar o token. Revogue o antigo, crie outro e atualize a credencial no sistema que usa a API.

## Webhooks: criar e escolher os eventos

1. Na aba **Webhooks**, selecione **Novo webhook** no cabeçalho. Se aparecer **Nenhum webhook**, o botão também está nesse cartão, com a orientação: **Crie um para notificar seu sistema quando envelopes forem assinados.**
2. Em **URL**, informe o endereço público que receberá os avisos. O campo é obrigatório, aceita até 255 caracteres e exige HTTP ou HTTPS. Se houver erro, confira o formato e o tamanho, use um destino público e não inclua usuário ou senha no endereço. Endereços internos não são aceitos.
3. Em **Eventos**, marque pelo menos uma opção da lista, sem repetições. As opções estão agrupadas em **Envelope** e **Destinatário**, com a descrição do evento quando disponível. **envelope.completed**, que indica a conclusão do envelope, já vem marcado. Cada webhook recebe somente os eventos escolhidos. Se a seleção indicar erro, revise as opções antes de salvar.
4. Selecione **Salvar**. O painel fecha, o webhook é criado como **Ativo** e a página volta ao topo. **Cancelar** fecha sem criar.
5. A confirmação é **Webhook criado. Copie o segredo agora: ele não será exibido de novo.** No aviso **Copie o segredo do webhook agora**, use **Copiar** e guarde o valor para o sistema que receberá as entregas. A tela orienta: **Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas.**

O segredo do webhook não substitui um token de API: o token autoriza seu sistema a fazer chamadas ao ODSign; o segredo permite conferir a assinatura dos avisos enviados pelo ODSign. A edição do webhook não exibe o segredo de novo.

## Webhooks: testar e entender as entregas

Cada cartão mostra a URL, a situação **Ativo** ou **Inativo** e os eventos selecionados. Em **Como funciona**, a tela explica que o ODSign envia um **POST** à URL com os dados do evento em JSON. **X-Event** informa o nome do evento; **X-Signature** traz a assinatura HMAC-SHA256 do corpo, calculada com o segredo do webhook.

**O que conta como entrega bem-sucedida?** O sistema de destino precisa responder com um código HTTP 2xx dentro do prazo em segundos indicado em **Como funciona**. Sem essa resposta, a entrega é repetida, até o total de três tentativas.

- **Testar** envia imediatamente um evento **test.ping**, assinado da mesma forma que uma entrega normal. Não é necessário esperar que um envelope mude de situação.
- Em caso de sucesso, aparece **Teste entregue (HTTP [código]).** Em caso de falha, aparece **Falha no teste: [erro]** ou **Falha no teste: sem resposta**. Confira a URL, consulte o erro da entrega e verifique se o sistema de destino responde com 2xx no prazo indicado. Depois, use **Testar** novamente.
- **Últimas entregas** mostra até dez entregas por webhook. Consulte **Quando**, **Evento**, **Situação**, **HTTP**, **Tentativas** e **Erro**. As situações são **Entregue**, **Falhou** e **Pendente**. Quando não há código HTTP, aparece **—**. Em telas menores, o evento pode aparecer sob a data; o erro e a contagem de tentativas, quando há mais de uma, podem aparecer sob a situação.
- Se o histórico estiver vazio, a orientação é **Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora.**

Quando disponíveis, **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API** abrem em outra aba.

## Webhooks: editar, desativar ou excluir

- **Para alterar a configuração**, abra o menu **⋮** do cartão e selecione **Editar**. Em **Editar webhook**, é possível mudar a **URL** e os **Eventos**. O controle **Ativo** aparece somente na edição: desligue-o para deixar o webhook **Inativo** sem excluí-lo, ou ligue-o para reativar.
- **Salvar** aplica as alterações e mostra **Webhook atualizado.** **Cancelar** fecha o painel sem aplicar as mudanças.
- **Excluir**, no menu **⋮**, remove o webhook e mostra **Webhook excluído.** Se excluiu por engano, selecione **Desfazer** nesse aviso. A confirmação é **Webhook restaurado.** Essa possibilidade de desfazer não se aplica à revogação de tokens nem à desconexão de aplicativos.

## Aplicativos conectados: consultar e encerrar o acesso

Para conectar um aplicativo, um administrador usa **Conectar com o ODSign** dentro do próprio aplicativo. Se não houver conexões, a aba mostra **Nenhum aplicativo conectado** e **Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo.**

- A lista mostra **Aplicativo**, a data e a hora em **Conectado em**, **Conectado por**, **Permissões** e **Último uso**. **Nunca usado** indica que ainda não houve uso; **—** em **Conectado por** indica que o nome não está disponível. Em telas menores, os detalhes podem aparecer abaixo do nome do aplicativo.
- Cada aplicativo age em nome de quem autorizou e somente com as permissões aceitas. O acesso depende de a conexão continuar ativa e de quem autorizou continuar sendo administrador da conta.
- Para encerrar o acesso, selecione **Desconectar**. A janela **Desconectar [nome do aplicativo]?** avisa: **O [nome do aplicativo] perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo.**
- **Cancelar** mantém a conexão. Confirmar em **Desconectar** invalida imediatamente as credenciais do aplicativo e mostra **[nome do aplicativo] desconectado. Ele não acessa mais a conta.** Não há **Desfazer**.

## Mensagens de acesso da API

- **401 — Não autenticado.** Para um token pessoal, confira se a credencial correta está sendo enviada e se o usuário e a conta estão ativos. Um token revogado não volta a funcionar: substitua-o no sistema. Para um aplicativo conectado, confira se a autorização continua ativa; uma credencial inválida, vencida ou revogada também recebe essa resposta.
- **403 — A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API.** Essa resposta pode aparecer para um aplicativo conectado. A contratação deve ser feita pelo administrador.
- **403 — O acesso a esta conta está suspenso no momento. Fale com um administrador da conta.** Peça ao administrador que verifique a situação do acesso. A suspensão ou a espera por um plano não desfaz, por si só, a conexão do aplicativo.
- **403 — A API e os webhooks pertencem a uma conta.** Para usar a área, acesse o ODSign com um usuário administrador vinculado à conta.
