# Estratégia comercial de lançamento (10/11/2026)

O catálogo vale a partir do **Superadmin › Planos** (fonte da verdade: o site, o app e a contratação leem os planos de lá,
`App\Services\Site\PlanCatalog`). O `database/seeders/PlanCatalogSeeder.php` repete o catálogo à venda só para as
instalações novas: cria o que falta e nunca muda um valor. O plano **Interno** nunca é alterado.

## Catálogo à venda (conferido na produção em 18/11/2026)

Os nomes de lançamento (seções 3 a 5, abaixo, guardadas como histórico) foram trocados no Superadmin em 13 e 14/11/2026,
e os anuais saíram de venda. Usuários, WhatsApp e armazenamento são ilimitados em todos os planos; muda o volume de
envelopes e os recursos.

| | Starter | Team | Business | Corporate |
|---|---|---|---|---|
| Preço de tabela | grátis | R$ 34,52/mês | R$ 82,14/mês | R$ 177,38/mês |
| Com o desconto do plano (16%) | — | **R$ 29,00/mês** | **R$ 69,00/mês** | **R$ 149,00/mês** |
| Ciclo | dias grátis do cadastro (`trial_days`, hoje 30) | mensal | mensal | mensal |
| Envelopes/mês | 5 | 40 | 140 | 300 |
| SMS/mês | 0 | 0 | 0 | 0 |
| Selo e destaques | — | "Suporte com Agente IA" | **Recomendado** | — |
| Recursos fora do plano | ações em lote, código de acesso, Word → PDF, lembretes, modelos, pastas, relatórios, webhooks | os mesmos do Starter | código de acesso, lembretes, modelos, webhooks | — (todos) |

As funcionalidades de base (`FeatureManager::BASE`: envio, contatos, documento pessoal, selfie e as formas de entrar)
valem em todos os planos. Na instalação nova, a migration `2026_11_10_211000_apply_launch_plan_catalog` semeia o
catálogo de lançamento e a `2026_11_18_110000_align_plan_catalog` o leva a este (na produção, que já tinha o catálogo
novo, ela não faz nada). Mudou um preço, limite ou recurso no Superadmin? Atualize esta tabela e o seeder.

## 1. O que o mercado cobra (pesquisa de 10/11/2026)

Os valores vêm de páginas oficiais e de comparativos de 2026 e divergem entre fontes; confira antes de usar em material público.

| Concorrente | Entrada | Faixas seguintes | Como diferencia os planos |
|---|---|---|---|
| ZapSign | grátis: 3 docs/mês, 1 usuário | Profissional R$ 39,90 (20 docs, até 10 usuários) · R$ 89,90 (80 docs) · R$ 149,90 (ilimitado); doc extra R$ 2,50 | documentos/mês, usuários, recursos |
| Clicksign | Start R$ 39/mês (20 docs, 5 usuários), trial 14 dias | Avançado sob medida (300+ docs) | documentos/mês, usuários |
| D4Sign | Basic R$ 39,90 | Advanced R$ 59,90 · Professional R$ 79,90 (usuários ilimitados), Custom sob consulta | documentos/mês, autenticações, automação |
| Autentique | grátis: até 20 docs/mês | Profissional R$ 99/mês ou R$ 999/ano (API) | documentos, API |
| DocuSign | Pessoal ~R$ 45 (5 docs) | ~R$ 105/mês; Enterprise sob consulta | usuários, recursos |

Conclusões:
- A entrada do mercado é **R$ 39–40 por ~20 documentos/mês** (R$ 2,00 por documento).
- Planos são diferenciados por **documentos/mês, usuários e recursos**. Nenhum concorrente publica limite de armazenamento, por isso o ODSign deixou de limitar armazenamento (ilimitado em todos os planos, coluna `max_storage_mb` removida).
- Quem tem plano grátis (ZapSign, Autentique) o usa como porta de entrada.
- O anual costuma sair por ~10 meses (Autentique: R$ 99 → R$ 999).

## 2. Posicionamento

"Assinatura eletrônica com mais envelopes pelo mesmo preço, armazenamento ilimitado e avisos pelo WhatsApp inclusos." A ideia é ficar **25% abaixo da entrada do mercado com o dobro de envelopes** e incluir no plano o WhatsApp, que os concorrentes cobram à parte ou não oferecem.

## 3. Linha de planos de lançamento (histórico: nomes próprios, trocados em 13/11/2026)

