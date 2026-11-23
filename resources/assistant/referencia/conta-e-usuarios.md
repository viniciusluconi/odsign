# Dados da conta e usuários

## Onde fica e quem administra

- **Configurações** › **Dados da empresa**: altere o cadastro da empresa e os padrões de lembretes e validade dos envelopes novos.
- **Configurações** › **Usuários**: consulte a equipe, convide pessoas e gerencie o papel e o acesso de cada uma.

A gestão da conta cabe ao administrador. O campo **Papel** descreve as permissões de cada perfil:

| Papel | O que pode fazer |
|---|---|
| **Administrador** | **Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos.** |
| **Remetente** | **Envia envelopes e vê os que enviou e os que recebeu.** |
| **Visualizador** | **Acompanha e baixa os envelopes de toda a conta, sem enviar.** |

Nos avisos abaixo, os trechos entre colchetes representam dados que a tela preenche, como o e-mail da pessoa ou o limite do plano.

## Dados da empresa: cadastro e cobrança

No cartão **Empresa**, você encontra:

- **Nome**: nome da empresa. É obrigatório e aceita até 150 caracteres.
- **CPF ou CNPJ**: documento da empresa. É opcional e aceita até 20 caracteres.
- **E-mail de cobrança**: endereço opcional que recebe as cobranças do plano. Se preencher, informe um e-mail válido. Esse campo não altera o e-mail de login de um usuário.
- **Plano atual:** mostra o nome do plano ou **Sem plano**. Selecione **Ver plano e cobrança** para abrir **Plano e cobrança**.

## Padrões dos envelopes

As escolhas em **Padrões dos envelopes** valem para os **envelopes novos de toda a conta**, não para os que já existem. Para fazer uma exceção em um envelope, ajuste **Lembretes e expiração** no próprio envelope.

| Opção | Como configurar | Padrão quando a conta ainda não fez ajustes |
|---|---|---|
| **Lembretes automáticos** | Ligue para lembrar quem ainda não assinou. **Primeiro após (dias)** define quando enviar o primeiro lembrete; **Repetir a cada (dias)** define o intervalo entre os seguintes. Cada campo aceita de 1 a 60 dias inteiros. | Ligada; primeiro lembrete após 1 dia e repetição a cada 2 dias. |
| **Prazo de validade** | Ligue para definir um prazo de conclusão. **Expira após (dias)** aceita de 1 a 365 dias inteiros. **Avisar antes (dias)** aceita de 0 a 60 dias inteiros. **0 desliga o aviso.** Isso não desliga o prazo de validade. | Ligada; expiração após 120 dias e aviso 3 dias antes. |

Os campos de dias aparecem quando a opção está ligada ou quando há um erro de preenchimento neles. Se houver erro, corrija o campo indicado conforme os limites acima.

**Salvar** em qualquer um dos cartões grava **os dois cartões juntos**: tanto **Empresa** quanto **Padrões dos envelopes**. A confirmação é **Dados da empresa salvos.**

O aviso por e-mail de abertura do documento não é um lembrete de assinatura: ele fica em **Preferências de notificação** de cada remetente.

## Usuários: lista e limite do plano

- **Todos** lista, em ordem de nome, as pessoas da conta que não foram excluídas, inclusive as bloqueadas e as que ainda não entraram. Se não houver ninguém, aparecem **Nenhum usuário** e **Convide as pessoas da sua equipe que vão usar a conta.**
- **Lixeira** mostra os usuários excluídos e a quantidade nessa aba. Quando está vazia, aparecem **A lixeira está vazia** e **Os usuários excluídos ficam aqui e podem ser restaurados.**

Em **Todos**, o contador compara a quantidade de usuários com o limite do plano, quando houver. Sem limite definido, mostra apenas a quantidade. **Bloqueados e convidados que ainda não entraram ocupam vaga; usuários na lixeira não.**

Ao atingir o limite, **Convidar usuário** fica desabilitado em **Todos**. O aviso é **O plano permite até [limite] usuários. Para convidar mais, mude de plano em Plano e cobrança.** Para uma vaga, o texto é **O plano permite até 1 usuário. Para convidar mais, mude de plano em Plano e cobrança.** Se o limite já tiver sido atingido no momento do convite, aparece **Limite de [limite] usuários do plano atingido.** Consulte **Plano e cobrança** para mudar de plano; bloquear alguém não libera vaga.

## Como ler a lista

- **Nome**: mostra o avatar, o nome, o e-mail e, se cadastrado, o celular. **(você)** identifica seu próprio usuário; **(não confirmado)** ao lado do celular indica que o número ainda não foi confirmado.
- **Papel** e **Situação**: mostram a permissão e o estado do acesso. Em telas menores, essas informações podem aparecer abaixo do nome.
- **Último acesso**: em telas maiores, mostra a data do último acesso ou **Nunca entrou**.
- **Ações para [nome]**: abre as ações disponíveis para aquela pessoa.

