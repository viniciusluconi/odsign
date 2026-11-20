# Dados da conta e usuários

## Onde fica e quem administra

- **Configurações** › **Dados da empresa**: altere o cadastro da empresa e os padrões dos envelopes novos. Essas configurações valem para toda a conta.
- **Configurações** › **Usuários**: consulte a equipe, envie convites e gerencie o papel e o acesso de cada pessoa.

O **Papel** define o que cada pessoa pode fazer:

| Papel | Permissões |
|---|---|
| **Administrador** | Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos. |
| **Remetente** | Envia envelopes e vê os que enviou e os que recebeu. |
| **Visualizador** | Acompanha e baixa os envelopes de toda a conta, sem enviar. |

## Dados da empresa: cadastro e plano

No cartão **Empresa**, confira ou altere:

| Campo | Como preencher |
|---|---|
| **Nome** | Nome da empresa. Obrigatório, com até 150 caracteres. |
| **CPF ou CNPJ** | Documento da empresa. Opcional, com até 20 caracteres. |
| **E-mail de cobrança** | Endereço que recebe as cobranças do plano. É opcional; se preenchido, deve ser um e-mail válido. Não é o login de um usuário. |

Em **Plano atual:** aparece o nome do plano ou **Sem plano**. Selecione **Ver plano e cobrança** para abrir **Plano e cobrança**.

## Dados da empresa: lembretes e expiração

O cartão **Padrões dos envelopes** vale para **envelopes novos**. Para mudar as opções de um envelope específico, use **Lembretes e expiração** no próprio envelope.

| Opção | O que configurar | Padrão quando a conta ainda não fez ajustes |
|---|---|---|
| **Lembretes automáticos** | Ative para lembrar quem ainda não assinou. **Primeiro após (dias)** define quando enviar o primeiro lembrete; **Repetir a cada (dias)** define o intervalo entre os seguintes. Cada campo aceita números inteiros de 1 a 60. | Ligado; primeiro lembrete após 1 dia e repetição a cada 2 dias. |
| **Prazo de validade** | Ative para definir um prazo de conclusão. **Expira após (dias)** aceita números inteiros de 1 a 365. **Avisar antes (dias)** aceita de 0 a 60. Para manter a expiração sem enviar o aviso, use 0: **0 desliga o aviso.** | Ligado; expiração após 120 dias e aviso 3 dias antes. |

- Os campos de prazo aparecem quando a opção está ligada ou quando há um erro neles. Se um prazo for sinalizado, corrija o valor conforme a faixa indicada, mesmo que a opção esteja desligada.
- **Salvar** em **qualquer um dos dois cartões** grava tanto o cadastro quanto os padrões dos envelopes. A confirmação é **Dados da empresa salvos.** Se não conseguir salvar, confira os campos sinalizados nos dois cartões.
- O e-mail que avisa sobre a abertura de um documento não é um lembrete de assinatura. Cada remetente ajusta esse aviso em **Preferências de notificação**. As configurações de API ficam em **Configurações** › **API**.

## Usuários: consultar a equipe

A aba **Todos** lista, em ordem de nome, os usuários que não foram excluídos, inclusive os bloqueados e os que ainda não entraram. A **Lixeira** lista os excluídos e permite restaurá-los.

- **Nome**: mostra avatar, nome, e-mail e celular, quando cadastrado. **(você)** identifica seu usuário; **(não confirmado)** ao lado do celular indica que o número ainda não foi confirmado.
- **Papel** e **Situação**: mostram o perfil e a condição da pessoa. Em telas menores, essas informações podem aparecer junto ao nome.
- **Último acesso**: mostra a data ou **Nunca entrou**. Essa coluna aparece em telas maiores.
- **Ações**: abre as opções disponíveis para aquela pessoa. Na **Lixeira**, a ação disponível é **Restaurar**.

Se não houver usuários na aba, aparecem **Nenhum usuário** e **Convide as pessoas da sua equipe que vão usar a conta.** Na **Lixeira**, o estado vazio é **A lixeira está vazia**, com o texto **Os usuários excluídos ficam aqui e podem ser restaurados.**

## Convidar uma pessoa

1. Em **Configurações** › **Usuários**, selecione **Convidar usuário**.
2. Preencha **Nome** (obrigatório, até 150 caracteres) e **E-mail** (obrigatório, válido, até 190 caracteres e ainda não usado por outro usuário). O e-mail será o login e o destino do convite.
3. Escolha o **Papel**. A opção inicial é **Remetente**. O convite não pede celular nem senha.
4. Selecione **Enviar convite**. O painel fecha e aparece **Convite enviado para [e-mail].** Para sair sem enviar, use **Cancelar**.

