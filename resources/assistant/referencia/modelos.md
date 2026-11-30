# Modelos de envelope

Acesse **Modelos** no menu da conta. Um modelo guarda documentos, funções dos destinatários e formas de envio e de autenticação para reutilizar em novos envelopes. **Usar** cria um envelope a partir do modelo; **Editar** altera o próprio modelo.

## Encontrar um modelo

- **Todos**: mostra os modelos ativos da conta, inclusive os criados por outras pessoas.
- **Meus**: mostra apenas os modelos ativos que você criou.
- **Lixeira**: mostra os modelos excluídos da conta.

No campo **Pesquisa**, digite parte do nome ou da descrição em **Pesquisar modelos**. A lista é filtrada automaticamente e volta à primeira página. Ao trocar de aba, o termo pesquisado é mantido. Os caracteres `%` e `_` são pesquisados como texto.

A lista mostra até 25 modelos por página, por padrão do alterado mais recentemente para o mais antigo. Use a paginação para consultar os demais.

## O que aparece na lista

- **Nome**: nome do modelo e, se houver, sua descrição. Se o modelo não tiver nome, aparece **Modelo sem título**.
- **Funções**: funções dos destinatários. Quando não há nome de função, aparece o nome do destinatário, se preenchido. Em telas menores, as funções aparecem abaixo do nome do modelo.
- **Proprietário**: nome e avatar de quem criou o modelo, quando disponível.
- **Usos**: número de usos do modelo.
- **Última alteração**: data da atualização mais recente.

Dependendo da largura da tela, **Proprietário**, **Usos** e **Última alteração** podem não aparecer.

## Permissões e plano

- **Administrador:** pode editar, excluir e restaurar qualquer modelo da conta. Para criar, usar ou duplicar modelos, o envio de envelopes precisa estar disponível.
- **Remetente:** com o envio de envelopes disponível, pode criar modelos e usar ou duplicar modelos ativos da conta, inclusive os de outras pessoas. Pode editar, excluir e restaurar apenas os que criou.
- **Visualizador:** pode consultar a lista, mas não pode criar, usar ou duplicar modelos nem enviar em massa. As ações de editar, excluir e restaurar seguem a regra de propriedade: se o visualizador for o criador do modelo, essas ações ficam disponíveis.

O envio em massa exige tanto a permissão de enviar envelopes quanto o recurso de envio em massa no plano.

## Criar, usar ou modificar

| Ação | O que acontece |
|---|---|
| **Criar modelo** | Cria um modelo em rascunho e abre sua preparação. |
| **Usar** | Cria um novo envelope a partir do modelo e abre a preparação desse envelope. Aparece **Modelo aplicado. Preencha os destinatários e envie.** O envio não é automático. |
| **Editar** | No menu de mais ações (⋮), abre a preparação do modelo original para alteração. |
| **Duplicar** | No menu de mais ações (⋮), cria outro modelo e abre a cópia para edição. Aparece **Modelo duplicado.** Use essa opção se quiser uma variação sem alterar o original. |

**O que acontece ao clicar no nome?** Se o modelo estiver ativo, tiver documento e você puder enviar, clicar no nome equivale a **Usar**. Se não for possível usá-lo, mas você puder editá-lo, o nome abre a edição. Nos demais casos, o nome aparece sem ação.

**Por que o botão está desabilitado?** Sem documento, **Usar** fica desabilitado e mostra a dica **Adicione um documento ao modelo para usá-lo**. Se houver uma tentativa de uso nessa condição, o aviso é **Adicione um documento ao modelo para usá-lo.** Abra **Editar** e adicione um documento. Se não puder editar, peça ao proprietário ou a um administrador que o faça.

## Envio em massa

- **Envios em massa**, no cabeçalho, abre a lista de envios em massa. Se você puder enviar envelopes, mas o plano não incluir o recurso, o atalho aparece bloqueado. Para quem não pode enviar, ele não aparece.
- **Enviar em massa**, no menu de mais ações (⋮) de um modelo ativo, abre a criação de um envio por planilha, com um envelope por linha. A opção só aparece se você puder enviar, o plano incluir o recurso e o modelo já tiver pelo menos um documento.

## Excluir e restaurar

1. No menu de mais ações (⋮), selecione **Excluir**. O modelo sai da lista de ativos e vai para **Lixeira**. A mensagem **Modelo excluído.** oferece a ação **Desfazer** para recuperá-lo.
2. Para recuperá-lo depois, abra **Lixeira** e selecione **Restaurar** na linha do modelo. Ele volta à lista de ativos, e aparece **Modelo restaurado.**

Na **Lixeira**, não há menu de mais ações: **Restaurar** é a única ação da linha e só aparece para o proprietário ou um administrador. Não é possível usar ou duplicar um modelo enquanto ele estiver excluído.

## Lista vazia e avisos de acesso

- **Nenhum modelo encontrado** — **Tente outro termo de pesquisa.** Altere o termo ou selecione **Limpar pesquisa** para voltar à lista da aba atual.
- **Nenhum modelo** em **Todos**, ou **Você ainda não criou modelos** em **Meus** — a orientação é **Modelos guardam documentos, funções e as formas de envio e de autenticação para reutilizar em novos envios.** Se você puder enviar, **Criar modelo** também aparece nessa área. Se estiver em **Meus**, consulte **Todos** para procurar um modelo de outra pessoa.
- **A lixeira está vazia** — **Os modelos excluídos ficam aqui e podem ser restaurados.** Não há modelos excluídos para recuperar.
- **Os modelos pertencem a uma conta.** — o acesso exige um usuário vinculado a uma conta. Acesse com um usuário dessa conta para consultar seus modelos.
