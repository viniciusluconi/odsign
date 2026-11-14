# Entrar, criar conta, recuperar a senha e confirmar o celular

## Para que serve

Estas telas dão acesso ao ODSign. Nelas o cliente pode:
- entrar com e-mail e senha, com a conta Google ou com um código por SMS;
- criar uma conta grátis em 3 etapas;
- recuperar a senha por e-mail, WhatsApp ou SMS;
- confirmar o celular, quando a plataforma exige, ou trocar o número cadastrado.

As regras valem igualmente para os perfis **administrador**, **remetente** e **visualizador**.

## Tela "Entrar"

Subtítulo: "Use seu e-mail e senha para acessar."

- **E-mail** e **Senha**: os dados de acesso.
- **Manter conectado**: já vem marcado. Mantém a pessoa conectada no aparelho.
- **Esqueci minha senha**: abre a recuperação de senha.
- **Entrar**: confere os dados e abre o app.
- **Continuar com o Google**: aparece quando o recurso está disponível.
- **Receber código por SMS**: aparece quando o recurso está disponível. Envia o código para o e-mail digitado no campo **E-mail**, por isso o e-mail precisa ser preenchido antes.
- "Não tem uma conta? **Experimente grátis**": aparece quando o cadastro público está aberto e leva à criação de conta.

No login aberto pelo app de celular não aparecem o **Experimente grátis** nem o **Continuar com o Google**.

### Avisos e erros ao entrar

| Mensagem | O que significa / como resolver |
|---|---|
| **E-mail ou senha incorretos.** | Confira os dados. Se não lembrar a senha, use **Esqueci minha senha**. |
| **Conta suspensa. Fale com o suporte.** | A conta está suspensa. É preciso falar com o suporte. |
| **Usuário bloqueado.** | O acesso deste usuário foi bloqueado. Peça ao administrador da conta para verificar. |
| **A conta está suspensa até contratar um plano. Peça ao administrador da conta para contratar um plano.** | Só o administrador consegue entrar, para contratar um plano. Os demais usuários aguardam a contratação. |
| **Sua tentativa de entrar expirou. Entre de novo.** | A entrada demorou demais. Basta entrar novamente. |

## Entrar com código por SMS

Requisitos:
- a conta precisa ter um celular já confirmado;
- o recurso precisa estar liberado para a conta.

Como funciona:
1. Digite o e-mail na tela **Entrar** e toque em **Receber código por SMS**.
2. Abre a tela "Digite o código", com o aviso: "Se **(e-mail)** estiver cadastrado com um celular confirmado, enviamos um código por SMS. Ele vale por (X) minutos."
3. Preencha **Código de 6 dígitos**. O campo aceita só números, e o botão **Entrar** só fica ativo com os 6 dígitos.
4. A escolha de **Manter conectado** feita na tela anterior é mantida.

Outras opções da tela:
- **Reenviar código**: fica bloqueado por alguns segundos e mostra "Reenviar em N s".
- **Entrar com a senha**: volta ao login com o e-mail já preenchido.

Erros:
- **Código incorreto ou expirado. Confira o código ou peça um novo.**: confira o código digitado ou toque em **Reenviar código**.
- **Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora ou entre com a senha.**: aguarde uma hora ou entre com a senha.

Por segurança, a mensagem é sempre a mesma, exista ou não a conta. Se o SMS não chegar, é provável que o e-mail não tenha celular confirmado ou que o recurso não esteja liberado. Nesse caso, entre com a senha.

## Continuar com o Google

Ao tocar em **Continuar com o Google**, a pessoa escolhe a conta Google. Depois disso, uma de três coisas acontece:
- **Entra direto**, se o Google já estiver ligado à conta ODSign.
- **Pede uma confirmação única** (veja abaixo), na primeira vez em que o Google é usado numa conta que já existe.
- **Segue para o cadastro**, com o e-mail do Google, quando for o caso.

Erros possíveis:
- **Entrar com o Google não está disponível no momento.**
- **A conexão com o Google expirou. Tente de novo.**
- **Entrada com o Google cancelada.**: a pessoa recusou o acesso na tela do Google.
- **O Google não confirmou a entrada. Tente de novo.**

Em todos os casos, tente de novo ou entre com e-mail e senha.

### Tela "Confirme que é você" (primeira vez com o Google)

Subtítulo: "Primeira entrada com o Google nesta conta." O aviso explica que, para ligar a conta Google à conta ODSign, é preciso confirmar uma vez.

Formas de confirmar:
- **Com a senha**: preencha **Senha atual** e toque em **Confirmar e entrar**.
- **Com um código por SMS**: aparece **Receber código por SMS em (número parcialmente oculto)** quando a conta tem celular confirmado. Depois de pedir o código:
  - preencha **Código de 6 dígitos** e toque em **Confirmar com o código**;
  - use **Reenviar código** se precisar de um novo.

