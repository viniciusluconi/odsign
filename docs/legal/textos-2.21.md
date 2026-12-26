# Textos legais 2.21: proposta para os links curtos (ods.li)

**Situação:** proposta de 25/12/2026, com os acréscimos de 26/12/2026 para o encurtador grátis do site, **para revisão do dono e do advogado**. Nada
muda no site nem no app até a publicação.

**A [2.18.6](textos-2.18.6.md) leva o que não depende da 2.20 e pode sair antes.** Publicada ela, desta proposta ficam só A3, A4 e C.

Parte da 2.18.5, que está no ar, e conta com a 2.19 e a 2.20 (`textos-2.19.md` e `textos-2.20.md`), ainda não publicadas. As três podem sair juntas. O que
cada parte libera:

- **Links do app pelo `ods.li`** (convites, lembretes, Copiar link): pede só o item A1. Nenhum dado novo é tratado: o endereço leva o mesmo código do
  link de hoje, e nada fica guardado de quem o abre.
- **Página Links curtos** para os clientes: pede todos os itens, menos os do site (A8 e B6). O dono a ligou para todos em 26/12/2026.
- **Links grátis no site**, sem conta: pede todos os itens. Publicados e desligados em 26/12/2026: não abrem antes de estes textos valerem.

**Arquivos no site:** `resources/views/site/legal/terms.blade.php`, `privacy.blade.php`, `dpa.blade.php` e `app/Support/LegalInfo.php`. **No app**, no
mesmo dia: `app/Support/LegalInfo.php` e `app/Console/Commands/LegalNotify.php`.

---

## A. Termos de uso

### A1. Seção 1.1: endereços do serviço

**Acrescentar à lista de endereços**, depois de "verificar.odsign.com.br (verificação de documentos)":

> , ods.li (links curtos)

**Motivo:** quem recebe um convite por `ods.li` precisa achar nos Termos que o endereço é do ODSign.

### A2. Seção 3, item novo: links curtos

> 3.6. Links curtos. O Serviço permite criar endereços curtos, em ods.li, que levam a uma página da internet escolhida pelo Usuário, com um final sorteado ou, se disponível, escolhido por ele. A quantidade de cada Plano é a publicada na página de planos. O domínio ods.li e os finais são nossos: o Cliente os usa enquanto a Conta existir, e podemos recusar ou retirar um final que imite marca, órgão público ou serviço de terceiros. Se a Conta passar a um Plano que inclua menos finais escolhidos, os mais recentes deixam de abrir até que ela volte a ter direito a eles. Ao excluir um link ou a Conta, os endereços deixam de abrir e não passam para outro cliente.

**Motivo:** o recurso é novo, e o cliente imprime ou divulga o endereço: precisa saber quando ele deixa de abrir.

### A3. Seção 5.7: preço no Pague pelo uso (rever com o advogado)

**Acrescentar uma letra ao texto da 2.20:**

> (g) Links curtos. Cada link curto criado e cada mês de um link com final escolhido pelo Usuário têm o preço publicado na página de planos e mostrado antes da criação, e entram na mesma fatura dos envelopes. O link com final escolhido é cobrado por mês inteiro, desde o mês em que é criado até o mês em que é excluído. Enquanto a Conta tiver uma fatura vencida há mais de 15 dias ou estiver sem Plano, ele não é cobrado e deixa de abrir.

**Motivo:** é cobrança recorrente, e o app só cria o final depois de a pessoa confirmar o preço.

### A4. Seção 5.9: autorização do cartão

**Trocar** "das faturas dos envelopes enviados" **por** "das faturas dos envelopes enviados e dos links curtos". A autorização de quem já usa o Pague pelo uso vale só para envelopes:
**para o advogado decidir** se basta a confirmação do preço ao criar o final ou se é preciso pedir a autorização de novo no primeiro link.

### A5. Seção 7.1: o que é proibido

**Acrescentar à lista:**

> usar links curtos para levar a páginas de golpe, vírus, conteúdo ilícito ou que imitem outra pessoa, empresa ou órgão, para esconder o destino de quem abre o link ou em mensagens não solicitadas;

### A6. Seção 7, item novo: bloqueio

> 7.4. Podemos bloquear na hora um link curto que leve a uma página apontada como perigosa por serviços de segurança, denunciada ou contrária a estes Termos, porque o domínio é o mesmo usado por todos os clientes. Avisamos os Administradores, que podem pedir a revisão pelo Fale conosco.

**Motivo:** a seção 17.2 pede aviso e prazo antes de remover, salvo quando a demora puder causar dano a terceiros. É o caso aqui, e convém dizer.

### A7. Seção 7.3: denúncia

**Trocar** "Quem receber pelo ODSign um documento ou uma mensagem que não reconhece" **por** "Quem receber pelo ODSign um documento ou uma mensagem que não reconhece, ou um link de ods.li suspeito,".

### A8. Seção 3, item novo: links criados no site, sem Conta (26/12/2026)

> 3.7. Links curtos no site. Quem visita o nosso site pode criar, sem Conta e sem custo, a quantidade de links curtos informada na página, sempre com o final sorteado. Ao criar um link, a pessoa aceita estes Termos, em especial as seções 7.1 e 7.4. Esses links não mudam de destino e não ficam em nenhuma Conta. Podemos limitar a quantidade por pessoa, por rede e no total, deixar de oferecer a criação e bloquear um link que contrarie estes Termos. Para pedir que um deles pare de abrir, escreva pelo Fale conosco.

