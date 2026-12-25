# Integração SMS (SMS Mais e Comtele)

SMS **da plataforma**, exclusivo do Superadmin, com a **SMS Mais** na frente em todo SMS (decisão do dono de 25/12/2026). Nos **códigos da conta**, gerados e conferidos pelo ODSign, a **Comtele**, pela Rota Premium, é a reserva. O **código do signatário** e todo o resto saem só pela SMS Mais. De 04/12 a 25/12/2026, o Firebase levava os códigos do site; ele saiu por completo em 25/12/2026, sem contingência (`docs/integracoes/firebase-auth.md`), e só aparece como provedor no histórico antigo.

Os SMS da plataforma são (o cadastro público e a verificação em duas etapas saíram em 07/12/2026: o código do cadastro vai só por e-mail e o das duas etapas vem do app autenticador): os códigos de confirmação do celular e de recuperação de senha, o código para entrar, o código do signatário (o código da assinatura), o convite, o lembrete e o documento concluído de envelope (forma de envio **SMS**; o concluído só para quem não tem e-mail) e os lembretes de cobrança. As regras de "só o essencial" são as mesmas do WhatsApp (`docs/integracoes/whatsapp.md`, "Mensagens enviadas"). Contas e usuários **não** conectam o próprio SMS; a quantidade de envios de cada conta segue o plano (`max_sms_month`). Todos os módulos enviam por `App\Services\Sms\SmsService` (avisos) ou `App\Services\Sms\SmsCodes` (códigos), qualquer que seja o provedor.

Documentação conferida:
- **SMS Mais** (11/11/2026): especificação OpenAPI em `https://www.smsmais.com/doc/openapi.yaml` e a página `https://www.smsmais.com/api-sms`. Base `https://smsmais.com`, `Authorization: Bearer {token}` (painel › Configurações › API; o token de homologação começa com `sbx_`).
- **Comtele** (25/12/2026): Painel Novo em `developers.comtele.com.br` (Gateway V4, `https://api.comtele.com.br`, cabeçalho `x-api-key`) e Painel Antigo em `docs.comtele.com.br` (API v2, `https://sms.comtele.com.br/api/v2`, cabeçalho `auth-key`). A Rota Premium e a de Marketing estão em `comtele.com.br/precos-comtele`.

## Códigos da conta (25/12/2026)

O SMS do Firebase levava cerca de 30 s para chegar. O ODSign passou a gerar, guardar e conferir o código, e o provedor só leva o texto. A Comtele foi a primeira da fila por algumas horas de 25/12/2026; no mesmo dia, por decisão do dono, a SMS Mais passou à frente. A comparação daquele dia não vale: os 2 a 8 s da SMS Mais eram o tempo na fila dela, e os 6 s a 10 min da Comtele, a confirmação da operadora. As duas só se comparam pelo tempo até a pessoa digitar o código, com o `sms:test-code`.

| | |
|---|---|
| Onde | Entrar com o celular, **Receber código por SMS** e a confirmação do vínculo com o Google (finalidade `login`), confirmar ou trocar o celular (`phone`) e nova senha (`password`), no site e nos apps. O **código do signatário** e todo o resto não mudam. |
| Código | `PhoneOtpService`: 6 dígitos (`random_int`), só o HMAC-SHA-256 com a chave do app no banco, **5 minutos**, 5 tentativas (a quinta errada encerra o código) e uso único. Só o último código do número vale, seja qual for a finalidade. |
| Limites | Por número: 60 s entre um e outro e 5 por hora. Por conexão (IP): 20 por hora. Só conta o que saiu. Somam-se aos da pessoa (`VerificationCodes`) e aos do login (`PhoneLogin`). |
| Texto | `ODSign: seu código é 123456` e, na última linha, `@app.odsign.com.br #123456`: 54 caracteres, um SMS só, com os acentos ("Remover acentos" não vale aqui). É o padrão das três ações, e cada uma tem o texto dela em Superadmin › SMS › Mensagens (decisão do dono de 25/12/2026, no lugar do texto único). A última linha entra sozinha, e o texto só é salvo com `{{codigo}}` e se couber, com ela, em 160 caracteres: maior, a SMS Mais recusaria e ninguém entraria por ele. |
| Reserva | Recusa certa da SMS Mais (token, saldo, número, fora do ar): o **mesmo código** sai pela Comtele no mesmo pedido, e a SMS Mais fica em pausa quando o problema é dela. **Aceito e não entregue** (`FollowSmsCode`): aos 5, 10, 20, 40, 60, 90, 120, 150 e 180 s do envio, a situação é consultada; se a operadora não entregou, o mesmo código sai pela Comtele, uma vez, desde que ainda valha, não tenha sido usado e não haja um mais novo. Sem notícia, nada é reenviado. Sem resposta ao envio (8 s), a consulta sai 10 s depois, e quem pedir outro código nos 2 minutos seguintes o recebe pela Comtele. |
| Prioridade | O código sai no próprio pedido da pessoa, sem fila. As conferências dele vão na fila `codes`, à frente de todas nos dois workers. A API da SMS Mais não tem parâmetro de rota: a Rota Premium que ela anuncia, se valer para esta conta, é ligada por ela. |
| Telas | Sem o reCAPTCHA nem conexão com o Google. As respostas e os endereços são os mesmos (`LoginHandoffs::complete` e `DeviceSessions::open`); muda só o `ttl`, de 10 para 5, que as telas e os apps já leem da resposta. |
| Registros | O histórico guarda o provedor, o identificador do envio, a situação, a hora em que o SMS saiu do provedor e a da entrega, quando ele a diz, com o código mascarado. A mensagem de erro da Comtele é limpa antes de ir ao histórico e ao log: sem a chave, o texto, o código nem o número inteiro (`ComteleClient::hide`). |

