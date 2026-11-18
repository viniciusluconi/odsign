# Início, menu e busca

## Para que serve
O **Início** é a primeira tela depois do login. Mostra o que você precisa assinar, como estão os seus envelopes e atalhos para enviar documentos. O menu lateral, o cabeçalho e a busca aparecem em todas as telas do sistema.

Para voltar ao Início a qualquer momento, clique em **Início** no menu ou no logotipo.

## Topo da tela Início
- Mostra a saudação **Olá, [primeiro nome]**, ou só **Olá** se o nome não estiver preenchido.
- **Enviar para assinatura**: começa um novo envelope.
  - Aparece apenas para quem pode enviar: administrador e remetente, com o envio incluído no plano.
  - O visualizador não vê esse botão.
- **Usar modelo**: abre a área **Modelos**.
  - Se o plano não inclui modelos, o botão aparece com um cadeado para quem pode enviar.
  - O administrador que clica nele é levado a **Plano e cobrança**.
  - Os demais perfis veem o aviso: "Modelos fazem parte do plano [nome do plano]. Fale com o administrador da conta."

## Linha do plano (somente administrador)
A faixa abaixo da saudação aparece só nestas situações:

| Situação | Texto exibido |
|---|---|
| Dias grátis | "Plano [nome], grátis até [data]" |
| Dias grátis encerrados | "Os dias grátis do plano [nome] terminaram" |
| Teste grátis | "Teste grátis do plano [nome] até [data]" |
| Plano cancelado | "Plano [nome] cancelado: acesso até [data]" |
| Pagamento atrasado | "Pagamento do plano [nome] em atraso" |
| 80% ou mais dos envelopes do mês usados | "Plano [nome]" |

- Quando o plano tem limite mensal, a faixa também mostra "[X] de [Y] envelopes usados neste mês".
- A faixa fica em cor de alerta quando os dias grátis terminaram, quando o pagamento está atrasado ou quando o limite do mês foi atingido.
- O link à direita leva a **Plano e cobrança**. Ele se chama **Ver cobrança** quando o pagamento está atrasado e **Ver planos** nos outros casos.

## Enviar soltando o arquivo
A caixa tracejada mostra "Solte o PDF aqui para enviar para assinatura" **ou escolha o arquivo**. Ela só aparece para quem pode enviar.

- Você pode arrastar o arquivo para qualquer ponto da tela Início ou clicar na caixa para escolher.
- **Formatos aceitos:** PDF, PNG, JPG e JPEG. Se o plano inclui a conversão de documentos, também DOC, DOCX, ODT, RTF e TXT.
- **Limite:** até 10 arquivos por vez. Os arquivos além do décimo são ignorados.
- Durante o envio aparece "Enviando o arquivo…". Em seguida o envelope é criado e o documento abre na etapa de preparação.
- Se der erro, aparece o motivo informado pelo sistema ou "Não foi possível enviar o arquivo.". Confira o formato e tente de novo.

## Primeiros passos
Este cartão mostra quantos passos já foram feitos, por exemplo "2 de 4 concluídos". Cada passo concluído aparece riscado, com um sinal de confirmado.

| Passo | Quem vê | Botão | Quando conta como feito |
|---|---|---|---|
| **Envie seu primeiro documento** | Administrador e remetente | **Enviar para assinatura** | Você enviou ao menos um envelope. Pode ser para você mesmo. |
| **Guarde a sua assinatura** | Administrador e remetente | **Abrir Perfil e assinatura** | Você tem uma assinatura guardada. |
| **Chame a sua equipe** | Só administrador | **Convidar usuário** | A conta tem mais de um usuário. Os usuários são ilimitados. |
| **Complete os dados da empresa** | Só administrador | **Abrir dados da empresa** | O CNPJ está preenchido. |

- O cartão some quando todos os passos são concluídos ou quando você clica em **Dispensar**.
- Depois de dispensado, o cartão não volta mais.
- O cartão não aparece para o visualizador nem para quem não pode enviar envelopes.