Os nomes seguem o ato de assinar, do traço mais simples à validação oficial:

| Plano | Significado | Para quem |
|---|---|---|
| **Rubrica** | o visto, a assinatura abreviada | quem quer experimentar ou assina pouco |
| **Firma** | "reconhecer firma": a assinatura de quem responde pelo que assina | autônomos, profissionais liberais, MEI |
| **Selo** | o selo que fecha e autentica o documento | escritórios e PMEs com equipe |
| **Chancela** | a aprovação oficial da instituição | empresas com volume alto |

## 4. Preços de lançamento (histórico)

| | Rubrica | Firma | Selo | Chancela |
|---|---|---|---|---|
| Mensal | **grátis** | **R$ 29,90** | **R$ 69,90** | **R$ 149,90** |
| Anual (10× o mensal, 2 meses grátis) | — | R$ 299,00 (≈ R$ 24,92/mês) | R$ 699,00 (≈ R$ 58,25/mês) | R$ 1.499,00 (≈ R$ 124,92/mês) |
| Usuários | 1 | 3 | 10 | ilimitados |
| Envelopes/mês | 5 | 40 | 200 | ilimitados (uso justo) |
| Custo por envelope | — | R$ 0,75 | R$ 0,35 | — |
| WhatsApp/mês | — | 20 | 100 | 300 |
| SMS/mês | — | 10 | 50 | 150 |
| Armazenamento | ilimitado | ilimitado | ilimitado | ilimitado |

Comparação direta:
- **Firma × entrada do mercado:** R$ 29,90 por 40 envelopes contra R$ 39,90 por 20 documentos (ZapSign, D4Sign e Clicksign). Sai R$ 10 mais barato com o dobro de envelopes.
- **Selo × ZapSign R$ 89,90 (80 docs) e D4Sign Professional R$ 79,90:** R$ 69,90 por 200 envelopes e 10 usuários.
- **Chancela × ZapSign ilimitado R$ 149,90:** mesmo preço, mas com usuários ilimitados e 300 WhatsApp.

## 5. Recursos por plano no lançamento (histórico)

Os overrides ficam na tela de Planos. "Padrão global" significa que o plano segue o estado global da funcionalidade.

| Funcionalidade | Rubrica | Firma | Selo / Chancela |
|---|---|---|---|
| Enviar envelopes, modelos, contatos, pastas, lembretes | ✓ | ✓ | ✓ |
| Relatórios | — | ✓ | ✓ |
| Código de acesso (assinatura avançada) | — | ✓ | ✓ |
| Conversão DOCX → PDF | — | ✓ | ✓ |
| Ações em lote | — | — | ✓ |
| Webhooks de saída | — | — | ✓ |

Os degraus de upgrade são: **Rubrica → Firma** quando passa de 5 envelopes ou precisa de código de acesso; **Firma → Selo** quando a equipe cresce, precisa de lote ou integração (webhooks); **Selo → Chancela** quando passa de 200 envelopes ou 10 usuários.

## 6. Táticas de lançamento

