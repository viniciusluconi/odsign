# Contatos — `contacts`

Funcionalidade da área app (clientes) e **de base** (`FeatureManager::BASE`, decisão de 14/11/2026): faz parte de todo
plano; o plano não liga nem desliga, só o padrão global e os ajustes de conta e de usuário (casos especiais).

Agenda de contatos **da conta**: não há contato pessoal nem compartilhado. Todos os usuários da conta (inclusive
visualizadores) veem, usam, editam e excluem qualquer contato; `contacts.user_id` só registra quem
cadastrou. Só o **Nome** é obrigatório; **E-mail**, **Celular** (`App\Support\Phone`, dígitos com o DDI), **CPF ou
CNPJ** (`App\Support\TaxId`, sem pontuação, aceita o CNPJ alfanumérico) e **Empresa** são opcionais. O e-mail segue a
regra do envio (`email:filter`): sem o fim do domínio, volta na hora, e não só no primeiro envelope. A agenda também
se completa sozinha no envio pela tela Preparar e depois da assinatura.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `routes/web.php` (grupo `feature:contacts`, dentro de `auth` + `phone.verified`) | `contacts.index` `GET /contatos`, `contacts.search` `GET /contatos/buscar` (JSON das sugestões), `contacts.store` `POST /contatos`, `contacts.bulk` `POST /contatos/lote`, `contacts.update` `PUT /contatos/{contact}`, `contacts.destroy` `DELETE /contatos/{contact}`. |
| `App\Http\Controllers\ContactController` | Lista (pesquisa, ordenação por `SORTS` com o id de desempate, 25 por página), sugestões de Preparar (até 8: contatos da conta e, depois, pessoas que já receberam envelopes, `recentPeople`; ver **Sugestões do Nome**), cadastro e edição (`validated`: nome com espaços normalizados, e-mail minúsculo, celular e CPF ou CNPJ normalizados, mensagens próprias do CPF/CNPJ), excluir de vez e lote (`delete`, até 500 ids). Barreira `middleware()`: sem conta, 403 em todas as rotas. |
| `App\Models\Contact` | `BelongsToAccount`, `LogsActivity`; `present()` (linha da lista, CPF ou CNPJ formatado), `scopeSearch` (nome por `App\Support\NameSearch`, e-mail, empresa e, com 3 ou mais dígitos, CPF ou CNPJ e, se o texto não tem letras nem `@`, celular), `nameKey`, `normalizedEmail`/`normalizedPhone`, `activityChanges` (CPF ou CNPJ mascarado no log de atividades). |
| `App\Services\ContactBook` | `remember` (no envio pela tela Preparar e no envio em massa, nunca pela API), `samePerson` (a regra da ligação: mesmo `nameKey` e nenhum e-mail ou celular diferente), `match` (contato de mesmo nome que é a mesma pessoa; o banco filtra pelas palavras com as letras que podem ter acento como `_`, porque o PostgreSQL e o SQLite não ignoram acentos) e `signed` (CPF ou CNPJ digitado ao assinar vai para o contato ligado que ainda é a pessoa e ainda não tem número). Falhas só vão para o `report`. |
| `EnvelopeController::store` + `EnvelopeService::createDraft` | **Enviar documento** (menu da linha em Contatos, para quem envia): envelope novo com o contato da conta como primeiro destinatário, ligado a ele. |
| `App\Services\BulkSend::sendRow` | Envio em massa: a opção **Adicionar as pessoas aos contatos** do lote vira o `save_contact` de cada destinatário (a do modelo não decide) e, ligada, chama `ContactBook::remember`. |
| `EnvelopeController::withContacts` / `EnvelopeService::syncRecipients` | Preparar recebe `contact_id`, `contact_name`, `contact_email`, `contact_phone` e `save_contact` de cada destinatário (fora do `Presenter`, que serve a API e o app iOS); o rascunho guarda o `contact_id` escolhido, só se for um contato da conta do envelope. |
| `SearchController` (busca global do cabeçalho) | Grupo **Contatos** (até 5), com a funcionalidade e só com conta. |
| `resources/js/Pages/Contacts/Index.vue` | Tabela (avatar, nome, e-mail, celular, CPF ou CNPJ, empresa; colunas secundárias escondidas no celular), pesquisa, seleção em lote, gaveta **Adicionar/Editar contato** e, no menu da linha, **Enviar documento**, **Ver envelopes** (a lista de Envelopes pelo e-mail ou pelo nome, em qualquer data), **Editar** e **Excluir** (com a confirmação, também no lote). |
| `resources/js/Pages/Envelopes/Prepare.vue` + `UiAutocomplete` | Sugestões do campo **Nome** (**Contato** / **Envio recente**), ligação do destinatário (`linked`, `autoLink` ao sair do campo) e **Adicionar aos contatos** em **Mais opções**. |
| `resources/js/Layouts/AppLayout.vue`, `GlobalSearch.vue` | Item **Contatos** do menu (com a funcionalidade e com conta) e grupo da busca global. |
| Ajuda | artigo `contatos` da central de ajuda (`docs/site-e-ajuda.md`). |

