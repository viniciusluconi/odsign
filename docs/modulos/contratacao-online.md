# Planos, contratação online, cupons, teste grátis e cancelamento

O que o Superadmin configura em Planos (preço, desconto, dias grátis, limites e recursos), a contratação pelo app (Asaas),
os cupons, o plano gratuito do cadastro, o teste grátis dos planos pagos e o cancelamento. Catálogo à venda e estratégia:
[../estrategia-comercial.md](../estrategia-comercial.md); Asaas: [../integracoes/asaas.md](../integracoes/asaas.md).

## Funcionalidades por plano e cadeados

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Funcionalidades: `feature('chave')` (backend) e `useFeature()` (frontend); prioridade usuário > conta > plano > global; `FeatureManager::explain` diz o valor e o nível que decidiu. Recurso fora do plano aparece com cadeado e o nome do plano mais barato à venda que o tem (`App\Support\PlanLocks`, prop `locked`, `useFeature().locked(chave)`; menu, Preparar, Início e o envio de arquivos do Word), nunca escondido; desligado pelo administrador ou pelo Superadmin (ajuste de conta ou usuário) segue escondido; nada disso na API nem no app do iPhone. As de base (`FeatureManager::BASE`: envio, contatos, as formas de entrar, a IA dos destinatários e as duas etapas pelo WhatsApp; documento pessoal e selfie saíram em 30/11/2026) fazem parte de todo plano: o plano não as liga nem desliga (Superadmin › Planos as mostra fixas e ignora ajuste de plano gravado; conta e usuário seguem valendo) e nunca aparecem como diferença entre planos.

Página aberta pelo endereço sem o recurso no plano (23/12/2026, `App\Support\PlanLocked`): **Fora do seu plano**, com o plano mais barato que o traz e, para o administrador, **Ver planos**; uma ação volta para a tela com a mesma frase. O que foi desligado para a conta ou para a pessoa não fala de plano.

