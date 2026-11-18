# Dados da conta e usuários

## Para que serve

- **Dados da empresa**: guarda os dados cadastrais da conta e os padrões de lembretes e prazo que os envelopes novos recebem. Vale para toda a conta.
- **Usuários**: reúne as pessoas da equipe que usam a conta. Ali você convida, edita, bloqueia, exclui e restaura usuários, e envia o link para criar senha.

## Onde fica

- **Configurações › Dados da empresa**
- **Configurações › Usuários**

## Dados da empresa

A página mostra o aviso: "Os dados da empresa e os padrões dos envelopes novos valem para toda a conta."

### Cartão Empresa

- **Nome**: obrigatório, com até 150 caracteres.
- **CPF ou CNPJ**: opcional, com até 20 caracteres.
- **E-mail de cobrança**: opcional. Precisa ser um e-mail válido e recebe as cobranças do plano.
- **Plano atual**: mostra o nome do plano da conta, ou **Sem plano**.
- **Ver plano e cobrança**: abre a página de plano e cobrança.

### Cartão Padrões dos envelopes

Esses padrões valem só para os envelopes novos. Em cada envelope, dá para mudar em **Lembretes e expiração**.

- **Lembretes automáticos** (liga/desliga): os envelopes novos saem com lembretes para quem ainda não assinou. Com a opção ligada, aparecem dois campos:
  - **Primeiro após (dias)**: de 1 a 60. O padrão inicial é 1.
  - **Repetir a cada (dias)**: de 1 a 60. O padrão inicial é 2.
- **Prazo de validade** (liga/desliga): os envelopes novos têm prazo para serem concluídos. Com a opção ligada, aparecem dois campos:
  - **Expira após (dias)**: de 1 a 365. O padrão inicial é 120.
  - **Avisar antes (dias)**: de 0 a 60. O padrão inicial é 3. O valor 0 desliga o aviso.

Por padrão, as duas opções vêm ligadas.

### Salvar

- Os dois cartões formam um formulário só. Qualquer um dos botões **Salvar** grava tudo: dados da empresa e padrões.
- Depois de salvar, aparece a mensagem: "Dados da empresa salvos."
- Se algum campo estiver fora das regras (por exemplo, nome vazio, e-mail inválido ou dias fora do intervalo), o erro aparece embaixo do próprio campo. Corrija o campo e salve de novo.
- Se um campo de dias der erro, ele continua aparecendo mesmo com a opção desligada, para você corrigir.

### O que não fica aqui

- **Tokens da API e webhooks**: ficam em **Configurações › API**.
- **E-mail avisando que o documento foi aberto**: é uma preferência de cada remetente, nas **Preferências de notificação**.

## Usuários

### Lista

- **Todos** e **Lixeira**: alternam entre os usuários da conta e os excluídos.
- **Contador**:
  - Em **Todos**, mostra "X de Y usuários do plano" ou, se o plano não tem limite, "X usuários".
  - Na **Lixeira**, mostra "X usuários na lixeira".
  - Quando o limite é atingido, o contador fica destacado.
- **Colunas**:
  - **Nome**: foto, nome, "(você)" na sua própria linha, e-mail e celular. Se o celular não foi confirmado, aparece "(não confirmado)".
  - **Papel**.
  - **Situação**.
  - **Último acesso**: a data, ou **Nunca entrou**.
  - No celular, o papel e a situação aparecem embaixo do nome.
- **Lista vazia**:
  - Em **Todos**: "Nenhum usuário". Convide as pessoas da sua equipe que vão usar a conta.
  - Na **Lixeira**: "A lixeira está vazia". Os usuários excluídos ficam ali e podem ser restaurados.

### Situações

- **Ativo**: a pessoa já entrou na conta e está liberada.
- **Convite enviado**: a pessoa ainda não entrou. Ao passar o mouse, aparecem a data do envio e quantos dias o link vale.
- **Convite vencido**: o link do convite venceu. Reenvie o convite pelo menu de ações da linha.
- **Bloqueado**: a pessoa não consegue entrar.

### Papéis

A descrição de cada papel aparece no campo **Papel**:

- Administrador: cuida de toda a conta, incluindo usuários, plano e cobrança, API e os envelopes de todos.
- Remetente: envia envelopes e vê os que enviou e os que recebeu.
- Visualizador: acompanha e baixa os envelopes de toda a conta, sem enviar.

A gestão de usuários é tarefa do administrador.

### Convidar usuário

1. Clique em **Convidar usuário**.
2. Preencha os campos:
   - **Nome**: obrigatório, com até 150 caracteres.
   - **E-mail**: obrigatório. É o login da pessoa e recebe o convite. Espaços são removidos e as letras ficam minúsculas.
   - **Papel**: o padrão é Remetente.
