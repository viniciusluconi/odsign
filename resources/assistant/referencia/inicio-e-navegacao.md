# Início, menu e busca

## Para que serve
A tela **Início** é a primeira página depois do login. Ela mostra os documentos que a pessoa precisa assinar, os envelopes recentes e um resumo dos envios. O menu lateral, o cabeçalho (com a busca) e o rodapé aparecem em todas as páginas do app.

## Onde fica
- Menu lateral > **Início**.
- Clicar no logotipo do ODSign, em qualquer página, também leva ao Início.

## Tela Início

### Boas-vindas e atalhos
No topo aparece "Bem-vindo(a) de volta, [nome do usuário]" e até dois botões:
- **Enviar para assinatura**: inicia um novo envelope.
  - Aparece só se o plano inclui envio de documentos.
  - Não aparece para o perfil **visualizador**.
- **Usar modelo**: abre a página de Modelos. Aparece só se o plano inclui modelos.

### Tarefas
Lista os documentos que esperam a assinatura do usuário.
- Mostra até 5 documentos, os mais recentes primeiro.
- Cada item mostra o assunto, "De [remetente]" e há quanto tempo foi atualizado.
- O botão **Assinar** abre o documento para assinar.
- Um documento só aparece quando é a vez do usuário. Se o envelope tem ordem de assinatura, ele aparece depois que as pessoas anteriores concluírem.
- A lista considera o e-mail do usuário logado. Documentos enviados para outro e-mail não aparecem.
- Sem pendências, aparece: **"Você não tem documentos para assinar"**, seguido de "Quando alguém enviar um documento para você, ele aparecerá aqui."

### Atividade recente
Mostra os 5 envelopes atualizados mais recentemente que o usuário enviou ou recebeu.
- Rascunhos não entram nesta lista.
- Cada item mostra o assunto, há quanto tempo foi atualizado e a situação do envelope (com progresso e de quem se está aguardando, quando houver).
- Clicar no item abre os detalhes do envelope.
- Sem envelopes, aparece: **"Nenhum envelope ainda"**, seguido de "Envie seu primeiro documento para assinatura."

### Visão geral
Três contadores. Cada um abre a lista correspondente em Envelopes:

| Contador | O que conta | Abre |
|---|---|---|
| **Aguardando outras pessoas** | Envelopes enviados pelo usuário que ainda estão em andamento | **Em curso**, só com os envios do usuário |
| **Expiram em breve** | Envelopes do usuário, em andamento, que expiram nos próximos 7 dias | **Expiram em breve** |
| **Concluídos (6 meses)** | Envelopes concluídos nos últimos 6 meses que o usuário enviou ou recebeu | **Concluídos** |

O contador **Concluídos (6 meses)** considera só os últimos 6 meses. Por isso, a pasta pode mostrar mais envelopes do que o número indicado.

## Menu lateral
Os grupos (**Envelopes**, **Modelos**, **Configurações**) abrem e fecham com um clique. Só um grupo fica aberto por vez. Ao abrir uma página, o grupo dela já aparece aberto.

### Itens do menu
- **Início**
- **Envelopes**, com as pastas:
  - **Todos os envelopes**
  - **Ação necessária** (com contador)
  - **Rascunhos** (com contador)
  - **Em curso**
  - **Concluídos**
  - **Expiram em breve**
  - **Eliminados**
  - As pastas criadas pela conta e o botão **Nova pasta**, se o plano inclui pastas.
  - Os contadores de **Ação necessária** e **Rascunhos** aparecem só quando a pessoa está na lista de Envelopes.
- **Modelos** (se o plano inclui modelos): **Todos os modelos**, **Meus modelos** e **Eliminados**.
- **Relatórios**: só se o plano inclui relatórios.
- **Contatos**: só se o plano inclui contatos.
- **Configurações**:
  - Todos os perfis veem **Perfil e assinatura** e **Notificações**.
  - Só o **administrador** vê também **Conta**, **Plano e cobrança**, **Usuários** e **API**.

### Criar pasta (**Nova pasta**)
1. Em **Envelopes**, clique em **Nova pasta**.
2. Na janela **Nova pasta**, preencha **Nome da pasta**. O campo é obrigatório e aceita até 80 caracteres.
3. Clique em **Criar**. O botão só fica ativo depois que algum nome é digitado.
4. A janela fecha e a pasta passa a aparecer na lista de Envelopes. Para desistir, clique em **Cancelar**.

### Recolher o menu (computador)
- No rodapé do menu, **Recolher o menu** deixa só os ícones. Passar o mouse sobre um ícone mostra o nome.
- Com o menu recolhido, clicar em um grupo leva direto à primeira página dele.
- Para voltar ao menu completo, clique em **Expandir o menu**.
- A escolha fica salva no navegador.

### No celular
- O menu abre pelo botão de três linhas no canto do cabeçalho (**Abrir menu**) e ocupa a tela abaixo do cabeçalho.
- Para fechar, toque no **X** (**Fechar menu**).
- Abrir o menu fecha a busca, e abrir a busca fecha o menu.

