# Dados da conta e usuários

## Para que serve

Esta área reúne duas telas de **Configurações**:

- **Configurações da conta**: dados da empresa, plano atual e padrões dos envelopes (lembretes, expiração e aviso de abertura).
- **Usuários**: as pessoas que acessam a conta, com o papel e o estado de cada uma.

Se alguém não encontra essas opções no menu, o papel dela pode não dar acesso a essas telas. Nesse caso, a pessoa deve falar com um administrador da conta.

Os tokens de acesso à API e os webhooks não ficam aqui. Eles ficam em **Configurações › API**.

## Configurações da conta

### Bloco Empresa

- **Nome**: obrigatório, com até 150 caracteres.
- **CPF/CNPJ**: opcional, com até 20 caracteres.
- **E-mail de cobrança**: opcional. Se for preenchido, precisa ser um e-mail válido.
- **Plano atual**: mostra o nome do plano da conta. Se não houver plano, aparece "—". O link **Plano e cobrança** leva à tela do plano.

### Bloco Padrões dos envelopes

**Lembretes**
- **Lembretes automáticos ligados por padrão**: vem desligado se nunca foi alterado.
- **Dias até o 1º**: quantos dias esperar até o primeiro lembrete. Aceita de 1 a 60. O padrão é 1.
- **Intervalo (dias)**: dias entre um lembrete e o seguinte. Aceita de 1 a 60. O padrão é 2.

**Expiração**
- **Envelopes expiram**: vem ligado se nunca foi alterado.
- **Dias até expirar**: aceita de 1 a 365. O padrão é 120.
- **Avisar dias antes**: quantos dias antes da expiração o aviso é dado. Aceita de 0 a 60. O padrão é 3.

**Aviso de abertura**
- **Avisar o remetente por e-mail quando o destinatário abrir o documento**: vem ligado se nunca foi alterado.

### Salvar

- Clique em **Salvar**. A confirmação é: "Configurações da conta salvas."
- Se o **Nome** ficar vazio ou algum número estiver fora dos limites, a tela mostra o erro no campo e não salva. Corrija o valor e salve de novo.

## Usuários

### O que aparece na tela

- **Exibir**: escolha entre **Ativos** (todos os usuários não excluídos, inclusive os bloqueados) e **Excluídos**.
- **Contador**: mostra "X usuário(s)" da lista exibida. Quando o plano tem limite de usuários, aparece também "· limite do plano: N".
- **Colunas da tabela**:
  - **Nome**: foto ou iniciais, nome, e-mail e celular. Se o celular ainda não foi confirmado pela pessoa, aparece **(não confirmado)**.
  - **Papel**.
  - **Estado**: **Ativo** ou **Bloqueado**.
  - **Último acesso**.
- **No celular**: algumas colunas ficam escondidas. O papel e o estado aparecem abaixo do nome.
- **Menu de ações** (botão de três pontinhos em cada linha):
  - Na lista de ativos: **Editar** e **Excluir**.
  - Na lista de excluídos: **Restaurar**.

### Adicionar usuário

1. Clique em **Adicionar usuário**.
2. Preencha o painel:
   - **Nome**: obrigatório, com até 150 caracteres.
   - **E-mail**: obrigatório. Não pode já estar em uso por outro usuário.
   - **Celular (WhatsApp)**: é obrigatório quando a plataforma exige confirmação do celular pelo WhatsApp. Abaixo do campo aparece: "A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso."
   - **Papel**: vem preenchido como remetente. Pode ser trocado por outro papel da lista.
   - **Senha**: obrigatória. O tamanho mínimo aparece na ajuda do campo ("Mínimo de … caracteres.").
3. Clique em **Salvar**, ou em **Cancelar** para fechar sem salvar.

O que acontece depois:
- A confirmação é "Usuário criado."
- O usuário já nasce **Ativo**, com o e-mail considerado confirmado.
- Combine com a pessoa o e-mail e a senha definidos, para que ela consiga entrar.

### Limite de usuários do plano

- Se a conta já atingiu o limite do plano, aparece "Limite de N usuários do plano atingido." e o usuário não é criado.
- Usuários bloqueados continuam contando no limite. Usuários excluídos não contam.
- Para resolver, há duas saídas:
  - Excluir um usuário que não é mais usado.
  - Mudar de plano em **Plano e cobrança**.

### Editar usuário

Em **⋮ › Editar** você pode alterar:

- **Nome**, **E-mail**, **Celular (WhatsApp)** e **Papel**.
- **Estado**: **Ativo** ou **Bloqueado**. Use **Bloqueado** para suspender o acesso da pessoa sem excluí-la.
- **Nova senha (opcional)**: se ficar em branco, a senha atual não muda.

Regras importantes:
- Se você trocar o celular, aparece o aviso "Trocar o número pede uma nova confirmação pelo WhatsApp."
- Ao salvar, a confirmação é "Usuário atualizado."
- Você não pode tirar de si mesmo o papel de administrador nem bloquear o próprio usuário. Se tentar, aparece "Você não pode remover seu próprio acesso de administrador." Para isso, outro administrador precisa fazer a alteração.

### Excluir e restaurar

- **⋮ › Excluir** tira o usuário da lista de ativos. A confirmação é "Usuário excluído." e vem acompanhada do botão **Desfazer**, que reverte na hora.
- Não é possível excluir o próprio usuário. Se tentar, aparece "Você não pode excluir a si mesmo."
- Para trazer alguém de volta depois:
  1. Em **Exibir**, escolha **Excluídos**.
  2. No usuário, clique em **⋮ › Restaurar**.
  3. A confirmação é "Usuário restaurado."

## Dúvidas comuns

- **"Bloqueei alguém, mas o contador não diminuiu."** É o esperado: usuários bloqueados continuam na lista de **Ativos** e contam no limite do plano. Para liberar a vaga, é preciso excluir o usuário.
- **"Não consigo usar o e-mail de uma pessoa."** Esse e-mail já está cadastrado em outro usuário. Use outro e-mail ou verifique se a pessoa já tem acesso.
- **"Aparece (não confirmado) ao lado do celular."** A pessoa ainda não confirmou o número com o código enviado pelo WhatsApp. Isso é feito no primeiro acesso dela, ou depois de o número ser trocado.
- **"Como mudo meu próprio nome, e-mail ou senha?"** Pela sua própria tela de perfil, em **Meu perfil**.
- **"Onde estão os tokens da API?"** Em **Configurações › API**.
