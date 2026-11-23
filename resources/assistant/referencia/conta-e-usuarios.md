# Dados da conta e usuários

## Onde fica e quem pode gerenciar

- **Configurações** › **Dados da empresa**: cadastro da empresa, plano atual e padrões dos envelopes novos. As alterações valem para toda a conta.
- **Configurações** › **Usuários**: equipe da conta, papéis de acesso, convites e usuários excluídos.

O **Papel** define o que cada pessoa pode fazer:

| Papel | Permissão |
|---|---|
| **Administrador** | **Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos.** |
| **Remetente** | **Envia envelopes e vê os que enviou e os que recebeu.** |
| **Visualizador** | **Acompanha e baixa os envelopes de toda a conta, sem enviar.** |

## Dados da empresa

No cartão **Empresa**, você encontra:

- **Nome**: nome da empresa. É obrigatório e aceita até 150 caracteres.
- **CPF ou CNPJ**: documento da empresa. É opcional e aceita até 20 caracteres.
- **E-mail de cobrança**: endereço opcional que recebe as cobranças do plano. Se preencher, use um e-mail válido. Alterar esse campo não altera o e-mail de login dos usuários.
- **Plano atual:** mostra o nome do plano ou **Sem plano**. Selecione **Ver plano e cobrança** para abrir **Plano e cobrança**.

Há um botão **Salvar** em **Empresa** e outro em **Padrões dos envelopes**. **Qualquer um dos dois salva as alterações dos dois cartões de uma só vez.** A confirmação é **Dados da empresa salvos.** Se algum campo apresentar erro, corrija o campo indicado e selecione **Salvar** novamente.

## Padrões dos envelopes

Os ajustes em **Padrões dos envelopes** valem para envelopes novos, não alteram os já existentes. Para mudar a configuração de um envelope específico, use **Lembretes e expiração** nele.

| Opção | Como configurar | Padrão quando a conta ainda não tem ajuste próprio |
|---|---|---|
| **Lembretes automáticos** | Envia lembretes a quem ainda não assinou. Em **Primeiro após (dias)**, defina a espera até o primeiro lembrete. Em **Repetir a cada (dias)**, defina o intervalo entre os seguintes. Cada campo aceita um número inteiro de 1 a 60. | Ligado, quando disponível no plano. Primeiro lembrete após 1 dia; repetição a cada 2 dias. |
| **Prazo de validade** | Em **Expira após (dias)**, defina o prazo de conclusão: de 1 a 365 dias inteiros. Em **Avisar antes (dias)**, escolha a antecedência do aviso: de 0 a 60 dias inteiros. **0 desliga o aviso.** Isso não desliga o prazo de validade. | Ligado. Expiração após 120 dias e aviso 3 dias antes. |

- Se o plano não incluir **Lembretes automáticos**, a opção aparece bloqueada.
- Os campos de dias aparecem quando a opção está ligada. Também podem aparecer com a opção desligada se houver um valor a corrigir. Ajuste-o ao intervalo indicado e selecione **Salvar**.
- O aviso de abertura do documento não é um desses padrões. Ele fica em **Preferências de notificação**, por remetente.

## Usuários: lista, situação e limite do plano

Em **Todos**, aparecem os usuários não excluídos, em ordem de nome. O contador mostra quantos usuários há e, se houver limite, quantos o plano permite. **Quem está bloqueado ou ainda não aceitou o convite ocupa uma vaga; quem está na Lixeira não ocupa.** A aba **Lixeira** mostra os usuários excluídos e tem seu próprio contador.

- **Nome**: mostra avatar, nome, e-mail e, se cadastrado, celular. **(você)** identifica seu cadastro; **(não confirmado)** se refere ao celular, não ao e-mail.
- **Papel** e **Situação**: mostram a permissão e o estado do usuário. Em telas menores, essas informações podem aparecer abaixo do nome.
- **Último acesso**: mostra a data do último acesso ou **Nunca entrou**. Essa coluna aparece em telas maiores.
- **Ações**: o menu de cada pessoa oferece as ações disponíveis para ela.

Na coluna **Situação**, você pode encontrar:

| Situação | O que significa ou fazer |
|---|---|
| **Ativo** | O usuário não está bloqueado. Para saber se já entrou, consulte **Último acesso**. |
| **Convite enviado** | A pessoa ainda não entrou e o convite está válido. A dica informa **Enviado em [data e hora]. O link vale por [dias] dias.** |
| **Convite vencido** | A pessoa ainda não entrou e o link expirou. A dica informa **Enviado em [data e hora]. O link venceu: reenvie o convite pelo menu de ações.** Use **Reenviar convite**. |
| **Bloqueado** | A pessoa não pode entrar nem receber o link de senha. Os envelopes dela continuam na conta. |

Os trechos entre colchetes nas mensagens representam os dados que a tela preenche, como data, prazo, limite ou e-mail.

