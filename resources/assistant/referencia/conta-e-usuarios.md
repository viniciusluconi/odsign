# Dados da conta e usuários

## Para que serve

Esta área reúne duas páginas das configurações:

- **Configurações da conta**: dados da empresa, plano atual, padrões aplicados aos envelopes e tokens da API.
- **Usuários**: as pessoas que acessam a conta, com papel, estado e último acesso.

## Onde fica

- No menu de configurações, página **Conta** (título **Configurações da conta**).
- No mesmo menu, página **Usuários**.

---

## Configurações da conta

### Cartão **Empresa**

- **Nome**: obrigatório, até 150 caracteres. Se ficar vazio, aparece um erro embaixo do campo.
- **CPF/CNPJ**: opcional, até 20 caracteres.
- **E-mail de cobrança**: opcional, mas precisa ser um e-mail válido.
- **Plano atual**: mostra o nome do plano da conta. Aparece **—** quando não há plano definido.
- Link **Plano e cobrança**: leva à página do plano, onde se consulta ou muda o plano.

### Cartão **Padrões dos envelopes**

Estes são os valores padrão usados nos envelopes da conta.

**Lembretes**
- **Lembretes automáticos ligados por padrão**: desligado, se nunca foi alterado.
- **Dias até o 1º**: dias até o primeiro lembrete. Aceita de 1 a 60. O padrão é 1.
- **Intervalo (dias)**: dias entre um lembrete e o próximo. Aceita de 1 a 60. O padrão é 2.

**Expiração**
- **Envelopes expiram**: ligado, se nunca foi alterado.
- **Dias até expirar**: aceita de 1 a 365. O padrão é 120.
- **Avisar dias antes**: quantos dias antes da expiração o aviso é dado. Aceita de 0 a 60. O padrão é 3.

**Aviso de abertura**
- **Avisar o remetente quando o destinatário abrir o documento**: ligado, se nunca foi alterado.

### Salvar

- Clique em **Salvar**, no fim do formulário. A mensagem **"Configurações da conta salvas."** confirma a gravação.
- Um único **Salvar** grava os dois cartões, **Empresa** e **Padrões dos envelopes**.
- Se algum número estiver fora do intervalo permitido, nada é salvo. Ajuste o valor e salve de novo.

### Cartão **Tokens da API**

Os tokens servem para integrar outros sistemas ao ODSign, como um ERP. A tela orienta a enviar o token no cabeçalho **Authorization**, no formato *Bearer*, nas chamadas da API.

**Como criar um token**
1. Digite um nome no campo **Nome do token (ex.: ERP)**. O nome é obrigatório e tem até 60 caracteres.
2. Clique em **Criar token**.
3. Aparecem a mensagem **"Token criado. Copie agora — ele não será exibido de novo."** e um aviso verde **Copie seu token agora** com o token completo.
4. Copie e guarde o token na hora. Depois que você sai da página, ele não é mostrado de novo.

**Lista de tokens**
- A lista mostra os tokens criados por você, não os dos outros usuários.
- Para cada token aparecem o nome, a data de criação (**criado**) e a data do **último uso**.
- Nesta tela não há opção para ver de novo, editar ou excluir um token.

---

## Usuários

### O que aparece na tela

- Botão **Adicionar usuário**, no topo.
- Filtro **Exibir**, com duas opções:
  - **Ativos**: usuários em uso, inclusive os bloqueados.
  - **Excluídos**: usuários que foram excluídos.
- Contador **X usuário(s)**. Se o plano tem limite de usuários, aparece também **· limite do plano: N**.
- A tabela tem as colunas abaixo. No celular, papel e estado aparecem embaixo do nome.
  - **Nome**: mostra a foto ou as iniciais, o nome, o e-mail e o celular. Se o celular ainda não foi confirmado, aparece **(não confirmado)**.
  - **Papel**.
  - **Estado**: **Ativo** em verde ou **Bloqueado** em vermelho.
  - **Último acesso**.
- Menu de ações **⋮** em cada linha:
  - Na lista de ativos: **Editar** e **Excluir**.
  - Na lista de excluídos: **Restaurar**.

### Adicionar usuário

