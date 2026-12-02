# Ações em lote — `bulk_actions`

Funcionalidade da área app (clientes). Na lista de envelopes, a pessoa marca vários envelopes da página aberta e, na
faixa de ações em lote (fixa no rodapé da janela, `UiBulkBar`), **Exclui** (de vez, com confirmação antes) ou
**Move para pasta** (ou **Tira da pasta**) todos de uma vez. Um envelope por vez segue valendo sem a funcionalidade,
pelo menu **⋮** de cada linha (`envelopes.destroy`/`envelopes.move`). As ações em lote de Contatos (`contacts.bulk`)
são do módulo `contacts` e não dependem desta funcionalidade.

Exclusão definitiva (02/12/2026): acabaram a Lixeira, o **Restaurar** e o **Desfazer** do excluir. O envelope sai com
documentos, destinatários, campos, trilha, provas e arquivos; a confirmação diz que não dá para desfazer e sugere
baixar antes (`docs/modulos/envelopes-send.md`).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `POST /envelopes/lote` → `EnvelopeController::bulk` (`envelopes.bulk`, middleware `feature:bulk_actions`) | `action` `delete` \| `move`, `ids` (1 a 500 UUIDs) e `folder_id` (só no `move`; nulo = tirar da pasta). |
| `EnvelopeService::destroy` → `App\Services\Erasure::envelope` | Mesmas regras do um por vez: em curso (`sent`, `delivered`, `correct`) não é excluído (`ValidationException`, contado como "em curso"); o envelope sai de vez, com a trilha e os arquivos, e o envio já feito continua contando no limite do mês (`DeletedEnvelopeSend`). |
| `resources/js/Pages/Envelopes/Index.vue` | Caixas de seleção (linha e **Selecionar todos** da página), faixa "N envelopes selecionados" com **Mover para pasta** (com `folders`), **Excluir** (com a confirmação) e **Limpar seleção**. Tudo só com `has('bulk_actions')`. Excluir fica desativado até a resposta (um clique só). |
| `resources/js/Components/MoveDialog.vue` | Janela **Mover para pasta**: com um envelope usa `envelopes.move`; com vários, `envelopes.bulk` `action=move`. |
| Catálogo | `FeatureManager::CATALOG`, `PlanLocks::KEYS` (cadeado), `config/plans.php`, `PlanCatalogSeeder`. |
| Central de ajuda e assistente | artigos `organizacao/acoes-em-lote` e `pastas` da central (no site); `resources/assistant/referencia/envelopes-lista.md`. |

## Regras importantes

- **Quem altera**: a mesma regra de `authorizeManage` (remetente ou administrador; Superadmin conta como
  administrador). Os selecionados que a pessoa não pode alterar são ignorados e não entram na contagem do aviso.
- **Nada alterado**: quando nenhum selecionado foi alterado nem ficou de fora por estar em curso (só envelopes de
  colegas, ou já alterados em outra aba), o aviso é de erro: "Nenhum envelope foi alterado: só quem enviou o envelope ou
  um administrador da conta pode alterá-lo. Atualize a página e confira." (nunca o sucesso "0 envelope(s)").
- **Isolamento**: a consulta usa o escopo da conta (`BelongsToAccount`); usuário sem conta (Superadmin da plataforma,
  sem tenant) recebe 403, senão alcançaria os envelopes de todas as contas. Modelos (`is_template`) ficam de fora.
- **Excluir** não tem volta (02/12/2026): sem Lixeira nem Desfazer; o que sai só volta pelo backup (`docs/backup.md`).
- **Mover**: só para uma pasta da própria pessoa, existente e não excluída; pasta inválida (excluída em outra aba, de
  outra pessoa ou inexistente) não muda nada e avisa "A pasta escolhida não existe mais. Atualize a página e tente de
  novo." Pôr numa pasta exige também `folders` (403 sem ela); tirar da pasta segue permitido, para quem ficou com
  pastas de antes de mudar de plano.
- **Pasta excluída** (de vez, 02/12/2026): os envelopes dela continuam em **Todos os envelopes**, sem pasta.
- As pastas são pessoais, mas cada envelope tem uma só pasta (`envelopes.folder_id`): um administrador que move o
  envelope de um colega para a própria pasta o tira da pasta do colega (limitação conhecida, em `docs/pendencias.md`).
- Avisos: "N envelope(s) excluído(s).", "N envelope(s) movido(s).", mais "1 em curso
  não foi alterado (anule antes)." ou "N em curso não foram alterados (anule antes)." quando algum em curso ficou de
  fora.

## Testes

- `tests/Feature/EnvelopeBulkActionsTest.php`: em curso, do colega e modelos ignorados; exclusão definitiva;
  administrador na conta e nunca em outra; nada alterado vira erro (colega, segundo pedido do
  clique duplo) e o aviso dos em curso no singular e no plural; mover só para pasta própria, sem tirar da pasta quando a
  escolhida não vale; sem `folders` só tirar da pasta; funcionalidade desligada (403 no lote, um por vez continua) e
  entrada inválida; usuário sem conta.
