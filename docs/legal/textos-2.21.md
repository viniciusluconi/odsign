# Textos legais 2.21: proposta para os códigos por SMS pela Comtele

**Situação:** proposta de 25/12/2026, **para revisão do dono e do advogado**. Nada muda no site nem no app até a publicação. Publicar
**antes** de pôr `PHONE_OTP_PROVIDER=comtele` na produção: a Política no ar não cita a Comtele, que passa a receber o celular de quem tem
conta (`../integracoes/sms.md`, Códigos da conta pela Comtele).

Parte da 2.18.2, no ar desde 24/12/2026, e só muda a Política de privacidade. As propostas 2.19 e 2.20 seguem pendentes; esta pode sair
antes delas, sozinha.

**Arquivos no site:** `resources/views/site/legal/privacy.blade.php` e `app/Support/LegalInfo.php`. **No app**, no mesmo dia:
`app/Support/LegalInfo.php`.

O Acordo de tratamento de dados não muda: o celular é o do usuário da conta, e não Dado do Cliente. Se o código de quem **assina** também
passar à Comtele, ela vira suboperadora, com o aviso de 30 dias do item 7.2 do Acordo.

## A1. Seção 3.1, Códigos por SMS

**Atual:**

> Códigos por SMS pedidos no site: o código para confirmar o celular do seu perfil pode ser enviado pelo Google (Firebase Authentication). Nesse caso, o seu navegador pede o SMS diretamente ao Google, que recebe o número do celular e as informações técnicas que o reCAPTCHA usa para barrar robôs (endereço IP, dados do navegador e da interação com a página). O Google não recebe de nós o seu nome, o seu e-mail nem dados dos envelopes, e pedimos a exclusão do registro que o Firebase cria para o número depois da conferência do código. Se o Google não conseguir enviar, o código sai pela SMS Mais.

**Novo:**

> Códigos por SMS da sua conta: os códigos para entrar, confirmar o celular do seu perfil e criar uma nova senha são gerados e conferidos por nós e enviados pela Comtele, que recebe só o número do celular e o texto do SMS, com o código. Se ela não conseguir enviar, o mesmo código sai pela SMS Mais. Se precisarmos deixar de usar a Comtele, eles podem ser enviados pelo Google (Firebase Authentication). Nesse caso, o Google recebe o número do celular e as informações técnicas que o reCAPTCHA usa para barrar robôs (endereço IP, dados do navegador e da interação com a página). O Google não recebe de nós o seu nome, o seu e-mail nem dados dos envelopes, e pedimos a exclusão do registro que o Firebase cria para o número depois da conferência do código.

**Motivo:** a Comtele entra como caminho principal, e o Google fica como contingência, porque a troca é feita na hora.

## A2. Seção 6.1: tabela de fornecedores

| Linha | Atual | Novo | País |
|---|---|---|---|
| Comtele (nova) | | `Envio dos códigos por SMS da sua conta, para entrar, confirmar o celular e criar uma nova senha: recebe o número do celular e o texto do SMS, com o código` | Brasil (confirmar com a Comtele) |
| SMS Mais | `Envio de SMS, quando essa forma é usada, inclusive o código para entrar e o de nova senha, e reserva dos códigos enviados pelo Google` | `Envio de SMS, quando essa forma é usada, e reserva dos códigos enviados pela Comtele e pelo Google` | Brasil |

A linha do Google não muda: ele continua previsto para os códigos de quem assina e como contingência dos da conta.

**Motivo:** cada fornecedor com o que recebe.
