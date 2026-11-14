# Dados da conta e usuários

## Para que serve

Esta área tem duas telas dentro de **Configurações**:

- **Conta** (título **Configurações da conta**): dados da empresa, plano atual e configurações padrão dos envelopes.
- **Usuários**: lista das pessoas que usam a conta. Nela você adiciona, edita, bloqueia, exclui e restaura usuários.

## Configurações da conta

### Bloco **Empresa**

- **Nome**: obrigatório, até 150 caracteres.
- **CPF/CNPJ**: opcional, até 20 caracteres.
- **E-mail de cobrança**: opcional. Se preenchido, precisa ser um e-mail válido.
- Abaixo dos campos aparece **Plano atual:** com o nome do plano. Se a conta não tiver plano, aparece "—".
- O link **Plano e cobrança** leva à tela do plano.

### Bloco **Padrões dos envelopes**

**Lembretes**
- **Lembretes automáticos ligados por padrão**: vem desligado de fábrica.
- **Dias até o 1º**: de 1 a 60. O padrão é 1.
- **Intervalo (dias)**: de 1 a 60. O padrão é 2.

**Expiração**
- **Envelopes expiram**: vem ligado de fábrica.
- **Dias até expirar**: de 1 a 365. O padrão é 120.
- **Avisar dias antes**: de 0 a 60. O padrão é 3.

**Aviso de abertura**
- **Avisar o remetente por e-mail quando o destinatário abrir o documento**: vem ligado de fábrica.

Os campos de dias continuam visíveis e editáveis mesmo com a chave desligada.

### Salvar

- Clique em **Salvar**. Se tudo der certo, aparece **"Configurações da conta salvas."**
- Se o **Nome** ficar vazio, o erro aparece embaixo do campo.
- Se a confirmação não aparecer, confira se os números estão dentro dos limites acima e se o e-mail de cobrança é válido.

## Usuários

### O que aparece na tela

- **Adicionar usuário**: botão no topo.
- **Exibir**: filtro com duas opções.
  - **Ativos**: todos os usuários que não foram excluídos, inclusive os bloqueados.
  - **Excluídos**: usuários removidos.
- Contador "N usuário(s)". Quando o plano tem limite, aparece também "· limite do plano: X".
- Colunas da tabela:
  - **Nome**: foto ou iniciais, nome, e-mail e celular. Se a pessoa ainda não confirmou o número, aparece **(não confirmado)**.
  - **Papel**.
  - **Estado**: **Ativo** ou **Bloqueado**.
  - **Último acesso**.
- No celular, algumas colunas somem. Papel e estado passam a aparecer abaixo do nome.
- Menu de ações (três pontinhos) em cada linha:
  - Em **Ativos**: **Editar** e **Excluir**.
  - Em **Excluídos**: **Restaurar**.

### Adicionar usuário

1. Clique em **Adicionar usuário**. Um painel lateral se abre.
2. Preencha os campos:
   - **Nome**: obrigatório, até 150 caracteres.
   - **E-mail**: obrigatório. Não pode estar em uso por outro usuário do ODSign, nem de outra conta.
   - **Celular (WhatsApp)**: obrigatório quando a plataforma exige confirmação pelo WhatsApp. Aviso exibido: **"A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso."**
   - **Papel**: escolha na lista. O padrão é remetente.
   - **Senha**: obrigatória. O mínimo de caracteres aparece embaixo do campo (**"Mínimo de … caracteres."**).
3. Clique em **Salvar** para criar, ou em **Cancelar** para desistir.

Depois de salvar:
- Aparece **"Usuário criado."**
- O usuário já entra como **Ativo**, sem precisar confirmar o e-mail.
- Combine com a pessoa o e-mail e a senha que você definiu.

### Editar usuário

Em **Editar**, o painel **Editar usuário** mostra os mesmos campos, com algumas diferenças:

- **Estado**: **Ativo** ou **Bloqueado**. Use **Bloqueado** para suspender o acesso sem excluir o cadastro.
- **Nova senha (opcional)**: deixe em branco para manter a senha atual.
- **Celular (WhatsApp)**: aqui é opcional. Ao trocar o número, aparece **"Trocar o número pede uma nova confirmação pelo WhatsApp."**

Ao salvar, aparece **"Usuário atualizado."**

### Excluir e restaurar

- **Excluir**: aparece **"Usuário excluído."** com o botão **Desfazer**, que traz o usuário de volta na hora.
- Depois disso, o usuário fica em **Exibir › Excluídos**. Use **Restaurar** para trazê-lo de volta. Aparece **"Usuário restaurado."**

## Regras e limites

- **Limite do plano**: alguns planos têm um número máximo de usuários.
  - O limite é verificado ao adicionar um usuário.
  - Bloqueados contam no limite. Excluídos não contam.
- **Você não pode tirar seu próprio acesso.** Ao editar o próprio cadastro, você não pode mudar seu papel de administrador nem se bloquear.
- **Você não pode excluir o próprio usuário.**

## Mensagens de erro e como resolver

- **"Limite de N usuários do plano atingido."** Exclua um usuário que não usa mais a conta ou mude de plano em **Plano e cobrança**.
- **"Você não pode remover seu próprio acesso de administrador."** Peça a outro administrador da conta para fazer a mudança.
- **"Você não pode excluir a si mesmo."** Outro administrador precisa excluir o seu usuário.
- **Erro no campo E-mail**: o e-mail já está cadastrado no ODSign, talvez em outra conta, ou foi digitado errado. Use outro e-mail.
- **Erro no campo Senha**: a senha não atende ao mínimo indicado embaixo do campo.
- **Erro no campo Celular**: o número está ausente (quando obrigatório) ou em formato inválido.

## Dúvidas comuns

- **"Excluí um usuário sem querer."** Clique em **Desfazer** logo após excluir, ou vá em **Exibir › Excluídos** e use **Restaurar**.
- **"Aparece (não confirmado) ao lado do celular."** A pessoa ainda não confirmou o número pelo código do WhatsApp. Isso acontece no primeiro acesso dela ou depois de uma troca de número.
- **"Não aparece o limite de usuários."** O plano atual não tem limite de usuários.
- **"Onde troco meu nome, senha ou assinatura?"** Em **Meu perfil**. A tela **Usuários** é para gerenciar as pessoas da conta.
- **"Onde ficam os tokens de API?"** Em **Configurações › API**.