## Desconto, cupons, teste grátis, Starter e cancelamento

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Desconto, cupons, teste grátis e Starter (Superadmin › Planos; plano gratuito não tem desconto): `plans.discount_pct` (0–99, % sobre o preço; `Plan::discountAmount()`/`effectivePrice()`) vale no site, no app (o preço de tabela riscado) e na contratação online: a assinatura guarda o preço de tabela em `value` e o desconto em `discount`, o Asaas recebe o valor com desconto (todas as renovações) e mudar depois não altera quem já assina; os indicadores do Superadmin seguem no preço de tabela. **Cupons** (14/11/2026; aba Cupons de Superadmin › Planos, `Superadmin\CouponController`, mesma permissão; regras em `App\Services\Billing\Coupons`, decisões em `docs/estrategia-comercial.md`): só percentual (1–95%, código e % não mudam), digitado na página de pagamento (`settings.plan.coupon` confere na hora; `?cupom=` vem de `/contratar/{plano}`) e conferido de novo em `BillingService::checkout` sob a trava `coupon:ID`; incide sobre o preço já com o desconto do plano (`Coupons::quote`, em centavos) e fica no pedido (`subscriptions.coupon_id`/`coupon_discount`; `discount` = plano + cupom), então vale em todas as renovações enquanto plano e ciclo forem mantidos (trocar é pedido novo, sem cupom; cancelar/desfazer mantêm). Uma vez por conta; o uso (`coupon_redemptions`) só conta com o pagamento (`Coupons::redeem` em `activatePending`), e o pedido aguardando pagamento segura a vaga do limite por até 7 dias (`HOLD_DAYS`); mínimo de R$ 5,00 por cobrança; avisos `platform.coupon_exhausted` e o cupom no `platform.checkout_paid`. **Starter (plano gratuito de entrada, decisão de 13/11/2026)**: o cadastro ("Experimente grátis") cria a conta direto no plano do cadastro (`signup.plan_id`, hoje o Starter), sem teste automático de outro plano; plano gratuito (`Plan::freeLimited()`: preço zero, menos o Interno) vale `Plan::freeDays()` dias (o campo `trial_days`, "Duração (dias)" no formulário, obrigatório de 1 a 365, padrão 365; o Starter, 365 desde 30/11/2026, com 5 envelopes por mês desde 11/12/2026 e WhatsApp e SMS sem limite, como está em Superadmin › Planos na produção; numa instalação nova, o `PlanCatalogSeeder` ainda o cria com WhatsApp e SMS 0 e sem documento pessoal nem selfie; 365 aparece como "1 ano"), só no cadastro e uma vez por conta: o modelo grava `accounts.free_until` (último dia) na primeira vez e nunca refaz. No fim, sem plano pago, `billing:free-plans` (`FreePlanService`; os três encerramentos, dos dias grátis, do teste e do plano cancelado, rodam à meia-noite de Brasília, com `--end-only`, e os avisos saem às 9h, `App\Jobs\SendPlanEndNotice`, a não ser que a conta já tenha contratado) para os envios da conta até um plano pago (`Account::suspendAwaitingPlan`, `settings.awaiting_plan` {reason free|trial}, `awaitingPlan()`), também a que volta ao gratuito depois, e avisa 3 dias antes (`billing.free_ending`) e no fim (`billing.free_ended`), sino e e-mail, uma vez (`free_reminded_at`/`free_ended_at`); até ele rodar, `Account::freeEnded()` já zera os envios. Conta aguardando plano: a mensagem diz o motivo (`Account::planEndReason`: dias grátis, teste ou plano cancelado), e só o envio para (seção seguinte); plano pago ou cortesia reativa (`reactivateWithPlan` em `activatePending` e em `subscribe`), o gratuito não. Contas da operação (com Superadmin), com cortesia ou assinatura paga e o Interno ficam de fora. `plans.trial_days` no plano pago (0 = sem teste) é o teste grátis sem cartão, um por conta e só para quem não assina um plano pago nem está com os dias grátis encerrados (`App\Services\Billing\TrialService`): começa em Plano e cobrança ("Testar grátis por X dias", rota `settings.plan.trial`), numa assinatura `trial` sem cobrança (último dia em `trial_ends_at`; `previous_plan_id` só quando o plano de antes é gratuito); contratar o mesmo plano no teste é permitido e o encerra ao pagar. `billing:trials` avisa 3 dias antes (`billing.trial_ending`, uma vez: `trial_reminded_at`) e, no dia seguinte ao último, encerra (`billing.trial_ended`): volta ao Starter só se os dias grátis ainda valerem; senão, suspende aguardando plano (`accounts.settings.trial_ended` + `Account::trialEnded()` zeram os envios). **Cancelar plano e desfazer** (13/11/2026; Configurações › Plano e cobrança, só administradores, nunca no "acessar como"): `App\Services\Billing\PlanCancellation` deixa a assinatura **inativa** no Asaas e exclui as cobranças em aberto dela (as avulsas ficam), e o plano segue até `subscriptions.ends_at` (o próximo vencimento, inclusive; com a mensalidade vencida, hoje), com `canceled_at` e a assinatura ainda `active`; a tela sempre diz que a cobrança recorrente já foi cancelada e até quando há acesso. Até `ends_at`, **Desfazer cancelamento** reativa a mesma assinatura (mesmo cartão) com a próxima cobrança no vencimento de sempre; recusado pelo Asaas (no cartão, mudar o vencimento exige tokenização), entra uma assinatura nova com o link para pagar. `billing:canceled-plans` limpa, avisa 3 dias antes e, no dia seguinte ao último, encerra como o teste (remove a assinatura do Asaas; gratuito só com os dias grátis valendo, senão suspensa aguardando plano, motivo `canceled`); avisos `billing.plan_canceled`/`plan_resumed`/`plan_ending`/`plan_ended` e `platform.plan_canceled`/`plan_resumed`; detalhes em `docs/integracoes/asaas.md`. `Account::mustSubscribe()` zera os envelopes em `limit()`, também com o plano cancelado vencido (`canceledPlanEnded`). Data pura (vencimento, fim do teste ou dos dias grátis) vai para `Dates::date` como "aaaa-mm-dd": o objeto de data converte o fuso e sai um dia antes.

