# Dados da conta e usuários

## Para que serve
São duas páginas em **Configurações**:
- **Configurações da conta**: dados da empresa, plano atual e padrões dos envelopes (lembretes, expiração e aviso de abertura).
- **Usuários**: as pessoas que acessam a conta, com o papel e o estado de cada uma.

Tokens de API e webhooks ficam em **Configurações › API**. Dados pessoais, como a própria senha, o celular e a assinatura, ficam em **Meu perfil**.

## Configurações da conta
Fica em **Configurações › Conta**. A página tem o título **Configurações da conta**.

### Cartão Empresa
- **Nome**: obrigatório, até 150 caracteres. Se ficar vazio, aparece um aviso abaixo do campo.
- **CPF/CNPJ**: opcional, até 20 caracteres.
- **E-mail de cobrança**: opcional. Se preenchido, precisa ser um e-mail válido.
- **Plano atual**: mostra o nome do plano da conta, ou "—" quando não há plano. O link **Plano e cobrança** leva à página do plano.

### Cartão Padrões dos envelopes
Estes são os valores padrão usados nos envelopes da conta.

**Lembretes automáticos**
- **Lembretes automáticos ligados por padrão**: vem desligado.
- **Dias até o 1º**: de 1 a 60 dias. O padrão é 1.
- **Intervalo (dias)**: de 1 a 60 dias. O padrão é 2.

**Expiração**
- **Envelopes expiram**: vem ligado.
- **Dias até expirar**: de 1 a 365 dias. O padrão é 120.
- **Avisar dias antes**: de 0 a 60 dias. O padrão é 3.

**Aviso de abertura**
- **Avisar o remetente por e-mail quando o destinatário abrir o documento**: vem ligado.

### Salvar
- Clique em **Salvar** para gravar os dois cartões de uma vez.
- Se der certo, aparece a mensagem **"Configurações da conta salvas."**
- Se essa mensagem não aparecer, confira se os números estão dentro dos limites acima. Um valor fora da faixa impede o salvamento.

## Usuários
Fica em **Configurações › Usuários**.

### Lista
- **Exibir**: escolha **Ativos** ou **Excluídos**. A opção **Ativos** mostra todos os usuários não excluídos, inclusive os bloqueados.
- **Contador**: à direita aparece "N usuário(s)". Quando o plano tem limite de usuários, aparece também "· limite do plano: N".
- **Colunas**:
  - **Nome**: foto ou iniciais, nome, e-mail e celular. Se o celular ainda não foi confirmado, aparece **(não confirmado)**.
  - **Papel**.
  - **Estado**: **Ativo** ou **Bloqueado**.
  - **Último acesso**.
- No celular, algumas colunas ficam escondidas. O papel e o estado aparecem logo abaixo do nome.
- **Menu de ações** (ícone de três pontinhos em cada linha):
  - Usuários ativos: **Editar** e **Excluir**.
  - Usuários excluídos: **Restaurar**.

### Adicionar usuário
1. Clique em **Adicionar usuário**, no topo da página.
2. Preencha o painel lateral **Adicionar usuário**:
   - **Nome**: obrigatório, até 150 caracteres.
   - **E-mail**: obrigatório e válido. Não pode já estar cadastrado no ODSign.
   - **Celular (WhatsApp)**: pode ser obrigatório na criação, conforme a configuração da plataforma. Abaixo do campo aparece: **"A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso."**
   - **Papel**: escolha o perfil da pessoa, por exemplo administrador, remetente ou visualizador. Já vem preenchido como remetente.
   - **Senha**: obrigatória. O mínimo de caracteres aparece abaixo do campo ("Mínimo de … caracteres.").
3. Clique em **Salvar**. Para desistir, clique em **Cancelar**.

Depois de salvar:
- Aparece a mensagem **"Usuário criado."**
- A pessoa já entra como **Ativo** e não precisa confirmar o e-mail.
- Passe a ela o e-mail e a senha que você definiu, pois são os dados de entrada.

### Editar usuário
1. No menu de ações da linha, escolha **Editar**.
2. No painel **Editar usuário**, altere o que precisar:
   - **Nome**, **E-mail**, **Celular (WhatsApp)** e **Papel**.
   - **Estado**: **Ativo** ou **Bloqueado**. Use **Bloqueado** para suspender o acesso sem excluir a pessoa.
   - **Nova senha (opcional)**: deixe em branco para manter a senha atual.
3. Clique em **Salvar**. Aparece a mensagem **"Usuário atualizado."**

Se você trocar o celular, aparece o aviso **"Trocar o número pede uma nova confirmação pelo WhatsApp."**

### Excluir e restaurar
- **Excluir**: escolha **Excluir** no menu de ações. Aparece **"Usuário excluído."** com o botão **Desfazer**, e a pessoa passa para **Exibir › Excluídos**.
- **Restaurar**: em **Excluídos**, escolha **Restaurar**. Aparece **"Usuário restaurado."**

### Limite do plano
- O plano pode limitar a quantidade de usuários.
- Usuários bloqueados continuam contando no limite. Usuários excluídos não contam.

## Mensagens de erro e como resolver
- **"Limite de N usuários do plano atingido."**
  - Exclua um usuário que não usa mais a conta ou troque de plano em **Plano e cobrança**.
  - Lembre que bloquear não libera vaga.
- **"Você não pode remover seu próprio acesso de administrador."**
  - Aparece quando você tenta mudar o próprio papel para outro que não seja administrador, ou se colocar como **Bloqueado**.
  - Peça a outro administrador para fazer a alteração.
- **"Você não pode excluir a si mesmo."**
  - Outro administrador precisa fazer a exclusão.
- **Aviso abaixo do campo E-mail** (e-mail já em uso):
  - O e-mail já existe no ODSign.
  - Se for de alguém que foi excluído desta conta, use **Exibir › Excluídos › Restaurar** em vez de cadastrar de novo.
- **Aviso abaixo de Celular (WhatsApp)**:
  - O número está ausente (quando é obrigatório) ou num formato inválido. Confira o DDD e o número.
- **Aviso abaixo de Senha**:
  - A senha não atende ao mínimo informado no campo.

## Dúvidas comuns
- **O celular aparece como "(não confirmado)". Por quê?** A pessoa ainda não confirmou o número pelo código do WhatsApp. Isso é feito por ela no primeiro acesso.
- **Como trocar minha própria senha?** Em **Meu perfil**. Nesta página, a senha só é trocada pelo campo **Nova senha (opcional)** ao editar um usuário.
- **Onde vejo o preço ou mudo de plano?** Pelo link **Plano e cobrança**, no cartão **Empresa**.
- **Onde ficam os tokens da API?** Em **Configurações › API**.
