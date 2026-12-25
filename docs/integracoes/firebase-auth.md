# Firebase Authentication: encerrado em 25/12/2026

De 16/12 a 25/12/2026, a entrada do site e dos apps passou pelo Firebase Authentication do projeto `odsign-76992`. Por decisão do
dono de 25/12/2026, tudo voltou a ser feito **só pelo ODSign**: senha, Google, Apple, celular, códigos por SMS, duas etapas e
sessões. **O Firebase segue só no push do Android** (FCM, integração `fcm`, `docs/modulos/app-android.md`): o projeto, a conta de
serviço e a biblioteca `firebase/php-jwt` ficam.

## Como cada coisa funciona agora

| O quê | No Firebase (até 25/12/2026) | No ODSign |
|---|---|---|
| Senha | cópia do bcrypt, conferida lá primeiro | só o bcrypt do ODSign (`PasswordCheck`) |
| Google e Apple | provedores vinculados na cópia | direto com o Google e a Apple (`GoogleOAuth`, `AppleSignIn`, `user_identities`), como já era |
| Celular e códigos por SMS | verificação por telefone, contingência no fim | `PhoneLogin`, `PhoneOtpService` e `SmsCodes` (SMS Mais, com a Comtele de reserva; `sms.md`) |
| Duas etapas | `auth.firebase.mfa`, nunca ligada para os clientes | app autenticador (`Totp`) ou WhatsApp (`WhatsAppCodes`) |
| Sessão do site | cookie `ods_firebase_session`, de 1 ou 14 dias | sessão do Laravel e o "Manter conectado" |
| Sessão dos apps | token do aparelho e ID token de 1 h | só o token do aparelho (`DeviceSessions`) |
| Encerrar as sessões | `validSince` no Firebase | `UserSessions` (remember_token, sessões, tokens e `tokens_valid_after`) |

## Transição (ninguém entra de novo)

- **Site:** `RetiredFirebaseSession` confere o cookie antigo uma vez (assinatura do Google, projeto, prazo, usuário ativo e
  `tokens_valid_after`), abre a sessão do ODSign quando ela já tinha terminado e apaga o cookie. O de 14 dias vira "Manter
  conectado". Sem as chaves públicas do Google, tenta de novo na página seguinte. No "acessar como", não mexe.
- **Apps publicados:** o `GET /me` responde `firebase_session: "off"`, a renovação responde `legacy` e o
  `POST /api/app/auth/firebase/session`, `409 {code: "unavailable"}`: o app esquece a sessão do Firebase e segue com o token.
- **Cópias dos usuários:** apagadas do Firebase em definitivo em 25/12/2026, com a autorização do dono
  (`php artisan firebase:purge --confirm`; sem o `--confirm`, o comando só conta). Só saem as que o ODSign criou (`ods-{id}`).

## Depois de 08/01/2027

O último cookie de 14 dias vence em 08/01/2027. Depois disso, podem sair: `RetiredFirebaseSession` e
`IdTokens::firebaseSession`; o `firebase:purge`; as colunas `users.firebase_uid`, `firebase_synced_at` e
`two_factor_firebase_id` e `api_tokens.firebase_uid`; e a linha `firebase_sms` das integrações. As rotas
`/api/app/auth/firebase/*`, a sessão do Firebase no código dos apps e as fixtures dela saem quando a versão mínima dos apps
não as usar mais.

No console do Firebase, os provedores de login (e-mail e senha, Smartphone, Google e Apple) e a verificação em duas etapas por
SMS foram desligados em 25/12/2026, depois de as cópias saírem. O projeto não pode ser apagado: o push do Android depende dele.

O plano original, com as fases e os testes, está no histórico do git deste arquivo, até 25/12/2026.
