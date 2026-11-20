# API: tokens de acesso e webhooks de saída

## Onde fica e quem pode usar

Acesse **Configurações** › **API**. A área é exclusiva do administrador da conta. Remetentes e visualizadores não têm acesso a ela.

Cada aba mostra a quantidade de itens e atende a uma necessidade diferente:

| Aba | Quando usar |
|---|---|
| **Tokens** | Para que um sistema da sua empresa use a API REST do ODSign para criar, enviar e acompanhar envelopes. O token é pessoal e age em nome de quem o criou. |
| **Webhooks** | Para que o ODSign avise seu sistema quando ocorrer um dos eventos escolhidos. Os webhooks valem para toda a conta e dependem do plano. |
| **Aplicativos conectados** | Para consultar ou desconectar aplicativos de terceiros que um administrador autorizou. Disponível em qualquer plano. |

**Tokens** é a aba inicial. Se o plano não inclui webhooks, **Webhooks** aparece como recurso bloqueado no cabeçalho, não como aba. Nesse caso, um link para a aba de webhooks abre **Tokens**.

Nos avisos abaixo, os trechos entre colchetes representam informações que mudam, como o nome escolhido ou o resultado de um teste.

## Tokens: criar e conectar um sistema

Você vê **somente os tokens que criou**, mesmo sendo administrador. A lista mostra **Nome**, **Criado em** e **Último uso**, com os mais recentes primeiro. **Nunca usado** indica que ainda não houve uso do token. No celular, as datas ficam abaixo do nome.

1. Clique em **Novo token** no cabeçalho. Se aparecer **Nenhum token**, o mesmo botão está disponível ali. A orientação é criar um token para cada sistema.
2. Preencha **Nome do token**. O campo é obrigatório e aceita até 60 caracteres. Use um nome que identifique o sistema, como ERP ou Portal do cliente. Se o campo indicar erro, preencha ou encurte o nome.
3. Clique em **Criar token**. **Cancelar** fecha a janela sem criar nada.
4. A janela fecha e a página volta ao topo. Aparecem **Token criado. Copie agora: ele não será exibido de novo.** e o aviso **Copie seu token agora**. Use **Copiar** nesse momento. A orientação é: **Ele não será exibido de novo, nem para a equipe do ODSign. Guarde-o no cofre de segredos do sistema que vai usar a API.**

No cartão **Como conectar**, copie o **Endereço da API**. Em **Autenticação**, a tela orienta a enviar o token em todas as chamadas, no cabeçalho **Authorization**, como **Bearer**. Use-o apenas no servidor do seu sistema, nunca em páginas web ou aplicativos de celular. Um token criado por um administrador alcança todos os envelopes da conta.

Quando disponíveis, **Referência da API**, **Início rápido da API** e **Criar e usar um token de API** abrem a documentação em outra aba.

## Tokens: perda, vazamento ou revogação

Não é possível consultar novamente o valor de um token pela lista. Se você o perdeu ou se ele vazou, revogue-o, crie outro e atualize o sistema que o utiliza.

- Na linha do token, clique em **Revogar**. A janela **Revogar token** avisa: **O token [nome] deixa de funcionar na hora: os sistemas que o usam passam a receber o erro 401 da API. Não é possível desfazer.**
- **Cancelar** mantém o token. **Revogar token** confirma a ação e remove o token da lista. A confirmação é **Token "[nome]" revogado. Ele não acessa mais a API.**
- Se o sistema receber **401** com **Não autenticado.**, confira se está enviando um token pessoal válido e se o usuário e a conta estão ativos. Se o token foi revogado, substitua-o: não há **Desfazer**.

## Webhooks: criar e escolher os eventos

Na aba **Webhooks**, cada cartão mostra a URL de destino, os eventos escolhidos e a situação **Ativo** ou **Inativo**. Sem cadastros, aparece **Nenhum webhook**, com a orientação **Crie um para notificar seu sistema quando envelopes forem assinados.**

1. Clique em **Novo webhook**, no cabeçalho ou no cartão vazio.
2. Em **URL**, informe o endereço que receberá os avisos. É obrigatório, deve ser público, começar com `http://` ou `https://` e ter até 255 caracteres. Se for recusado, confira o formato e use um endereço público, sem usuário ou senha na URL. Endereços internos não são aceitos.
3. Em **Eventos**, marque o que deseja receber nos grupos **Envelope** e **Destinatário**. Cada opção mostra o nome do evento e, quando disponível, sua descrição. **envelope.completed**, o evento de conclusão do envelope, já vem marcado. É preciso escolher ao menos um evento da lista, sem repetição. Se houver erro nesse campo, revise a seleção.
4. Clique em **Salvar**. **Cancelar** fecha o painel sem salvar. Ao salvar, o webhook é criado como **Ativo** e a página volta ao topo da aba **Webhooks**.
5. A confirmação é **Webhook criado. Copie o segredo agora: ele não será exibido de novo.** No aviso **Copie o segredo do webhook agora**, use **Copiar**. A tela explica: **Ele não será exibido de novo. Use-o para conferir a assinatura X-Signature das entregas.**