## Regras importantes

- **Isolamento**: o escopo `BelongsToAccount` depende do tenant da sessão. Usuário sem conta (Superadmin da
  plataforma) não tem tenant, então a agenda recusa (403) e a busca global não traz contatos; `ContactBook::remember`
  ignora envelope sem conta. Contato de outra conta dá 404 (binding com o escopo), também no lote.
- **Sugestões do Nome** (22/12/2026): a partir de 2 letras, os contatos da conta com todas as palavras digitadas no nome,
  em qualquer ordem e sem diferença de acentos nem maiúsculas (`NameSearch`: "jose silva" acha "José da Silva"; a mesma
  procura vale na lista, na busca global, nos apps e em Configurações › Usuários, que tem páginas e a pesquisa a partir de
  26 pessoas, 23/12/2026); antes vêm os nomes que começam com o texto. Só com letras, vale o
  nome (o e-mail de outra pessoa não traz ninguém); com número, `@`, ponto ou `_`, também o e-mail, o celular e o CPF ou
  CNPJ. Cada sugestão tem o nome e, embaixo, o e-mail e o celular, que distinguem homônimos; dois contatos com o mesmo
  e-mail aparecem os dois. Depois dos contatos vêm, como **Envio recente**, as pessoas que já receberam envelopes, também
  só com celular e pela API (que não cadastra contatos): para o administrador, as de toda a conta, porque ele já vê todos
  os envelopes; para os demais, só as dos próprios envios. Os envios da mesma pessoa (mesmo nome, sem e-mail ou celular
  diferente) viram uma sugestão só, quem já está nos contatos sugeridos com o mesmo e-mail ou celular não
  se repete, e modelos e links de teste ficam de fora. Sem ninguém com o nome, nada abre e o preenchimento segue à mão.
- **Nos apps** (23/12/2026): o Nome do destinatário em Preparar sugere os contatos da conta com as mesmas regras (até 5, embaixo
  do campo, `ContactSuggestions` nos dois núcleos, pelo `GET /api/app/contacts?q=&suggest=1`); escolher um troca a pessoa toda e
  a forma de envio como no site (`DraftRecipient.fill`). No Aceite via WhatsApp, só quem tem celular. Os envios recentes
  seguem no Preencher, sem o rótulo Envio recente nas sugestões, e o app não liga o destinatário ao contato.
- **Ligação com o destinatário** (`recipients.contact_id`): vale enquanto o nome é o mesmo (`nameKey`: sem acentos,
  maiúsculas e espaços extras) e nenhum e-mail ou celular **que vai no envio** difere do contato (a regra de
  `ContactBook::match`, igual à do `linked` de Preparar). Escolher a sugestão troca a pessoa toda; contato só com
  celular vai por WhatsApp ou SMS quando disponíveis, o WhatsApp ou SMS já escolhido fica se o contato tem celular, e o
  contato só com o nome não muda a forma de envio. O servidor confere a mesma regra (`ContactBook::samePerson`) no
  envio e depois da assinatura: um `contact_id` que já não é a pessoa (vindo de modelo ou de cópia, como no envio em
  massa, ou mandado com outro e-mail) é desfeito e nunca leva e-mail, celular ou CPF de outra pessoa para o contato.
- **Envio em massa**: **Adicionar as pessoas aos contatos** decide para todas as linhas (`save_contact` de cada
  destinatário), qualquer que seja a opção gravada no modelo; desligada, a agenda não é usada.
- **Adicionar aos contatos** (`recipients.save_contact`, marcada por padrão; nula = sem decisão, como na API): no envio,
  cadastra quem não está; se já houver o contato (escolhido ou de mesmo nome), só completa o e-mail e o celular que
  faltam, nunca troca o que está cadastrado e nunca duplica. Quem envia nunca entra sozinho (`Notifier::sameEmail`).
- **Depois da assinatura** (`ContactBook::signed`): só com o CPF ou CNPJ pedido e válido, contato ligado e sem número
  válido; ação do sistema no log, com o número mascarado. Na trilha vale o que a pessoa digitou.
- **De onde veio o número** (`tax_id_from_signature`, 22/12/2026): marcado quando o CPF ou CNPJ chegou pela assinatura, até
  alguém da conta trocar o número; só o informado pela conta serve para conferir o CPF na assinatura pelo WhatsApp.
