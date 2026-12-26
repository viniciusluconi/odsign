# Links curtos (ods.li)

Decisão de 25/12/2026. O domínio curto `ods.li` atende a três coisas, que se ligam separadas:

1. **Links do app:** os que o ODSign manda ou mostra (convite, lembrete, concluído, Copiar link, QR Code, indicação e parceiro).
2. **Links dos clientes:** a página **Links curtos**, em que a pessoa encurta qualquer endereço e, se quiser, escolhe o final.
3. **Links grátis no site** (26/12/2026): quem visita o site cria até 3, sem conta e sempre com o final sorteado.

O site e o app continuam em `odsign.com.br`. O `ods.li` já tinha sido o domínio curto do app em 11/2026 e saiu em 04/12/2026.

**Situação (26/12/2026):** o domínio está no ar, e a página dos clientes, ligada para todos, com o Google Web Risk. Os links do app e os grátis do
site dependem, cada um, do seu interruptor: a situação deles fica só em [`pendencias.md`](../pendencias.md), item 11.
Sem o `SHORT_DOMAIN`, o domínio não existe para o app; com ele, os links do app só mudam pelo interruptor, e a página só aparece com a
funcionalidade `short_links` ligada. Os links grátis pedem o interruptor deles e a página já aberta para todos. A ordem para ligar está no fim.

## Os endereços

| Endereço | Leva a | Rota (`routes/short.php`) |
|---|---|---|
| `ods.li/s/{token}` | a página de assinatura (`APP_URL/assinar/{token}`) | `short.signing` |
| `ods.li/i/{código}` | o site, com a indicação da conta | `short.referral` |
| `ods.li/p/{código}` | o site, com o parceiro | `short.partner` |
| `ods.li/v/{código}` | a verificação, dos comprovantes do começo de 11/2026 | `short.verify` |
| `ods.li/{código}` | o destino de um link de cliente ou criado no site | `short.open` |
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

| | Starter | Team | Business | Enterprise | Pague pelo uso |
|---|---|---|---|---|---|
| Links por mês | 5 | 10 | 20 | 30 | sem limite, R$ 0,10 cada |
| Finais personalizados | nenhum | 1 | 2 | 3 | R$ 1,50 por mês cada, sem os R$ 0,10 |

Valores de 26/12/2026. Quem manda é o Superadmin › Planos (`plans.max_short_links_month` e `plans.max_custom_links`; vazio é sem limite), com os
limites próprios de cada conta. O plano Interno não tem limite.

- **O mês é o de Brasília**, como o dos envelopes. Excluir um link não devolve o do mês. No limite, a página para de criar até o dia 1º: não
  há excedente.
- **O final personalizado é à parte** dos links do mês e conta por vez: excluiu, pode criar outro, até 10 novos por mês
  (`ShortUrls::NEW_ENDINGS_A_MONTH`), porque um final excluído não passa para mais ninguém.
- **Conta nova no Pague pelo uso:** até 100 por mês, somando links e finais, até pagar a primeira fatura (Superadmin › Planos › Pague pelo uso).
- **Envios parados** (cobrança vencida, fim do plano): não cria outros, e os que existem continuam abrindo. A exceção é o final personalizado
  do Pague pelo uso, que para de abrir e de ser cobrado até a conta regularizar.
- **Plano com menos finais:** os mais antigos continuam, os outros pausam, e a pessoa lê isso antes de trocar (`ShortUrls::customsAfter`). Voltam
  sozinhos com um plano maior.
- **Plano sem finais:** a página diz o plano mais barato que os tem (`PlanLocks::withLimit`), como o cadeado das funcionalidades.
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

## Links grátis no site

Decisão de 26/12/2026: o site tem o campo **Encurte um link grátis** na capa da página inicial e na página `/encurtador-de-links`, com o item
**Encurtar link** no menu. São 3 links por pessoa, sem cadastro. No terceiro, e a cada tentativa seguinte, uma janela oferece os planos, com o
Pague pelo uso em destaque.

- **O site só mostra; quem cria e conta é o app** (`POST /api/public/site/links`, com a chave do site; `App\Services\Links\FreeLinks`). Uma conta
  feita no navegador some com um clique.
- **São duas contas, e vale a que chegar antes a 3:** a da rede (o IPv4 inteiro ou o /64 do IPv6), que recomeça em 30 dias, porque a rede é dividida
  e muda de dono; e a do navegador, em 1 ano, por um código ao acaso no cookie `odsign_links`, que só nasce com o primeiro link. As duas ficam só
  como HMAC, sem o link que saiu (`free_link_uses`).
- **O que o limite não segura:** quem troca de rede e limpa os cookies cria outros 3, e quem divide a rede com alguém que já criou os dele encontra o
  limite atingido. Por isso a janela fala do navegador e da rede. Não há captcha nem impressão digital do navegador.
- **São 3 no total, e não por mês:** servem para conhecer. Quem precisa de mais tem o plano gratuito, com 5 por mês.
- **Endereço recusado não gasta link,** e quem já está no limite nem chega a consultar o Google.
- **Quem cria é anônimo, e o domínio é o dos convites.** Aqui o Web Risk é obrigatório: desligado, o campo não aparece; sem resposta, o link não
  nasce. O destino é conferido de novo todo dia, na primeira semana. São no máximo 500 links em 24 horas, de todos juntos
  (`FreeLinks::A_DAY`), com aviso à equipe, e 10 pedidos por minuto e 60 por dia de cada rede.