Se a lista estiver vazia, **Todos** mostra **Nenhum usuário** e **Convide as pessoas da sua equipe que vão usar a conta.** Na **Lixeira**, aparecem **A lixeira está vazia** e **Os usuários excluídos ficam aqui e podem ser restaurados.**

## Convidar usuário

1. Em **Configurações** › **Usuários**, selecione **Convidar usuário**.
2. Preencha **Nome** (obrigatório, até 150 caracteres) e **E-mail** (obrigatório, válido, até 190 caracteres e não usado por outro usuário). A ajuda esclarece: **É o login da pessoa. O convite vai para este e-mail.**
3. Confira **Papel**. A seleção inicial é **Remetente**; escolha outro papel se a pessoa precisar de permissões diferentes.
4. Selecione **Enviar convite**. O painel fecha e aparece **Convite enviado para [e-mail].** Para sair sem convidar, use **Cancelar**.

O convite vai por e-mail com um link de uso único para a pessoa criar a própria senha. O prazo em dias aparece no painel. O administrador não define a senha e não precisa informar o celular no convite. Se a confirmação do celular for exigida, a pessoa a faz no primeiro acesso.

**Se não houver vaga:** em **Todos**, o botão **Convidar usuário** fica desabilitado. A dica é **O plano permite até [limite] usuários. Para convidar mais, mude de plano em Plano e cobrança.** Para uma vaga, o texto usa **1 usuário**. Se o limite for atingido ao enviar, aparece **Limite de [limite] usuários do plano atingido.** Confira a lista em **Todos** e, se precisar manter a equipe e ampliar o limite, acesse **Plano e cobrança**. Bloquear uma pessoa não libera vaga.

## Editar ou bloquear um usuário

No menu **Ações** da pessoa, selecione **Editar** para abrir **Editar usuário**.

- **Nome** e **E-mail**: são obrigatórios. O nome aceita até 150 caracteres. O e-mail é o login da pessoa e deve ser válido e não estar em uso por outro usuário.
- **Celular (WhatsApp)**: é opcional. Informe um número válido, de até 30 caracteres. A orientação é **A pessoa confirma o número com um código pelo WhatsApp.** Ao alterar um número cadastrado, aparece **Trocar o número pede uma nova confirmação pelo WhatsApp.**
- **Papel**: altera as permissões da pessoa. No seu próprio cadastro, o campo fica desabilitado com a orientação **Você não pode tirar o seu próprio acesso de administrador.**
- **Situação**: ao editar outra pessoa, escolha **Ativo** ou **Bloqueado**. A orientação é **Bloqueado não entra, mas os envelopes dele continuam na conta.** Para desbloquear, volte a selecionar **Ativo**.
- **Salvar**: grava as alterações, fecha o painel e mostra **Usuário atualizado.** **Cancelar** fecha o painel sem gravar as alterações dos campos.

Você não pode bloquear a si mesmo nem retirar seu próprio papel de administrador. Se aparecer **Você não pode remover seu próprio acesso de administrador.**, mantenha seu cadastro como **Administrador** e **Ativo**.

## Reenviar convite ou ajudar com a senha

A ação depende de a pessoa **já ter entrado** e de **estar ativa**:

- **Nunca entrou:** no menu **Ações** ou em **Editar usuário** › **Senha**, use **Enviar convite** se ainda não houve envio, ou **Reenviar convite** se já houve. A orientação é **A pessoa ainda não entrou. O convite leva o link para ela criar a própria senha (vale por [dias] dias).** No reenvio, a confirmação é **Convite reenviado para [e-mail].**
- **Já entrou:** abra **Editar usuário** › **Senha** e selecione **Enviar link para criar nova senha**. A orientação é **Só a pessoa conhece a senha. Ela recebe por e-mail um link para criar uma nova (vale por [dias] dias); a atual continua valendo até lá.** A confirmação é **Link para criar nova senha enviado para [e-mail].**
- **Está bloqueada:** o botão de envio não aparece. A mensagem é **Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.** Em **Situação**, escolha **Ativo**, selecione **Salvar** e então envie o link.
- **Um link foi enviado há pouco:** se aparecer **Um link acabou de ser enviado para [e-mail]. Aguarde um minuto para enviar de novo.**, aguarde o intervalo indicado antes de repetir o envio.

## Excluir, desfazer ou restaurar

- **Excluir**: no menu **Ações** de outro usuário, move a pessoa para a **Lixeira**. Aparece **Usuário excluído.**, com a opção **Desfazer** para trazê-la de volta.
- **Restaurar**: se o aviso de exclusão não estiver mais visível, abra **Lixeira**, localize a pessoa e selecione **Restaurar** no menu dela. O usuário volta para **Todos** e aparece **Usuário restaurado.**
- **Excluir** não aparece no seu próprio cadastro. A mensagem **Você não pode excluir a si mesmo.** indica que essa ação só pode ser feita para outro usuário.