**Voltar para o login** cancela a ligação com o Google.

Depois de confirmar, o Google fica ligado à conta e, nas próximas vezes, a entrada é direta.

Erros:
- **Senha incorreta.**: digite a senha atual correta ou use o código por SMS, se disponível.
- **A confirmação expirou. Entre de novo com o Google.**: a confirmação precisa ser feita em até 10 minutos. Comece de novo pelo **Continuar com o Google**.
- **O código por SMS não está disponível para esta conta. Use a senha.**

## Recuperar a senha

Caminho: tela **Entrar** › **Esqueci minha senha**. Tela "Recuperar senha".

1. Preencha **E-mail**.
2. Escolha como receber:
   - **Enviar link por e-mail**: aparece a mensagem "Se o e-mail estiver cadastrado, você receberá um link para criar uma nova senha."
   - **Receber código pelo WhatsApp** ou **Receber código por SMS**: aparecem quando estão disponíveis e só ficam ativos com o e-mail preenchido. Funcionam apenas se a conta tiver celular confirmado.

**Voltar para o login** retorna à tela de entrada.

### Tela do código

Título "Digite o código". O aviso informa o canal usado e o prazo de validade.

- Preencha **Código de 6 dígitos** e toque em **Continuar**.
- **Reenviar código**: pede um novo código, após a contagem "Reenviar em N s".
- **Receber o link por e-mail**: volta à recuperação para usar o e-mail.

Erro: **Código incorreto ou expirado. Confira o código ou peça um novo.**

### Tela "Criar nova senha"

Abre pelo link do e-mail ou depois do código certo.

- **E-mail**: o e-mail da conta.
- **Nova senha**: deve ter o mínimo de caracteres indicado na tela.
- **Confirmar senha**: precisa ser igual à nova senha.
- **Salvar senha**: só fica ativo quando as senhas estão válidas e iguais.

Resultados:
- Sucesso: volta ao login com **Senha alterada. Entre com a nova senha.** Outros aparelhos em que a pessoa usou **Manter conectado** podem pedir para entrar de novo.
- Erro **Link inválido ou expirado. Solicite outro.**: peça um novo link ou código em **Esqueci minha senha**.

Como as respostas são sempre iguais, não chegar nada geralmente indica um e-mail digitado errado ou, no caso do código, uma conta sem celular confirmado.

## Criar conta ("Experimente grátis")

Pode ser aberto pelo link **Experimente grátis** no login ou pelo site. Tem 3 etapas, e a conta só é criada depois do código certo na etapa 3.

### Etapa 1: e-mail

Título "Experimente o ODSign gratuitamente" e a frase "Sem exigência de cartão de crédito".

- **E-mail**: o e-mail da nova conta.
- Caixa **Quero receber dicas, novidades e ofertas do ODSign por e-mail e WhatsApp. Posso cancelar quando quiser.**: vem desmarcada e é opcional.
- Texto de aceite: ao tocar em **Começar agora**, a pessoa concorda com os **Termos de Uso** e a **Política de Privacidade** (com links, quando configurados).
- **Começar agora**: avança para a etapa 2.
- **Continuar com o Google**: cadastra usando a conta Google.
- Abaixo, uma linha resume o plano inicial, por exemplo: "Plano (nome) grátis: (N) envelope(s) por mês, (N) usuário(s)." Também pode indicar "grátis por (N) dias" ou "envelopes ilimitados".
- No topo, "Já tem uma conta? **Entrar**".

Situações especiais na etapa 1:
- **Plano escolhido no site**: aparece o aviso "Você escolheu o plano (nome) (mensal/anual, preço). Crie sua conta e conclua a contratação em seguida."
- **Cadastro fechado**: aparece **O cadastro está indisponível no momento. Tente de novo mais tarde ou fale com o suporte.**
- **E-mail que já tem conta**: aparece "Bem-vindo(a) de volta!", com as opções **Continuar para o login**, **Esqueci minha senha** e **Usar um endereço de e-mail diferente**.
- **Cadastro pelo Google**: o e-mail fica travado, com a nota "Confirmado pelo Google. Você vai entrar com a sua conta Google."

### Etapa 2 (2 / 3): "Vamos começar!"

- **Nome** e **Sobrenome**: obrigatórios.
- **Celular**: obrigatório. Deve ser um celular brasileiro com DDD, que receba SMS. O código de confirmação chega por SMS, e as mensagens da conta chegam pelo WhatsApp.
- **Empresa (opcional)**: vira o nome da conta. Se ficar vazio, é usado o nome da pessoa.
- **Crie uma senha**: tem um mínimo de caracteres indicado na tela. Não aparece no cadastro pelo Google.
- **Próximo**: envia o código por SMS e passa para a etapa 3.
- Abaixo, aparece "E-mail da conta: (e-mail)", com "(entra com o Google)" quando for o caso.