- **O link é igual ao sorteado de um cliente:** não vence, não muda de destino e não conta cliques. Ele não tem conta (`short_urls.account_id` nulo),
  não fica em Atividades e não entra em limite nem em fatura. Quem criou não o vê em lugar nenhum depois: para tirar um do ar, a equipe bloqueia.
- **Quem publicou:** só pelo registro de acesso do Marco Civil, que nesta rota guarda também o IP de quem está no site (`RecordAccess::VISITOR`).
- **Interruptor** em Superadmin › Configurações gerais, **Links grátis no site** (Setting `links.free`), com o que ainda falta para aparecer. Só
  aparece no site com os planos já oferecendo os links (`PlanCatalog::linksOffered`), para a janela não vender o que a pessoa não teria. O site
  leva até 5 minutos para mostrar a mudança.

## Proteção do domínio

O domínio é um só: um link de golpe de um cliente, ou de quem passou pelo site, atinge os convites de todos.

- **Ao criar** (`LinkTarget`): só http e https com nome de site; ficam fora IP, rede interna, usuário e senha no endereço, outros encurtadores, o
  próprio `ods.li` e o endereço do app.
- **Google Web Risk** (integração `web_risk`, ligada em 26/12/2026; `App\Services\Links\WebRisk`): endereço na lista de golpe ou vírus do Google é
  recusado na hora. Vai ao Google só o domínio e o caminho, sem o que vem depois do `?`. Sem resposta em 2 s, o link do cliente nasce e é
  conferido depois; o grátis do site é recusado.
  Precisa de uma chave da Web Risk API, num projeto do Google Cloud com o faturamento ligado; até 100 mil consultas por mês não têm custo. A da
  produção só serve para essa API e só a partir do servidor: se o endereço de saída dele mudar, troque-o em Google Cloud › APIs e serviços ›
  Credenciais; sem isso, o Google recusa a consulta e os links grátis do site param.
- `links:check`, de hora em hora, confere de novo cada link a cada 7 dias (o grátis do site, todo dia na primeira semana), até 100 por vez, e o
  próprio `ods.li`. O perigoso é bloqueado, com aviso aos administradores da conta (`account.link_blocked`) e à equipe (`platform.short_links`).
- **Equipe:** Superadmin › Contas e usuários › **Links curtos**, com a pesquisa por link, destino ou conta, o filtro **Grátis no site** e Bloquear ou
  Desbloquear, que ficam em Atividades; o bloqueio avisa os administradores da conta (26/12/2026). A pesquisa por um código já excluído diz de que conta ele era.
- **Limites por minuto:** 240 aberturas por endereço de internet (`short`); por pessoa, 20 criações e 90 conferências do final.

## No servidor

Nginx, certificado, `SHORT_DOMAIN` e monitor: [`../instalacao.md`](../instalacao.md), Domínio curto. O WAF deixa passar o endereço que a pessoa
encurta sem as regras de ataque, só nesse campo, na página e no pedido do site (`docker/waf/odsign-exclusions-before.conf`): quem o confere é o
`LinkTarget`.

## Ordem para ligar

1. **Servidor:** DNS, certificado, nginx e `SHORT_DOMAIN`. Nada muda para os clientes.
2. **Links do app:** o interruptor em Configurações gerais, com um convite de verdade por e-mail, SMS e WhatsApp.
3. **WhatsApp pela Cloud API:** WhatsApp › Modelos › Criar recomendados e, aprovados, a troca em Mensagens. A Meta pode recusar um botão de domínio
   curto; aí ficam os modelos de hoje.
4. **Página dos clientes:** a chave do Web Risk, os textos legais ([proposta 2.18.6](../legal/textos-2.18.6.md)) e, por último, a funcionalidade
   **Links curtos** em Superadmin › Planos › Funcionalidades, junto com o site e a central de ajuda. Ligada para todos, os limites
   passam a aparecer nos planos do app e na API do site. A funcionalidade foi ligada em 26/12/2026; o que falta deste passo está em
   [`pendencias.md`](../pendencias.md), item 11.
5. **Links grátis no site:** por último, o interruptor em Configurações gerais. Ele pede os passos 1 e 4, com o Web Risk ligado.

Para parar: o interruptor tira os links do app do domínio; a funcionalidade fecha a página e a criação, também no site; e o interruptor dos links
grátis fecha só a do site. Os links que já existem continuam abrindo enquanto o domínio responder. Se o `ods.li` vencer ou sair do ar, tudo o que
já foi enviado por ele para de abrir: a renovação automática fica ligada.

## Testes

`ShortDomainTest` (cada endereço, com o interruptor ligado e desligado), `ShortUrlTest` (limites, final, destino, exclusão, pausa),
`ShortUrlBillingTest` (fatura, preços, troca de plano), `ShortUrlSafetyTest` (Web Risk, bloqueio, equipe), `FreeSiteLinksTest` (os grátis do
site: as duas contas, recusas, teto, interruptor e equipe) e, no navegador, `tests/Browser/links.spec.ts`. Os testes usam `Tests\Concerns\MakesShortLinks`.
