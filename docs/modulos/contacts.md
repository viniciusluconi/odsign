# Contatos — `contacts`

Funcionalidade da área app (clientes) e **de base** (`FeatureManager::BASE`, decisão de 14/11/2026): faz parte de todo
plano; o plano não liga nem desliga, só o padrão global e os ajustes de conta e de usuário (casos especiais).

Agenda de contatos **da conta**: não há contato pessoal nem compartilhado. Todos os usuários da conta (inclusive
visualizadores) veem, usam, editam, eliminam e restauram qualquer contato; `contacts.user_id` só registra quem
cadastrou. Só o **Nome** é obrigatório; **E-mail**, **Celular** (`App\Support\Phone`, dígitos com o DDI), **CPF ou
CNPJ** (`App\Support\TaxId`, sem pontuação, aceita o CNPJ alfanumérico) e **Empresa** são opcionais. A agenda também
se completa sozinha no envio pela tela Preparar e depois da assinatura.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `routes/web.php` (grupo `feature:contacts`, dentro de `auth` + `phone.verified`) | `contacts.index` `GET /contatos`, `contacts.search` `GET /contatos/buscar` (JSON das sugestões), `contacts.store` `POST /contatos`, `contacts.bulk` `POST /contatos/lote`, `contacts.update` `PUT /contatos/{contact}`, `contacts.destroy` `DELETE /contatos/{contact}`, `contacts.restore` `POST /contatos/{contact}/restaurar` (`withTrashed`). |
| `App\Http\Controllers\ContactController` | Lista (pesquisa, `view=deleted`, ordenação por `SORTS` com o id de desempate, 25 por página), sugestões de Preparar (até 8: contatos da conta e destinatários recentes de quem prepara, o mesmo e-mail uma vez, o contato antes), cadastro e edição (`validated`: nome com espaços normalizados, e-mail minúsculo, celular e CPF ou CNPJ normalizados, mensagens próprias do CPF/CNPJ), eliminar com **Desfazer**, restaurar e lote (`delete`/`restore`, até 500 ids). Barreira `middleware()`: sem conta, 403 em todas as rotas. |
| `App\Models\Contact` | `BelongsToAccount`, `LogsActivity`, `SoftDeletes`; `present()` (linha da lista, CPF ou CNPJ formatado), `scopeSearch` (nome, e-mail, empresa e, com 3 ou mais dígitos, celular e CPF ou CNPJ), `nameKey`, `normalizedEmail`/`normalizedPhone`, `activityChanges` (CPF ou CNPJ mascarado no log de atividades). |
| `App\Services\ContactBook` | `remember` (no envio pela tela Preparar e no envio em massa, nunca pela API), `match` (contato de mesmo nome sem e-mail ou celular diferente) e `signed` (CPF ou CNPJ digitado ao assinar vai para o contato ligado que ainda não tem número). Falhas só vão para o `report`. |
| `EnvelopeController::withContacts` / `EnvelopeService::syncRecipients` | Preparar recebe `contact_id`, `contact_name`, `contact_email`, `contact_phone` e `save_contact` de cada destinatário (fora do `Presenter`, que serve a API e o app iOS); o rascunho guarda o `contact_id` escolhido, só se for um contato da conta do envelope. |
| `SearchController` (busca global do cabeçalho) | Grupo **Contatos** (até 5), com a funcionalidade e só com conta. |
| `resources/js/Pages/Contacts/Index.vue` | Tabela (avatar, nome, e-mail, celular, CPF ou CNPJ, empresa; colunas secundárias escondidas no celular), pesquisa, filtro **Exibir** (Ativos/Eliminados), seleção em lote, gaveta **Adicionar/Editar contato**. |
| `resources/js/Pages/Envelopes/Prepare.vue` + `UiAutocomplete` | Sugestões do campo **Nome** (**Contato** / **Envio recente**), ligação do destinatário (`linked`, `autoLink` ao sair do campo) e **Adicionar aos contatos** em **Mais opções**. |
| `resources/js/Layouts/AppLayout.vue`, `GlobalSearch.vue` | Item **Contatos** do menu (com a funcionalidade e com conta) e grupo da busca global. |
| Ajuda e assistente | artigo `organizacao/contatos` da central (no site, fora deste repositório); referência do assistente `resources/assistant/referencia/contatos.md` (`ProductReference`, área `contatos`). |

## Regras importantes

