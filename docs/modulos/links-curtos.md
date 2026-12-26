# Links curtos (ods.li)

Decisão de 25/12/2026. O domínio curto `ods.li` atende a duas coisas, que se ligam separadas:

1. **Links do app:** os que o ODSign manda ou mostra (convite, lembrete, concluído, Copiar link, QR Code, indicação e parceiro).
2. **Links dos clientes:** a página **Links curtos**, em que a pessoa encurta qualquer endereço e, se quiser, escolhe o final.

O site e o app continuam em `odsign.com.br`. O `ods.li` já tinha sido o domínio curto do app em 11/2026 e saiu em 04/12/2026.

**Situação: tudo desligado.** Sem o `SHORT_DOMAIN`, o domínio não existe para o app; com ele, os links do app só mudam pelo interruptor, e a
página só aparece com a funcionalidade `short_links` ligada. A ordem para ligar está no fim.

## Os endereços

| Endereço | Leva a | Rota (`routes/short.php`) |
|---|---|---|
| `ods.li/s/{token}` | a página de assinatura (`APP_URL/assinar/{token}`) | `short.signing` |
| `ods.li/i/{código}` | o site, com a indicação da conta | `short.referral` |
| `ods.li/p/{código}` | o site, com o parceiro | `short.partner` |
| `ods.li/v/{código}` | a verificação, dos comprovantes do começo de 11/2026 | `short.verify` |
| `ods.li/{código}` | o destino de um link de cliente | `short.open` |
| `ods.li/` | o site | `short.home` |

- **Sem sessão, cookie, CSRF nem conta:** o grupo de rotas (`bootstrap/app.php`) só tem o `AppHeaders`. Nada fica guardado de quem abre, e
  não há contagem de cliques. O registro de acesso do Marco Civil é o de sempre: a rota, nunca o endereço.
- **O token de quem assina não vai para o banco:** `ods.li/s/{token}` só repassa o token, e o banco continua com o hash. Por isso o endereço do
  app não vira link curto na página dos clientes: o destino fica guardado, e o token iria junto.
- **Um link nunca toma o lugar do outro:** os do app têm uma letra e uma barra na frente; os dos clientes têm 3 letras ou mais.
- O que não abre mostra uma página do ODSign (`Pages/ShortLink.vue`): 404 se não existe ou está pausado, 410 se foi bloqueado. O texto nunca
  diz nada da conta, e a página mostra onde avisar um link suspeito.
- Continuam em `odsign.com.br`: a verificação impressa no comprovante, os botões de e-mail que abrem o app e os links de senha e de confirmação.

## Links do app

- **Um lugar só monta:** `App\Support\ShortLink`. Quem usa: `Recipient::signingUrl`, `PlainTexts`, `WhatsAppActions`, `Referrals`, `Partner` e
  os exemplos de `SmsActions`. Nada de `APP_URL/s/` escrito à mão.
- **Interruptor** em Superadmin › Configurações gerais, **Links do app pelo ods.li** (Setting `links.short_domain`). Desligado, os próximos
  links voltam na hora ao endereço do app, e os que já saíram continuam abrindo. É a saída de emergência de um problema com o domínio.
- **Endereços antigos** (`APP_URL/s/` e `APP_URL/assinar/`) valem para sempre.
- **Modelos da Cloud API:** o botão faz parte do que a Meta aprova, então endereço novo é modelo novo. Com o interruptor ligado, **Criar
  recomendados** cria `odsign_convite_v3`, `odsign_lembrete_v3` e `odsign_concluido_v4`, com o mesmo texto dos anteriores
  (`WhatsAppActions::SHORT_NAMES`). Os de hoje seguem enviando até a troca em Mensagens. No WhatsApp por QR Code e no SMS, o link vai por
  extenso e muda sozinho.

## Página Links curtos

Menu lateral, entre Contatos e Relatórios (`/links-curtos`, rotas `links.*`; `Pages/Links/Index.vue`). Cria quem pode enviar envelopes; a conta
toda vê a lista; troca o destino e exclui quem criou ou o administrador. Nos apps do celular, a página fica para uma entrega seguinte.

### Limites

| | Starter | Team | Business | Corporate | Enterprise | Pague pelo uso |
|---|---|---|---|---|---|---|
| Links por mês | 2 | 5 | 10 | 15 | 20 | sem limite, R$ 0,10 cada |
| Finais personalizados | 1 | 1 | 1 | 1 | 1 | R$ 1,50 por mês cada, sem os R$ 0,10 (R$ 5,00 até 31/12/2026) |

Em Superadmin › Planos (`plans.max_short_links_month` e `plans.max_custom_links`; vazio é sem limite) e nos limites próprios de cada conta. O
plano Interno não tem limite.

- **O mês é o de Brasília**, como o dos envelopes. Excluir um link não devolve o do mês. No limite, a página para de criar até o dia 1º: não
  há excedente.
- **O final personalizado é à parte** dos links do mês e conta por vez: excluiu, pode criar outro, até 10 novos por mês
  (`ShortUrls::NEW_ENDINGS_A_MONTH`), porque um final excluído não passa para mais ninguém.
- **Conta nova no Pague pelo uso:** até 100 por mês, somando links e finais, até pagar a primeira fatura (Superadmin › Planos › Pague pelo uso).
- **Envios parados** (cobrança vencida, fim do plano): não cria outros, e os que existem continuam abrindo. A exceção é o final personalizado
  do Pague pelo uso, que para de abrir e de ser cobrado até a conta regularizar.
