# Política de privacidade e Acordo de tratamento de dados 2.18.4: fim do Firebase Authentication

**Situação:** publicada no site em 25/12/2026, por decisão do dono, junto com o fim da entrada pelo Firebase (`../integracoes/firebase-auth.md`).
Sai da 2.18.3, do mesmo dia. Os Termos de uso continuam iguais. As propostas 2.19 e 2.20 seguem pendentes e partem agora deste texto.
Ninguém foi avisado por e-mail nem pelo sino, por decisão do dono (`legal:notify` tem o texto desta versão).

| Onde | Antes (2.18.3) | Agora |
|---|---|---|
| Política, resumo | o Google confere a entrada e envia alguns códigos por SMS | sem o Google na entrada e nos SMS |
| 3.1, Cadastro e Entrar na conta | a senha guardada por nós e pelo Google; a entrada conferida pelo Firebase Authentication | a entrada conferida só por nós; o cadastro que o Google guardou de 16 a 25/12/2026 não é mais usado e está sendo excluído |
| 3.1, Códigos por SMS da conta | Comtele na frente, SMS Mais de reserva, Google quando a Comtele não é usada | SMS Mais na frente, Comtele de reserva |
| 3.1, apps | a sessão do Google guardada no aparelho | só o código de acesso do aparelho |
| 3.2, Código por SMS para assinar | SMS Mais ou Google | só a SMS Mais |
| 5, bases legais | Firebase Authentication e reCAPTCHA citados | sem eles |
| 6.1 e 7.1, fornecedores e transferências | Google (Firebase Authentication e reCAPTCHA) | a linha diz que o uso terminou em 25/12/2026 e que o cadastro está sendo excluído |
| 7.2 e 8.4 | reCAPTCHA; cookie do Firebase e sessão no armazenamento local | sem o reCAPTCHA; o cookie do Firebase de quem entrou até 25/12/2026 é usado uma vez e apagado |
| 9, prazos | cadastro no Google enquanto o usuário existir | em exclusão definitiva |
| Acordo, 7.2, tabela, 8.1 e 8.2 | o Google suboperador no código por SMS de quem assina a partir de 07/01/2027 | inclusão cancelada antes de valer |

- Continuam no texto: Continuar com o Google, o push do Android (Firebase Cloud Messaging) e o Google Ads.
- Depois de `firebase:purge --confirm`, a próxima versão pode tirar as linhas do Firebase Authentication ou trocar "está sendo excluído" por
  "foi excluído em (data)".
- O Acordo só tira um suboperador que ainda não valia: não pede o aviso de 30 dias do item 7.2.
