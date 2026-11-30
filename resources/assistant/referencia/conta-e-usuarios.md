# Dados da conta e usuários

Em **Configurações**, escolha a página conforme o que você quer fazer:

- **Dados da empresa**: altere o cadastro da conta e os padrões usados nos novos envelopes.
- **Usuários**: convide pessoas, acompanhe o primeiro acesso e gerencie o papel e a situação de cada usuário da conta.

Nos avisos abaixo, os trechos entre colchetes representam o que a tela preenche para você, como o e-mail da pessoa, o prazo do link ou o limite do plano.

## Dados da empresa

Em **Configurações** › **Dados da empresa**, o cartão **Empresa** reúne estes campos:

| Campo | Como usar |
|---|---|
| **Nome** | Nome da conta. É obrigatório e aceita até 150 caracteres. |
| **CPF ou CNPJ** | Documento da conta. É opcional e aceita até 20 caracteres. |
| **E-mail de cobrança** | Endereço que recebe as cobranças do plano. É opcional; se preencher, use um e-mail válido. Não é o campo de login dos usuários. |

Em **Plano atual:** aparece o nome do plano ou **Sem plano**. Selecione **Ver plano e cobrança** para consultar **Plano e cobrança**.

Os cartões **Empresa** e **Padrões dos envelopes** são salvos juntos. Ao clicar em **Salvar** em qualquer um deles, você grava as alterações dos dois. A confirmação é **Dados da empresa salvos.** Se um campo apresentar erro, corrija o valor indicado e clique em **Salvar** novamente.

## Padrões dos envelopes

As escolhas em **Padrões dos envelopes** valem para toda a conta, mas **só para envelopes novos**. Não alteram os já criados. Para usar uma regra diferente em um envelope específico, ajuste **Lembretes e expiração** nesse envelope.

| Opção | Campos e limites | Padrão quando a conta ainda não configurou a opção |
|---|---|---|
| **Lembretes automáticos** | Envia lembretes a quem ainda não assinou. **Primeiro após (dias)** define a espera até o primeiro lembrete; **Repetir a cada (dias)** define o intervalo entre lembretes. Ambos aceitam números inteiros de 1 a 60. | Ligada quando o recurso está disponível no plano. Primeiro lembrete após 1 dia e repetição a cada 2 dias. |
| **Prazo de validade** | **Expira após (dias)** define o prazo de conclusão, de 1 a 365 dias. **Avisar antes (dias)** define a antecedência do aviso, de 0 a 60 dias. Use números inteiros. | Ligada, com validade de 120 dias e aviso 3 dias antes. |

- Se o plano não incluir **Lembretes automáticos**, o recurso aparece bloqueado. Consulte **Ver plano e cobrança**.
- Para manter a expiração sem enviar o aviso, coloque `0` em **Avisar antes (dias)**. A ajuda do campo diz: **0 desliga o aviso.** Para que os novos envelopes não tenham prazo, desligue **Prazo de validade**.
- Os campos de dias aparecem quando a opção está ligada ou quando há erro em algum dos seus prazos. Se isso acontecer, ajuste o número ao intervalo indicado e selecione **Salvar**.
- O aviso de **abertura** de um documento não é um lembrete de assinatura: cada remetente o configura em **Preferências de notificação**. As configurações de integração ficam em **Configurações** › **API**, não em **Dados da empresa**.

## Usuários e permissões

O **Papel** define o que cada pessoa pode fazer:

| Papel | Permissões |
|---|---|
| **Administrador** | Cuida de toda a conta: usuários, plano e cobrança, API e envelopes de todos. É quem gerencia o cadastro da empresa e os acessos da equipe. |
| **Remetente** | Envia envelopes e vê os que enviou e os que recebeu. |
| **Visualizador** | Acompanha e baixa os envelopes de toda a conta, sem enviar. |

Em **Configurações** › **Usuários**, a aba **Todos** lista, em ordem de nome, quem está na conta, inclusive pessoas bloqueadas ou que ainda não entraram. A aba **Lixeira** mostra os excluídos.

- **Nome**: mostra avatar, nome, e-mail e celular, se cadastrado. **(você)** identifica sua própria linha; **(não confirmado)** ao lado do celular indica que o número ainda não foi confirmado.
- **Papel** e **Situação**: mostram a permissão e o estado do usuário. Em telas menores, essas informações podem aparecer abaixo do nome.
- **Último acesso**: em telas maiores, mostra a data do último acesso ou **Nunca entrou**.
- **Ações**: o menu **Ações para [nome]** reúne as opções disponíveis para aquela pessoa. Na **Lixeira**, a ação é **Restaurar**.

Se **Todos** estiver vazia, aparecem **Nenhum usuário** e **Convide as pessoas da sua equipe que vão usar a conta.** Na **Lixeira** vazia, aparecem **A lixeira está vazia** e **Os usuários excluídos ficam aqui e podem ser restaurados.**

## Convidar e conferir o limite do plano

