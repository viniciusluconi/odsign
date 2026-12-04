# Firebase nos códigos por SMS: o que muda nos textos legais (rascunho, 04/12/2026)

> Os textos abaixo já estão incorporados ao rascunho oficial da próxima versão, `docs/legal/privacidade-2.11.md`
> (itens 4 e 5 e o ponto 5 para o jurídico); este arquivo fica como o contexto da mudança.
>
> Rascunho para a revisão do dono e do encarregado (DPO). Os textos legais ficam no site (fora deste repositório) e só
> vão ao ar com essa revisão (`CLAUDE.md`, "Textos legais"). Nada aqui está publicado. Contexto técnico em
> `docs/integracoes/sms.md` (seção "Firebase nos códigos do site").

## O que mudou no tratamento

| | Antes (até 04/12/2026) | Agora |
|---|---|---|
| Quem entrega os códigos por SMS no site | SMS Mais (Brasil), com a Comtele (Brasil) de reserva | **Google** (Firebase Authentication), com a SMS Mais de reserva. A Comtele saiu. |
| Dados que vão ao Google | nenhum, nos códigos | o **número do celular** (em E.164) e os sinais do **reCAPTCHA** (endereço IP, navegador e interação com a página) de quem pede um código no cadastro, na confirmação do celular, na verificação em duas etapas e no token do signatário |
| Onde | Brasil | Google LLC, com tratamento também nos Estados Unidos (transferência internacional, LGPD art. 33) |
| Por quanto tempo | — | o usuário que o Firebase cria para o número é **apagado logo depois** da conferência do código (job `DeleteFirebaseUser`); registros de uso e de segurança ficam com o Google pelos prazos dele |
| O que **não** vai ao Google | — | o código para entrar e a recuperação de senha (seguem pela SMS Mais), o e-mail, o nome, o documento e os dados do envelope |

## Pontos a decidir antes de publicar

1. **Suboperador de Dados do Cliente (30 dias).** O celular do signatário no token por SMS é Dado do Cliente (a conta
   que enviou o envelope é a controladora). O Acordo de tratamento de dados avisa suboperador novo com 30 dias de
   antecedência; o app já segue essa regra com a Apple (`LegalInfo::APPLE_SUBPROCESSOR_FROM`). Hoje o Firebase já está
   ligado também no token do signatário. Opções: (a) manter, assumindo o risco até o aviso; (b) tirar a finalidade
   `signing` do Firebase até a data do aviso + 30 dias (mudança pequena, no padrão da Apple), deixando o cadastro, o
   celular e as duas etapas, que são dados de usuários do próprio ODSign.
2. **Base legal.** Sugestão: execução de contrato e procedimentos preliminares (cadastro e acesso, LGPD art. 7º, V) e
   legítimo interesse para segurança e prevenção a fraudes no reCAPTCHA (art. 7º, IX), com o teste de balanceamento no
   registro de operações.
3. **Versão.** Subir `LegalInfo::VERSION` (hoje 2.10) e `EFFECTIVE` ao publicar.

## Texto sugerido

**Política de privacidade, seção de compartilhamento (suboperadores):**

> **Google (Firebase Authentication e reCAPTCHA)** — Google LLC, Estados Unidos. Envia e confere os códigos de
> verificação por SMS pedidos no site do ODSign (cadastro, confirmação do celular, verificação em duas etapas e
> confirmação da assinatura por código). Recebe o número do celular e as informações técnicas que o reCAPTCHA usa para
> barrar robôs (endereço IP, dados do navegador e da interação com a página). O cadastro que o Firebase cria para o
> número é excluído logo depois da conferência. Quando o Google não consegue enviar, o código sai pela SMS Mais.
>
> **SMS Mais** — Brasil. Envia os demais SMS da plataforma (avisos de envelope, lembretes de cobrança, código para
> entrar e recuperação de senha) e é a reserva dos códigos do Google.

Retirar a **Comtele** da lista de suboperadores.

**Política de privacidade, transferência internacional:** incluir o Google (Firebase Authentication e reCAPTCHA) entre
os fornecedores com tratamento fora do Brasil, com as cláusulas-padrão contratuais (Resolução CD/ANPD nº 19/2024) ou a
garantia que o Google oferecer nos termos dele.

**Acordo de tratamento de dados, lista de suboperadores:** o mesmo item do Google, com a finalidade "envio e conferência
do código de confirmação da assinatura por SMS" e a data de vigência (aviso + 30 dias), e a saída da Comtele.

## Depois de publicar

- Atualizar `LegalInfo::VERSION`/`EFFECTIVE` e, se a opção (b) do item 1 for escolhida, a data a partir da qual o
  Firebase vale para o token do signatário.
- Tirar esta pendência de `docs/pendencias.md` e de `docs/integracoes/sms.md`.