## Conta sem plano em dia: só o envio para (23/12/2026)

Uma regra só para a cobrança vencida, o plano cancelado que acabou, o fim dos dias grátis e o fim do teste
(`Account::sendingPaused`, teste `AccountPausedTest`). Antes, a conta em atraso fechava para todos, até para quem ia pagar, e nas
outras só o administrador entrava, e só em Plano e cobrança.

- **Para:** o envio de envelopes, no site, no envio em massa, na API v1 e nos apps (`EnvelopeService::assertMonthlyLimit`), com o
  motivo e o caminho (`Account::pausedMessage`; nos apps, a frase neutra do `MobileApp`). O limite de envelopes aparece como 0,
  também com limite próprio da conta.
- **Segue:** entrar, ver, baixar, preparar rascunho, corrigir, reenviar e anular o que já saiu, conectar aplicativo, ler pela API e
  pagar ou contratar. Quem já recebeu um envelope termina de assinar, a pessoa seguinte da ordem é chamada, e o WhatsApp e o SMS
  desses envelopes continuam na cota do plano.
- **Atraso:** `overdue_days` dias depois do vencimento (15; a migração `2026_12_24_100002` só aumenta o que estava abaixo disso). O
  e-mail e o sino saem 3 dias antes e quando o envio para (`BillingService::WARN_DAYS`, `payments.overdue_warned_at`,
  `SendOverdueNotice`, às 9h). Sem o aviso, nada para: a cobrança que já estava vencida quando a regra entrou é avisada primeiro.
- **No banco**, a conta continua `suspended` com a marca do motivo (`settings.billing_suspended_at` ou `settings.awaiting_plan`):
  quem já estava suspenso por atraso ou sem plano passa a valer pela regra nova sozinho. Sem marca, foi a equipe que suspendeu
  (`Account::blocked`): ninguém entra, e a API e os apps param. Para fechar uma conta que está só com os envios parados, a equipe usa
  Reativar e depois Suspender.

## Arrependimento em 7 dias (23/12/2026)

Nos 7 dias do primeiro pagamento da assinatura, a janela **Cancelar plano** diz que a pessoa tem direito ao valor de volta, até quando e
onde pedir (Fale conosco; `PlanCancellation::withdrawalUntil`). A renovação não reabre o prazo. O pedido é atendido pela equipe, com o
estorno no Asaas, que encerra o plano sozinho.

## Trocar de plano (23/12/2026)

Entrar e sair do Pague pelo uso, que não passa pela página de pagamento: [pague-pelo-uso.md](pague-pelo-uso.md).

- **Plano maior:** contratação, como sempre: paga e começa na hora. A página de pagamento avisa antes que os dias já pagos do plano
  atual, até a data, não são descontados (`paidUntil`).
- **Plano menor** (preço de tabela menor, no mesmo ciclo): começa no próximo vencimento, sem pagar nada agora
  (`App\Services\Billing\PlanChange`, `POST /configuracoes/plano/mudar`). A pessoa confirma numa janela com o dia e o preço; até lá
  segue com o plano já pago e pode desistir em **Continuar no…** (`/plano/mudar/desfazer`). É a mesma assinatura no Asaas, com a mesma
  forma de pagamento: só o valor muda (`PUT /subscriptions/{id}` com `updatePendingPayments`), também na mensalidade já gerada.
  `billing:plan-changes`, à meia-noite de Brasília, troca o plano no dia (`subscriptions.next_*`). O preço combinado vale, mesmo que o
  plano mude de preço nesse meio tempo; o cupom do plano anterior não passa para o novo.
