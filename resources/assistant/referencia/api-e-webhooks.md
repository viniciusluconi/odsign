# Webhooks de saída

## Para que serve
Com os webhooks, o ODSign avisa automaticamente o sistema da sua empresa quando algo acontece com os envelopes, por exemplo quando um envelope é assinado. Você cadastra um endereço (URL) do seu sistema e escolhe quais eventos ele deve receber.

Na tela aparece a explicação: *"Receba eventos dos envelopes em seu sistema. Cada entrega é assinada com HMAC-SHA256 do corpo no cabeçalho `X-Signature`; o evento vai em `X-Event`."*

## Onde fica
Nas configurações da conta, na área **Webhooks de saída**.

- Os webhooks pertencem à **conta**, e não a um usuário específico. Todos que acessam essa área veem e gerenciam os mesmos webhooks da empresa.
- A tela não define limites de plano nem regras próprias por perfil (administrador, remetente, visualizador). Se a pessoa não encontra a área, ela deve falar com o administrador da conta.

## O que aparece na tela
- O botão **Novo webhook**, no topo.
- Quando ainda não há webhooks, aparece o aviso **Nenhum webhook**, com o texto *"Crie um para notificar seu sistema quando envelopes forem assinados."*
- Cada webhook aparece em um cartão. O título do cartão é a URL. Os mais recentes ficam primeiro. Cada cartão mostra:
  - a situação: **Ativo** ou **Inativo**;
  - etiquetas com os eventos escolhidos;
  - os botões **Testar**, **Editar** e **Excluir**;
  - o histórico das **últimas 10 entregas**. Se não houver nenhuma, aparece **Nenhuma entrega ainda.**

### Histórico de entregas
| Coluna | O que mostra |
|---|---|
| **Quando** | Data e hora em que a entrega foi gerada |
| **Evento** | Nome do evento enviado |
| **Situação** | **Entregue** (seu sistema recebeu), **Falhou** (houve erro) ou **Pendente** (ainda sem resultado) |
| **HTTP** | Código de resposta do seu sistema. Aparece **—** quando não houve resposta |
| **Tentativas** | Quantas vezes o envio foi tentado |
| **Erro** | O motivo da falha, quando houver |

## Criar um webhook
1. Clique em **Novo webhook**. Abre o painel **Novo webhook**.
2. Preencha os campos:
   - **URL** (obrigatório, até 255 caracteres). Informe um endereço público começando com http ou https, por exemplo *seu-sistema.com.br/webhooks/odsign*. A ajuda do campo diz: *"Endereço público http ou https (endereços internos, como localhost e IPs privados, são recusados)."* Endereços com usuário e senha embutidos também são recusados.
   - **Eventos**: marque um ou mais eventos da lista. O evento **envelope.completed** já vem marcado. É obrigatório deixar pelo menos um marcado.
3. Clique em **Salvar**. O botão **Cancelar** fecha o painel sem salvar.

Depois de salvar:
- O webhook é criado já **Ativo**.
- Aparece a mensagem **"Webhook criado. Copie o segredo agora: ele não será exibido de novo."**
- No topo da página aparece um aviso fixo, **Copie o segredo do webhook agora**, com o segredo e o texto *"Ele não será exibido de novo. Use-o para conferir a assinatura `X-Signature` das entregas."*

**Importante:** copie e guarde o segredo nesse momento. Depois de sair da página, ele não aparece mais.

## Editar um webhook
1. No cartão do webhook, clique em **Editar**. Abre o painel **Editar webhook**.
2. Você pode alterar a **URL**, os **Eventos** e a chave **Ativo**. A chave **Ativo** só aparece na edição. Desligue-a para deixar o webhook como **Inativo** sem excluí-lo.
3. Clique em **Salvar**. Aparece **"Webhook atualizado."**

Editar não troca o segredo: o webhook continua com o mesmo segredo de antes.

## Testar um webhook
Clique em **Testar** no cartão. O ODSign envia na hora um evento de teste chamado **test.ping** para a URL, com a data e a hora do envio, e mostra o resultado:
- Se der certo: **"Teste entregue (HTTP código)."**, por exemplo *"Teste entregue (HTTP 200)."*
- Se der errado: **"Falha no teste: "** seguido do motivo, ou **"Falha no teste: sem resposta"** quando o sistema de destino não respondeu.

O teste também entra no histórico de entregas do cartão.

## Excluir um webhook
Clique em **Excluir** no cartão. Aparece **"Webhook excluído."** junto com a opção **Desfazer**. Clicar em **Desfazer** traz o webhook de volta, e aparece **"Webhook restaurado."**

## Como seu sistema confere as entregas
- O nome do evento vai no cabeçalho `X-Event`.
- A assinatura vai no cabeçalho `X-Signature`. Ela é um HMAC-SHA256 do corpo da mensagem, calculado com o segredo do webhook.
- Para confirmar que a mensagem veio do ODSign, seu sistema calcula o mesmo HMAC-SHA256 do corpo recebido, usando o segredo, e compara o resultado com o `X-Signature`.

## Erros e como resolver
- **Erro abaixo do campo URL**: o endereço é inválido, não começa com http ou https, passa de 255 caracteres ou é um endereço interno (localhost, IP privado, URL com usuário e senha). Use um endereço público do seu sistema, acessível pela internet.
- **Erro abaixo de Eventos**: nenhum evento foi marcado. Marque pelo menos um.
- **"Falha no teste: …"**: leia o motivo que aparece na mensagem e na coluna **Erro**. Em geral, o sistema de destino está fora do ar, recusou a chamada ou a URL está errada. Confira a URL e se o seu sistema está aceitando chamadas, e teste de novo.
- **"Falha no teste: sem resposta"**: o sistema de destino não respondeu. Verifique se o endereço está no ar e acessível pela internet.

## Dúvidas comuns
- **Perdi o segredo. Como vejo de novo?** Não é possível: ele aparece só uma vez, logo após a criação. Para ter um segredo novo, crie outro webhook com a mesma URL, guarde o novo segredo e exclua o antigo.
- **Quais eventos posso receber?** Os que aparecem na lista **Eventos**, no painel de criação ou edição. O **envelope.completed** vem marcado por padrão.
- **O que significa "Pendente"?** A entrega ainda não tem resultado: não foi confirmada como entregue nem registrou erro.
- **Por que o histórico mostra poucas entregas?** O cartão mostra só as últimas 10.
- **Excluí sem querer.** Use **Desfazer** no aviso que aparece logo após a exclusão.
- **Recebo "test.ping" no meu sistema. O que é?** É o evento enviado pelo botão **Testar**. Ele não se refere a nenhum envelope.