3. Clique em **Enviar convite**. O **Cancelar** fecha sem convidar.

Depois do envio:

- Aparece a mensagem "Convite enviado para (e-mail)."
- A pessoa recebe um e-mail com um link para criar a própria senha. O link vale pelo número de dias mostrado na tela e só pode ser usado uma vez.
- Na lista, ela aparece como **Convite enviado** e **Nunca entrou**.
- Se a plataforma exigir, ela confirma o celular no primeiro acesso.

Regras:

- O e-mail não pode já estar em uso por outro usuário. Se estiver, o erro aparece embaixo do campo **E-mail**.
- Quando a conta atinge o limite do plano, o botão **Convidar usuário** fica desativado com o aviso: "O plano permite até Y usuários. Para convidar mais, mude de plano em Plano e cobrança."
- Se o limite for atingido durante o envio, aparece: "Limite de Y usuários do plano atingido." Para resolver, mude de plano em **Plano e cobrança** ou exclua um usuário.
- Para o limite, contam os usuários ativos e os bloqueados. Os da **Lixeira** não contam.

### Menu de ações da linha

- **Editar**: abre a edição do usuário.
- **Enviar convite** ou **Reenviar convite**: aparece só para quem nunca entrou e não está bloqueado.
- **Excluir**: não aparece na sua própria linha.
- Na **Lixeira**, o menu tem só **Restaurar**.

### Editar usuário

Campos:

- **Nome** e **E-mail**: ambos obrigatórios. O e-mail é o login da pessoa.
- **Celular (WhatsApp)**:
  - A pessoa confirma o número com um código pelo WhatsApp.
  - Se você trocar um número que já existe, aparece o aviso: "Trocar o número pede uma nova confirmação pelo WhatsApp."
- **Papel**: no seu próprio usuário, o campo fica travado com o aviso "Você não pode tirar o seu próprio acesso de administrador."
- **Situação** (**Ativo** ou **Bloqueado**):
  - Usuário bloqueado não entra, mas os envelopes dele continuam na conta.
  - Esse campo não aparece no seu próprio usuário.

Área **Senha**:

- Ninguém define nem vê a senha de outra pessoa.
- Para quem ainda não entrou, o botão é **Enviar convite** ou **Reenviar convite**. O convite leva o link para a pessoa criar a própria senha.
- Para quem já entrou, o botão é **Enviar link para criar nova senha**. A pessoa recebe um link por e-mail, e a senha atual continua valendo até ela criar a nova.
- O botão aparece só para usuários ativos. Para bloqueados, a tela avisa: "Usuário bloqueado não recebe o link. Desbloqueie antes de enviar."
- O link é enviado na hora, sem precisar clicar em **Salvar**.

Clique em **Salvar** para gravar as alterações. Aparece a mensagem "Usuário atualizado."

### Mensagens ao enviar convite ou link

- "Convite reenviado para (e-mail)." ou "Link para criar nova senha enviado para (e-mail).": o envio deu certo.
- "Um link acabou de ser enviado para (e-mail). Aguarde um minuto para enviar de novo.": espere um minuto e tente outra vez.
- "Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.": mude a **Situação** para **Ativo**, salve e envie de novo.

### Excluir e restaurar

- Ao clicar em **Excluir**, o usuário vai para a **Lixeira** na hora. Aparece "Usuário excluído." com a opção **Desfazer**.
- Para trazer o usuário de volta depois, abra a **Lixeira** e use **Restaurar** no menu da linha. Aparece "Usuário restaurado."
- Ninguém pode excluir a si mesmo.

## Outras mensagens de erro

- "Você não pode remover seu próprio acesso de administrador.": você tentou mudar o próprio papel ou se bloquear. Peça a outro administrador para fazer a alteração.
- "Você não pode excluir a si mesmo.": peça a outro administrador para fazer a exclusão.

## Dúvidas comuns

- **A pessoa não recebeu o convite.** Confira o e-mail na edição do usuário. Depois use **Reenviar convite** pelo menu da linha ou pela edição.
- **O convite aparece como vencido.** Use **Reenviar convite**, que envia um novo link.
- **O usuário esqueceu a senha.** Na edição, use **Enviar link para criar nova senha**.
- **Quero trocar a minha própria senha.** Faça isso em **Meu perfil**, na opção **Alterar senha**.
- **O botão Convidar usuário está desativado.** O limite de usuários do plano foi atingido. Mude de plano em **Plano e cobrança** ou exclua um usuário.
- **Mudei os padrões dos envelopes e um envelope antigo não mudou.** Os padrões valem só para envelopes novos. Para mudar um envelope específico, use **Lembretes e expiração** nele.
- **Bloquear ou excluir?** Bloquear impede a entrada, mas o usuário continua contando no limite do plano. Excluir manda para a **Lixeira**, e ele deixa de contar no limite.