- **Plano com menos finais:** os mais antigos continuam, os outros pausam, e a pessoa lê isso antes de trocar (`ShortUrls::customsAfter`). Voltam
  sozinhos com um plano maior.
- **Conta fechada pela equipe:** nenhum link dela abre.

### O final

- **Sorteado:** 7 letras e números, sem vogais nem os que se confundem (0 e o, 1 e l).
- **Escolhido:** de 3 a 40 letras, números e hifens, sem diferença entre maiúsculas e minúsculas; acento e espaço são trocados ("Loja da Ana" vira
  `loja-da-ana`). A página diz enquanto se digita se está livre.
- **Reservados** (`config/links.php`): palavras que passam confiança (senha, pix, boleto), bancos, órgãos públicos e marcas que os golpes
  imitam, também com número no lugar de letra. Os nomes da casa são só da conta da operação.
- **Destino:** só o final personalizado permite trocar, por quem criou ou pelo administrador. O link sorteado leva sempre ao mesmo lugar.
- **Excluído:** o código fica só como HMAC (`retired_short_codes`) e nunca passa para outra conta; a mesma pode retomá-lo. O de um link
  bloqueado não volta para ninguém.

### Cobrança no Pague pelo uso

- Um registro por link criado e um por mês de cada final (`short_url_records`, únicos por código, tipo e mês): contam no limite, vão para a
  fatura e ficam depois da exclusão do link. Nos planos com mensalidade, o registro só conta (`charged` falso).
- **Na mesma fatura dos envelopes** (`usage_invoices.extras`): quantidade, preço e valor, congelados com o resto, sem ocupar lugar nas faixas. O
  mês só com links também tem fatura. Abaixo de R$ 5,00, acumula, como sempre.
- **Final personalizado:** o mês inteiro, também quando criado no meio dele, e só depois de a pessoa confirmar o preço que viu. O que já existia
  quando a conta entrou no Pague pelo uso só é cobrado a partir do dia 1º seguinte. O excluído e criado de novo no mesmo mês é cobrado uma vez.
- `links:renew`, todo dia, cria o registro do mês de cada final que abre; repetir não cobra de novo. Bloqueado, pausado ou com a
  funcionalidade desligada, não é cobrado.
- **Preços** em Superadmin › Planos › Pague pelo uso, com as regras dos envelopes: só num dia 1º, e aumento com 30 dias de aviso.

## Proteção do domínio

O domínio é um só: um link de golpe de um cliente atinge os convites de todos.

- **Ao criar** (`LinkTarget`): só http e https com nome de site; ficam fora IP, rede interna, usuário e senha no endereço, outros encurtadores, o
  próprio `ods.li` e o endereço do app.
- **Google Web Risk** (integração `web_risk`, desligada; `App\Services\Links\WebRisk`): endereço na lista de golpe ou vírus do Google é
  recusado na hora. Vai ao Google só o domínio e o caminho, sem o que vem depois do `?`. Sem resposta em 2 s, o link nasce e é conferido depois.
  Precisa de uma chave da Web Risk API, num projeto do Google Cloud com o faturamento ligado; até 100 mil consultas por mês não têm custo.
- `links:check`, de hora em hora, confere de novo cada link a cada 7 dias, até 100 por vez, e o próprio `ods.li`. O perigoso é bloqueado, com
  aviso aos administradores da conta (`account.link_blocked`) e à equipe (`platform.short_links`).
- **Equipe:** Superadmin › Contas e usuários › **Links curtos**, com a pesquisa por link, destino ou conta, e Bloquear ou Desbloquear, que ficam em
  Atividades. A pesquisa por um código já excluído diz de que conta ele era.
- **Limites por minuto:** 240 aberturas por endereço de internet (`short`); por pessoa, 20 criações e 90 conferências do final.

## No servidor

Nginx, certificado, `SHORT_DOMAIN` e monitor: [`../instalacao.md`](../instalacao.md), Domínio curto. O WAF deixa passar o endereço que a pessoa
encurta sem as regras de ataque, só nesse campo (`docker/waf/odsign-exclusions-before.conf`): quem o confere é o `LinkTarget`.

## Ordem para ligar

1. **Servidor:** DNS, certificado, nginx e `SHORT_DOMAIN`. Nada muda para os clientes.
2. **Links do app:** o interruptor em Configurações gerais, com um convite de verdade por e-mail, SMS e WhatsApp.
3. **WhatsApp pela Cloud API:** WhatsApp › Modelos › Criar recomendados e, aprovados, a troca em Mensagens. A Meta pode recusar um botão de domínio
   curto; aí ficam os modelos de hoje.
4. **Página dos clientes:** a chave do Web Risk, os textos legais ([proposta 2.21](../legal/textos-2.21.md)) e, por último, a funcionalidade
   **Links curtos** em Superadmin › Planos › Funcionalidades, junto com o site e a central de ajuda. Ligada para todos, os limites
   passam a aparecer nos planos do app e na API do site.

Para parar: o interruptor tira os links do app do domínio, e a funcionalidade fecha a página e a criação. Os links que já existem continuam
abrindo enquanto o domínio responder. Se o `ods.li` vencer ou sair do ar, tudo o que já foi enviado por ele para de abrir: a renovação automática
fica ligada.

## Testes

`ShortDomainTest` (cada endereço, com o interruptor ligado e desligado), `ShortUrlTest` (limites, final, destino, exclusão, pausa),
`ShortUrlBillingTest` (fatura, preços, troca de plano), `ShortUrlSafetyTest` (Web Risk, bloqueio, equipe) e, no navegador,
`tests/Browser/links.spec.ts`. Os testes usam `Tests\Concerns\MakesShortLinks`.