Erros da etapa 2:
- **Informe o nome.** / **Informe o sobrenome.** / **Informe o celular com DDD.**: preencha o campo indicado.
- **Informe um celular brasileiro com DDD (11 dígitos), que recebe SMS.**: números fixos ou estrangeiros não são aceitos no cadastro.
- **Este celular já está confirmado em outra conta. Entre com ela ou use outro número.**
- **Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.**
- **Muitos códigos pedidos para este celular. Tente de novo amanhã ou use outro número.**
- **O cadastro está indisponível no momento. Tente mais tarde.**

### Etapa 3 (3 / 3): "Confirme seu celular"

A tela mostra o número parcialmente oculto para onde o código de 6 dígitos foi enviado por SMS.

- Preencha **Código de 6 dígitos**. A tela informa a validade do código.
- **Confirmar e entrar**: cria a conta e abre o app.
- **Reenviar código**: pede um novo código, após a contagem.
- **Alterar celular**: volta à etapa 2. Ao trocar o número, o código anterior deixa de valer.
- **Usar um endereço de e-mail diferente**: aparece nas etapas 2 e 3 e descarta o cadastro em andamento.

Erros possíveis na etapa 3:
- **Este e-mail já tem uma conta. Entre com ele ou recupere a senha.**
- **Este celular já está confirmado em outra conta. Entre com ela ou use outro número.**
- **O cadastro está indisponível no momento. Tente mais tarde.**

### Depois de criar a conta

- A conta é criada no plano do cadastro e a pessoa vira **administrador** dela.
- Aparece "Conta criada e celular confirmado. Boas-vindas ao ODSign!". Quando houver dias grátis, a mensagem acrescenta "Seu plano (nome) é grátis até (data)."
- Se um plano pago foi escolhido no site, a pessoa vai para **Plano e cobrança** com ele selecionado e a mensagem "Agora é só concluir a contratação do plano escolhido."
- Uma mensagem de boas-vindas é enviada pelo WhatsApp.
- Quem se cadastrou pelo Google não tem senha própria, mas pode criar uma em **Esqueci minha senha**.
- Cadastros não concluídos são apagados depois de 7 dias.

## Confirmar ou trocar o celular

Esta tela aparece em dois casos:
- **Confirmação no acesso**: quando a plataforma exige o celular confirmado antes de liberar o app. Título "Confirme seu celular".
- **Troca de número**: em **Meu perfil**. Título "Alterar celular", com o número atual e o aviso de que o novo número só vale depois do código.

Como funciona:
1. Escolha o canal, WhatsApp ou SMS, quando houver mais de uma opção.
2. Preencha **Celular** (ou **Novo celular**). A dica diz: "Com DDD. Fora do Brasil, comece com + e o código do país."
3. Toque em **Enviar código pelo WhatsApp** ou **Enviar código por SMS**.
4. Preencha **Código de 6 dígitos** e toque em **Confirmar**. O número só é gravado depois do código certo.

Outras opções:
- **Reenviar código**: pede um novo código, após a contagem.
- **Usar outro número**: volta ao campo do celular.
- No rodapé: **Cancelar e voltar ao perfil** (na troca de número) ou **Sair** (na confirmação obrigatória).

Mensagens:
- **Código enviado pelo WhatsApp para (número)** ou **Código enviado por SMS para (número)**: o código foi enviado.
- **Celular confirmado. Tudo pronto!**: libera o app.
- **Celular alterado e confirmado.**: volta para **Meu perfil**.
- **O envio de códigos está indisponível no momento. Tente de novo em alguns minutos.**: aguarde e tente de novo.
- **Este número já está confirmado na sua conta.**: o número já é o atual. Informe outro número.
- **Peça um código para continuar.**: toque em enviar ou **Reenviar código** antes de confirmar.

## Dúvidas comuns

- **Não chegou o código por SMS ou WhatsApp ao entrar ou recuperar a senha.** O código só vai para contas com celular confirmado. Confira o e-mail digitado, aguarde a contagem e use **Reenviar código**, ou use a senha ou o link por e-mail.
- **Posso cadastrar com número de fora do Brasil?** No cadastro, não: só celular brasileiro. Na troca de número em **Meu perfil**, pode, começando com + e o código do país.
- **Preciso de cartão para testar?** Não. A tela diz "Sem exigência de cartão de crédito".
- **O e-mail já tem conta, mas não lembro a senha.** Na tela "Bem-vindo(a) de volta!", toque em **Esqueci minha senha**.
- **Funcionário não consegue entrar porque a conta aguarda plano.** Só o administrador entra nesse caso, para contratar um plano.
