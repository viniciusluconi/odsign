# Contatos

## Para que serve
A área **Contatos** é a agenda compartilhada da conta. Ela facilita o preenchimento de destinatários ao enviar documentos para assinatura.

- Todos os usuários da conta veem, usam, editam, excluem e restauram qualquer contato.
- Não existe contato pessoal ou privado.
- Só o **Nome** é obrigatório.

## O que aparece na tela
- O título **Contatos** e o botão **Adicionar contato**.
- Duas visões no topo: **Todos** e **Lixeira**. Ao trocar de visão, a pesquisa digitada é mantida.
- O campo **Pesquisar contatos**, que encontra contatos por nome, e-mail, celular, CPF, CNPJ ou empresa. A lista se atualiza sozinha logo depois que você para de digitar.
- Uma tabela com as colunas **Nome**, **E-mail**, **Celular**, **CPF ou CNPJ** e **Empresa**. Campo vazio aparece como "—".
  - Em telas menores, algumas colunas ficam escondidas. Nesse caso, o e-mail e o celular aparecem abaixo do nome.
  - A coluna **CPF ou CNPJ** só aparece em telas bem largas.
- A lista mostra 25 contatos por página, com paginação no rodapé.

## Ordenação
- Por padrão, a lista vem em ordem alfabética pelo **Nome** (A–Z).
- Clique no título de **Nome**, **E-mail**, **Celular** ou **Empresa** para ordenar por essa coluna. Um novo clique inverte a ordem (Z–A).
- A coluna **CPF ou CNPJ** não é ordenável.

## Adicionar ou editar um contato
- Para criar, clique em **Adicionar contato**. Abre um painel lateral com o título **Adicionar contato**.
- Para editar, clique no nome do contato ou use **Editar** no menu da linha. O painel abre com o título **Editar contato**.

Campos do painel:
- **Nome**: obrigatório, até 150 caracteres. Espaços repetidos são removidos ao salvar.
- **E-mail**: opcional, até 190 caracteres. Precisa ser um e-mail válido.
- **Celular**: opcional. A ajuda do campo diz: "Com DDD. Usado no envio por WhatsApp ou SMS."
- **CPF ou CNPJ**: opcional. A pontuação é colocada automaticamente enquanto você digita. O CNPJ alfanumérico (com letras) é aceito. A ajuda do campo diz: "Preenchido sozinho quando a pessoa informa o número ao assinar."
- **Empresa**: opcional, até 150 caracteres.

O aviso "O contato fica disponível para todos os usuários da conta." aparece no fim do formulário.

Botões do painel:
- **Salvar**: grava o contato e fecha o painel. A mensagem é "Contato adicionado." ou "Contato atualizado."
- **Cancelar**: fecha o painel sem salvar.

O sistema não bloqueia contatos com nome ou e-mail repetido.

## Menu de cada contato
Na visão **Todos**, o menu da linha tem estas opções:
- **Enviar documento**: cria um envelope novo com o contato como primeiro destinatário, já ligado à agenda, e o abre na etapa de preparação.
- **Ver envelopes**: abre a lista de envelopes filtrada pelo e-mail do contato (ou pelo nome, se ele não tiver e-mail), em qualquer data.
- **Editar**: abre o painel de edição.
- **Excluir**: move o contato para a **Lixeira**. A mensagem é "Contato excluído." e traz o botão **Desfazer**.

Na visão **Lixeira**, o menu tem só **Restaurar**. A mensagem é "Contato restaurado." Nessa visão, clicar no nome não abre a edição.

## Ações em lote
- Marque a caixa ao lado de cada contato. A caixa do cabeçalho (**Selecionar todos**) marca todos os contatos da página atual.
- Uma barra fixa no rodapé mostra quantos contatos estão selecionados. Ela também permite limpar a seleção.
- Na visão **Todos**, o botão da barra é **Excluir**. A mensagem é "N contato(s) excluído(s)." e traz **Desfazer**.
- Na visão **Lixeira**, o botão da barra é **Restaurar**. A mensagem é "N contato(s) restaurado(s)."

