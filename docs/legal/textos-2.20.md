# Textos legais 2.20: proposta para o Pague pelo uso e o excedente

**Situação:** proposta de 23/12/2026, **para revisão do dono e do advogado**. Nada muda no site nem no app até a publicação.

Parte da 2.19 (`textos-2.19.md`), aprovada e ainda não publicada: aqui entra só o que o Pague pelo uso e o excedente mudam. As duas podem
sair juntas, como uma versão só. **O Pague pelo uso não abre para clientes antes de estes textos valerem**: hoje a seção 5.4 diz que nada
acima do limite é cobrado, e a 3.1 da Política, que nenhum dado do cartão fica conosco.

**Arquivos no site:** `resources/views/site/legal/terms.blade.php`, `privacy.blade.php` e `app/Support/LegalInfo.php`. **No app**, no mesmo
dia: `app/Support/LegalInfo.php` e `app/Console/Commands/LegalNotify.php`.

O Acordo de tratamento de dados não muda: a cobrança é da Conta, e não dos Dados do Cliente.

---

## A. Termos de uso

### A1. Seção 5.2: quando se paga

**Atual:**

> 5.2. Os Planos pagos são mensais ou anuais, com pagamento antecipado por Pix, boleto ou cartão de crédito, processado pelo nosso parceiro de pagamentos. O novo Plano é ativado depois da confirmação do pagamento.

**Novo:**

> 5.2. Os Planos com mensalidade são mensais ou anuais, com pagamento antecipado por Pix, boleto ou cartão de crédito, processado pelo nosso parceiro de pagamentos. O novo Plano é ativado depois da confirmação do pagamento. O Pague pelo uso não tem mensalidade e é pago depois do uso, conforme a seção 5.7.

**Motivo:** nem todo Plano pago é antecipado.

### A2. Seção 5.4: o que passa do limite

**Atual:**

> 5.4. Os preços incluem os tributos incidentes, salvo indicação em contrário. Envelopes, usuários e mensagens acima dos limites do Plano não são cobrados automaticamente: o Serviço impede o envio até a mudança de Plano ou o início do novo ciclo.

**Novo:**

> 5.4. Os preços incluem os tributos incidentes, salvo indicação em contrário. Envelopes, usuários e mensagens acima dos limites do Plano não são cobrados sem que o Administrador tenha ligado o excedente (seção 5.8): sem ele, o Serviço impede o envio até a mudança de Plano ou o início do novo mês.

**Motivo:** o excedente passa a existir, sempre por escolha do Administrador.

### A3. Seção 5.7, nova: Pague pelo uso (rever com o advogado)

> 5.7. Pague pelo uso. Neste Plano não há mensalidade: a Conta paga pelos envelopes enviados em cada mês do calendário, no horário de Brasília, pelos preços por faixa publicados na página de planos e mostrados na ativação.
>
> (a) Contagem. Cada envelope enviado conta uma vez, por qualquer Usuário ou pela API, ainda que depois seja anulado, recusado, excluído ou expire. Rascunhos, modelos e a correção de um envelope já enviado não contam.
>
> (b) Envelopes grátis. No primeiro ano da Conta, contado do cadastro, os primeiros envelopes de cada mês são grátis, na quantidade publicada na página de planos (hoje, 5). Trocar de Plano não reinicia esse prazo.
>
> (c) Fatura. A fatura fecha no dia 1º, com os envelopes do mês anterior, vence no mesmo dia e é cobrada no cartão guardado. Se o total ficar abaixo do mínimo informado na página de planos (hoje, R$ 5,00), ele passa para a fatura seguinte. Mês sem envio não tem cobrança.
>
> (d) Cartão recusado. A fatura continua em aberto, tentamos de novo nos dias seguintes e o Administrador pode trocar o cartão ou pagar por Pix. O atraso segue a seção 5.5.
>
> (e) Limite inicial. Até a primeira fatura paga, a Conta tem um limite de envelopes por mês, informado antes da ativação.
>
> (f) Preços. Aumentos valem a partir de um dia 1º, com aviso por e-mail de pelo menos 30 dias, e nunca para envelopes já enviados.

**Motivo:** a contratação nova, com as mesmas regras que o aplicativo aplica.

### A4. Seção 5.8, nova: excedente (rever com o advogado)

> 5.8. Excedente. Nos Planos com mensalidade, o Administrador pode ligar o excedente, que vem desligado, para continuar enviando depois do limite de envelopes do mês. Cada envelope além do limite custa o preço por envelope mostrado ao ligar, sem pacotes. A cobrança segue a seção 5.7, letras (a) e (c) a (f), numa fatura separada da mensalidade. O Administrador desliga quando quiser, e só paga os envelopes já enviados.

