# Dados da conta e usuários

Esta área tem duas páginas dentro de **Configurações**:

- **Conta**: dados da empresa, plano atual e padrões dos envelopes novos.
- **Usuários**: as pessoas da equipe que entram na conta.

Outros assuntos ficam em outros lugares:

- Os dados de cada pessoa (nome, e-mail, senha, celular, assinatura) ficam em **Meu perfil**.
- Os tokens da API e os webhooks ficam em **Configurações › API**.

## Conta: para que serve

Na tela **Configurações da conta** você cadastra os dados da empresa e define como os envelopes novos saem por padrão. Para gravar qualquer mudança, clique em **Salvar**. A mensagem de confirmação é: "Configurações da conta salvas."

## Conta: cartão Empresa

- **Nome**: obrigatório, até 150 caracteres.
- **CPF ou CNPJ**: opcional, até 20 caracteres.
- **E-mail de cobrança**: opcional. A ajuda do campo diz "Recebe as cobranças do plano.". Ele é diferente do e-mail de login dos usuários.
- **Plano atual**: mostra o nome do plano contratado, ou **Sem plano**.
- **Ver plano e cobrança**: leva à página de plano e cobrança, onde você vê o plano ou muda de plano.

## Conta: cartão Padrões dos envelopes

O aviso do cartão diz: "Valem para os envelopes novos. Em cada envelope, dá para mudar em Lembretes e expiração."

Os envelopes já enviados não mudam quando você altera estes padrões.

**Lembretes automáticos** (vem desligado)
- Com a opção ligada, os envelopes novos saem com lembretes para quem ainda não assinou.
- **Primeiro após (dias)**: de 1 a 60. O padrão é 1.
- **Repetir a cada (dias)**: de 1 a 60. O padrão é 2.

**Prazo de validade** (vem ligado)
- Com a opção ligada, os envelopes novos têm um prazo para serem concluídos.
- **Expira após (dias)**: de 1 a 365. O padrão é 120.
- **Avisar antes (dias)**: de 0 a 60. O padrão é 3. A ajuda do campo diz "0 desliga o aviso."

**Aviso de abertura** (vem ligado)
- O remetente recebe um e-mail quando cada destinatário abre o documento.

Os campos de dias só aparecem com a opção ligada. Se você desligar a opção, os números ficam guardados para quando ela for ligada de novo.

Se um número estiver fora do limite, o campo aparece com uma mensagem de erro abaixo dele, mesmo com a opção desligada. Para resolver, corrija o valor para dentro da faixa permitida e clique em **Salvar**.

## Usuários: para que serve

Na página **Usuários** você cadastra e gerencia quem usa a conta. Essa gestão é tarefa do administrador.

## Usuários: papéis

- **Administrador**: cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos.
- **Remetente**: envia envelopes e vê os que enviou e os que recebeu. É o papel já escolhido ao adicionar alguém.
- **Visualizador**: acompanha e baixa os envelopes de toda a conta, sem enviar.

## Usuários: a lista

- **Exibir**: escolha **Ativos** ou **Excluídos**.
- **Contador**: mostra, por exemplo, "3 de 5 usuários do plano" quando o plano tem limite, ou só "3 usuários" quando não tem. Na lista de excluídos aparece, por exemplo, "2 usuários excluídos".
- **Colunas**: **Nome**, **Papel**, **Estado** e **Último acesso**.
  - Abaixo do nome aparecem o e-mail e o celular.
  - **(você)** marca o seu próprio usuário.
  - **(não confirmado)** indica que a pessoa ainda não confirmou o celular.
  - O **Estado** aparece como **Ativo** ou **Bloqueado**.
  - O **Último acesso** mostra a data ou **Nunca entrou**.
  - No celular, algumas colunas somem e o papel e o estado aparecem abaixo do nome.
- **Lista vazia**:
  - Em **Ativos**: "Nenhum usuário – Adicione as pessoas da sua equipe que vão usar a conta."
  - Em **Excluídos**: "Nenhum usuário excluído – Quem você excluir aparece aqui e pode ser restaurado."