- **Log de atividades**: criar, alterar e excluir entram no log; o CPF ou CNPJ sempre mascarado. Do contato excluído, ficam só
  o número, quem mexeu e quando (22/12/2026).
- **Excluir** é definitivo (02/12/2026): um contato ou o lote, com confirmação antes dizendo que não dá para desfazer;
  sem Lixeira, Restaurar nem Desfazer. Os destinatários ligados a ele ficam sem a ligação (`recipients.contact_id`
  nulo) e os envelopes não mudam. O contato excluído só volta pelo backup (`docs/backup.md`).
- **Pesquisa**: qualquer texto não vazio filtra (inclusive "0"); no nome, `%` e `_` são texto. O celular só é procurado com
  um texto sem letras nem `@` (os números de "joao123@…" não trazem quem tem 123 no celular).
- Modelos (`is_template`) não usam a agenda: definem funções, não pessoas.

## Testes

- `tests/Feature/ContactBookTest.php` (cadastro e validação, log mascarado, pesquisa e sugestões, envio com e sem a
  opção, sugestões sem acentos, em qualquer ordem, só da conta, com o mesmo e-mail e de quem já recebeu envelopes só pelo celular, contato de mesmo nome sem duplicar, também sem acentos e em maiúsculas, contato escolhido e de outra conta,
  ligação que já não é a pessoa, sem a funcionalidade, CPF depois da assinatura, cópia do envelope).
- `tests/Feature/ContactListTest.php` (ordenação, agenda da conta toda e isolamento entre contas, exclusão em lote,
  usuário sem conta, pesquisa "0" e **Enviar documento**).
- `tests/Feature/BulkSendTest.php` (`test_add_to_contacts_of_the_batch_decides_whatever_the_template_had`).
- `tests/Feature/GlobalSearchTest.php`, `tests/Feature/PlanPresentationTest.php`
  (funcionalidade de base).

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026 e citam a Lixeira e o Restaurar da época.

### Revisão de 28/11/2026 02:08 — status: íntegro

**Achados**

1. (alta) O servidor confiava no `contact_id` do destinatário sem conferir que ainda era a mesma pessoa. A cópia de
   envelope (também **Salvar como modelo**) mantém a ligação; num modelo cuja função ficou variável, o envio em massa
   ligava cada linha (João, Pedro…) ao contato de outra pessoa (Maria): `ContactBook::remember` completava nele o
   e-mail e o celular que faltavam e, depois da assinatura, `ContactBook::signed` gravava nele o CPF de quem assinou.
   O mesmo valia para um `contact_id` mandado com outro e-mail (a tela Preparar não manda, mas o servidor aceitava).