- **Isolamento**: o escopo `BelongsToAccount` depende do tenant da sessão. Usuário sem conta (Superadmin da
  plataforma) não tem tenant, então a agenda recusa (403) e a busca global não traz contatos; `ContactBook::remember`
  ignora envelope sem conta. Contato de outra conta dá 404 (binding com o escopo), também no restaurar e no lote.
- **Ligação com o destinatário** (`recipients.contact_id`): vale enquanto o nome é o mesmo (`nameKey`: sem acentos,
  maiúsculas e espaços extras) e nenhum e-mail ou celular **que vai no envio** difere do contato (a regra de
  `ContactBook::match`, igual à do `linked` de Preparar). Escolher a sugestão troca a pessoa toda; contato só com
  celular vai por WhatsApp ou SMS quando disponíveis.
- **Adicionar aos contatos** (`recipients.save_contact`, marcada por padrão; nula = sem decisão, como na API): no envio,
  cadastra quem não está; se já houver o contato (escolhido ou de mesmo nome), só completa o e-mail e o celular que
  faltam, nunca troca o que está cadastrado e nunca duplica. Quem envia nunca entra sozinho (`Notifier::sameEmail`).
- **Depois da assinatura** (`ContactBook::signed`): só com o CPF ou CNPJ pedido e válido, contato ligado e sem número
  válido; ação do sistema no log, com o número mascarado. Na trilha vale o que a pessoa digitou.
- **Log de atividades**: criar, alterar, eliminar e restaurar entram no log; o CPF ou CNPJ sempre mascarado. Restaurar
  um contato que já está ativo (Desfazer clicado duas vezes) não grava nada.
- **Eliminar** é soft delete com o toast **Desfazer** (um contato ou o lote). Contatos eliminados não aparecem nas
  sugestões nem na busca global e não são usados pelo envio.
- **Pesquisa**: qualquer texto não vazio filtra (inclusive "0"); `%` e `_` são escapados.
- Modelos (`is_template`) não usam a agenda: definem funções, não pessoas.

## Testes

- `tests/Feature/ContactBookTest.php` (cadastro e validação, log mascarado, pesquisa e sugestões, envio com e sem a
  opção, contato de mesmo nome sem duplicar, contato escolhido e de outra conta, sem a funcionalidade, CPF depois da
  assinatura, cópia do envelope).
- `tests/Feature/ContactListTest.php` (ordenação, agenda da conta toda e isolamento entre contas, lote com Desfazer,
  restaurar de outra conta, usuário sem conta, pesquisa "0" e restaurar duas vezes).
- `tests/Feature/GlobalSearchTest.php`, `tests/Feature/LegalContactsTest.php`, `tests/Feature/PlanPresentationTest.php`
  (funcionalidade de base).

## Integridade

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

**Pendência fora do código**: a referência do assistente (`resources/assistant/referencia/contatos.md`) é gerada do
código; o agendador diário (`php artisan assistant:reference`) a refaz com as mudanças do `ContactController` e do
`ContactBook` (nada nela fica errado com esta revisão).

**Verificações executadas**: `php artisan test` (663 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.

## Resumo das regras

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Contatos (`contacts`, 14/11/2026): agenda da conta, sem pessoal nem compartilhado (todos os usuários veem, usam, editam e eliminam; `user_id` é só quem cadastrou); só o nome é obrigatório, com e-mail, celular (`Phone`), CPF ou CNPJ (`TaxId`, sem pontuação; no log de atividades, mascarado por `Contact::activityChanges`) e empresa. Em Preparar, a sugestão escolhida (ou, ao sair do campo Nome, o único contato com exatamente esse nome) liga o destinatário (`recipients.contact_id`, vale enquanto o nome é o mesmo e nenhum e-mail ou celular digitado difere do contato, a regra de `ContactBook::match`; o rascunho reaberto já mostra o contato de mesmo nome) e **Adicionar aos contatos** (em Mais opções; `recipients.save_contact`, marcada; nula = sem decisão) cadastra no envio: `ContactBook::remember`, chamado só pelo envio da tela (nunca pela API), liga também o contato de mesmo nome sem e-mail ou celular diferente, sem duplicar, só completa o que falta e nunca cadastra quem envia; depois da assinatura, `ContactBook::signed` passa o CPF ou CNPJ digitado ao contato ligado que ainda não tem número (ação do sistema no log). Os campos da agenda no destinatário ficam fora do `Presenter` (API e app iOS).