- **Menu de três pontos de cada linha**: **Editar** e **Excluir**. Na lista de excluídos, o menu traz **Restaurar**.

## Adicionar usuário

1. Clique em **Adicionar usuário**.
2. Preencha os campos:
   - **Nome**: obrigatório.
   - **E-mail**: obrigatório. É o login da pessoa e não pode estar em uso por outro usuário.
   - **Celular (WhatsApp)**: pode ser obrigatório. A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso.
   - **Papel**: abaixo do campo aparece o que o papel escolhido pode fazer.
   - **Senha**: obrigatória. Respeite o mínimo de caracteres indicado abaixo do campo.
3. Clique em **Salvar**. A mensagem de confirmação é: "Usuário criado." Para fechar sem salvar, clique em **Cancelar**.

O usuário já nasce **Ativo**. Importante: "O ODSign não envia convite: passe o e-mail e a senha à pessoa por um canal seguro."

## Editar usuário

Os campos são os mesmos do cadastro, com estas diferenças:

- **Estado**: escolha **Ativo** ou **Bloqueado**. A ajuda do campo diz "Bloqueado não entra, mas os envelopes dele continuam na conta."
- **Nova senha (opcional)**: se ficar vazio, a senha não muda. Use este campo quando a pessoa esquecer a senha.
- **Celular**: trocar o número pede uma nova confirmação pelo WhatsApp.

Ao salvar, a mensagem de confirmação é: "Usuário atualizado."

Quando você edita o próprio usuário, o **Papel** fica travado com o aviso "Você não pode tirar o seu próprio acesso de administrador." e o campo **Estado** não aparece.

## Excluir e restaurar

- **Excluir** é imediato. A mensagem é "Usuário excluído." e traz o botão **Desfazer**.
- A pessoa excluída vai para **Exibir › Excluídos**. Para trazê-la de volta, use **Restaurar**. A mensagem é: "Usuário restaurado."
- Você não consegue excluir a si mesmo: a opção nem aparece no seu usuário.

## Limite de usuários do plano

- **Quem conta no limite**: os usuários da lista **Ativos**, incluindo os bloqueados. Os excluídos não contam.
- **Ao atingir o limite**: o contador fica destacado e o botão **Adicionar usuário** fica desativado. Passando o mouse sobre o botão, aparece: "O plano permite até N usuários. Para adicionar mais, mude de plano em Plano e cobrança."

## Mensagens de erro e como resolver

- **"Limite de N usuários do plano atingido."**
  - Exclua um usuário que não usa mais a conta. Bloquear não libera vaga.
  - Ou mude de plano em **Plano e cobrança**.
- **"Você não pode remover seu próprio acesso de administrador."**
  - Peça a outro administrador para fazer a alteração.
- **"Você não pode excluir a si mesmo."**
  - Outro administrador precisa fazer a exclusão.
- **Erro no campo E-mail**
  - O e-mail já pertence a outro usuário. Use outro e-mail.
- **Erro no campo Senha**
  - A senha não atende ao mínimo de caracteres indicado abaixo do campo.

## Dúvidas comuns

- **"Adicionei a pessoa e ela não recebeu e-mail."** Não existe convite automático. Envie o e-mail de login e a senha por um canal seguro.
- **"A pessoa esqueceu a senha."** Em **Editar**, defina uma **Nova senha (opcional)** e passe a ela por um canal seguro.
- **"Bloquear ou excluir?"**
  - **Bloquear**: impede a entrada, mantém os envelopes da pessoa na conta e continua contando no limite.
  - **Excluir**: libera a vaga, e a pessoa pode ser restaurada depois.
- **"Mudei os lembretes e um envelope enviado não mudou."** Os padrões valem só para envelopes novos. Para ajustar um envelope específico, use **Lembretes e expiração** no próprio envelope.
- **"O celular aparece (não confirmado)."** A pessoa confirma o número pelo código no WhatsApp no primeiro acesso, ou depois de o número ser trocado.
