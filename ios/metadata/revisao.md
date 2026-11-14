# Informações para a revisão da App Store

Para App Store Connect › versão › Informações para a revisão do app. O revisor não recebe SMS: a conta de demonstração
entra com senha, já tem o celular confirmado e envelopes de exemplo.

## Conta de demonstração

- Criar em produção uma conta da operação (ex.: "ODSign Demonstração") com um usuário administrador
  `revisao-apple@odsign.com.br`, senha forte, celular confirmado e plano que não expire (cortesia), com 3 ou 4
  envelopes de exemplo (um concluído, um em curso, um aguardando a assinatura do próprio usuário).
- Informar e-mail e senha nos campos de login da página de revisão.
- Depois da aprovação, manter a conta (cada atualização passa por revisão).

## Notas para o revisor (em inglês, como a Apple lê)

```
ODSign is a B2B electronic signature service sold to companies (accounts are business accounts with
multiple users, contracted directly with ODSign under a service agreement). This iOS app is a free
companion for existing users of those business accounts (guideline 3.1.3(c)): there is no account
creation, no pricing, no plan information and no purchase flow in the app.

Sign-in: tap "Entrar" — the app opens our secure sign-in page in an ASWebAuthenticationSession and
returns to the app (PKCE). Use the demo credentials provided above. Third-party sign-in (Google) is
not offered in the app.

Main features to review:
1. Início (Home): documents waiting for your signature and counters.
2. Envelopes: list, filters and search; open one to see recipients, documents (preview), history,
   resend and void.
3. Enviar (center tab): pick a PDF from Files, scan a paper document with the camera or choose
   photos; add a recipient (name + e-mail) and tap "Enviar". The recipient receives an e-mail invite.
4. In the envelope "Aditivo contratual nº 2", tap "Assinar agora" to sign your own part in our
   secure signing page (SFSafariViewController).
5. Notificações: envelope notices; push notifications when someone signs (optional permission).
6. Conta (Account): Face ID lock, help, terms, privacy policy, sign out and "Excluir minha conta"
   (account deletion request, confirmed by e-mail within 15 days).

Camera is used only to scan paper documents. Contacts are chosen with the system contact picker
(no Contacts permission requested).
```

## Contato para a revisão

Nome, telefone e e-mail de quem responde à Apple durante a revisão (a pessoa da equipe responsável pelo app).