## Aguardando você
Lista até 5 documentos em que é a sua vez de assinar.

- Cada item mostra o assunto, "De [remetente]" e há quanto tempo o envelope foi atualizado.
- **Assinar** abre a assinatura do documento.
- **Ver todos** aparece quando há 5 ou mais itens. Ele abre a lista de envelopes que aguardam você.
- Quando não há nada, o cartão mostra "Nada para você assinar" e "Quando alguém enviar um documento para você, ele aparece aqui."
- Um documento só aparece aqui quando chega a sua vez na ordem de assinatura. Se outra pessoa assina antes de você, ele ainda não aparece.

## Visão geral
Cada número abre a lista de envelopes já filtrada:

- **Aguardando outras pessoas**: envelopes que você enviou e que estão em andamento.
- **Expiram em breve**: envelopes que você enviou, em andamento, que expiram nos próximos 7 dias.
- **Rascunhos**: seus envelopes ainda não enviados.
- **Concluídos (6 meses)**: envelopes concluídos nos últimos 6 meses, enviados por você ou para você.

## Atividade recente
Mostra os 5 envelopes enviados por você ou para você que foram atualizados por último. Rascunhos não entram.

- Cada item mostra a situação do envelope, o andamento das assinaturas e quem ainda falta assinar.
- Clique em um item para abrir o envelope. **Ver todos** abre a lista completa.
- Quando não há envelopes, aparece "Nenhum envelope ainda":
  - Para quem pode enviar, com a dica "Envie seu primeiro documento para assinatura e acompanhe aqui quem já assinou." e o botão **Enviar para assinatura**.
  - Para os demais, com "Os envelopes enviados por você ou para você aparecem aqui."

## Menu lateral
- **Início**
- **Envelopes**
  - Mostra um contador com quantos documentos aguardam você.
  - Se o plano inclui pastas, o item se expande com **Todos os envelopes**, as suas pastas e **Nova pasta**.
- **Modelos**
- **Contatos**
  - Aparece só se o plano inclui contatos e o usuário faz parte de uma conta de empresa.
- **Relatórios**
- **Configurações**
  - Para todos os perfis: **Perfil e assinatura** e **Notificações**.
  - Só para o administrador: **Dados da empresa**, **Usuários**, **Plano e cobrança** e **API**.

Regras de uso do menu:
- Apenas um grupo fica aberto por vez. O grupo da página atual já começa aberto.
- **Itens com cadeado** (Modelos ou Relatórios fora do plano):
  - Ao passar o mouse aparece "No plano [nome]".
  - O administrador que clica é levado a **Plano e cobrança**.
  - Os demais perfis veem o aviso "[Modelos/Relatórios] fazem parte do plano [nome]. Fale com o administrador da conta."

### Nova pasta
- Clique em **Nova pasta** e preencha **Nome da pasta**. O campo é obrigatório e aceita até 80 caracteres.
- **Criar** só fica disponível depois que você digita um nome. **Cancelar** fecha a janela sem criar a pasta.
- A pasta criada aparece no menu, dentro de **Envelopes**.

### Recolher o menu (computador)
- **Recolher o menu**, no topo do menu, deixa só os ícones.
  - Ao passar o mouse sobre um ícone, aparece o nome do item.
  - Um ponto no ícone de Envelopes indica que há documentos aguardando você.
  - Os grupos levam direto à primeira página deles.
- **Expandir o menu**, no cabeçalho, volta ao menu completo.
- A escolha fica guardada no navegador que você está usando.

### Celular
- **Abrir menu** e **Fechar menu** ficam no canto do cabeçalho. O menu abre em tela cheia.
- O ícone **Pesquisar** abre a busca numa linha abaixo do cabeçalho.
- Abrir o menu fecha a busca, e abrir a busca fecha o menu.

## Cabeçalho e rodapé
- **Sino de notificações**.
- **Menu do usuário**:
  - **Meu perfil**.
  - **Dados da empresa**, só para o administrador.
  - **Sair**.