| Situação | O que significa ou fazer |
|---|---|
| **Ativo** | O acesso não está bloqueado. Para saber se a pessoa já entrou, consulte **Último acesso**. |
| **Bloqueado** | A pessoa não pode entrar. Os envelopes dela continuam na conta. |
| **Convite enviado** | A pessoa ainda não entrou e o convite está válido. O detalhe informa **Enviado em [data e hora]. O link vale por [prazo] dias.** |
| **Convite vencido** | O detalhe informa **Enviado em [data e hora]. O link venceu: reenvie o convite pelo menu de ações.** Use **Reenviar convite**. |

## Convidar uma pessoa

1. Em **Usuários**, selecione **Convidar usuário**.
2. Preencha **Nome** (obrigatório, até 150 caracteres) e **E-mail** (obrigatório, válido, até 190 caracteres e ainda não cadastrado). **É o login da pessoa. O convite vai para este e-mail.** No convite, o endereço é registrado em minúsculas e sem espaços nas pontas.
3. Escolha o **Papel**. A seleção inicial é **Remetente**.
4. Selecione **Enviar convite**. O painel fecha e aparece **Convite enviado para [e-mail].** Para sair sem convidar, use **Cancelar**.

O convite não pede celular nem senha. A pessoa recebe por e-mail um link de uso único para criar a própria senha. A tela informa por quantos dias ele vale. Se a confirmação do celular for exigida, a pessoa a faz no primeiro acesso.

## Editar, bloquear ou desbloquear

Em **Ações para [nome]**, escolha **Editar** para abrir **Editar usuário**.

- **Nome** e **E-mail**: ambos são obrigatórios. O nome aceita até 150 caracteres. O e-mail é o login da pessoa; use um endereço válido que não esteja cadastrado para outro usuário.
- **Celular (WhatsApp)**: campo opcional, de até 30 caracteres. Informe um número de celular válido. A orientação é **A pessoa confirma o número com um código pelo WhatsApp.** Se alterar um número já cadastrado, aparece **Trocar o número pede uma nova confirmação pelo WhatsApp.**
- **Papel**: altera as permissões. Ao editar seu próprio usuário, o campo fica desabilitado com o aviso **Você não pode tirar o seu próprio acesso de administrador.**
- **Situação**: ao editar outra pessoa, escolha **Ativo** para permitir o acesso ou **Bloqueado** para impedi-lo. A tela esclarece: **Bloqueado não entra, mas os envelopes dele continuam na conta.**

Selecione **Salvar** para aplicar as mudanças. O painel fecha e aparece **Usuário atualizado.** Use **Cancelar** para fechar sem salvar as alterações nos campos. Se um campo apresentar erro, corrija o dado indicado e salve novamente.

Não é possível bloquear o próprio usuário nem retirar o próprio papel de administrador. Se aparecer **Você não pode remover seu próprio acesso de administrador.**, mantenha seu papel como **Administrador** e sua situação como **Ativo**.

## Reenviar convite ou ajudar com a senha

O administrador não define a senha de outra pessoa. A ação disponível em **Editar usuário** › **Senha** depende de a pessoa já ter entrado:

- **Nunca entrou:** use **Enviar convite** se ainda não houve envio, ou **Reenviar convite** se já houve. Para usuários não bloqueados que nunca entraram, essa ação também aparece no menu da linha. O link permite que a pessoa crie a própria senha. A confirmação do reenvio é **Convite reenviado para [e-mail].**
- **Já entrou:** use **Enviar link para criar nova senha**. A pessoa recebe o link por e-mail, com a validade indicada na tela. A senha atual continua valendo até que ela crie a nova. A confirmação é **Link para criar nova senha enviado para [e-mail].**
- **Está bloqueada:** o botão de envio não aparece. O aviso é **Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.** Altere **Situação** para **Ativo**, selecione **Salvar** e então faça o envio.
- **O link acabou de ser enviado:** se aparecer **Um link acabou de ser enviado para [e-mail]. Aguarde um minuto para enviar de novo.**, aguarde um minuto antes de repetir a ação.

## Excluir, desfazer e restaurar

- **Excluir**: no menu de outra pessoa, move o usuário para a **Lixeira**. Aparece **Usuário excluído.**, com a opção **Desfazer** para restaurá-lo.
- **Restaurar**: na **Lixeira**, abra o menu da pessoa e selecione **Restaurar**. O usuário volta para **Todos** e aparece **Usuário restaurado.**
- **Exclusão do próprio usuário**: **Excluir** não aparece na sua linha. O aviso **Você não pode excluir a si mesmo.** indica que essa ação só pode ser feita por outro administrador.
