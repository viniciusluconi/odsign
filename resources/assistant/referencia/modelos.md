# Modelos de envelope

## Para que serve
Um modelo guarda documentos, funções e as formas de envio e de autenticação. Assim você reaproveita tudo isso em novos envios sem montar o envelope do zero.

## Onde fica
No menu do app, em **Modelos**.

## O que aparece na tela
- **Botões do topo:**
  - **Criar modelo**.
  - **Envios em massa**, que só aparece se o plano incluir envio em massa e o usuário puder enviar envelopes.
- **Visões:**
  - **Todos**: todos os modelos.
  - **Meus**: só os modelos que você criou.
  - **Lixeira**: os modelos excluídos.
  - Ao trocar de visão, a pesquisa digitada é mantida.
- **Pesquisa:** o campo **Pesquisar modelos** procura pelo nome e pela descrição. A lista se atualiza sozinha enquanto você digita.
- **Colunas da lista:**
  - **Nome**: o nome do modelo, com a descrição logo abaixo, se houver. Um modelo sem nome aparece como "Modelo sem título".
  - **Funções**: os papéis dos destinatários definidos no modelo.
  - **Proprietário**: quem criou o modelo.
  - **Usos**: quantas vezes o modelo foi usado.
  - **Última alteração**: data e hora da última mudança.
- Em telas menores, algumas colunas ficam ocultas. As funções passam a aparecer abaixo do nome.
- A lista mostra primeiro os modelos alterados mais recentemente, com 25 modelos por página.

## Ações
- **Criar modelo**
  - Cria um modelo novo e abre a tela de edição.
  - Lá você adiciona os documentos, as funções e as formas de envio e de autenticação.
- **Usar** (botão na linha)
  - Cria um envelope novo a partir do modelo e abre a preparação desse envelope.
  - Aparece a mensagem "Modelo aplicado. Preencha os destinatários e envie."
  - O modelo original não é alterado.
  - Clicar no nome do modelo faz o mesmo que **Usar**.
- **Menu ⋮** da linha:
  - **Enviar em massa**: abre o envio em massa por planilha com esse modelo, que gera um envelope por linha. Só aparece se o plano incluir essa funcionalidade, se o usuário puder enviar e se o modelo tiver pelo menos um documento.
  - **Editar**: abre a edição do modelo.
  - **Duplicar**: cria uma cópia do modelo e abre a edição da cópia, com a mensagem "Modelo duplicado."
  - **Excluir**: move o modelo para a **Lixeira**. Aparece a mensagem "Modelo excluído." e a opção **Desfazer**, que traz o modelo de volta na hora.
- **Restaurar**
  - Fica na visão **Lixeira**, na linha do modelo.
  - Devolve o modelo à lista, com a mensagem "Modelo restaurado."
  - Na Lixeira não há **Usar** nem menu ⋮, só **Restaurar**.

## Permissões e plano
- **Administrador**
  - Pode usar qualquer modelo.
  - Pode editar, excluir e restaurar qualquer modelo.
- **Remetente**
  - Pode usar qualquer modelo.
  - Pode editar, excluir e restaurar apenas os modelos que criou.
- **Visualizador**
  - Não vê o botão **Usar**, nem **Enviar em massa** e **Envios em massa**.
  - Pode editar, excluir e restaurar apenas os modelos que criou.
- **Para todos os perfis**
  - **Criar modelo** e **Duplicar** aparecem para todos os perfis.
  - **Usar** depende de o plano permitir o envio de envelopes.
  - **Enviar em massa** e **Envios em massa** dependem de o plano incluir envio em massa.

## Avisos e lista vazia
- **Botão Usar desativado, com o aviso "Adicione um documento ao modelo para usá-lo"**
  - O modelo ainda não tem documento.
  - Para resolver, abra o modelo (pelo nome ou por **Editar**) e adicione um documento.
- **"Nenhum modelo encontrado" / "Tente outro termo de pesquisa."**
  - Nenhum modelo corresponde à pesquisa.
  - Para resolver, mude ou apague o termo digitado.
- **"A lixeira está vazia" / "Os modelos excluídos ficam aqui e podem ser restaurados."**
  - Não há modelos excluídos.
- **"Você ainda não criou modelos"** (na visão **Meus**) ou **"Nenhum modelo"** (na visão **Todos**)
  - Ainda não há modelos.
  - Use o botão **Criar modelo**, que aparece logo abaixo da mensagem.

## Dúvidas comuns
- **Não vejo Editar nem Excluir em um modelo.**
  - Essas opções só aparecem para quem criou o modelo e para administradores.
  - Peça ao proprietário ou a um administrador. Outra saída é usar **Duplicar** e editar a sua cópia.
- **Não vejo o botão Usar.**
  - O perfil é visualizador, ou o plano não permite enviar envelopes.
- **Não vejo Enviar em massa ou Envios em massa.**
  - O plano não inclui envio em massa, ou o perfil não pode enviar.
  - No caso de **Enviar em massa**, outra possibilidade é o modelo ainda não ter documento.
- **Clicar no nome não cria um envelope, abre a edição.**
  - Isso acontece quando o modelo ainda não tem documento.
- **Excluí um modelo sem querer.**
  - Clique em **Desfazer** na mensagem que aparece logo após a exclusão.
  - Outra opção é abrir a **Lixeira** e clicar em **Restaurar**.
  - Só quem criou o modelo ou um administrador pode restaurá-lo.