- `tests/Feature/EnvelopeUxTest.php` (`test_move_one_envelope_to_a_folder_without_bulk_actions`): mover um por vez sem
  a funcionalidade.

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026 e citam a Lixeira, o Restaurar e o Desfazer da
época.

### Revisão de 28/11/2026 01:16 — status: íntegro

**Achados**

1. (média) Excluir e Restaurar da faixa de lote aceitavam clique duplo: o segundo pedido não achava mais os envelopes
   e mostrava "0 envelope(s) excluído(s).", um aviso a mais, sem o **Desfazer** (Contatos já bloqueava o segundo clique).
2. (média) Quando nada era alterado (só envelopes de colegas, por exemplo em **Aguardando você**, ou já alterados em
   outra aba), o aviso era de sucesso, com o ícone de confirmação: "0 envelope(s) excluído(s)." / "movido(s)." /
   "restaurado(s).", sem dizer por quê.
3. (baixa) Concordância do aviso dos que ficaram de fora: "1 em curso não foram alterados (anule antes)."
4. (baixa) Este documento e comentários do controller e do teste usavam "Eliminar/Eliminados", fora do glossário
   (Excluir/Lixeira); o documento ainda dizia "barra acima da tabela" (a faixa fica no rodapé da janela).
5. (baixa, fora do módulo) `tests/Feature/SuperadminActivityTest.php` falhava de vez em quando: o e-mail aleatório do
   superadmin do teste podia conter "bia" e, com a equipe primeiro na busca de pessoas, ele vinha antes da cliente
   "Cliente Bia".

**Correções**

- `Envelopes/Index.vue`: `bulking` desativa Excluir e Restaurar até a resposta e ignora o segundo clique (como em
  Contatos).
- `EnvelopeController::bulk`: nada alterado e nada em curso = aviso de erro "Nenhum envelope foi alterado: só quem
  enviou o envelope ou um administrador da conta pode alterá-lo. Atualize a página e confira.", sem Desfazer; o aviso
  dos em curso no singular ("1 em curso não foi alterado (anule antes).") e no plural.
- `resources/assistant/referencia/envelopes-lista.md`: o aviso no singular e no plural e o novo erro com o que fazer.
- Glossário neste documento e nos comentários (Excluir/Lixeira).
- Testes: `test_nothing_changed_is_an_error_and_not_a_zero_success` (colega, mover para pasta sem permissão, segundo
  pedido do clique duplo, plural dos em curso); ajustados o singular e o "0 restaurado(s)" do administrador em outra
  conta (agora erro).
- `SuperadminActivityTest`: e-mail fixo para o superadmin do teste (sem mudança no código do sistema).

**Verificações executadas**: `php artisan test` (843 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Pendência fora do código**: os artigos `organizacao/acoes-em-lote` e `pastas` da central de ajuda ficam no site
(fora deste repositório); vale incluir neles o aviso "Nenhum envelope foi alterado…" e o singular "1 em curso não foi
alterado".

**Status**: íntegro.

### Revisão de 16/11/2026 19:26 — status: íntegro

**Achados**

1. (alta) Usuário sem conta (Superadmin da plataforma) não tem tenant: como administrador, o lote alcançava, pelo UUID,
   envelopes de qualquer conta (excluir, restaurar, mover).
2. (média) O **Desfazer** do excluir mandava todos os ids selecionados: restaurava também envelopes que já estavam na
   Lixeira antes da ação.
3. (média) Mover para uma pasta excluída, de outra pessoa ou inexistente tirava os envelopes da pasta em que estavam e
   avisava "movido(s)"; mover para uma pasta também não conferia a funcionalidade `folders`, que a tela exige.
4. (média) As caixas de seleção e a barra apareciam sem a funcionalidade: o clique em Excluir, Restaurar ou Mover
   caía no 403 "Funcionalidade não disponível no seu plano."
5. (baixa) `ids.*` sem validação: um item que não fosse texto (lista aninhada) virava erro 500 na consulta.
6. (baixa) A pasta de destino era consultada uma vez por envelope do lote.
7. (baixa) O módulo não tinha nenhum teste.

**Correções**

- `EnvelopeController::bulk`: 403 sem conta; `ids.*` como UUID; pasta conferida uma vez antes do lote (inválida =
  aviso de erro e nada muda; pôr numa pasta exige `folders`); Desfazer só com os ids excluídos.
- `Envelopes/Index.vue`: caixas de seleção e barra só com `bulk_actions`.
- Central de ajuda (`acoes-em-lote`, `pastas`) e referência do assistente (`envelopes-lista`): caixas que não aparecem
  sem o plano, o Desfazer e o aviso da pasta que não existe mais.
- `docs/pendencias.md`: a pasta única por envelope quando um administrador move envelopes de colegas.
- Testes novos: `tests/Feature/EnvelopeBulkActionsTest.php` (6 testes).

**Verificações executadas**: `php artisan test` (713 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