1. Em **Usuários**, selecione **Convidar usuário**.
2. Preencha **Nome** (obrigatório, até 150 caracteres) e **E-mail** (obrigatório, válido, ainda não cadastrado e com até 190 caracteres). O endereço é o login e o destino do convite; no convite, é registrado em minúsculas e sem espaços nas pontas.
3. Escolha o **Papel**. O papel inicial sugerido é **Remetente**. Não é necessário informar celular nem definir senha para a pessoa.
4. Selecione **Enviar convite**. O painel fecha e aparece **Convite enviado para [e-mail].** A pessoa recebe um link de uso único para criar a própria senha. O prazo, em dias, é informado no painel. Se a confirmação de celular for exigida, a pessoa a faz no primeiro acesso. **Cancelar** fecha o painel sem enviar o convite.

O contador de **Todos** mostra quantos usuários ocupam vagas e, quando há limite, quantos o plano permite. **Bloqueados e convidados que ainda não entraram contam; excluídos não contam.** Na **Lixeira**, o contador mostra apenas quantos usuários estão nela.

- Com o limite atingido, **Convidar usuário** fica desabilitado em **Todos**. A dica é **O plano permite até [limite] usuários. Para convidar mais, mude de plano em Plano e cobrança.** Se o limite for um, a dica usa **1 usuário**.
- Se o convite for recusado por falta de vaga, o aviso é **Limite de [limite] usuários do plano atingido.** Confira a ocupação em **Todos** e, se precisar de mais vagas, acesse **Plano e cobrança**. Bloquear uma pessoa não libera vaga.

## Acompanhar convites e enviar links de senha

A **Situação** distingue o acesso da pessoa do andamento do convite:

| Situação | O que significa e o que fazer |
|---|---|
| **Convite enviado** | A pessoa ainda não entrou. A dica ao lado da situação informa **Enviado em [data e hora]. O link vale por [prazo] dias.** |
| **Convite vencido** | A dica informa **Enviado em [data e hora]. O link venceu: reenvie o convite pelo menu de ações.** Escolha **Reenviar convite**. |
| **Ativo** | O usuário não está bloqueado. Para saber se já entrou, consulte **Último acesso**. |
| **Bloqueado** | A pessoa não pode entrar nem receber link de convite ou senha. Os envelopes dela continuam na conta. |

**Quem nunca entrou:** para uma pessoa não bloqueada, use **Enviar convite** se nenhum convite foi enviado, ou **Reenviar convite** se já houve envio. A ação aparece no menu da pessoa e também em **Editar usuário** › **Senha**. Ao reenviar, a confirmação é **Convite reenviado para [e-mail].**

**Quem já entrou:** abra **Editar** e, em **Senha**, selecione **Enviar link para criar nova senha**. A confirmação é **Link para criar nova senha enviado para [e-mail].** Só a pessoa define a nova senha, pelo link recebido por e-mail, dentro do prazo mostrado. A senha atual continua válida até que ela crie a nova.

Se não conseguir enviar:

- **Um link acabou de ser enviado para [e-mail]. Aguarde um minuto para enviar de novo.** Oriente a pessoa a conferir o e-mail já enviado ou aguarde um minuto antes de tentar novamente.
- **Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.** Em **Editar usuário**, altere **Situação** para **Ativo**, clique em **Salvar** e depois envie o link.

## Editar ou bloquear um usuário

No menu da pessoa, selecione **Editar** para abrir **Editar usuário**.

- **Nome** e **E-mail**: altere o nome ou o endereço de login. O nome é obrigatório e aceita até 150 caracteres. O e-mail também é obrigatório, deve ser válido e não pode estar em uso por outro usuário.
- **Celular (WhatsApp)**: campo opcional, disponível na edição. Use um número válido, com até 30 caracteres. A orientação é **A pessoa confirma o número com um código pelo WhatsApp.** Ao mudar um número já cadastrado, aparece **Trocar o número pede uma nova confirmação pelo WhatsApp.**
- **Papel**: escolha a permissão desejada. Ao editar a si mesmo, o campo fica desabilitado com a orientação **Você não pode tirar o seu próprio acesso de administrador.**
- **Situação**: ao editar outra pessoa, escolha **Ativo** ou **Bloqueado**. A orientação é **Bloqueado não entra, mas os envelopes dele continuam na conta.** Para devolver o acesso, escolha **Ativo**.
- **Salvar** aplica as alterações, fecha o painel e exibe **Usuário atualizado.** **Cancelar** fecha sem salvar as alterações do formulário. Se houver erro em um campo, corrija o dado indicado e tente salvar novamente.

Você não pode bloquear a si mesmo nem retirar seu próprio papel de administrador. Se aparecer **Você não pode remover seu próprio acesso de administrador.**, mantenha seu papel como **Administrador** e sua situação como **Ativo**.

## Excluir, desfazer ou restaurar

- **Excluir**: no menu de outro usuário, move a pessoa de **Todos** para a **Lixeira**. A confirmação é **Usuário excluído.** A pessoa deixa de contar no limite do plano.
- **Desfazer**: na confirmação da exclusão, restaura o usuário. Se o aviso não estiver mais visível, abra **Lixeira** e escolha **Restaurar** no menu da pessoa. Ela volta para **Todos** e aparece **Usuário restaurado.**
- A opção **Excluir** não aparece na sua própria linha. O aviso **Você não pode excluir a si mesmo.** indica que a exclusão só pode ser feita para outro usuário.