1. Clique em **Adicionar usuário**. Abre um painel lateral.
2. Preencha os campos:
   - **Nome**: obrigatório, até 150 caracteres.
   - **E-mail**: obrigatório e não pode estar em uso por outro usuário.
   - **Celular (WhatsApp)**: obrigatório quando a plataforma exige confirmação do celular. Nos demais casos é opcional. O texto de ajuda diz: *"A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso."*
   - **Papel**: escolha um dos papéis da lista. O papel de remetente já vem selecionado.
   - **Senha**: obrigatória. O texto de ajuda mostra o mínimo de caracteres.
3. Clique em **Salvar**, ou em **Cancelar** para fechar sem salvar.

Depois de salvar:
- Aparece a mensagem **"Usuário criado."**
- O usuário já entra como **Ativo**.
- O e-mail não precisa ser confirmado. A pessoa entra com o e-mail e a senha que você cadastrou.

### Editar usuário

Abra o menu **⋮** e escolha **Editar**. O painel **Editar usuário** tem os mesmos campos do cadastro, com duas diferenças:

- **Estado**: escolha **Ativo** ou **Bloqueado**.
- **Nova senha (opcional)**: se ficar em branco, a senha atual continua valendo.

Sobre o celular:
- Na edição, o celular é opcional.
- Se você trocar o número, aparece o aviso *"Trocar o número pede uma nova confirmação pelo WhatsApp."*

Ao salvar, aparece **"Usuário atualizado."**

### Excluir e restaurar

- Para excluir, abra o menu **⋮** e escolha **Excluir**. A exclusão acontece na hora, sem pedido de confirmação.
- Aparece a mensagem **"Usuário excluído."** com o botão **Desfazer**.
- O usuário passa para a lista **Exibir › Excluídos**.
- Para trazer de volta, use **Desfazer** logo após excluir. Depois disso, vá em **Exibir › Excluídos**, abra o menu **⋮** e escolha **Restaurar**. Aparece **"Usuário restaurado."**

---

## Mensagens de erro e como resolver

| Mensagem | Quando aparece | Como resolver |
|---|---|---|
| **"Limite de N usuários do plano atingido."** | Ao adicionar um usuário quando a conta já chegou ao limite do plano. | Exclua um usuário que não é mais usado ou mude de plano em **Plano e cobrança**. Usuários bloqueados continuam contando no limite. |
| **"Você não pode remover seu próprio acesso de administrador."** | Ao editar o próprio usuário e trocar o papel de administrador ou mudar o estado para **Bloqueado**. | Peça a outro administrador da conta para fazer a alteração. |
| **"Você não pode excluir a si mesmo."** | Ao tentar excluir o próprio usuário. | Outro administrador precisa fazer a exclusão. |
| Erro no campo **E-mail** | O e-mail já pertence a outro usuário. | Use outro e-mail. Se for alguém excluído da própria conta, confira se dá para restaurar essa pessoa em **Excluídos**. |
| Erro no campo **Celular (WhatsApp)** | O número é inválido ou está faltando quando é obrigatório. | Informe um celular válido com DDD. |
| Erro no campo **Senha** | A senha tem menos caracteres que o mínimo mostrado na ajuda. | Use uma senha mais longa. |

## Dúvidas comuns

- **Perdi o token da API. Como vejo de novo?**
  Não é possível. Crie um novo token em **Criar token** e atualize o sistema integrado com ele.

- **Qual a diferença entre bloquear e excluir?**
  O usuário bloqueado continua na lista **Ativos**, marcado como **Bloqueado**, e conta no limite do plano. O excluído vai para **Excluídos** e pode ser restaurado.

- **Por que aparece "(não confirmado)" ao lado do celular?**
  A pessoa ainda não confirmou o número com o código enviado pelo WhatsApp. A confirmação é feita por ela mesma, no primeiro acesso ou depois de uma troca de número.

- **Onde mudo meu próprio nome, senha ou celular?**
  Em **Meu perfil**. Esta área é para os dados da empresa e dos usuários da conta.

- **Onde vejo ou mudo o plano?**
  No link **Plano e cobrança**, dentro do cartão **Empresa**.
