# Informações para a revisão da App Store

Para App Store Connect › versão › Informações para a revisão do app. O revisor não recebe SMS: a conta de demonstração
entra só com a senha (sem celular) e já tem envelopes de exemplo.

## Conta de demonstração

Criada pelo comando `php artisan ios:review-account` (`App\Services\Mobile\ReviewAccount`), em produção:

- Conta **Estúdio Aurora Arquitetura** com a administradora **Carla Dias** (`revisao-apple@odsign.com.br`), os mesmos
  nomes das capturas. Cortesia do plano Business (`--plano` para outro), sem prazo; entra só com a senha (sem celular,
  então ninguém recebe código por SMS desta conta); sem lembretes nem validade nos envelopes.
- Envelopes de exemplo pelos serviços reais (com trilha e documento assinado): 2 concluídos, 1 recusado, 2 em curso,
  1 rascunho e o **Aditivo contratual nº 2 — Obra Vila Madalena** aguardando a assinatura da própria Carla (link
  pessoal, sem código). Destinatários fictícios em `@example.com` (o domínio não recebe e-mail), e os e-mails dos
  exemplos ficam retidos enquanto eles são criados. A assinatura do revisor conclui o aditivo e avisa só a Carla.
- **Rodar de novo antes de cada envio para revisão**: reativa a conta e a cortesia e, se o revisor anterior assinou o
  aditivo, cria outro aguardando a assinatura. Não troca a senha (`--senha` gera outra) e recusa e-mail de usuário de
  verdade (`--email` para outro endereço).
- Em produção, a saída vai para `ios/signing/revisao-apple.txt` (fora do git), nunca para o chat ou o log:
  `umask 077; docker compose exec -T app php artisan ios:review-account > ios/signing/revisao-apple.txt`.
- E-mail e senha só nos campos de login desta página do App Store Connect.
- O que a conta recebe (a conclusão do aditivo e o retorno do pedido de exclusão) chega em
  `revisao-apple@odsign.com.br`, que já recebe e-mail na Hostinger (conferido em 14/11/2026).
- Depois da aprovação, manter a conta (cada atualização passa por revisão). Um pedido de **Excluir minha conta** vindo
  dela é do revisor testando a função: responder sem excluir.

## Notas para o revisor (em inglês, como a Apple lê)

```
ODSign is a B2B electronic signature service sold to companies (accounts are business accounts with
multiple users, contracted directly with ODSign under a service agreement). This iOS app is a free
companion for the users of those business accounts (guideline 3.1.3(c)): there is no in-app purchase.
"Criar conta" creates a free business account (e-mail confirmed by a 6-digit code, name and password)
and the app never shows a plan, a price or a purchase, nor links to one.

Sign-in: on the first screen tap "Já tenho uma conta", then "Usar e-mail ou telefone", type the demo
e-mail (the password field appears below it) and password above and tap "Entrar". "Continuar com a Apple" (Sign in with Apple) is offered
next to "Continuar com o Google" (guideline 4.8).
"Esqueci minha senha" sends a 6-digit code by e-mail to create a new password in the app.

Main features to review:
1. Side menu (button at the top left, or swipe from the left edge): Enviar documento, Início,
   Envelopes (by status and folders), Modelos, Contatos, Relatórios and Configurações, as on the
   ODSign website.
2. Início (Home): upload area, overview counters and quick access.
3. Envelopes: list by status, folders and search; open one to see recipients, documents (preview),
   history, resend and void.
4. "Enviar documento": pick a PDF from Files, scan a paper document with the camera or choose
   photos; add a recipient (name + e-mail) and tap "Enviar para assinatura". The recipient receives
   an e-mail invite.
   After a document is added, the app asks "Preencher os destinatários com IA?" (guideline 5.1.2(i)): it
   names the AI provider (Anthropic) and sends the document only if the user taps "Preencher com IA".
   "Preencher manualmente" keeps everything on the usual flow. The user reviews every field first.
5. In the envelope "Aditivo contratual nº 2", tap "Assinar" to sign your own part in our secure
   signing page (SFSafariViewController).
6. Notificações: envelope notices; push notifications when someone signs (optional permission).
7. Configurações: Meu perfil (name and e-mail change confirmed by a code), Segurança (password,
   two-step verification and Face ID lock), notifications, help, terms, privacy policy, sign out and
   "Excluir minha conta" (account deletion request, confirmed by e-mail within 15 days).

Camera is used only to scan paper documents. Contacts are chosen with the system contact picker
(no Contacts permission requested). The demo account holds fictitious sample data: recipients use
@example.com addresses, which never receive e-mail.
```

## Contato para a revisão

Nome, telefone e e-mail de quem responde à Apple durante a revisão (a pessoa da equipe responsável pelo app).