**Motivo:** quem cria não tem Conta nem contrato conosco. O site avisa, ao lado do botão, que encurtar é aceitar os Termos e a Política. **Para o
advogado decidir** se o aviso basta.

---

## B. Política de privacidade

### B1. Seção 3.1, item novo: links curtos

> Links curtos: quando um Usuário cria um link curto, guardamos o endereço de destino, o final, quem criou e quando. O destino pode ser visto por quem tem acesso à Conta e pela nossa equipe, para analisar denúncias. De quem abre um link curto, não guardamos nada além dos registros de acesso exigidos por lei, sem o endereço aberto, e não contamos cliques. Não coloque dados pessoais no endereço de destino.

### B2. Seção 4: finalidade e base legal

| Finalidade | Base legal |
|---|---|
| Conferir se o destino de um link curto é uma página de golpe ou vírus e bloquear os perigosos | Legítimo interesse (art. 7º, IX), na segurança de quem abre os links e do Serviço |

### B3. Seção 6.1: fornecedores

| Fornecedor | O que faz | Onde |
|---|---|---|
| Google (Web Risk) | Dizer se o destino de um link curto está na lista de páginas perigosas do Google. Recebe só o domínio e o caminho do endereço, sem o que vem depois do ponto de interrogação, e nenhum dado da Conta ou de quem abre o link | Estados Unidos e outros países |

### B4. Seção 7.1: transferência internacional

| Destinatário | País | O quê | Prazo |
|---|---|---|---|
| Google (Web Risk) | Estados Unidos e outros países onde o Google opera | O domínio e o caminho do endereço de destino, para a conferência | conforme os termos do Google Cloud |

### B5. Seção 9: prazos

| Dado | Prazo |
|---|---|
| Destino e final de um link curto | até ser excluído pelo Usuário ou com a Conta |
| Código de um link curto excluído, só como hash e sem o destino | sem prazo, para que o endereço não passe para outra pessoa |
| Registro de cada link criado, usado no limite do Plano e na fatura, sem o destino | enquanto a Conta existir |

### B6. Links criados no site, sem Conta (26/12/2026)

**Acrescentar à seção 3.3 (Visitantes e contatos):**

> Links curtos criados no site: quando você cria um link curto sem Conta, guardamos o endereço de destino, o final e a data. Para contar os links grátis, guardamos também um código calculado a partir do seu endereço IP e outro a partir do cookie odsign_links, os dois sem o link que você criou. O seu endereço IP entra ainda no registro de acesso exigido por lei, com a data e a hora e sem o endereço encurtado.

**Acrescentar à seção 4:**

| Finalidade | Base legal |
|---|---|
| Contar os links grátis já criados por rede e por navegador, para que o limite valha para todos e o domínio não seja usado em golpes | Legítimo interesse (art. 7º, IX), na prevenção de abuso e na segurança de quem abre os links |

**Acrescentar à seção 9:**

| Dado | Prazo |
|---|---|
| Destino e final de um link criado no site, sem Conta | enquanto o link existir; não há nele nada que diga quem o criou |
| Conta dos links grátis por rede e por navegador, só como hash | 30 dias a da rede e 1 ano a do navegador |

**Seção 8 (cookies):** a linha do `odsign_links` entra sozinha na tabela quando os links grátis são ligados, e o aviso de cookies volta uma vez para
todos. O texto dela: "Código aleatório, sem o seu nome, que conta quantos links curtos grátis este navegador já criou. Só existe depois que você cria o
primeiro." (1 ano). Na 8.1, **trocar** "Eles fazem o site, a central de ajuda e o chat funcionarem" **por** "Eles fazem o site, a central de ajuda, o chat
e o encurtador de links funcionarem".

---

## C. Acordo de tratamento de dados (rever com o advogado)

O endereço que o cliente encurta é, em regra, de uma página pública, e pedimos que não leve dados pessoais. Mesmo assim, ele é escolhido pelo cliente
e pode trazer um nome no caminho. **Para o advogado decidir** se o Google (Web Risk) entra como suboperador. Se entrar, valem o aviso de 30 dias
aos administradores (seção 7.2) e esta linha na tabela da seção 7:

| Suboperador | Tratamento | Onde |
|---|---|---|
| Google (Web Risk) | conferência do domínio e do caminho do destino dos links curtos | Estados Unidos e outros países |

Enquanto isso não se decide, a página pode abrir sem a integração do Web Risk, só com os bloqueios próprios: nada vai ao Google. Os links grátis do
site, não: eles só aparecem com o Web Risk ligado.

---

## D. Aviso aos administradores, junto com a publicação

> **SUMMARY:** Textos atualizados para os links curtos, que são um recurso novo. O seu plano e os seus envelopes não mudam.
>
> **LINES:**
> 1. Publicamos a versão 2.21 dos Termos de uso e da Política de privacidade do ODSign. Ela passa a valer em [DATA].
> 2. Os links do ODSign passam a sair também por ods.li, um endereço nosso.
> 3. Nos Termos: entram as regras dos links curtos, o preço deles no Pague pelo uso e o bloqueio de links perigosos.
> 4. Na Política: contamos o que fica guardado de um link curto e como o destino é conferido.
> 5. Se não concordar com alguma mudança, você pode cancelar o plano antes de [DATA], sem multa.