1. **Preço fundador:** os preços acima valem como lançamento. A assinatura grava o valor do momento da contratação (`subscriptions.value` e a assinatura no Asaas), então quem assinar agora mantém o preço quando a tabela subir. Tabela sugerida após o lançamento: Firma R$ 39,90 · Selo R$ 89,90 · Chancela R$ 199,90. Para subir, basta editar o preço em Superadmin › Planos.
2. **Anual em destaque:** a mensagem é "2 meses grátis". O anual melhora o caixa e reduz cancelamento.
3. **Migração de concorrente:** ofereça o 1º mês do Selo como cortesia (Superadmin › Cobranças, opção cortesia) ou um desconto fixo na assinatura (campo desconto) para quem trouxer uma fatura da ZapSign, Clicksign ou D4Sign.
4. **Starter como porta de entrada, só por 30 dias (decisão de 13/11/2026):** o cadastro ("Experimente grátis") cai direto no Starter, grátis por 30 dias, uma vez por conta e sem renovação. No fim, ou a conta já contratou um plano pago ou é suspensa até contratar (o administrador entra só em Plano e cobrança; ao pagar, reativa). Aviso 3 dias antes e no fim, pelo sino e por e-mail. Não há volta ao Starter nem teste grátis depois dele.
5. **Comunicação:** destacar "armazenamento ilimitado", "avisos e códigos pelo WhatsApp inclusos" e "o dobro de envelopes pelo menor preço". Desde 14/11/2026, com usuários e WhatsApp ilimitados em todos os planos à venda, o destaque principal é **"Usuários e WhatsApp ilimitados em todos os planos"** (o site e Plano e cobrança mostram isso sozinhos enquanto valer para todos os planos à venda): Clicksign (5 e 10 usuários, R$ 15 por usuário extra), DocuSign (preço por usuário) e ZapSign (WhatsApp ilimitado só no plano Equipe) cobram por isso.
6. **Desconto e teste grátis por plano (13/11/2026):** em Superadmin › Planos, cada plano tem **Desconto (%)** e **Teste grátis (dias)**. O desconto aparece no site e no app (selo com o percentual e o preço normal riscado) e vale para quem contratar enquanto ele estiver no plano, em todas as renovações; tirar o desconto depois não muda quem já assina (como o preço fundador). O teste grátis é sem cartão e um por conta: a conta usa o plano na hora, recebe o aviso 3 dias antes do fim e, sem assinar, volta ao Starter se os 30 dias dele ainda valerem; senão, é suspensa até contratar. Com o plano do cadastro (Configurações gerais) num plano com teste, toda conta nova já começa no teste.
7. **Cupons de desconto (14/11/2026):** em Superadmin › Planos › **Cupons** (mesma permissão de Planos), cada cupom tem código (de 3 a 30 letras, números, hífen ou sublinhado), desconto, descrição interna, validade (início e fim, com hora de Brasília), limite de usos, planos e ciclos (nenhum marcado = todos; plano gratuito e o Interno ficam de fora) e as chaves **Liberar para o assistente** e **Cupom ativo**. A pessoa informa o código na página de pagamento (**Tenho um cupom de desconto**, conferido na hora) ou chega por um link `/contratar/{plano}?cupom=CODIGO`. Regras decididas:
   - **Só percentual, de 1 a 95%.** Valor fixo ficou de fora: o anual custa 10 vezes o mensal e o desconto vale em todas as renovações, então o mesmo valor daria descontos desproporcionais (R$ 20 são 67% do Firma mensal e 7% do anual) e podia zerar a mensalidade; o desconto do plano também é percentual. Código e percentual não mudam depois de criar.
   - **Soma com o desconto do plano:** o cupom incide sobre o preço já com o desconto do plano (Firma Anual R$ 299,00 com 20% = R$ 239,20; com um cupom de 10%, R$ 215,28). Para não somar, marque no cupom só planos sem desconto.
   - **Vale em todas as renovações enquanto o plano e o ciclo forem mantidos:** a assinatura guarda o cupom e o Asaas recebe o valor final. Trocar de plano ou de ciclo é uma contratação nova, sem o cupom; cancelar e desfazer (Plano e cobrança) mantêm a mesma assinatura e o desconto. Uma assinatura definida pela equipe em Cobranças usa o desconto do campo, não o cupom.
   - **Uma vez por conta, e o uso conta quando o pagamento é confirmado.** Enquanto o pedido aguarda pagamento, ele segura a vaga do limite por até 7 dias (prazo do boleto mais a compensação): outra conta não passa do limite, e cancelar ou trocar o pedido devolve a vaga. Um pedido mais antigo que for pago depois de o limite encher é honrado (a pessoa já pagou com o desconto), e o contador pode passar do limite nesse caso raro.
   - **Teste grátis:** o cupom não se aplica ao teste (não há cobrança); contratar durante o teste aceita cupom, e o teste termina ao pagar.
   - **Mínimo de R$ 5,00 por cobrança com cupom** (regra do ODSign, para a cobrança não ficar simbólica): abaixo disso o cupom é recusado naquele plano e ciclo, e a gaveta avisa quais planos marcados ficariam abaixo.
   - **Desativar, mudar a validade ou excluir não muda quem já assina** (como o desconto do plano). Excluir vai para a lixeira, com Desfazer, e o código continua reservado.
   - **Assistente de IA, só com a chave ligada (desligada por padrão):** o cupom entra na ferramenta de planos da IA (WhatsApp, chat do app e do site), no plano e ciclo em que vale, com o preço final, a validade e o link de contratar com o cupom; a descrição orienta quando oferecer (ex.: "só para quem disser que o preço está alto"). A IA nunca inventa outro código, e os limites seguem valendo. Use para campanhas que podem circular: o código dado pela IA pode ser repassado.
   - **Avisos:** "Plano contratado" (sino da equipe) cita o cupom, e o pagamento que fecha o limite manda **Cupom esgotado** a quem tem o módulo Planos.