O segredo serve para o seu sistema verificar os avisos recebidos; não é um token de acesso à API. **Editar** não volta a exibi-lo. Se você não o guardou e precisa verificar as entregas, crie um novo webhook, configure o sistema com o novo segredo e desative ou exclua o cadastro que não vai mais usar.

## Webhooks: testar e interpretar as entregas

O cartão **Como funciona** explica que, a cada evento escolhido, o ODSign envia um **POST** à URL cadastrada, com os dados em **JSON**. O cabeçalho **X-Event** identifica o evento; **X-Signature** traz a assinatura do conteúdo, calculada com o segredo do webhook.

O prazo que vale para o seu sistema aparece no próprio cartão: **Responda com um código 2xx em até [prazo] segundos. Sem isso, a entrega é repetida: são até 3 tentativas.**

- **Testar** envia imediatamente um evento **test.ping**, assinado da mesma forma que uma entrega normal. Não é preciso aguardar a assinatura de um envelope.
- **Teste entregue (HTTP [código]).** — o destino respondeu com sucesso.
- **Falha no teste: [motivo]** ou **Falha no teste: sem resposta** — confira a URL e o erro da entrega. Verifique se o sistema de destino está acessível e responde com um código 2xx dentro do prazo indicado. Depois, clique em **Testar** novamente.

Em **Últimas entregas**, cada webhook mostra até 10 registros. Sem registros, a orientação é **Nenhuma entrega ainda. Use Testar para enviar um evento test.ping agora.**

| Campo | Como interpretar |
|---|---|
| **Quando** e **Evento** | Identificam a data e o evento enviado. No celular, o evento aparece abaixo da data. |
| **Situação** | **Entregue** indica sucesso; **Falhou** indica erro registrado; **Pendente** indica que ainda não há confirmação de entrega nem erro registrado. |
| **HTTP** | Código de resposta do destino. **—** indica que não há código registrado. |
| **Tentativas** e **Erro** | Mostram quantas tentativas ocorreram e o motivo da falha, quando houver. Em telas menores, o erro e a contagem acima de uma tentativa aparecem abaixo da situação. |

Quando disponíveis, os links **Webhooks de saída**, **Validar a assinatura dos webhooks** e **Eventos na referência da API** abrem em outra aba.

## Webhooks: editar, pausar ou excluir

- **Editar**: no menu de mais ações do cartão, abre **Editar webhook**. Altere **URL** ou **Eventos**. O controle **Ativo** aparece apenas na edição: desligue-o para pausar sem excluir, ou ligue-o para reativar. **Salvar** fecha o painel e mostra **Webhook atualizado.** **Cancelar** descarta as alterações.
- **Excluir**: no mesmo menu, remove o webhook e mostra **Webhook excluído.** Para recuperá-lo, clique em **Desfazer** no aviso. A confirmação é **Webhook restaurado.**

## Aplicativos conectados

Não há botão para adicionar um aplicativo nessa aba. Se aparecer **Nenhum aplicativo conectado**, siga a orientação: **Para conectar, use o botão Conectar com o ODSign dentro do próprio aplicativo.** A autorização deve ser feita por um administrador. O aplicativo age em nome de quem autorizou, somente com as permissões aceitas.

A lista mostra **Aplicativo**, com nome e data em **Conectado em**, além de **Conectado por**, **Permissões** e **Último uso**. **Nunca usado** indica que a conexão ainda não foi utilizada. Em telas menores, parte das informações aparece abaixo do nome; a lista de permissões aparece em telas maiores.

Para retirar o acesso:

1. Clique em **Desconectar** na linha do aplicativo. Na janela **Desconectar [nome do aplicativo]?**, o aviso é: **O [nome do aplicativo] perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no ODSign. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo.**
2. **Cancelar** mantém a conexão. **Desconectar** encerra o acesso e mostra **[Nome do aplicativo] desconectado. Ele não acessa mais a conta.** Não há **Desfazer**.

## Outros avisos de acesso

- **A API e os webhooks pertencem a uma conta.** — acesse a área com um administrador vinculado à conta que deseja gerenciar.
- **Não autenticado.** em um aplicativo conectado (**401**) — verifique se a autorização está válida, se a conexão continua ativa e se quem autorizou ainda é administrador. Se a conexão foi encerrada, um administrador precisa autorizar novamente pelo aplicativo.
- **A conta está aguardando a contratação de um plano no ODSign. Um administrador da conta precisa contratar um plano para voltar a usar a API.** (**403**) — a contratação precisa ser feita pelo administrador; desconectar o aplicativo não resolve.
- **O acesso a esta conta está suspenso no momento. Fale com um administrador da conta.** (**403**) — peça ao administrador que verifique a situação do acesso. Esse impedimento, por si só, não desconecta o aplicativo.