## Cabeçalho
- **Busca global**: veja a seção abaixo.
- **Sino de notificações**.
- **Menu do usuário** (foto ou iniciais):
  - **Meu perfil**
  - **Configurações da conta** (só para administrador)
  - **Sair**

## Busca global
O campo mostra "Digite / para pesquisar" e procura envelopes, modelos e contatos.

### Como abrir a busca
- No computador, o campo fica no cabeçalho.
- Em qualquer página, a tecla **/** coloca o cursor na busca. O atalho não funciona enquanto a pessoa digita em outro campo ou com uma janela aberta na tela.
- No celular, toque na lupa (**Pesquisar**). A busca abre numa linha abaixo do cabeçalho e o **X** fecha.

### Como funciona
- A busca começa a partir de 2 caracteres. Enquanto procura, aparece **"Pesquisando…"**.
- Os resultados vêm em grupos, com até 5 itens cada:
  - **Envelopes**:
    - Procura pelo assunto, pelo nome ou e-mail de um destinatário, ou pelo código completo do envelope.
    - Inclui envelopes em qualquer situação, desde que o usuário tenha acesso a eles.
    - Cada resultado mostra o assunto (ou "(sem assunto)"), os destinatários e a situação. Clicar abre o envelope.
  - **Modelos** (se o plano inclui modelos):
    - Procura pelo nome ou pela descrição.
    - Itens sem nome aparecem como "Modelo sem título".
    - Clicar abre o modelo para preparar um envio.
  - **Contatos** (se o plano inclui contatos):
    - Procura pelo nome, e-mail ou empresa. Cada resultado mostra o e-mail e a empresa.
    - Clicar abre a lista de Contatos filtrada por aquele contato.
- **Ver todos** (em cada grupo) abre a lista completa daquele tipo, já filtrada pelo termo digitado. Em envelopes, considera todas as datas.
- A busca não procura o texto dentro dos documentos.

### Teclado
- As setas para cima e para baixo percorrem os resultados.
- **Enter** abre o item destacado ou, se nenhum estiver destacado, o primeiro resultado.
- **Esc** fecha a lista.

### Recentes
- Ao clicar na busca sem digitar nada, aparece o grupo **Recentes**, com até 6 itens abertos pela busca.
- O grupo guarda os itens abertos, não os textos digitados.
- O **X** ao lado de um item remove esse item dos recentes.
- Os recentes ficam salvos só naquele navegador e para aquele usuário. Eles não aparecem em outro computador ou navegador, e podem não ser guardados em janela anônima.

### Mensagem da busca
- **"Nenhum resultado para “[termo]”."**:
  1. Confira a grafia.
  2. Tente parte do assunto, o nome ou o e-mail do destinatário.
  3. Use a lista da página (Envelopes, Modelos ou Contatos) para filtros mais completos.
  4. Essa mensagem também pode aparecer se houver falha de conexão. Nesse caso, tente de novo.

## Aviso de comunicações
Pode aparecer uma faixa com o texto: "Quer receber dicas, novidades e ofertas do ODSign pelo WhatsApp e por e-mail? Você pode cancelar quando quiser."
- **Quero receber**: ativa o recebimento pelo WhatsApp e por e-mail.
- **Agora não**: recusa. A pergunta não aparece de novo.

## Ajuda
O botão flutuante de **Ajuda**, no canto da tela, abre o chat do atendimento e a central de ajuda. Ele indica quando há mensagens não lidas.

## Rodapé
- À esquerda, o nome e a versão do ODSign.
- À direita, o link **Verificar autenticidade**, que confere documentos assinados.

## Dúvidas comuns
- **Não vejo o botão Enviar para assinatura**: o perfil é **visualizador** ou o plano não inclui envio. Fale com o administrador da conta.
- **Não vejo Usar modelo, Modelos, Relatórios, Contatos ou Nova pasta**: o plano atual não inclui esse recurso. O administrador pode ver as opções em **Configurações** > **Plano e cobrança**.
- **Não vejo Conta, Plano e cobrança, Usuários ou API**: essas opções são só para o **administrador**.
- **Um documento que recebi não aparece em Tarefas**:
  - Pode ainda não ser a sua vez na ordem de assinatura.
  - Pode ter sido enviado para outro e-mail.
  - Pode estar fora dos 5 mais recentes. Veja em **Envelopes** > **Ação necessária**.
- **Os números ao lado de Ação necessária e Rascunhos sumiram**: eles aparecem só na lista de Envelopes.
- **O número de Concluídos (6 meses) é diferente da pasta Concluídos**: o contador considera só os últimos 6 meses.
- **A busca mostra só alguns resultados**: cada grupo mostra até 5 itens. Use **Ver todos**.
- **Meus recentes sumiram**: eles ficam salvos só no navegador usado. Em outro aparelho, outro navegador ou janela anônima, a lista começa vazia.
