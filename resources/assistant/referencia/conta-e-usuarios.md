# Dados da conta e usuários

## Para que serve

- **Dados da empresa**: guarda os dados cadastrais da conta e os padrões que os envelopes novos recebem. Esses padrões são os lembretes automáticos e o prazo de validade, e valem para toda a conta.
- **Usuários**: mostra quem usa a conta. Ali você convida pessoas, define o papel de cada uma, bloqueia, exclui, restaura e envia o link para a pessoa criar a própria senha.

## Onde fica

- **Configurações › Dados da empresa**
- **Configurações › Usuários**

## Dados da empresa

A descrição no topo da página diz: "Os dados da empresa e os padrões dos envelopes novos valem para toda a conta."

### Cartão "Empresa"

- **Nome**: obrigatório, até 150 caracteres.
- **CPF ou CNPJ**: opcional, até 20 caracteres.
- **E-mail de cobrança**: opcional. Precisa ser um e-mail válido. A ajuda do campo diz "Recebe as cobranças do plano."
- **Plano atual**: mostra o nome do plano da conta. Se a conta não tiver plano, aparece **Sem plano**.
- **Ver plano e cobrança**: leva para a página do plano e da cobrança.

### Cartão "Padrões dos envelopes"

O cartão avisa: "Valem para os envelopes novos. Em cada envelope, dá para mudar em Lembretes e expiração."

**Lembretes automáticos** (chave liga/desliga): "Os envelopes novos saem com lembretes para quem ainda não assinou." Com a chave ligada, aparecem dois campos:
- **Primeiro após (dias)**: de 1 a 60.
- **Repetir a cada (dias)**: de 1 a 60.

**Prazo de validade** (chave liga/desliga): "Os envelopes novos têm prazo para serem concluídos." Com a chave ligada, aparecem dois campos:
- **Expira após (dias)**: de 1 a 365.
- **Avisar antes (dias)**: de 0 a 60. A ajuda diz "0 desliga o aviso."

Se a conta nunca alterou esses padrões, eles vêm assim:
- lembretes ligados, o primeiro após 1 dia, repetindo a cada 2 dias;
- validade ligada, expirando após 120 dias, com aviso 3 dias antes.

### Salvar

- Clique em **Salvar** para gravar. Se der certo, aparece "Dados da empresa salvos."
- Se algum campo estiver fora das regras, a mensagem aparece embaixo do próprio campo. Corrija o valor e salve de novo.
- Os dias de uma opção desligada ficam escondidos. Se houver erro neles, eles reaparecem para você corrigir.
- A mudança vale só para os envelopes criados depois. Os envelopes que já existem não mudam.

## Usuários

### O que aparece na tela

- **Convidar usuário**: o botão fica no topo da página.
- **Exibir**: filtro com as opções **Ativos** e **Lixeira**.
- **Contador**: mostra, por exemplo, "3 de 5 usuários do plano" quando o plano tem limite, ou "3 usuários" quando não tem. Na Lixeira, mostra "2 usuários na lixeira". Quando a conta chega ao limite, o contador fica destacado.
- **Tabela** com as colunas:
  - **Nome**: inclui a foto, o e-mail e o celular. O celular ainda não confirmado aparece com "(não confirmado)", e o seu próprio nome aparece com "(você)".
  - **Papel**
  - **Situação**
  - **Último acesso**: mostra a data ou "Nunca entrou".
- No celular, algumas colunas ficam escondidas. O papel e a situação aparecem embaixo do nome.
- Quando a lista está vazia:
  - em Ativos, aparece "Nenhum usuário — Convide as pessoas da sua equipe que vão usar a conta.";
  - na Lixeira, aparece "A lixeira está vazia — Os usuários excluídos ficam aqui e podem ser restaurados."

### Situação de cada usuário

| Situação | O que significa |
|---|---|
| **Ativo** | A pessoa pode entrar na conta. |
| **Convite enviado** | A pessoa ainda não entrou. Passando o mouse, aparece a data do envio e quantos dias o link vale. |
| **Convite vencido** | O link do convite venceu. A dica diz: "O link venceu: reenvie o convite pelo menu de ações." |
| **Bloqueado** | A pessoa não entra, mas os envelopes dela continuam na conta. |

### Papéis

- **Administrador**: "Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos."
- **Remetente**: "Envia envelopes e vê os que enviou e os que recebeu."
- **Visualizador**: "Acompanha e baixa os envelopes de toda a conta, sem enviar."

A tabela completa de permissões está em **Usuários e permissões**, na central de ajuda.

### Menu de ações (três pontinhos em cada linha)

Na lista **Ativos**:
- **Editar**
- **Enviar convite** ou **Reenviar convite**: só aparece para quem nunca entrou e não está bloqueado.
- **Excluir**: não aparece na sua própria linha.

Na **Lixeira**:
- **Restaurar**

## Convidar usuário