8. **Página de planos: só o que muda (14/11/2026).** Inspirada nas páginas de preço de Clicksign, ZapSign, Autentique, DocuSign, Dropbox Sign, PandaDoc, Yousign e Zoho Sign: cartões com o público do plano, o preço, o número de envelopes em destaque, a caixa de destaque com o que é ilimitado (usuários e WhatsApp) e "Tudo do plano anterior, e mais" só com as funcionalidades que mudam; o que todo plano tem (envio de documentos, todas as formas de autenticação de quem assina, contatos, trilha de assinaturas, selo ICP-Brasil, verificação pública, API, armazenamento e as formas de entrar) fica em **Incluído em todos os planos**, como o "Each plan includes" da Yousign, e não aparece nos cartões nem no comparativo. Essas funcionalidades de base (`FeatureManager::BASE`) não são ligadas nem desligadas por plano. O comparativo mostra só o que muda (limites e funcionalidades), com o plano em destaque marcado, e as perguntas da página respondem as objeções de compra que as concorrentes respondem: o que conta como envelope, o que acontece quando os envelopes do mês acabam e se quem assina paga alguma coisa.

## 7. Riscos e pendências

- **Cadastro público:** existe desde 10/11/2026 (`/cadastro`, no padrão do trial do DocuSign, com código por SMS antes de criar a conta). Fica desligado até o SMS da plataforma (SMS Mais ou Comtele) estar configurado; as novas contas entram direto no plano escolhido em Configurações gerais (desde 13/11/2026, o Starter, com 30 dias grátis); quem escolheu um plano no site cai depois em Plano e cobrança com ele selecionado. Sem plano do cadastro e sem plano gratuito à venda, o cadastro fica indisponível.
- **Custo do SMS:** a SMS Mais (principal) cobra por SMS de até 160 caracteres (acima disso só com SMS longo contratado; sem ele, o texto sai pela Comtele) e a Comtele (reserva) cobra por parte de 160 caracteres (153 quando dividido; 70 com acentos, por isso o app remove os acentos por padrão). As cotas de SMS são metade das do WhatsApp porque o SMS custa mais por envio. Código do cadastro, confirmação do celular, recuperação de senha e lembretes de cobrança não contam na cota (custo da plataforma): acompanhe em Superadmin › SMS › Histórico.
- **Sem envelope avulso/pacote extra:** quem estoura o limite precisa mudar de plano. Um pacote extra (ex.: R$ 1,50/envelope) é uma evolução natural.
- **Custo do WhatsApp:** a Meta cobra por mensagem de modelo (utilidade e autenticação têm preços diferentes). As cotas acima foram dimensionadas para o custo ficar bem abaixo do preço de cada plano. Revise com o extrato real da Meta após o primeiro mês.
- **Chancela ilimitado:** monitore contas com volume anormal (Superadmin › Contas › uso) e aplique limite personalizado se preciso.
- **Assinatura ICP-Brasil:** concorrentes cobram à parte (ex.: ZapSign R$ 0,50 por assinatura). O ODSign ainda não oferece. Quando oferecer, cobre como adicional, não como plano.

## Fontes

- [ZapSign — Planos e diferenças](https://blog.zapsign.com.br/zapsign-planos/) · [Quanto custa uma assinatura digital](https://blog.zapsign.com.br/assinatura-digital-quanto-custa/)
- [D4Sign — Planos e preços](https://d4sign.com.br/en/planos-e-precos)
- [Clicksign — Capterra](https://www.capterra.com/p/209270/Clicksign/pricing/) · [GetApp](https://www.getapp.com/collaboration-software/a/clicksign/)
- [Signatura — Clicksign, ZapSign, D4Sign e Autentique comparados](https://getsignatura.com/resources/e-signature-platforms-in-brazil/)
- [SignDocs — Comparativo de preços 2026](https://www.signdocs.com.br/assinatura-digital-mais-barata-brasil.html)
- [SuperSign — Comparativo 2026](https://supersign.com.br/blog/comparativo-supersign-vs-d4sign-zapsign-clicksign/)
- [DocuSign — Quanto custa assinatura eletrônica](https://www.docusign.com/pt-br/blog/assinatura-eletronica-quanto-custa)