A pessoa recebe por e-mail um link de uso único para criar a própria senha. O prazo de validade em dias aparece no painel. Se a confirmação de celular for exigida, a pessoa a faz no primeiro acesso.

**Limite do plano.** Em **Todos**, o contador mostra quantos usuários ocupam as vagas e, quando há limite, quantos o plano permite. Sem limite definido, aparece apenas a quantidade de usuários. Na **Lixeira**, o contador se refere apenas aos excluídos.

- Usuários bloqueados e convidados que ainda não entraram **ocupam vaga**. Usuários na **Lixeira** não ocupam.
- Ao atingir o limite, **Convidar usuário** fica desabilitado em **Todos**. O aviso é **O plano permite até [limite] usuários. Para convidar mais, mude de plano em Plano e cobrança.** Para uma vaga, aparece **O plano permite até 1 usuário. Para convidar mais, mude de plano em Plano e cobrança.**
- Se não houver vaga no momento do envio, aparece **Limite de [limite] usuários do plano atingido.** Para convidar mais pessoas, mude de plano em **Plano e cobrança** ou exclua um usuário que não precisa mais estar na conta. Bloquear não libera vaga.

## Editar, bloquear ou desbloquear

Em **Todos**, abra **Ações** › **Editar**. No painel **Editar usuário**:

- **Nome** e **E-mail**: altere o nome ou o login. O nome é obrigatório e aceita até 150 caracteres; o e-mail deve ser válido e não pode pertencer a outro usuário.
- **Celular (WhatsApp)**: campo opcional, disponível na edição. Informe um celular válido, com até 30 caracteres. A orientação é **A pessoa confirma o número com um código pelo WhatsApp.** Ao trocar um número cadastrado, aparece **Trocar o número pede uma nova confirmação pelo WhatsApp.**
- **Papel**: escolha o perfil da pessoa. Ao editar seu próprio usuário, o campo fica desabilitado: **Você não pode tirar o seu próprio acesso de administrador.**
- **Situação**: para outro usuário, escolha **Ativo** ou **Bloqueado**. A orientação é **Bloqueado não entra, mas os envelopes dele continuam na conta.** Para desbloquear, escolha **Ativo** e salve.
- **Salvar** grava as alterações, fecha o painel e mostra **Usuário atualizado.** **Cancelar** fecha sem gravar as alterações do formulário.

Você não pode se bloquear nem retirar seu próprio papel de administrador. Se aparecer **Você não pode remover seu próprio acesso de administrador.**, mantenha seu usuário ativo e com o papel **Administrador**.

## Convite pendente, vencido ou nova senha

Na coluna **Situação**, **Bloqueado** indica que a pessoa não pode entrar. Para quem ainda não entrou, a lista pode mostrar **Convite enviado** ou **Convite vencido**. Sem indicação de bloqueio ou de convite, aparece **Ativo**; consulte **Último acesso** para saber se a pessoa já entrou.

| O que aparece | O que fazer |
|---|---|
| **Convite enviado** | A dica informa **Enviado em [data e hora]. O link vale por [prazo] dias.** Se a pessoa precisar de outro convite, use **Reenviar convite**. |
| **Convite vencido** | A dica informa **Enviado em [data e hora]. O link venceu: reenvie o convite pelo menu de ações.** Em **Ações**, selecione **Reenviar convite**. |
| **Nunca entrou**, sem convite anterior | Se o usuário estiver ativo, use **Enviar convite** em **Ações** ou em **Editar usuário** › **Senha**. |
| A pessoa já entrou e precisa trocar a senha | Em **Editar usuário** › **Senha**, use **Enviar link para criar nova senha**. Só a pessoa cria a senha, pelo link enviado ao e-mail dela. O painel informa a validade em dias; a senha atual continua valendo até que ela crie a nova. |

Ao enviar um convite para um usuário já cadastrado, a confirmação é **Convite reenviado para [e-mail].** Para quem já entrou, é **Link para criar nova senha enviado para [e-mail].**

- **Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.** — Edite a **Situação** para **Ativo**, selecione **Salvar** e então envie o link.
- **Um link acabou de ser enviado para [e-mail]. Aguarde um minuto para enviar de novo.** — Peça à pessoa para conferir o e-mail já enviado ou aguarde um minuto antes de repetir.

## Excluir, desfazer e restaurar

- Em **Todos**, use **Ações** › **Excluir** para mover outro usuário para a **Lixeira**. Aparece **Usuário excluído.**, com a opção **Desfazer** para restaurá-lo.
- Para recuperar um usuário pela lista, abra **Lixeira** › **Ações** › **Restaurar**. Ele volta a **Todos** e aparece **Usuário restaurado.**
- **Excluir** não aparece para o próprio usuário. O aviso **Você não pode excluir a si mesmo.** indica que essa ação só pode ser feita sobre outro usuário da conta.