1. Clique em **Convidar usuário**.
2. Preencha os campos:
   - **Nome**: obrigatório, até 150 caracteres.
   - **E-mail**: obrigatório. A ajuda diz "É o login da pessoa. O convite vai para este e-mail." Espaços são removidos e as letras viram minúsculas.
   - **Papel**: já vem como Remetente. Ao escolher, aparece a descrição do papel.
3. Clique em **Enviar convite**. **Cancelar** fecha sem salvar.

O que acontece depois:
- Aparece "Convite enviado para (e-mail)."
- A pessoa recebe por e-mail um link para criar a própria senha. O link vale pelo número de dias informado na tela e pode ser usado uma vez só.
- Ninguém define a senha de outra pessoa.
- Se a plataforma exigir, a pessoa confirma o celular no primeiro acesso.

### Limite do plano

- Quando a conta chega ao limite de usuários do plano, o botão **Convidar usuário** fica desativado. A dica diz: "O plano permite até (limite) usuários. Para convidar mais, mude de plano em Plano e cobrança."
- Se o limite for atingido durante o envio, aparece "Limite de (limite) usuários do plano atingido."
- Usuários bloqueados contam no limite. Usuários na Lixeira não contam.
- Para resolver: exclua quem não usa mais a conta ou mude de plano em **Plano e cobrança**.

### Erros comuns ao convidar

- **E-mail já em uso**: a mensagem aparece embaixo do campo **E-mail**. Isso acontece quando o e-mail já está cadastrado no ODSign, inclusive se a pessoa estiver na Lixeira. Nesse caso, use **Restaurar** na Lixeira ou convide com outro e-mail.
- **E-mail inválido ou nome em branco**: a mensagem aparece no campo. Corrija e envie de novo.

## Editar usuário

Em **Editar**, aparecem estes campos:

- **Nome**: obrigatório.
- **E-mail**: obrigatório. A ajuda diz "É o login da pessoa."
- **Celular (WhatsApp)**: a ajuda diz "A pessoa confirma o número com um código pelo WhatsApp." Se você trocar um número que já existia, a ajuda muda para "Trocar o número pede uma nova confirmação pelo WhatsApp."
- **Papel**: na sua própria conta, o campo fica travado com o aviso "Você não pode tirar o seu próprio acesso de administrador."
- **Situação**: **Ativo** ou **Bloqueado**. A ajuda diz "Bloqueado não entra, mas os envelopes dele continuam na conta." Esse campo não aparece quando você edita a si mesmo.
- **Senha**: a explicação muda conforme o caso:
  - Para quem ainda não entrou: "A pessoa ainda não entrou. O convite leva o link para ela criar a própria senha (vale por X dias)." O botão é **Enviar convite** ou **Reenviar convite**.
  - Para quem já entrou: "Só a pessoa conhece a senha. Ela recebe por e-mail um link para criar uma nova (vale por X dias); a atual continua valendo até lá." O botão é **Enviar link para criar nova senha**.
  - Para usuário bloqueado: "Usuário bloqueado não recebe o link. Desbloqueie antes de enviar." Nesse caso, o botão não aparece.

Clique em **Salvar** para gravar. Se der certo, aparece "Usuário atualizado."

Se você tentar deixar de ser administrador ou se bloquear, aparece "Você não pode remover seu próprio acesso de administrador." Para mudar o seu papel, outro administrador precisa fazer isso.

### Mensagens do envio de link ou convite

- "Convite reenviado para (e-mail)." ou "Link para criar nova senha enviado para (e-mail).": o envio deu certo.
- "Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.": mude a **Situação** para **Ativo**, salve e envie de novo.
- "Um link acabou de ser enviado para (e-mail). Aguarde um minuto para enviar de novo.": espere um minuto e tente outra vez.

## Excluir e restaurar

- **Excluir**: o usuário vai para a **Lixeira**. Aparece "Usuário excluído." com a opção **Desfazer**.
- Você não pode excluir a si mesmo. Se tentar, aparece "Você não pode excluir a si mesmo."
- **Restaurar**: em **Exibir › Lixeira**, use o menu da linha. Aparece "Usuário restaurado."

## Dúvidas comuns

- **"A pessoa não recebeu o convite."** Confira o e-mail em **Editar** e use **Reenviar convite**. Se a situação estiver como **Convite vencido**, reenvie também.
- **"Posso definir a senha de alguém?"** Não. Envie o link para a pessoa criar uma nova senha. A senha atual continua valendo até ela criar a nova.
- **"Bloquear apaga os envelopes?"** Não. A pessoa só deixa de entrar.
- **"Mudei os lembretes e um envelope antigo não mudou."** Os padrões valem só para os envelopes novos. Para ajustar um envelope específico, use **Lembretes e expiração** no próprio envelope.
- **"Onde ficam os tokens da API?"** Em **Configurações › API**.
- **"Onde ligo o e-mail de quando o documento é aberto?"** Nas **Preferências de notificação** de cada remetente.