**Motivo:** o excedente é opcional e precisa de autorização própria.

### A5. Seção 5.9, nova: autorização do cartão (rever com o advogado)

> 5.9. Ao ativar o Pague pelo uso ou o excedente, o Administrador cadastra um cartão de crédito e autoriza a cobrança, nele, das faturas dos envelopes enviados, sem nova confirmação a cada mês. O valor pode ser diferente a cada fatura, e o app mostra o uso e o valor acumulados no mês. O cartão pode ser trocado a qualquer momento em Plano e cobrança e removido quando não houver Pague pelo uso, excedente nem fatura em aberto. Nada é cobrado no cadastro do cartão.

**Motivo:** é a prova do consentimento para a cobrança com valor variável. O aplicativo pede essa autorização numa caixa à parte.

### A6. Seção 6.1: cancelar o Pague pelo uso

**Acrescentar ao fim do texto novo da 2.19 (A9):**

> No Pague pelo uso, o cancelamento vale na hora: os envelopes já enviados são cobrados na fatura do dia 1º, e a Conta volta ao Plano gratuito, se os dias grátis dela ainda estiverem valendo; se não, para de enviar até contratar um Plano. Quem passa de um Plano com mensalidade para o Pague pelo uso continua nele até o fim do período já pago.

### A7. Seção 6.3: arrependimento (rever com o advogado)

**Acrescentar ao fim:**

> No Pague pelo uso e no excedente, nada é pago na contratação, e o Cliente pode cancelar quando quiser.

**Para o advogado decidir:** os envelopes enviados nos 7 dias e depois cancelados pelo consumidor são cobrados? O texto acima não responde,
e o aplicativo cobra.

### A8. Seção 18: encerrar a Conta com uso não pago

**Acrescentar à seção que trata da exclusão da Conta:**

> Antes de excluir a Conta, os envelopes enviados pelo Pague pelo uso ou pelo excedente e ainda não pagos são cobrados.

**Motivo:** o aplicativo recusa a exclusão enquanto houver R$ 5,00 ou mais de uso não pago, até a equipe cobrar ou dispensar o valor.

---

## B. Política de privacidade

### B1. Seção 3.1, Cobrança

**Atual:**

> Cobrança: plano, ciclo, valores, situação dos pagamentos e CPF ou CNPJ e, no pagamento com cartão, os dados do titular exigidos pelo processador (nome, CPF ou CNPJ, CEP, número do endereço e telefone). Os dados do cartão são enviados ao processador de pagamentos no momento da compra e não ficam guardados conosco.

**Novo:**

> Cobrança: plano, ciclo, valores, situação dos pagamentos e CPF ou CNPJ e, no pagamento com cartão, os dados do titular exigidos pelo processador (nome, CPF ou CNPJ, CEP, número do endereço, e-mail e telefone). Os dados do cartão são enviados ao processador de pagamentos no momento do cadastro ou da compra. O número, a validade e o código de segurança não ficam guardados conosco. No Pague pelo uso e no excedente, guardamos só a bandeira, os 4 últimos dígitos e um código cifrado do processador, que permite cobrar as próximas faturas, e também a quantidade e a data dos envelopes cobrados.

**Motivo:** o cartão guardado é dado novo. O texto atual deixaria de ser verdade.

### B2. Seção 9: prazos

**Acrescentar uma linha:**

| Dado | Prazo |
|---|---|
| Cartão guardado (bandeira, 4 últimos dígitos e código cifrado) | até ser trocado ou removido em Plano e cobrança, ou até a exclusão da conta |

---

## C. Aviso aos administradores, junto com a publicação

> **SUMMARY:** Textos atualizados para o Pague pelo uso e o excedente, que são opcionais. O seu plano e os seus limites não mudam.
>
> **LINES:**
> 1. Publicamos a versão 2.20 dos Termos de uso e da Política de privacidade do ODSign. Ela passa a valer em [DATA].
> 2. Nos Termos: entram as regras do Pague pelo uso, sem mensalidade e pago depois do uso, e do excedente, que só existe se o administrador ligar.
> 3. Na Política: contamos o que fica guardado de um cartão cadastrado para essas faturas.
> 4. Se não concordar com alguma mudança, você pode cancelar o plano antes de [DATA], sem multa.

---

## D. Para conferir antes de publicar

- **Multa, juros e IPCA** (Termos, 5.5): o texto permite cobrar, e a página de planos repete, mas o ODSign não os envia ao Asaas. Só são cobrados se estiverem
  configurados no painel do Asaas.
- **Nota fiscal:** no piloto, sai à mão. Falta o contador definir o código de serviço e os impostos.