- Quem está em atraso, cancelou o plano ou troca de ciclo segue pela contratação. O pedido de um plano menor feito antes desta regra
  ainda pode ser pago. Contratar um plano maior ou cancelar o plano desfaz a mudança marcada.
- O período pago vai até a **primeira** mensalidade em aberto (`Subscription::paidUntil`): o Asaas gera cada uma 40 dias antes, e, perto
  do vencimento, há duas. Antes, quem cancelava nesses dias ganhava um mês a mais. Testes: `PlanChangeTest`.

## Programa de parceiros (18/11/2026)

Superadmin › Planos › Parceiros (`PartnerController`, mesma permissão de Planos e Cupons): o parceiro (nome, CPF ou
CNPJ, contato, código do link, cupom ligado, percentual de comissão, situação). O link
`odsign.com.br/?parceiro=CODIGO` leva o código na origem (`SignupOrigin`, parâmetro `parceiro`); no cadastro, a conta
nasce com `accounts.partner_id` e, sem outro cupom no link, com o cupom do parceiro na origem, que a página de pagamento
oferece até a conta usá-lo (`CheckoutController::signupCoupon`). Parceiro inativo não liga contas novas. A comissão do mês
(`PartnerCommissions`) é o percentual sobre os pagamentos recebidos no mês das contas do parceiro, com CSV para o
pagamento, que é manual. O percentual padrão é decisão do dono (a estratégia sugere 20% recorrente). A página pública
`/parceiros` (com o formulário do Fale conosco, assunto Parcerias) fica no site, fora deste repositório. Lacuna de produto: um
usuário pertence a uma conta só, então o contador não alterna entre as contas dos clientes.

## Indique e ganhe (02/12/2026)

Programa de indicação (`App\Services\Billing\Referrals`, decisão do dono de 02/12/2026; regras comerciais em
`docs/estrategia-comercial.md`, seção 6, item 9). Funcionalidade **`referral`**, **ligada para todos desde 02/12/2026** (migração
`2026_12_02_200000_create_referrals_tables`; numa instalação nova, ligar em Superadmin › Planos › Funcionalidades). É um
programa da plataforma, não um diferencial de plano: com ela desligada, o botão some (não leva cadeado). Desde 12/12/2026
o acesso é o botão tonal **Indique e ganhe** na barra superior, antes de Configurações (no celular, no menu do avatar), só
para o administrador da conta, no lugar do item do menu lateral.

- **Código e link**: `accounts.referral_code` (8 letras e algarismos sem os que se confundem, `Referrals::ALPHABET`),
  criado na primeira vez que o administrador abre **Configurações › Indique e ganhe** (`/configuracoes/indique-e-ganhe`,
  `ReferralController`, `can:account-admin` + `feature:referral`, `Pages/Settings/Referral.vue`). O link é
  `https://{site.domain}/?indicacao=CODIGO`: o site leva o parâmetro até o `/cadastro` do app, como o `?parceiro=`; o
  código vai na origem (`SignupOrigin`, chave `referral`) e aparece no relatório Origem.
- **Cadastro**: `SignupService::complete` chama `Referrals::attach` depois de criar a conta (nunca impede o cadastro):
  código de uma conta com o programa ligado → `referrals` (uma por conta indicada, índice único), `signed_up`, ou
  `blocked` com o motivo. A conta indicada vê em Plano e cobrança o aviso **Você chegou por uma indicação**.