**A última linha e a sugestão do código.** O iPhone só sugere um código com `@dominio` no site desse domínio, nos subdomínios e nos aplicativos **associados a ele** ([Apple](https://developer.apple.com/documentation/security/enabling-autofill-for-domain-bound-sms-codes)). O app do iPhone é associado só a `app.odsign.com.br` (`ios/ODSign/Supporting/*.entitlements`), e no Chrome do Android o preenchimento pela WebOTP pede o domínio exato da página: por isso o padrão é `app.odsign.com.br` (decisão do dono de 25/12/2026). Com `odsign.com.br`, a sugestão só funcionaria no Safari. `PHONE_OTP_DOMAIN` troca o domínio; vazio, a linha não vai, e o celular sugere só pelo texto.

### Quanto o SMS demora, e a rota da SMS Mais

Conferido em 25/12/2026 na API, no painel, na documentação e no site da SMS Mais, com os SMS desta conta desde 11/11/2026. A amostra é pequena.

- **A hora da entrega é a da confirmação da operadora, e não a da chegada.** Um código digitado 13 s depois do pedido só foi confirmado aos 55 s. Até a manhã de 03/12/2026, quase toda confirmação vinha em 1 a 9 s; desde a noite daquele dia, leva de 53 s a 33 min e só aparece na virada do minuto (a SMS Mais diz que trata o retorno das operadoras em lotes). O que conta é o tempo do pedido até a pessoa digitar o código.
- **Onde vai o tempo.** A SMS Mais aceita o pedido em menos de 1 s, segura o SMS de 2 a 9 s na fila dela e o entrega à operadora; o resto é a rota. Do pedido até digitar foram 9 a 27 s antes de 03/12/2026 e 13 a 149 s depois. No ODSign não sobra o que encurtar.
- **A rota não se escolhe daqui.** O envio não tem campo de rota, prioridade nem validade, e o painel não mostra essa opção. A **Rota Premium** só é oferecida no programa de revenda da SMS Mais (`smsmais.com/revenda.php`): para códigos, com prioridade máxima, remetente dedicado e preço por rota. O blog dela diz que o suporte configura a rota conforme a necessidade: quem pode ligá-la nesta conta é ela.

### O transporte

| | Painel Novo (`COMTELE_API=v4`, o padrão) | Painel Antigo (`COMTELE_API=v2`) |
|---|---|---|
| Envio | `POST /messages/sms/send` com `receivers` (lista, com o 55), `message`, `route`, `tag` e `custom` | `POST /send` com `Receivers` (texto, DDD e número, **sem** o 55), `Content` e `Sender` |
| Rota Premium | vai em cada envio (`route`): a de `COMTELE_ROUTE` ou, sem ela, a que se chama Premium em `GET /routes`, guardada por um dia. Sem nenhuma, nada sai por outra rota: a Comtele recusa e a equipe é avisada | não há parâmetro: a rota é a da conta, ligada pela Comtele |
| Remetente (`COMTELE_SENDER`) | `tag` | no começo do `Sender` |
| Identificador do ODSign | `custom` | no fim do `Sender` |
| Saldo | `GET /balance`, em R$, também antes de cada envio: sem saldo para um SMS, a Comtele aceita o pedido e ele não sai (25/12/2026) | `GET /credits`, em créditos, também antes de cada envio |
| Situação | webhook de status | callback de status |

O remetente só identifica o envio nos relatórios da Comtele: quem recebe não o vê, e por isso o texto começa com o nome do sistema. O `tokenmanager` (v2) e o `Create API Token` (v4), em que a Comtele guarda e confere o código, não são usados. Só saem celulares do Brasil.

### Configuração na Comtele (passo a passo)

1. **Painel**: quem entra por `portal.comtele.com.br` usa o Novo; por `sms.comtele.com.br`, o Antigo. Os erros de 10/11/2026 (falta da rota) indicam que a conta daqui era do Novo.
2. **Chave**: no Novo, Configurações › Chaves de API (se a conta limitar os IPs, autorize o deste servidor); no Antigo, API › Chave de API. A de 11/2026 foi apagada do ODSign em 04/12.
3. **Rota Premium**: no Novo, precisa estar entre as rotas da conta; no Antigo, peça à Comtele.
4. **No ODSign**, pelo `.env` ou por **Superadmin › SMS › Conexão › Comtele** (com a integração ligada, o painel vale no lugar do `.env` inteiro). **Testar conexão** mostra o saldo e a rota, avisa quando ela não parece ser a Premium e não envia nada.
5. **Webhook de status** (opcional, dá a hora da entrega): `APP_URL/webhooks/comtele/{token}`. O token é gerado ao salvar no painel ou vem do `COMTELE_WEBHOOK_TOKEN` (20 a 80 letras e números). A Comtele não assina os avisos: o token da URL é a autenticação. As respostas das pessoas são ignoradas.

| Variável | O quê |
|---|---|
| `COMTELE_API_KEY` | chave da API |
| `COMTELE_SENDER` | identificação nos relatórios (padrão `ODSign`) |
| `COMTELE_API` | `v4` (padrão) ou `v2` |
| `COMTELE_ROUTE` | ID da Rota Premium, só se ela não tiver "Premium" no nome |
| `COMTELE_WEBHOOK_TOKEN` | token da URL do webhook |
| `PHONE_OTP_DOMAIN` | domínio da última linha (padrão `app.odsign.com.br`) |

### Testar com um número real

Com a chave da SMS Mais (ou a da Comtele) preenchida:

```
docker compose exec app php artisan sms:test-code 11987654321 --vezes=5
docker compose exec app php artisan sms:test-code 11987654321 --provedor=comtele
```

Manda um código por vez pela SMS Mais ou, com `--provedor=comtele`, pela reserva, pede para digitar o que chegou e mostra quanto levou (com o tempo de digitar) e, na SMS Mais, aos quantos segundos o SMS saiu dela: o resto é a rota. Cada SMS é pago. Depois, o fluxo inteiro: entrar pelo celular, no site e nos apps. No Painel Novo, `GET /reports/messages/sent?startDate=AAAA-MM-DD&limit=N` mostra a rota e a hora em que cada SMS foi criado, enviado e atualizado, também sem o webhook.

O tempo dos códigos de verdade (PostgreSQL). Não use `delivered_at`: é a hora da confirmação e, nos SMS de antes de 25/12/2026, muitas vezes a da saída.

```sql
-- O que a pessoa espera: do pedido até digitar.
select count(*), percentile_cont(0.5) within group (order by extract(epoch from consumed_at - created_at)) as mediana_s
from sms_codes where subject_type = 'user' and attempts > 0 and consumed_at is not null and created_at > now() - interval '30 days';

-- A fila da SMS Mais: do pedido até o SMS sair dela.
select count(*), percentile_cont(0.5) within group (order by extract(epoch from sent_at - created_at)) as mediana_s
from sms_messages where provider = 'smsmais' and sent_at is not null and action in ('login_code', 'phone_verification', 'password_reset') and created_at > now() - interval '30 days';
```

### Pôr no ar

1. **Política de privacidade** com a Comtele: publicada em 25/12/2026, versão 2.18.3 (`docs/legal/textos-2.18.3.md`).
2. **Publicar o código** (`docs/instalacao.md`), com o `npm run build` e a fila e o agendador reiniciados. A troca vale na hora. Os workers precisam ouvir a fila `codes` (`docker compose up -d queue queue-fast`).
3. **Chave** em Superadmin › SMS › Conexão › Comtele, **Testar conexão** e o `sms:test-code`, de preferência com celulares das quatro operadoras.
4. Um acesso de verdade pelo celular no site, no iPhone e no Android. Superadmin › SMS › Histórico mostra o provedor **SMS Mais** (ou **Comtele**, quando a reserva entrou).
5. **Central de ajuda** (`docs/site-e-ajuda.md`), junto com o passo 2: os 10 minutos viram 5 em `confirmar-celular`, `entrar-e-recuperar-senha` e `codigo-nao-chegou`, e `protecao-de-dados` deixa de citar o Google na confirmação do celular. Os artigos do código de assinatura não mudam.

## SMS Mais

A SMS Mais é o provedor dos avisos (convite, lembrete, concluído, cobranças), de todos os códigos. A estrutura de ordem, liga/desliga e pausa de `SmsProviders` continua genérica, com um provedor só na ordem de todos os SMS (a Comtele fica fora dela, depois da SMS Mais e só nos códigos da conta).

| | SMS Mais |
|---|---|
| Envio | `POST /send` com `{"messages":[{"id": ext_id, "destinations":[{"to":"5511..."}], "msg": texto}]}` e `Idempotency-Key` = ext_id |
| Envio em dobro | o mesmo `ext_id` não duplica a mensagem |
| Tamanho | até 160 caracteres (sem o SMS longo contratado); acima disso `chars_exceeded` (falha com a explicação) |
| Saldo | `GET /saldo` (R$, preço do SMS, SMS equivalentes); saldo insuficiente recusa o lote com HTTP 402 sem inserir nada |
| Situação | webhook de entrega (lista de `{externalid, delivery, data_entrega}`) e consulta `GET /status?ext_id=` (404 = não recebeu) |
| Respostas (MO) | `GET /buscar_respostas` (lidas de hora em hora) |

Liga/desliga em **Superadmin › SMS › Visão geral › Provedores de envio** (`settings`: `sms.providers.order`, `sms.providers.disabled`).

Cada envio (`SmsService::deliver`) anota cada tentativa em `sms_messages.attempts` (provedor, quando, desfecho, detalhe); a situação que o provedor dá na recusa (`invalid_number`, `optout`) fica em `provider_status` e decide o texto do sino do remetente; `sms_messages.provider` guarda quem aceitou (`smsmais` ou `comtele`; `firebase` nos códigos de 04/12 a 25/12/2026). Desfechos (`SmsException`):

- **Recusa certa** (`rejected`: credencial recusada, sem saldo, número ou texto recusado, opt-out) e **fora do ar** (`unavailable`: sem conexão estabelecida, HTTP 408/429/5xx): nada saiu. Quando o problema é da conta ou do serviço, o provedor entra em **pausa** (15 min para 401/402/403, 2 min para indisponibilidade) e volta com um envio aceito, com o teste da conexão, com o saldo atualizado (`sms:sync`), ao salvar a credencial ou com "Retomar agora". Avisos da fila tentam de novo depois.
- **Sem confirmação** (`uncertain`: tempo de resposta esgotado depois de enviado, HTTP 504/520/524, resposta 200 que não dá para interpretar): o provedor pode ter aceitado, então nada é reenviado na hora. A mensagem fica "Sem confirmação" (conta na cota, por cautela) e `SmsService::reconcile` consulta a SMS Mais pelo identificador: achou, segue a situação dela; não achou, envia de novo pela própria SMS Mais (o mesmo `ext_id` não duplica). Para códigos, a conferência é agendada para 10 s depois (o código continua valendo); para avisos, é a própria fila (30 s, 2 min, 10 min). O que já não serve não é reenviado: código vencido (10 minutos; 5 nos da conta pela Comtele) ou aviso que perdeu o sentido (22/12/2026).
- **Identificador** (`SmsMessage::externalId()`): `odsign-{id}-{hmac8}` com a chave do app e a data de criação, para dois ambientes (ou um banco recriado) na mesma conta do provedor não repetirem identificadores (a SMS Mais descartaria o segundo como duplicado).
- **Consulta da situação** (`SmsMaisClient::lookup`): só o HTTP 404 quer dizer "não recebeu" (e libera o reenvio). Resposta 200 vazia ou que não dá para interpretar é `SmsException` `uncertain`: a mensagem continua "Sem confirmação" e nada é reenviado; no `sms:sync`, essa mensagem vai para o fim da fila de consultas e as demais seguem.
- As credenciais são lidas na hora do envio (`SmsProviders`, integração ativa > `.env`): a fila, que roda sem parar, usa na hora o que o Superadmin muda.

## Plano de implementação (como foi feito)

| Etapa | O que entrou |
|---|---|
| Conexão | Superadmin › SMS › **Conexão** (`?tab=conexao`; até 17/11/2026 em Integrações › SMS Mais, cujo link antigo leva para cá): o cartão da SMS Mais (token, SMS longo, token do webhook gerado ao salvar, o teste e a URL do webhook) e o da **Comtele**. Salvar e testar usam as rotas de Integrações (`superadmin.integrations.update`/`test`, mesma validação). Cifrado no banco, mascarado na tela, `.env` como alternativa para a SMS Mais. A lista de Integrações só mostra a situação e leva para cá. |
| Painel | Superadmin › SMS (aberto por Integrações › SMS Mais › Configurar, módulo `superadmin.integrations`), com as mesmas abas do WhatsApp: Visão geral (primeiros passos, provedores, conta, remover acentos; Configurar leva à Conexão), Mensagens (`?tab=actions`: texto de cada ação com variáveis, prévia, partes, ligar, teste, "Ligar todas"), Histórico (`?tab=messages`: texto enviado com código e link mascarados, partes, entrega, respostas, provedor), **Envios com falha** (`?tab=falhas`) e Conexão. |
| Ações | Conta e acesso: confirmação do celular, recuperação de senha, código para entrar. Destinatários: código do signatário (o da assinatura e, em envelopes antigos, o de abrir), convite (também reenvio e correção), lembrete (também o aviso de expiração), concluído (só sem e-mail, inclusive apenas cópia). Cobranças: lembrete de vencimento e cobrança em atraso. Desde 11/11/2026 sem reenvio/expiração/cópia próprios, recusado, anulado, expirado e avisos ao remetente, e desde 07/12/2026 sem o código do cadastro nem o da verificação em duas etapas (`SmsActions::RETIRED`, só para dar nome ao histórico). |
| Cadastro público | Sem SMS desde 07/12/2026: o código vai só por e-mail (`docs/modulos/cadastro-publico.md`). |
| Forma de envio | Tela Preparar: E-mail, WhatsApp ou SMS por destinatário (`recipients.channel`) e, junto, a forma de autenticação (`recipients.auth_method`): "Código por SMS" manda o código da assinatura pela ação **Código do signatário**. Detalhes em `docs/modulos/auth-document.md`. |
| Cota | `plans.max_sms_month` (0 = não incluído, vazio = ilimitado) e limite personalizado por conta; consumo na Visão 360° da conta e na tela Preparar. |
| Cobranças | Superadmin › Cobranças › Lembretes por SMS: dias antes do vencimento (exceto assinaturas no cartão) e dias de atraso; comando `billing:sms-reminders` às 09:00 de Brasília. |
| SMS Mais (11/11/2026) | `SmsProvider` (contrato), `SmsMaisClient`, `SmsProviders` (ordem, liga/desliga, credenciais lidas na hora, pausa) e `SmsException` (recusa, fora do ar, sem confirmação); tentativas e provedor em `sms_messages`; "Sem confirmação" conferido pela consulta da situação; webhook `POST /webhooks/smsmais/{token}`; `sms:sync` com saldo, situação e respostas. Job da fila com payload cifrado (`ShouldBeEncrypted`). |
| Firebase e fim da Comtele (04/12/2026) | `FirebasePhoneAuth`, o desvio em `SmsCodes` (`send`, `fallback`, `verify`), `VerificationCodes::guard/issue`, `IdTokens::firebasePhone`, `DeleteFirebaseUser`, `SmsFallbackController`, colunas `sms_codes.via` e `sms_message_id`, `lib/firebaseSms.ts` e as telas de código (celular e assinatura). A Comtele saiu por completo. |

## Configuração na SMS Mais (passo a passo)

1. **Token**: no painel da SMS Mais, Configurações › API (gerado logo após o cadastro). Para testar sem cobrança, gere um token de homologação em "Ambiente de homologação" (`sbx_...`, exibido uma vez): só o celular verificado da conta recebe SMS de verdade (com o prefixo "[HOMOLOGACAO]", até 20 por dia).
2. **Superadmin › SMS › Conexão › SMS Mais**: cole o token, ligue "Ativa no painel", salve (o token do webhook é gerado) e **Testar conexão** (traz saldo, preço e SMS equivalentes). Marque "SMS longo contratado" só se a conta tiver (sem ele, até 160 caracteres).
3. **Webhook**: no painel da SMS Mais, em API & Integrações, cadastre a URL de Superadmin › SMS › Conexão › SMS Mais (`APP_URL/webhooks/smsmais/{token}`) no webhook de entrega. O campo de token de lá pode ficar vazio; se preenchido, use o mesmo token do fim da URL (ele chega em `Authorization: Bearer` e precisa bater). Sem webhook, a situação é consultada de hora em hora (`sms:sync`). Se o token vazar, apague o campo **Token do webhook** e salve: um novo é gerado e a URL antiga passa a ser recusada (informado à mão, de 20 a 80 letras e números).
4. **Mensagens**: revise os textos em Superadmin › SMS › Mensagens e ligue as ações (ou "Ligar todas"). Para confirmar o celular por SMS antes de liberar o app, ligue "Exigir antes de liberar o app" na ação Confirmação do celular.
5. **Cadastro público**: Superadmin › Configurações gerais › Cadastro público: ligue, escolha o plano das novas contas e informe os links dos Termos de Uso e da Política de Privacidade.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Sms\SmsCodes` | códigos por SMS: `send` e `verify` (os da conta, por `PhoneOtpService`; o do signatário, pela SMS Mais) e `ttl` (minutos por finalidade). |
| `App\Services\Sms\PhoneOtpService` | códigos da conta gerados e conferidos aqui (25/12/2026): `on` (a flag), `handles` (finalidade) e `sends` (ação), `text` (o texto da ação com a `lastLine`), `send` (intervalo e limites do número e da conexão, e o anterior deixa de valer) e as regras do `VerificationCodes` com 5 minutos. Quem chama continua no `SmsCodes`. |
| `App\Jobs\FollowSmsCode` | conferência de um código aceito, na fila `codes` (`SmsService::follow`, `followUp`, `FOLLOW_SECONDS`): não entregue, sai pela reserva, uma vez; o texto vai cifrado. |
| `App\Services\Sms\ComteleClient` | a reserva dos códigos da conta, nos dois painéis, com o saldo conferido antes do envio: `send` (só celular do Brasil), `account` (saldo, rotas e a em uso), `routes`; 3 s para conectar e 8 s de resposta; `STATUS_MAP`/`FAILURES` da situação. |
| `App\Services\Sms\SmsProvider` | contrato dos provedores: `configured`, `hasKey`, `maxChars` (null = SMS longo), `supportsLookup`, `send` (`request_id`, `note`, `pause`), `account` (saldo), `lookup` (situação pelo identificador; null = não recebeu). |
| `App\Services\Sms\SmsMaisClient` | `fromCredentials` (`token`, `long_sms`), `sandbox` (token `sbx_`), `send` (`POST /send`, item com `id` = identificador, `destinations` [`to` só dígitos com 55], `msg`; `Idempotency-Key`), `account` (`GET /saldo`), `lookup` (`GET /status?ext_id=`, 404 = null; a hora é a da saída, `sent_at`), `replies` (`GET /buscar_respostas?desde_id=`), `events` (payload do webhook), `time` (horário de Brasília → UTC); `STATUS_MAP`/`FAILURES` da situação de entrega. |
| `App\Services\Sms\SmsException` | erro do provedor, traduzido e sem a credencial: `outcome` (`rejected`, `unavailable`, `uncertain`), `pause`, `transient()`, `uncertain()`, `publicMessage()`; `connection()` separa "sem conexão" (não saiu) de "sem resposta" (pode ter saído) pela exceção do Guzzle (`ConnectException`). |
| `App\Services\Sms\SmsProviders` | ordem e liga/desliga (`order`, `enabled`, `save`), credenciais lidas na hora (`credentials`, `source`: painel/.env), `client`, `route` (ligados e prontos para a ação, os em pausa por último; a Comtele depois da SMS Mais, só nos códigos da conta), `pause/paused/resume` (cache `sms.pause.{provedor}`). |
| `App\Services\Sms\SmsService` | `status/ready/resolve` (ação pronta ou a reserva), `quota/hasQuota/senderOptions`, `compose` (texto enviado e o do histórico com código e token mascarados; acentos removidos por padrão), `sendNow` (códigos, síncrono; sem confirmação agenda a conferência), `queue` (avisos e lembretes, job `SendSmsMessage` com 3 tentativas; aviso de envelope sem a ação pronta fica registrado como "Falhou"), `notifyRecipient` (só forma de envio SMS; a trilha registra o envio no aceite, `QueuedNotices`, `docs/integracoes/mail.md`), `deliver`, `reconcile` (sem confirmação), `check` (consulta manual), `syncStatuses`/`syncReplies` (de hora em hora), `refreshSnapshot`/`snapshot`, `handleSmsMaisWebhook`, `handleComteleWebhook`, `applyProviderStatus` (regra única de avanço da situação), `webhookToken/webhookUrl`. |
| `SmsActions` / `SmsText` | catálogo (grupo, variáveis, cota, reserva, variáveis obrigatórias e texto padrão); variáveis `{{nome}}`, remoção de acentos e partes (160/153 no GSM-7, 70/67 em Unicode). Frontend: `resources/js/lib/sms.ts` com as mesmas regras. |
| `VerificationCodes` | códigos de 6 dígitos (HMAC, 10 min, 5 tentativas, 60 s, 5 por hora) compartilhados com o WhatsApp e o e-mail; `guard` (intervalo e limite) e `issue` (gera e entrega). Tabela `sms_codes` (com `via` e `sms_message_id` desde 04/12/2026). |
| `PhoneVerification` | canais prontos (WhatsApp/SMS) para confirmação do celular e recuperação de senha; `required()` junta a exigência do WhatsApp e a do SMS. |
| `App\Services\Billing\BillingReminders` | configuração (`billing.sms_reminders`), regra de forma de pagamento automática (assinatura no cartão), `run()` idempotente por etapa e destinatários (administradores com celular, os confirmados primeiro). |
| Controllers | `Superadmin\SmsController` (provedor: liga/desliga, retomar, consulta de situação; credenciais pelas rotas de Integrações), `SmsWebhookController` (`POST /webhooks/smsmais/{token}` e `/webhooks/comtele/{token}`), `Auth\PhoneVerificationController`, `Auth\PasswordController` (`/esqueci-senha/sms`), `SigningController` (`/assinar/{token}/sms[/enviar]`, `/assinar/{token}/token/enviar`), `Superadmin\BillingController::reminders`. |
| `php artisan sms:test-code {celular} [--provedor=] [--vezes=]` | manda um código de verdade pela SMS Mais (ou pela Comtele, `--provedor=comtele`), sem mexer na flag, e mede quanto leva (`App\Console\Commands\SmsTestCode`). |
| Agendador | `billing:sms-reminders` (12:00 UTC), `sms:sync` de hora em hora (saldo, com as rotas da Comtele; situações sem webhook das últimas 48 h e as respostas), `signup:prune` (04:00 UTC). |
| Tabelas | `sms_actions`, `sms_messages` (histórico, cota, etapas dos lembretes, `provider` e `attempts`), `sms_codes`, `signups`; `recipients.channel/auth_method/sms_auth`, `plans.max_sms_month`. |
| Configuração | `services.smsmais` (`SMSMAIS_TOKEN`, `SMSMAIS_LONG_SMS`, `SMSMAIS_WEBHOOK_TOKEN`), `services.comtele` e `services.phone_otp` (tabela na seção da Comtele); com a integração ativa no painel, ela vale no lugar do `.env`, menos o domínio, só no `.env`. |

## Regras importantes

- **O que sai e quando** (22/12/2026): os códigos (`sms_codes`, como os do WhatsApp e do e-mail) saem todo dia com mais de 30 dias (`PrunesCodes`, no `model:prune` das 04:10 UTC). Excluir o envelope, o usuário ou a conta tira do histórico o celular, o texto, a resposta e os identificadores do provedor, e a resposta que chegar depois é ignorada; a linha fica, porque conta na cota (`PersonalTraces`).
- **Códigos e links no histórico**: `sms_messages.body` guarda o texto com o código trocado por `******` e o token do link pessoal cortado (os 3 primeiros caracteres: `app.odsign.com.br/s/k3J…`). O texto completo só existe no envio (e no job da fila, para avisos).
- **Celular**: só dígitos com DDI (`App\Support\Phone`), enviado como está (`5511987654321`).
- **O celular da conta nunca vai ao navegador** no código para entrar e na recuperação de senha: quem fala com o provedor é o servidor.
- **Um SMS só** (22/12/2026): o texto cabe sempre em 160 caracteres (`SmsService::shrink`): encurta com "..." o assunto, a empresa, o nome de quem enviou e o nome da pessoa, nesta ordem e com um mínimo de cada um, nunca o link nem o código. Só passa disso um texto editado que já é longo sem as variáveis (a tela Mensagens avisa).
- **O que se pede**: `{{acao}}` no convite e no lembrete (assinar, visualizar, aprovar, homologar ou confirmar o recebimento); texto editado sem ela vale só para quem assina (22/12/2026).
- **Teto do plano** (23/12/2026, o mesmo no WhatsApp; `ChannelCeilingTest`): vale no convite, no reenvio, no lembrete, no concluído, na API, nos apps e no envio em massa. O envelope só sai se couberem os convites **e um código para cada pessoa** que assina com ele. Com a cota esgotada depois do envio, quem assina ainda recebe o código, para não travar, até 3 por mês (`SmsService::CODES_OVER_QUOTA`), e eles contam na cota.
- **Forma de envio SMS**: grava só o celular (e-mail vazio) e `channel = sms`; convite, lembretes e o documento concluído vão por SMS (SMS Mais), nunca pelo WhatsApp. Só aparece quando o convite por SMS está pronto e incluído no plano; `EnvelopeService::sendErrors` barra o envio se deixar de estar ou se a cota restante não comportar os convites.
- **Remetente**: não recebe avisos por SMS nem pelo WhatsApp (tem e-mail).
- **Nunca em dobro**: a SMS Mais só reenvia com o mesmo identificador, depois da consulta mostrar que ela não recebeu.
- **Código do signatário** (`signing_code`): leva o código da assinatura da forma de autenticação "Código por SMS" (`SigningService::sendToken`, `POST /assinar/{token}/token/enviar`, disparado quando o signatário clica em **Assinar**; finalidade `signing`) e, em envelopes antigos com `sms_auth`, o código para abrir o documento. O texto padrão da SMS Mais não leva o assunto do documento (cabe sempre em 160 caracteres). O "Código por SMS" só aparece disponível em Preparar com essa ação pronta, incluída no plano e com cota no mês (`EnvelopeService::authOptions`); `sendErrors` barra o envio se deixar de estar.
- **Cota**: contam convite, lembrete, documento concluído e o código do signatário (cada token, inclusive os reenvios); não contam confirmação do celular, recuperação de senha, código para entrar e lembretes de cobrança; falhas, não enviados e cancelados não contam. Cota esgotada: avisos ficam "Não enviado". O código de um envelope já enviado sai mesmo assim (`force`).
- **Webhook da SMS Mais**: token da URL comparado em tempo constante (sem token configurado, 404); `Authorization: Bearer`, quando vem, precisa ser o mesmo token (senão 401); mensagem achada pelo `externalid` e só se saiu pela SMS Mais; `Delivered`/`Sent` avançam, `Undelivered`/`Expired`/`Invalid`/`Blocked`/`Rejected`/`Not sent` viram "Falhou" com a explicação, `Duplicate` é ignorado; `data` vira a hora da saída e `data_entrega`, a da entrega (horário de Brasília). A consulta só traz `data`: a entrega que ela conta fica sem hora até o webhook.
- **Lembretes de cobrança**: antes do vencimento só para faturas pendentes que não sejam de assinatura no cartão de crédito; em atraso para vencidas ou pendentes com vencimento passado. A paga ou cancelada enquanto a fila estava parada não é cobrada. Cada etapa sai uma vez por fatura; sem administrador com celular, fica um registro "Não enviado".
- **Código para entrar** (`login_code`, finalidade `login`, 13/11/2026): **Receber código por SMS** no login e a confirmação única do primeiro Continuar com o Google numa conta já usada. Só sai para o celular confirmado de um usuário ativo, com a funcionalidade `login.sms` ligada e que não seja Superadmin; a resposta é sempre a mesma e há um limite de 10 pedidos por conexão e hora. Registro do módulo: `docs/modulos/login-sms.md`. Desde 24/12/2026, a mesma ação leva o código de quem entra com o celular confirmado e pede o SMS (`login.phone`, também para o Superadmin; `docs/modulos/login-telefone.md`).
- **Verificação em duas etapas**: sem SMS desde 07/12/2026, pelo app autenticador ou, desde 11/12/2026, pelo WhatsApp (`docs/estrategia-login.md`, seção 11). A ação `two_factor_code` e a finalidade `two_factor` saíram; os SMS antigos ficam no histórico.
- **Sem o endereço no SMS de código** (08/12/2026): o código aparece uma vez só, no texto da ação. A linha final `@host #código` (13/11/2026), para o preenchimento automático só no endereço certo, saiu, porque a pessoa via o código junto do endereço. O celular ainda pode sugerir o código pelo texto. Exceção desde 25/12/2026, por nova decisão do dono: os códigos da conta gerados aqui levam a linha com `@app.odsign.com.br`.
- **Remover acentos** (Superadmin › SMS › Visão geral): ligado por padrão; sem acentos cada parte tem 160 caracteres, com acentos 70. O texto dos códigos da conta sai com os acentos, por qualquer provedor, e passar de 70 caracteres com eles custa duas partes (a prévia diz).

## Testes

`tests/Feature/PhoneOtpTest.php` (Comtele e SMS Mais simuladas): solicitar e conferir no site e nos apps, com o texto exato; celular e senha; resposta igual com e sem conta; código errado, vencido aos 5 minutos, na quinta tentativa errada, usado de novo e de outra finalidade; só o último do número; intervalo de 60 s, limites por número e por conexão e o que não saiu sem contar; reserva pela SMS Mais, sem confirmação, fila atrasada (código vencido não sai de novo), a operadora que leva minutos para dizer que não entregou, o código já usado, que não sai de novo, e só a Comtele; o código de quem assina intacto; nenhuma tela falando com o Google; e nada com o código no log ou no histórico. `tests/Feature/ComteleTest.php`: o corpo do pedido nos dois painéis, a Rota Premium (achada, configurada e ausente), cada recusa, sem conexão e tempo esgotado, a mensagem de erro sem segredos, o webhook, o Superadmin, o `sms:sync` e o `sms:test-code`.

`tests/Feature/SmsProvidersTest.php` e `tests/Feature/SmsIntegrationTest.php` (todos com `Http::fake` e `Http::preventStrayRequests()`): cliente da SMS Mais (Bearer, ext_id e `Idempotency-Key`, saldo, consulta com 404 e cada falha classificada), pausa, sem confirmação e conferência, webhook da SMS Mais, a hora da saída e a da entrega, `sms:sync`, painel (salvar e testar, liga/desliga, retomar), texto, acentos e partes, forma de envio SMS com cota, código do signatário, confirmação do celular e recuperação de senha por SMS, lembretes de cobrança e limites de SMS em planos e contas.

## Pendências

- **Provedores** (25/12/2026): recarregar a Comtele, que está com o saldo zerado (os códigos ficam sem reserva); perguntar à SMS Mais o que mudou em 03/12/2026, em que rota está a conta e se a Rota Premium pode ser ligada nos códigos; e medir as duas com o `sms:test-code` em celulares das quatro operadoras.
- **Política de privacidade** (25/12/2026): a 2.18.4 descreve a SMS Mais na frente e a Comtele de reserva nos códigos da conta, sem o Google (`../legal/textos-2.18.4.md`).
- **Política de privacidade e Acordo de tratamento de dados** (site, fora deste repositório): citam o Google desde a 2.14 (08/12/2026, `docs/legal/textos-2.14.md`). O Acordo prevê o Google como suboperador no código do signatário a partir de 07/01/2027, mas ele não é usado ali: desde 25/12/2026, esse código sai só pela SMS Mais, e a tela de assinatura não abre conexões com o Google.
- SMS Mais em produção (04/12/2026): ativa, entregando, **sem SMS longo** (até 160 caracteres). O convite padrão com o link curto (`APP_URL/s/{token}`, token de 11 caracteres) fica em torno de 126 caracteres; assunto e nomes longos são encurtados (22/12/2026), e só um texto editado longo pode passar de 160 e falhar com a explicação (a tela Mensagens avisa). O webhook de entrega está funcionando (conferido em 25/12/2026); sem ele, a situação segue pelo `sms:sync` de hora em hora.
- Decisão de produto: signatário com "Código por SMS" (ou, em envelopes antigos, "Exigir código por SMS") fica sem assinar se o SMS deixar de estar pronto depois do envio. É a mesma regra do WhatsApp. O remetente pode corrigir o envelope (enquanto ninguém assinou) e escolher outra forma de autenticação.
- O job `SendSmsMessage` leva o texto completo (link pessoal, código) no payload da fila e o cifra (`ShouldBeEncrypted`), como os do WhatsApp (22/12/2026) e os e-mails.

## Integridade

### Revisão de 11/11/2026 10:10 — status: ÍNTEGRO

Escopo: `SmsMaisClient` (envio com `ext_id` e `Idempotency-Key`, saldo, consulta, respostas, eventos do webhook), `ComteleClient` (Painel Novo e Antigo, saldo, rotas, envio, cancelamento), `SmsException` (desfechos e pausa), `SmsProviders` (ordem, liga/desliga, credenciais lidas na hora, pausa em cache), `SmsService` (situação, reserva, cota, texto mascarado, `sendNow`, `queue`/`notifyRecipient`, `deliver`, `reconcile`/`check`/`syncStatuses`, `syncReplies`, retrato, webhooks e `applyProviderStatus`), `SmsActions`, `SmsText`, `SmsCodes`/`VerificationCodes`, `SmsMessage` (identificador, cota, tentativas), job `SendSmsMessage`, `Superadmin\SmsController`, `SmsWebhookController`, `SignupController`/`SignupService`, `PhoneVerificationController`, `PasswordController` (SMS), `SigningController` (código por SMS), `BillingReminders` e `billing:sms-reminders`, `sms:sync`, `IntegrationController` (salvar/testar SMS Mais e Comtele), `EnvelopeService::sendErrors`, `Notifier::mobile`, rotas e telas Superadmin › SMS (gaveta do provedor, histórico) e Integrações.

Conferido sem problema: rotas do Superadmin em `superadmin:integrations` (lembretes de cobrança em `superadmin:billing`); tokens dos dois webhooks comparados com `hash_equals` (sem token, 404) e Bearer da SMS Mais conferido quando vem (401); a reserva só envia depois de recusa certa ou pedido que não chegou; "sem confirmação" nunca vai para outro provedor (a fila relança só quando o provedor tem consulta; a Comtele espera o webhook); reenvio pela SMS Mais com o mesmo identificador só depois do 404 da consulta; situação que só avança nos dois provedores; credenciais lidas a cada requisição ou job (instância nova de `SmsProviders`); token e API key escondidos nos erros (`hide()`), mascarados na tela e fora dos logs; código e token do link mascarados em `sms_messages.body`; cota só nas ações de envelope, sem falhas, não enviados e cancelados, com o código do signatário em `force`; plano com 0 esconde a opção SMS e barra o envio; cadastro só com celular brasileiro, 6 códigos por IP/hora e por número/dia, armadilha para robôs, e-mail e celular conferidos de novo na criação, celular confirmado = o que recebeu o código.

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | média | `SmsMaisClient::lookup` tratava qualquer resposta 200 sem linha legível (lista vazia, texto, JSON estranho) como "a SMS Mais não recebeu". O `reconcile` então reenviava e, se a SMS Mais recusasse esse reenvio (ex.: 402), a Comtele mandava o SMS, que podia ter sido aceito no primeiro pedido (envio em dobro). No `sms:sync`, um "não recebeu" falso marcava como "Falhou" um SMS que pode ter saído. | Só o 404 é "não recebeu"; resposta 200 sem situação vira `SmsException` `uncertain` (continua sem confirmação, nada é reenviado). No `sms:sync`, essa resposta só manda a mensagem para o fim da fila de consultas e as demais seguem (antes, qualquer erro parava a rodada). |
| 2 | baixa | Webhook da Comtele: a busca pelo `messageId` (`provider_message_id`/`request_id`) olhava todos os SMS e pegava o primeiro. Quando o id interno de um SMS da SMS Mais coincidia, o aviso era descartado e o SMS da Comtele ficava sem a situação. O formato antigo `odsign:{id}` (sem HMAC) também valia no webhook da SMS Mais, que nunca o usou. | A busca pelo `messageId` fica só entre os SMS da Comtele (e os antigos, sem provedor). `SmsMessage::findByExternalId` aceita o formato antigo só com `legacy: true`, usado apenas no webhook da Comtele. |
| 3 | baixa | Token do webhook: a documentação mandava "apague o valor e salve" para trocar um token vazado, mas o campo não existia na tela (o valor mascarado sempre voltava igual). Enviado direto, qualquer valor era aceito, inclusive curto ou fora do formato da rota (`[A-Za-z0-9]{20,80}`), o que derrubava o webhook sem aviso. | Campo "Token do webhook" em `SmsProviderFields` (gaveta de Superadmin › SMS e Integrações): vazio gera um novo ao salvar, mascarado mantém o atual. Validação no `IntegrationController` (20 a 80 letras e números). |
| 4 | baixa | Suíte dependente do `.env`: os testes do domínio curto (`ShortLinkTest` e o convite por SMS) falharam no meio da revisão porque o `SHORT_DOMAIN` do `.env` passou a vir vazio (as rotas de `ods.li` são registradas na inicialização). | `phpunit.xml` fixa `SHORT_DOMAIN=ods.li` (`force`), como já faz com o banco. A configuração de produção ficou nas Pendências acima. |

Testes acrescentados: em `tests/Feature/SmsProvidersTest.php`, `test_odd_status_lookup_keeps_the_message_uncertain_and_nothing_is_resent` e `test_webhooks_only_touch_messages_of_the_provider_that_sent_them`; em `tests/Feature/SmsIntegrationTest.php`, `test_webhook_token_can_be_rotated_and_is_validated`. Todos com `Http::fake` e `preventStrayRequests`, sem chamar a SMS Mais nem a Comtele.

Verificações executadas: `php artisan test` (303 testes: 302 passando e 1 ignorado, a demonstração ao vivo da FreeTSA; `SmsIntegrationTest` com 25 e `SmsProvidersTest` com 9), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build` e `node scripts/sanitize-evidence.mjs --check`.

Fica registrado, sem mudança de código: a consulta que mostra "não recebeu" ainda permite a reserva quando o reenvio pela própria SMS Mais é recusado (comportamento documentado em "Sem confirmação"); o `SHORT_DOMAIN` de produção (Pendências).

### Revisão de 10/11/2026 20:27 — status: ÍNTEGRO

Escopo: `ComteleClient` (Painel Novo e Antigo), `ComteleException`, `SmsService` (situação, reserva, cota, texto mascarado, `sendNow`, `queue`, avisos, `deliver`, retrato, webhook), `SmsActions`, `SmsText`, `SmsCodes`/`VerificationCodes`, `Superadmin\SmsController`, `SmsWebhookController`, `SignupController`/`SignupService`, `PhoneVerificationController`, `PasswordController` (SMS), `SigningController` (código por SMS), `BillingReminders` e `billing:sms-reminders`, `SendSmsMessage`, `IntegrationController` (salvar/testar SMS), `IntegrationConfigurator`, `EnvelopeService::sendErrors`/`syncRecipients` (forma de envio e código por SMS), `Notifier` (celular do destinatário e do remetente), rotas (`superadmin:integrations`, webhook com token e `throttle`, cadastro com `throttle`), telas Superadmin › SMS (Visão geral, Mensagens, Histórico) e Preparar.

Conferido sem problema: rotas do Superadmin protegidas por `superadmin:integrations`; token do webhook comparado com `hash_equals` (sem token, 404) e CSRF fora só em `webhooks/*`; mensagem achada por `odsign:{id}`/`messageId`; falhas traduzidas; chave escondida nos erros (`hide()`), mascarada na tela (`••••` + 4 finais) e fora dos logs; código e token do link mascarados em `sms_messages.body`; cota só nas ações de envelope, sem falhas/não enviados/cancelados, código do signatário com `force`; plano com 0 esconde a opção SMS e barra o envio; cadastro só com celular brasileiro, limites por IP e por número, armadilha para robôs, e-mail conferido de novo; celular confirmado = o que recebeu o código.

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | média | Webhook: um "Canceled" atrasado sobrescrevia "Enviado"/"Entregue" (a mensagem saía da cota e do histórico de entregues) e, depois de cancelada, um "Criado"/"Na fila" atrasado reabria a mensagem como "Aceito" (voltava a contar na cota). A situação não "só avançava". | `SmsService::handleWebhook`: "Canceled" só vale antes de "Enviado"; cancelado só muda com "Enviado"/"Entregue"/"Lido" (entrega de fato). |
| 2 | média | Cadastro público: a regra "celular já confirmado em outra conta" só era conferida na etapa 2. Dois cadastros em paralelo com o mesmo celular (os dois recebem o código) criavam duas contas gratuitas confirmadas com o mesmo número. | `SignupService::complete` confere de novo, na transação, se o celular já está confirmado em outra conta. |
| 3 | baixa | Cadastro desligado pelo Superadmin depois do código enviado ainda criava a conta ao digitar o código. | `SignupService::complete` exige o cadastro ligado (além do plano). |

Testes acrescentados em `tests/Feature/SmsIntegrationTest.php`: `test_webhook_late_cancel_does_not_undo_delivery_and_canceled_does_not_reopen` e `test_signup_completion_rechecks_the_phone_and_the_signup_switch` (ambos com `Http::fake` e `preventStrayRequests`, sem chamar a Comtele).

Verificações executadas: `php artisan test` (237 testes, todos passando; `SmsIntegrationTest` com 23), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build` e `node scripts/sanitize-evidence.mjs --check`.

Fica registrado nas Pendências acima, sem mudança de código: bloqueio do signatário quando o SMS deixa de estar pronto (decisão de produto, igual ao WhatsApp) e cifrar o payload do job (opcional).

## Regras do SMS da plataforma (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

SMS da plataforma, exclusivo do Superadmin, como o WhatsApp: a **SMS Mais** (`smsmais.com`) envia tudo. Nos códigos da conta, a **Comtele** é a reserva. Envio só por `App\Services\Sms\SmsService` e `SmsCodes` (nunca chame um provedor direto); `SmsProviders` cuida de liga/desliga, credenciais lidas na hora e pausa; `SmsException` `uncertain` (tempo esgotado depois do envio) nunca é reenviado sem a consulta (`reconcile` consulta a SMS Mais pelo `externalId`). Novo provedor = implementar `SmsProvider`. Texto de cada ação em `SmsActions` (editável em Superadmin › SMS), códigos por `SmsCodes` (base `VerificationCodes`, a mesma do WhatsApp), cota por plano `max_sms_month`. Forma de envio do destinatário em `recipients.channel` (email|whatsapp|sms). Cadastro público `/cadastro` (`SignupService`): a conta só é criada depois do código por e-mail, sem celular (07/12/2026). Detalhes: `docs/integracoes/sms.md`.