## Lixeira
- Os contatos excluídos ficam na **Lixeira** e podem ser restaurados a qualquer momento.
- Esta tela não oferece exclusão definitiva.

## Listas vazias
- **"Nenhum contato"**: a conta ainda não tem contatos. A tela explica: "Contatos agilizam o preenchimento de destinatários e são de todos os usuários da conta." Ela traz o botão **Adicionar contato**.
- **"Nenhum contato encontrado"**: a pesquisa não achou resultados. A tela sugere: "Tente outro nome, e-mail, celular, CPF, CNPJ ou empresa."
- **"A lixeira está vazia"**: não há contatos excluídos. A tela explica: "Os contatos excluídos ficam aqui e podem ser restaurados."

## Mensagens de erro e como resolver
- **"CPF inválido. Confira os números."**: os dígitos do CPF não conferem. Revise o número digitado.
- **"CNPJ inválido. Confira os números."**: o CNPJ não confere. Revise o número digitado.
- **"Informe o CPF com 11 números ou o CNPJ com 14 caracteres."**: a quantidade de caracteres está errada. Complete ou corrija o número, ou deixe o campo vazio.
- Nome vazio, e-mail em formato inválido, celular inválido ou texto acima do limite: um aviso aparece abaixo do campo. Corrija o campo e clique em **Salvar** de novo.

## Permissões
- Qualquer usuário da conta (administrador, remetente ou visualizador) pode ver, cadastrar, editar, excluir e restaurar contatos.
- A opção **Enviar documento** só aparece para quem pode enviar envelopes. Ela não aparece para o perfil visualizador, nem quando o plano não inclui envio.

## Como os contatos se ligam aos envelopes
**Ao preencher destinatários**
- No campo de nome do destinatário, aparecem sugestões. Elas incluem contatos da agenda e pessoas para quem você enviou recentemente.
- Cada e-mail aparece uma só vez, com o contato da agenda primeiro.

**Ao enviar um envelope**
- Cada destinatário é ligado ao contato escolhido nas sugestões.
- Se nenhum contato foi escolhido, o destinatário é ligado a um contato que tenha o mesmo nome (sem diferença de acentos, maiúsculas e espaços), desde que o e-mail e o celular não sejam diferentes.
- Se não houver contato correspondente e **Adicionar aos contatos** estiver marcado, a pessoa é cadastrada na agenda.
- Quem envia nunca é cadastrado como contato de si mesmo.
- O contato ligado recebe o e-mail e o celular que ainda não tinha. Dados já cadastrados nunca são trocados.
- Isso vale para envelopes enviados, não para modelos, e depende de a funcionalidade de contatos estar no plano.

**Depois da assinatura**
- Se a pessoa digitou o CPF ou CNPJ ao assinar, o número vai para o contato ligado, desde que ele ainda não tenha um número válido.
- Essa atualização fica registrada no log de atividades da conta como ação do sistema, com o número oculto.

Qualquer falha nessas atualizações da agenda nunca interrompe o envio nem a assinatura.

## Dúvidas comuns
- **"Mandei para outro e-mail e o contato não mudou."** Dados já cadastrados não são substituídos automaticamente. Edite o contato manualmente.
- **"Apareceu um contato repetido com o mesmo nome."** Isso acontece quando o envio usou um e-mail ou celular diferente do cadastrado e **Adicionar aos contatos** estava marcado. O sistema entende que é outra pessoa. Exclua o contato duplicado, se for o caso.
- **"Não vejo Enviar documento no menu."** Seu perfil é visualizador ou seu plano não permite enviar envelopes.
- **"Excluí um contato sem querer."** Clique em **Desfazer** na mensagem, ou vá em **Lixeira** e use **Restaurar**.
- **"Posso ter contatos só meus?"** Não. Todos os contatos são compartilhados com a conta inteira.