- **Convite para comunicações**: aparece uma única vez, com a pergunta "Quer receber dicas, novidades e ofertas do ODSign pelo WhatsApp e por e-mail? Você pode cancelar quando quiser."
  - **Quero receber** ativa o WhatsApp e o e-mail.
  - **Agora não** encerra a pergunta, que não volta a aparecer.
- **Botão de ajuda flutuante**: abre o chat do atendimento e a central de ajuda.
- **Rodapé**: mostra a versão do ODSign e o link **Verificar autenticidade**.

## Busca (cabeçalho)
O campo diz "Digite / para pesquisar". Ele pesquisa envelopes, modelos e contatos.

- **Atalho:** tecle **/** em qualquer tela para ir direto à busca. O atalho não funciona enquanto você digita em outro campo ou com uma janela aberta.
- **Mínimo de 2 caracteres.** Durante a busca aparece "Pesquisando…". Se nada for encontrado, aparece "Nenhum resultado para “[texto]”."
- **Até 5 resultados por grupo**:
  - **Envelopes**: busca pelo assunto, pelo nome ou e-mail de quem recebe, ou pelo código completo do envelope.
    - Inclui envelopes em qualquer situação, desde que você tenha permissão de vê-los.
    - Cada resultado mostra a situação. Envelopes sem assunto aparecem como "(sem assunto)".
  - **Modelos**: busca pelo nome ou pela descrição. Só aparece se o plano inclui modelos.
    - Ao abrir, o modelo vai para a preparação.
    - Modelos sem nome aparecem como "Modelo sem título".
  - **Contatos**: busca os contatos da conta e mostra o e-mail ou o telefone e a empresa.
    - Ao abrir, a tela Contatos já vem filtrada por esse contato.
- **Ver todos**, em cada grupo, abre a lista completa com o texto pesquisado. Para envelopes, a pesquisa considera todas as datas.
- **Teclado**:
  - As setas para cima e para baixo escolhem um resultado.
  - **Enter** abre o resultado escolhido ou, se nenhum foi escolhido, o primeiro.
  - **Esc** fecha a lista.
- **Recentes**: aparecem ao clicar no campo vazio.
  - São os últimos 6 itens que você abriu pela busca. O texto digitado não é guardado.
  - Ficam só neste navegador. O **X** ao lado de cada item o remove da lista.
  - Em aba anônima ou privada, os recentes podem não ficar guardados.
  - Itens de recursos que saíram do plano deixam de aparecer.

## Dúvidas comuns
- **Não vejo "Enviar para assinatura" nem a caixa para soltar o arquivo.** O seu perfil é visualizador ou o plano não permite enviar. Peça ao administrador para mudar o seu perfil.
- **Modelos ou Relatórios aparecem com cadeado.** O recurso não faz parte do plano atual. Somente o administrador pode mudar o plano, em **Configurações** > **Plano e cobrança**.
- **Não vejo Contatos no menu.** O plano não inclui contatos ou o seu usuário não está ligado a uma conta de empresa.
- **Não vejo Dados da empresa, Usuários, Plano e cobrança ou API.** Essas páginas são exclusivas do administrador.
- **Um documento que recebi não aparece em "Aguardando você".** Ainda não é a sua vez na ordem de assinatura, ou você já assinou. Confira em **Envelopes**.
- **Os números da Visão geral não batem com a lista.** Conferem, sim. "Aguardando outras pessoas" e "Expiram em breve" contam só os envelopes que você enviou, e "Concluídos" conta apenas os últimos 6 meses.
- **Dispensei os Primeiros passos e quero o cartão de volta.** Não é possível. Os atalhos continuam disponíveis no menu: **Perfil e assinatura**, **Usuários** e **Dados da empresa**.
- **Meus recentes da busca sumiram.** Eles ficam guardados só no navegador. Em outro computador, em outro navegador, em aba privada ou depois de limpar os dados do navegador, a lista começa vazia.
- **Arrastei 12 arquivos e só 10 entraram.** O limite é de 10 arquivos por vez. Envie o restante em seguida.
