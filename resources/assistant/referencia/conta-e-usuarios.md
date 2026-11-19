# Dados da conta e usuários

## Para que serve

Esta área reúne duas telas de **Configurações**:

- **Dados da empresa**: os dados cadastrais da conta e os padrões usados nos envelopes novos. Tudo vale para a conta inteira.
- **Usuários**: as pessoas da equipe que usam a conta. Ali você convida, edita, bloqueia, exclui e restaura usuários, e envia o link para criar senha.

Pela descrição dos papéis na tela, quem cuida dos usuários, do plano e da cobrança é o **administrador**.

## Onde fica

- **Configurações › Dados da empresa**
- **Configurações › Usuários**

Outros ajustes ficam em telas próprias:

- Os tokens da API e os webhooks ficam em **Configurações › API**.
- O e-mail avisando que o documento foi aberto é uma preferência de cada remetente, nas **Preferências de notificação**.

---

## Dados da empresa

No topo aparece o aviso: "Os dados da empresa e os padrões dos envelopes novos valem para toda a conta."

### Cartão Empresa

- **Nome**: obrigatório, com até 150 caracteres.
- **CPF ou CNPJ**: opcional, com até 20 caracteres.
- **E-mail de cobrança**: opcional. Precisa ser um e-mail válido. A tela explica: "Recebe as cobranças do plano."
- **Plano atual**: mostra o nome do plano contratado. Se a conta não tem plano, aparece **Sem plano**.
- O link **Ver plano e cobrança** leva à tela do plano.

### Cartão Padrões dos envelopes

A descrição do cartão diz: "Valem para os envelopes novos. Em cada envelope, dá para mudar em Lembretes e expiração."

**Lembretes automáticos** (chave liga/desliga)
- A tela explica: "Os envelopes novos saem com lembretes para quem ainda não assinou."
- Com a chave ligada, aparecem dois campos:
  - **Primeiro após (dias)**: de 1 a 60.
  - **Repetir a cada (dias)**: de 1 a 60.

**Prazo de validade** (chave liga/desliga)
- A tela explica: "Os envelopes novos têm prazo para serem concluídos."
- Com a chave ligada, aparecem dois campos:
  - **Expira após (dias)**: de 1 a 365.
  - **Avisar antes (dias)**: de 0 a 60. A dica do campo diz: "0 desliga o aviso."

Valores iniciais, se a conta nunca alterou esses padrões:
- Lembretes ligados: primeiro após 1 dia, repetindo a cada 2 dias.
- Prazo de validade ligado: expira após 120 dias, com aviso 3 dias antes.

### Salvar

- Os dois cartões formam um formulário só. Clicar em **Salvar** em qualquer um deles grava tudo.
- Depois de salvar aparece: **"Dados da empresa salvos."**
- Os padrões valem só para envelopes **criados depois**. Envelopes já existentes não mudam.
- Ao desligar uma chave, os campos de dias somem da tela, mas os números escolhidos ficam guardados.
- Se algum valor estiver fora do limite, o campo aparece com uma mensagem de erro logo abaixo, mesmo com a chave desligada. Para resolver, corrija o número para dentro da faixa permitida e salve de novo.

---

## Usuários

### O que aparece na tela

- O botão **Convidar usuário** fica no topo.
- Duas visões em pílulas: **Todos** e **Lixeira**.
- À direita, um contador:
  - "N usuários".
  - "N de L usuários do plano", quando o plano tem limite.
  - "N usuários na lixeira", na visão **Lixeira**.
- A lista tem estas colunas:
  - **Nome**: foto ou iniciais, nome, e-mail e celular. Ao lado do seu próprio nome aparece **(você)**. Se o celular ainda não foi confirmado, aparece **(não confirmado)**.
  - **Papel**.
  - **Situação**.
  - **Último acesso**: a data, ou **Nunca entrou**.
- No celular, o papel e a situação aparecem logo abaixo do nome.

Quando a lista está vazia:
- Em **Todos**: "Nenhum usuário — Convide as pessoas da sua equipe que vão usar a conta."
- Na **Lixeira**: "A lixeira está vazia — Os usuários excluídos ficam aqui e podem ser restaurados."

### Situação de cada usuário

- **Ativo**: pode entrar normalmente.
- **Bloqueado**: não consegue entrar.
- **Convite enviado**: a pessoa ainda não entrou e o link do convite ainda vale. Ao passar o mouse, aparecem a data de envio e por quantos dias o link vale.
- **Convite vencido**: o link venceu. A dica diz: "O link venceu: reenvie o convite pelo menu de ações."

### Papéis

Estas são as descrições que aparecem na tela:

- **Administrador**: "Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos."
- **Remetente**: "Envia envelopes e vê os que enviou e os que recebeu."
- **Visualizador**: "Acompanha e baixa os envelopes de toda a conta, sem enviar."

### Convidar usuário

1. Clique em **Convidar usuário**.
2. Preencha:
   - **Nome**: obrigatório, até 150 caracteres.
   - **E-mail**: obrigatório. A dica diz: "É o login da pessoa. O convite vai para este e-mail." Espaços são removidos e o endereço é gravado em minúsculas.
   - **Papel**: já vem como remetente. A descrição do papel escolhido aparece abaixo do campo.