2. (média) Envio em massa: **Adicionar as pessoas aos contatos** ("Quem ainda não está na agenda da conta entra nela no
   envio") não cadastrava ninguém quando o modelo tinha `save_contact` nulo (modelo criado pela API ou sem Preparar) ou
   falso (vindo de uma cópia): a opção do lote só decidia se a agenda era consultada.
3. (média) Contato de mesmo nome com acentos diferentes ("José Conceição" e "Jose Conceicao") não era achado no
   PostgreSQL da VPS nem no SQLite (o filtro do banco usava as letras com acento e o `ilike`/`like` não os ignora), e o
   envio criava um contato duplicado, apesar de `nameKey` comparar sem acentos.
4. (baixa) Pesquisa (lista, sugestões de Preparar e busca global): um texto com letras e 3 ou mais dígitos, como o
   e-mail "joao123@…", trazia também quem tem esses dígitos no celular.
5. (baixa) Documentação: "eliminar" (o glossário diz Excluir/Lixeira), o filtro **Exibir** (Ativos/Eliminados) no lugar
   das abas **Todos**/**Lixeira**, e os atalhos **Enviar documento** e **Ver envelopes** sem registro.

**Correções**

- `ContactBook::samePerson` (mesmo `nameKey` e nenhum e-mail ou celular diferente), usado por `match`, por
  `rememberOne` (o contato escolhido que não é a pessoa é ignorado e a ligação é desfeita, se nada a substitui) e por
  `signed` (o CPF só vai para o contato que é a pessoa que assinou).
- `ContactBook::match`: o filtro do banco troca as letras que podem ter acento (e o ç e o ñ) por `_`, a partir do nome
  sem acentos; o PHP segue conferindo o nome inteiro.
- `BulkSend::sendRow`: a opção do lote vai como `save_contact` de cada destinatário.
- `Contact::scopeSearch`: celular só com texto sem letras nem `@` (CPF ou CNPJ continua com 3 ou mais dígitos).
- Testes novos: `ContactBookTest::test_a_link_copied_from_a_template_never_moves_another_persons_data_into_the_contact`,
  `test_the_same_name_without_accents_or_in_capitals_is_the_same_contact`, a pesquisa "carlos876" e o telefone
  formatado; `BulkSendTest::test_add_to_contacts_of_the_batch_decides_whatever_the_template_had`.
  `test_chosen_contact_is_linked_and_a_contact_of_another_account_is_ignored` passou a seguir a regra documentada: o
  contato escolhido com o próprio e-mail fica ligado; com outro e-mail, a ligação cai e o contato não muda.
- Este documento: glossário, abas, atalhos da linha, envio em massa e regras da ligação no servidor.

**Fica como está**: na lista, uma página além da última (por exemplo depois de excluir tudo da última página) mostra o vazio "Nenhum contato" com a paginação, como
em Envelopes, Modelos e Envios em massa; fica como está, por ser o padrão das listas.

**Verificações executadas**: `php artisan test` (853 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Status**: íntegro.

### Revisão de 15/11/2026 14:36 — status: íntegro

**Achados**

1. (alta) Usuário sem conta (Superadmin da plataforma, `account_id` nulo) não tem tenant, e o escopo por conta não era
   aplicado: `/contatos` listava os contatos de **todas as contas**, `contacts.search` os sugeria, editar, eliminar,
   restaurar e o lote alcançavam qualquer contato, e **Adicionar contato** dava erro 500 (`contacts.account_id` é
   obrigatório). A busca global do cabeçalho também trazia contatos de todas as contas.
2. (baixa) A pesquisa "0" era ignorada na lista e nas sugestões (o texto era testado pela verdade, e "0" é falso no PHP).
3. (baixa) Restaurar um contato que já estava ativo (Desfazer clicado duas vezes, outra aba) gravava mais um
   "restaurado" no log de atividades.
4. (baixa) O artigo Contatos da central de ajuda dizia "Disponível conforme o plano contratado" e, nos problemas comuns,
   que os contatos "não estão incluídos no plano", mas a funcionalidade é de base desde 14/11/2026.
5. (baixa) Tela Contatos: a lista vazia de uma pesquisa não citava CPF e CNPJ (que a pesquisa acha), e **Restaurar**
   pelo menu da linha levava a página para o topo.

**Correções**

- `ContactController`: barreira `middleware()` (403 "Os contatos pertencem a uma conta." sem conta, como o
  `apiAccountId` da API); pesquisa comparada com `''`; `restore` só restaura o que está eliminado.
- `SearchController`: contatos só com conta e filtrados pela conta do usuário.
- `ContactBook::remember`: ignora envelope sem conta.
- `AppLayout.vue`: item **Contatos** só com conta; `Prepare.vue`: sem conta, sem sugestões e sem **Adicionar aos
  contatos** (`hasBook`).
- `Contacts/Index.vue`: texto da pesquisa vazia e `preserveScroll` no Restaurar.
- Artigo `organizacao/contatos` da central (no site): nota e problemas comuns alinhados à funcionalidade de base.
- `docs/pendencias.md`: linha da revisão.
- Testes novos em `tests/Feature/ContactListTest.php`: `test_a_user_without_an_account_has_no_contact_book`,
  `test_searching_for_zero_filters_and_restoring_twice_logs_once` e o restaurar de contato eliminado de outra conta.

**Verificações executadas**: `php artisan test` (663 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.

## Resumo das regras

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Contatos (`contacts`, 14/11/2026): agenda da conta, sem pessoal nem compartilhado (todos os usuários veem, usam, editam e excluem; `user_id` é só quem cadastrou); só o nome é obrigatório, com e-mail, celular (`Phone`), CPF ou CNPJ (`TaxId`, sem pontuação; no log de atividades, mascarado por `Contact::activityChanges`) e empresa. Em Preparar, a sugestão escolhida (ou, ao sair do campo Nome, o único contato com exatamente esse nome) liga o destinatário (`recipients.contact_id`, vale enquanto o nome é o mesmo e nenhum e-mail ou celular digitado difere do contato, a regra de `ContactBook::match`; o rascunho reaberto já mostra o contato de mesmo nome) e **Adicionar aos contatos** (em Mais opções; `recipients.save_contact`, marcada; nula = sem decisão) cadastra no envio: `ContactBook::remember`, chamado só pelo envio da tela (nunca pela API), liga também o contato de mesmo nome sem e-mail ou celular diferente, sem duplicar, só completa o que falta e nunca cadastra quem envia; depois da assinatura, `ContactBook::signed` passa o CPF ou CNPJ digitado ao contato ligado que ainda não tem número (ação do sistema no log). Os campos da agenda no destinatário ficam fora do `Presenter` (API e app iOS).