- **Recompensa**: no **primeiro pagamento** real da conta indicada (a primeira mensalidade recebida da conta, com valor; a
  avulsa paga antes não conta nem gasta a vez; `BillingService::trackReferral`, depois de ativar o plano, no webhook e no "marcar como paga"), a indicação
  vira `qualified` e cada lado ganha um `referral_rewards` (`referrer` e `referred`, um de cada por indicação),
  aplicado pela fila (`ApplyReferralReward`, 5 tentativas): na **próxima mensalidade em aberto** da assinatura paga em
  vigor (conferida antes no Asaas, `GET /subscriptions/{id}/payments?status=PENDING`), mensal → a cobrança é excluída
  (`DELETE /payments/{id}`) e o próximo vencimento passa um mês; anual → a anuidade seguinte sai com o valor de um mês
  descontado (`PUT /payments/{id}`, `AsaasClient::updatePayment`, nunca abaixo de R$ 5,00). Vale só para as cobranças que
  o Asaas diz serem da assinatura: a avulsa, que aqui também fica ligada a ela, nunca sai de graça. A mensalidade escolhida
  fica gravada na recompensa antes da chamada: sem resposta do Asaas, a nova tentativa termina a mesma. Para o indicado, o mês
  grátis é o seguinte ao primeiro pago (o primeiro já foi pago quando a recompensa nasce). Sem assinatura paga (quem
  indicou está no Starter, em teste ou cortesia), sem mensalidade gerada ou com a integração do Asaas desligada, fica
  `pending` até uma cobrança chegar pelo webhook (`Referrals::retryPending`). O programa desligado na hora do pagamento não
  concede nada.
- **Antifraude mínima** (`Referrals::sameOwner`, no cadastro e de novo no pagamento, quando o CPF ou CNPJ já foi
  informado): não vale a própria conta, o mesmo CPF ou CNPJ, um mesmo e-mail (sem o `+apelido` e, no Gmail, sem os
  pontos), um mesmo domínio próprio de e-mail (os de provedores pessoais, `PUBLIC_DOMAINS`, não contam) ou um mesmo
  celular, entre a conta e todos os usuários de cada lado. Estorno do pagamento que valeu → `revoked` e as recompensas
  ainda não usadas são canceladas; outra cobrança paga depois nunca conta de novo.
- **Tela**: o link para copiar (e o código), **Cadastros pelo link** (sem os que não valem), **Fizeram o primeiro
  pagamento**, **Meses grátis ganhos** e a lista das recompensas da conta com a situação (Aguardando a próxima
  mensalidade, Usada ou Cancelada). Não mostra quem se cadastrou (nome ou e-mail de outra empresa).
- **Log**: `referral_signup`, `referral_blocked`, `referral_qualified`, `referral_revoked` e `referral_reward_applied`
  nas atividades das contas.
- **Ligado para todos em 02/12/2026** (decisão do dono, padrão global em Superadmin › Planos › Funcionalidades), antes do teste no sandbox do Asaas.
  Artigo da central: `ajuda.odsign.com.br/pt-BR/articles/indique-e-ganhe`.
- **Ainda pendente (o programa já está ligado)**: conferir no sandbox do Asaas que a mensalidade excluída de uma assinatura não é gerada de
  novo (a documentação diz que não) e que o `PUT /payments/{id}` aceita o valor menor na anuidade já gerada.
- **Testes**: `tests/Feature/ReferralTest.php` e `ReferralMonthTest.php` (a avulsa fica de fora, resposta perdida, uma mensalidade por recompensa).
- **Privacidade**: nenhum dado novo do cadastro (o código já era guardado na origem desde 18/11/2026); a ligação entre as
  contas e o uso do e-mail, domínio, celular e CPF/CNPJ para barrar a autoindicação estão na proposta da Política 2.19
  (`docs/legal/textos-2.19.md`, B27), que espera o dono e o advogado.

## Exclusão de planos, cupons e parceiros (02/12/2026)

Excluir é definitivo no Superadmin (sem Lixeira nem Restaurar; `docs/superadmin.md`), com a confirmação antes:

- **Plano**: o Interno nunca sai; plano com contas ou assinaturas em vigor, ou que é o plano das novas contas do
  cadastro, não pode ser excluído (desative ou mude as contas de plano antes). Na migração
  `2026_12_02_120000_hard_delete_everything`, os planos que estavam na Lixeira e ainda tinham contas ficaram inativos e
  fora do site, em vez de sair.
- **Cupom**: o código fica livre para outro cupom; quem já assina mantém o desconto gravado na assinatura
  (`coupon_discount`); os usos registrados (`coupon_redemptions`) saem com ele.