3. Clique em **Enviar convite**, ou em **Cancelar** para desistir.

O que acontece depois:
- Aparece **"Convite enviado para (e-mail)."**
- A pessoa recebe por e-mail um link para criar a própria senha. O link vale pelo número de dias informado na tela e funciona uma vez só.
- Ninguém define a senha de outra pessoa.
- Dependendo da configuração da plataforma, a pessoa pode ter que confirmar o celular no primeiro acesso.

Limite do plano:
- Contam para o limite os usuários da visão **Todos**, inclusive os bloqueados. Os que estão na lixeira não contam.
- Quando o limite é atingido, o contador fica destacado e o botão **Convidar usuário** fica desativado. A dica diz: "O plano permite até L usuários. Para convidar mais, mude de plano em Plano e cobrança."
- Se o limite for atingido no momento do envio, aparece: **"Limite de L usuários do plano atingido."**
- Para resolver, troque de plano em **Plano e cobrança** ou exclua usuários que não usam mais a conta.

E-mail já usado:
- Se o e-mail já pertence a outro usuário do ODSign, inclusive de outra conta, aparece um erro abaixo do campo **E-mail**.
- Para resolver, use outro endereço.

### Menu de ações de cada usuário

- **Editar**: abre os dados do usuário.
- **Enviar convite** ou **Reenviar convite**: aparece só para quem nunca entrou e não está bloqueado.
- **Excluir**: não aparece para você mesmo.
- Na **Lixeira**, a única opção é **Restaurar**.

### Editar usuário

Campos:
- **Nome**: obrigatório.
- **E-mail**: obrigatório. A dica diz: "É o login da pessoa."
- **Celular (WhatsApp)**: a dica diz "A pessoa confirma o número com um código pelo WhatsApp." Se você trocar um número já cadastrado, a dica muda para "Trocar o número pede uma nova confirmação pelo WhatsApp."
- **Papel**.
- **Situação**: **Ativo** ou **Bloqueado**. A dica diz: "Bloqueado não entra, mas os envelopes dele continuam na conta."

Seção **Senha**:
- Se a pessoa ainda não entrou, o botão **Enviar convite** ou **Reenviar convite** manda de novo o link para ela criar a senha.
- Se a pessoa já entrou, o botão **Enviar link para criar nova senha** manda um link por e-mail. A tela explica: "Só a pessoa conhece a senha… a atual continua valendo até lá."
- Se o usuário está bloqueado, o botão não aparece e a tela avisa: "Usuário bloqueado não recebe o link. Desbloqueie antes de enviar."

Para gravar, clique em **Salvar**. Aparece **"Usuário atualizado."**

Ao editar o seu próprio usuário:
- O **Papel** fica travado, com a dica "Você não pode tirar o seu próprio acesso de administrador."
- O campo **Situação** não aparece.
- Se mesmo assim a alteração for recusada, aparece **"Você não pode remover seu próprio acesso de administrador."**
- Para resolver, peça a outro administrador da conta que faça a mudança.

### Mensagens ao enviar convite ou link

- **"Convite reenviado para (e-mail)."**
- **"Link para criar nova senha enviado para (e-mail)."**
- **"Usuário bloqueado não recebe o link. Desbloqueie antes de enviar."** Para resolver, edite o usuário, mude a **Situação** para **Ativo**, salve e envie de novo.
- **"Um link acabou de ser enviado para (e-mail). Aguarde um minuto para enviar de novo."** Para resolver, espere um minuto e tente outra vez.

### Excluir e restaurar

- Ao excluir, aparece **"Usuário excluído."** junto com o botão **Desfazer**.
- O usuário excluído vai para a **Lixeira**, onde **Restaurar** traz ele de volta. Aparece **"Usuário restaurado."**
- Ninguém exclui a si mesmo. Se tentar, aparece: "Você não pode excluir a si mesmo."

---

## Dúvidas comuns

- **"O convidado não recebeu o convite."**
  - Confira o e-mail em **Editar**.
  - Peça à pessoa que olhe a caixa de spam.
  - Use **Reenviar convite**. Se o envio foi recente, aguarde um minuto.
- **"O convite está vencido."** Use **Reenviar convite** no menu de ações. Um novo link é enviado.
- **"A pessoa esqueceu a senha."** Abra **Editar** e clique em **Enviar link para criar nova senha**. O administrador não vê nem define senhas.
- **"Alguém saiu da empresa."**
  - **Bloquear** impede o acesso e mantém os envelopes da pessoa na conta, mas ela continua contando no limite do plano.
  - **Excluir** manda o usuário para a **Lixeira**, e ele deixa de contar no limite.
- **"Não consigo convidar mais ninguém."** O limite do plano foi atingido. Mude de plano em **Plano e cobrança** ou exclua usuários que não usam mais a conta.
- **"Mudei os lembretes ou o prazo e um envelope antigo não mudou."** Os padrões valem só para envelopes novos. Em cada envelope, ajuste em **Lembretes e expiração**.
- **"Onde mudo o aviso de abertura do documento?"** Em **Preferências de notificação**. É uma escolha de cada remetente.