- **Parceiro**: as contas indicadas deixam de ficar ligadas a ele (`accounts.partner_id` nulo) e saem da comissão.

O cupom do `/contratar/{plano}?cupom=` também segue na origem até a conta nova (antes, ficava só no `url.intended`, que o
cadastro apagava): a página do plano abre com ele depois do cadastro (`CouponSignupTest`).

## Contratação online: o que faz e pontos de entrada

A conta troca ou contrata o plano sozinha, a partir do app ou do site (só mensal desde 13/11/2026). O plano só muda quando o 1º
pagamento entra; o menor que o atual, no próximo vencimento ([Trocar de plano](#trocar-de-plano-23122026)). Detalhes do Asaas (formas, cartão sem tokenização, Pix, boleto, webhook): [../integracoes/asaas.md](../integracoes/asaas.md).

| Onde | O quê |
|---|---|
| `GET /contratar/{plano}` (`CheckoutController::start`, rota `checkout.start`, pública) | entrada vinda do site: sem sessão, guarda a escolha e vai ao cadastro (`route('signup')`); administrador, vai a Plano e cobrança com `?plano=` (e `?cupom=`); quem não administra a conta volta ao Início com o aviso; plano fora de venda ou excluído não segue (Plano e cobrança sem escolha, o site ou 404) |
| Configurações › Plano e cobrança (`show`, `settings.plan`, `Pages/Settings/Plan.vue`) | com mensalidade vencida, o aviso no alto (23/12/2026: o valor, o vencimento, até quando pagar para o envio não parar, ou que ele já parou, e **Pagar agora**, pela cobrança mais antiga); no topo, o cartão **Seu plano** (12/12/2026: o plano em destaque num bloco no primary, `.ods-plan-tile`, com o ícone, o nome 26/32 e o preço ou os dias grátis; ao lado, a situação da assinatura, vencimento e cupom, com **Ver planos**/**Mudar de plano**, que desce até os planos, e **Cancelar plano**) com o uso nos cartões de destaque (`.ods-feature-card`: envelopes, usuários, WhatsApp e SMS, com a barra só quando há limite); plano atual (preço da assinatura em vigor ou do plano), uso do mês (`AccountUsage::usage`, os mesmos limites de `Account::limit` que barram os envios e os convites), as cobranças (as 3 mais recentes e as que esperam pagamento; o resto, por mais antigo que seja, em **Ver todas**), o pedido aguardando pagamento, teste grátis, cancelamento e o catálogo (`PlanCatalog::toArray`, ciclo anual/mensal) |
| Página de pagamento (`payment`, `pay`, `status`, `coupon`; `Pages/Settings/Checkout.vue`) | cartão, Pix ou boleto pelo Asaas; `pay` com `throttle:10,1`, `coupon` com `throttle:20,1`, `status` com `throttle:60,1` |
| `POST /configuracoes/plano/cancelar` (`cancel`) | desiste do pedido ainda não pago; se o Asaas não responder ou a integração estiver desligada, ele sai de lá depois, pela fila, e a mensagem diz isso |
| `BillingService::checkout` / `activatePending` / `cancelPending` / `reconcile` / `handleWebhook` | o pedido (`subscriptions.status = pending`), a ativação com o pagamento, a desistência, a conferência do pedido sem resposta do Asaas e o webhook idempotente |
| Middleware | todas as rotas de Configurações › Plano e cobrança ficam em `can:account-admin`, abertas também com os envios parados |

**Regras importantes**

- Só administradores contratam; pedidos e situação só da própria conta (`status` responde 404 para pedido de outra conta; `cancel` age só no pedido da conta de quem chamou).
- Contratável é só o plano `selfServiceAvailable()`: ativo, público, contratável e pago (o Interno e o gratuito, de preço zero, nunca). A página de pagamento ainda exige que o plano esteja num cartão do catálogo, menos para retomar um pedido já feito, que pode ser pago mesmo com o plano fora de venda. O valor cobrado é sempre o que a página mostrou: se o preço mudou com ela aberta, a pessoa confere e confirma de novo.
- O valor e o ciclo vêm do plano: preço de tabela em `value`, desconto do plano e do cupom em `discount`, ciclo `YEARLY`/`MONTHLY` conforme `plans.cycle`; o cartão do catálogo junta o mensal e o anual ligado a ele (`monthly_plan_id`).
- Um pedido por conta de cada vez (trava `checkout:ID`, 20/11/2026); a ativação cancela qualquer outro pedido que tenha sobrado. Antes de trocar ou cancelar um pedido, ele é conferido no Asaas: o já pago ativa o plano, e nada mais é cobrado. O pagamento de um pedido já cancelado (boleto que compensa depois) ativa o plano pelo período pago, sem renovação, se a conta não tem outro plano pago; senão, a equipe recebe **Pagamento para conferir**. Reentrega do webhook não muda nada, e a ativação interrompida no meio é terminada pela entrega seguinte ou pela própria página. O pedido não pago sai sozinho 7 dias depois do vencimento (`billing:pending-orders`, de hora em hora). Se o aviso do pagamento não chegar, o pedido já pago entra em vigor do mesmo jeito (23/12/2026): as rotinas que suspendem no fim dos dias grátis, do teste e do plano cancelado o conferem antes, e o da conta já suspensa é conferido de hora em hora.
- Conta em atraso (23/12/2026): antes de parar os envios, a cobrança vencida é conferida no Asaas. A já paga é registrada e a conta segue; sem resposta, fica para a noite seguinte. Quem paga depois volta a enviar, mesmo sem o aviso do Asaas. Detalhes em [../integracoes/asaas.md](../integracoes/asaas.md).
- Página de pagamento no celular (23/12/2026): o que muda vem à vista. Um campo com erro recebe o foco no meio da tela e o aviso fica junto do botão, também a recusa sem campo (o plano que saiu de venda) e a do cupom; o pedido gerado aparece desde o título. Se a conexão cai ao pagar com o cartão, a página diz para conferir em Plano e cobrança antes de pagar de novo.
- Cartão ainda com a operadora: **Pagar de outra forma** só aparece quando o servidor aceita a troca (`can_replace`, depois de `BillingService::CARD_MINUTES`), e a página segue acompanhando o pedido deixado para trás até o novo sair.
- CPF ou CNPJ com dígitos verificadores (`App\Support\TaxId`, também o CNPJ com letras), conferido em Dados da empresa e na página de pagamento e gravado formatado. A página só dispensa o campo quando o número da conta está certo (`has_document`); o errado que já estava guardado volta nele, para corrigir. Ele é enviado também ao cliente do Asaas que já existia sem ele. Mensagens do Asaas sem o prefixo técnico, sem a API key e, para falhas de configuração, rede ou serviço, um texto genérico.

## Integridade

### Revisão de 20/11/2026 23:48 — status: ÍNTEGRO

Escopo: `CheckoutController` (`start`, `show`, `payment`, `pay`, `status`, `cancel`, `siteUrl`, `supportUrl`, `validDocument`/`formatDocument`), `BillingService` (`checkout`, `firstInvoiceUrl`, `cancelPending`, `activatePending`, `reconcile`, `handleWebhook`/`applyPaymentEvent`), `AsaasClient`, modelos `Subscription`, `Payment`, `Plan` e `Account`, `PlanCatalog`, `AccountUsage`, `Pages/Settings/Plan.vue`, middleware `can:account-admin` e `tests/Feature/CheckoutTest.php`. Conferidos sem problema: autorização por administrador em todas as rotas, isolamento entre contas em `status` e `cancel`, plano fora de venda/gratuito/Interno não contratável, o plano mudando só com o pagamento, idempotência do webhook, valores e ciclo vindos do plano, uso e limites iguais aos que barram envios e convites, Http::fake com `preventStrayRequests` em todos os testes.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | **Duas assinaturas.** `BillingService::checkout` não tinha trava por conta: dois envios simultâneos (clique duplo, duas abas) liam "sem pedido", criavam dois pedidos e duas assinaturas no Asaas (e podiam criar dois clientes). O pedido que sobrava continuava `pending` com a assinatura viva lá; pago, virava uma segunda cobrança | `checkout` roda sob `Cache::lock('checkout:ID da conta', 150)` e relê a conta dentro da trava; o envio seguinte espera até 10 s (`services.asaas.checkout_lock_wait`) e reaproveita/substitui o pedido, ou recebe "aguarde". `activatePending` cancela, aqui e no Asaas, qualquer outro pedido da conta ainda pendente |
| 2 | média | **Cancelar pedido** de uma tentativa no cartão que ficou sem resposta do Asaas cancelava só aqui: a assinatura podia existir e já ter cobrado lá, e o pagamento caía num pedido cancelado (plano não ativava) | `cancel` confere antes (`reconcile`): cobrada → ativa o plano e avisa; ainda sem saber → "aguarde"; não chegou ao Asaas (3 min) → cancela. Sem pedido, avisa "Não há pedido aguardando pagamento." em vez de "Pedido cancelado" |
| 3 | média | Qualquer erro "Asaas:" no cartão contava como recusa: chave inválida (401), registro de outro ambiente (404), limite (429) ou rede ao criar o cliente pausavam o cartão da conta após 5 tentativas, disparavam o WhatsApp "cartão recusado" e diziam "use outro cartão" | só 400/422 (`AsaasRequestException`) contam como recusa; o resto não pausa nem avisa |
| 4 | baixa | Mensagens de falha técnica chegavam à pessoa como "sem resposta do servidor (tempo esgotado…)" (em minúsculas) ou "resposta sem identificador do registro" | sem resposta, 429, 5xx e resposta inesperada → "Não foi possível processar o pagamento agora. Tente de novo em alguns minutos."; a descrição do Asaas (4xx) com inicial maiúscula |
| 5 | baixa | Plano na lixeira passava pela validação de `pay` (`exists` ignora `deleted_at`) e respondia 404 em vez do erro no campo | `exists` com `whereNull('deleted_at')` |
| 6 | baixa | CPF/CNPJ informado na página de pagamento não chegava ao cliente do Asaas criado antes sem documento (assinatura pelo painel), e o Asaas não gera cobrança sem ele | `BillingService::syncCustomerDocument` (`AsaasClient::updateCustomer`, `PUT /customers/{id}`) quando o documento muda; falha não impede nada |

**Testes novos** (`tests/Feature/CheckoutTest.php`, todos com `Http::fake` e `Http::preventStrayRequests()`): envios simultâneos da mesma conta (trava presa: nada criado nem enviado ao Asaas; trava solta: um pedido só e o clique duplo reaproveita o Pix; outra conta não espera), pedido pago cancela o pedido que sobrou (DELETE no Asaas) e reentrega do webhook sem efeito, cancelar pedido no cartão sem resposta (outra conta não cancela, "aguarde", conferência que ativa o plano sem DELETE), falhas que não são do cartão (401 seis vezes sem contar recusa, Pix sem rede, regra 400 com inicial maiúscula), plano na lixeira (pagamento, página e `/contratar`), documento enviado ao cliente existente sem criar outro, entrada pelo site só para administradores e planos à venda (quem não administra recebe 403 em Plano e cobrança, pagamento e cancelar).

**Verificações executadas**: `php artisan test` (834 testes: 833 passaram, 1 ignorado; `CheckoutTest` com 16), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e `vite build`: todos passaram.

**Observações**
- `PUT /customers/{id}` segue a referência atual da API v3 ("Atualizar cliente existente"); confirmar com a API key sandbox junto com o restante da pendência do Asaas (`docs/pendencias.md`).
- Desde 23/12/2026, no "acessar como" nada disso passa: ele é só consulta (`ReadOnlyImpersonation`).

