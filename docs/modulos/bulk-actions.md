# Ações em lote — `bulk_actions`

Funcionalidade da área app (clientes). Na lista de envelopes, a pessoa marca vários envelopes da página aberta e, numa
barra acima da tabela, **Elimina** (com **Desfazer**), **Restaura** (na pasta Eliminados) ou **Move para pasta** (ou
**Remover da pasta**) todos de uma vez. Um envelope por vez segue valendo sem a funcionalidade, pelo menu **⋮** de cada
linha (`envelopes.destroy`/`envelopes.restore`). As ações em lote de Contatos (`contacts.bulk`) são do módulo
`contacts` e não dependem desta funcionalidade.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `POST /envelopes/lote` → `EnvelopeController::bulk` (`envelopes.bulk`, middleware `feature:bulk_actions`) | `action` `delete` \| `restore` \| `move`, `ids` (1 a 500 UUIDs) e `folder_id` (só no `move`; nulo = tirar da pasta). |
| `EnvelopeService::softDelete` / `restore` | Mesmas regras do um por vez: em curso (`sent`, `delivered`, `correct`) não é eliminado (`ValidationException`, contado como "em curso"); cada eliminação e restauração vai para a trilha (`deleted`/`restored`). |
| `resources/js/Pages/Envelopes/Index.vue` | Caixas de seleção (linha e **Selecionar tudo** da página), barra "N selecionados" com **Restaurar** (em Eliminados) ou **Mover para pasta** (com `folders`) e **Eliminar**, **Limpar seleção** e a janela **Mover para pasta**. Tudo só com `has('bulk_actions')`. |
| `resources/js/Components/ui/UiToaster.vue` | O **Desfazer** do aviso reenvia `envelopes.bulk` com `action=restore` e os ids que o servidor devolve em `flash.undo.data`. |
| Catálogo | `FeatureManager::CATALOG`, `PlanCatalogSeeder` (desligada no Rubrica e no Firma), `config/site.php` (comparativo do site). |
| Central de ajuda e assistente | artigos `organizacao/acoes-em-lote` e `pastas` da central (no site); `resources/assistant/referencia/envelopes-lista.md`. |

## Regras importantes

- **Quem altera**: a mesma regra de `authorizeManage` (remetente ou administrador; Superadmin conta como
  administrador). Os selecionados que a pessoa não pode alterar são ignorados e não entram na contagem do aviso.
- **Isolamento**: a consulta usa o escopo da conta (`BelongsToAccount`); usuário sem conta (Superadmin da plataforma,
  sem tenant) recebe 403, senão alcançaria os envelopes de todas as contas. Modelos (`is_template`) ficam de fora.
- **Desfazer** restaura só os envelopes eliminados por aquele pedido (não os selecionados que já estavam em
  Eliminados).
- **Mover**: só para uma pasta da própria pessoa, existente e não eliminada; pasta inválida (eliminada em outra aba, de
  outra pessoa ou inexistente) não muda nada e avisa "A pasta escolhida não existe mais. Atualize a página e tente de
  novo." Pôr numa pasta exige também `folders` (403 sem ela); tirar da pasta segue permitido, para quem ficou com
  pastas de antes de mudar de plano.
- As pastas são pessoais, mas cada envelope tem uma só pasta (`envelopes.folder_id`): um administrador que move o
  envelope de um colega para a própria pasta o tira da pasta do colega (limitação conhecida, em `docs/pendencias.md`).
- Avisos: "N envelope(s) eliminado(s).", "N envelope(s) restaurado(s).", "N envelope(s) movido(s).", mais "N em curso
  não foram alterados (anule antes)." quando algum em curso ficou de fora.

## Testes

- `tests/Feature/EnvelopeBulkActionsTest.php`: em curso, do colega e modelos ignorados; Desfazer só com o que foi
  eliminado; restaurar; administrador na conta e nunca em outra; mover só para pasta própria, sem tirar da pasta
  quando a escolhida não vale; sem `folders` só tirar da pasta; funcionalidade desligada (403 no lote, um por vez
  continua) e entrada inválida; usuário sem conta.

## Integridade

### Revisão de 16/11/2026 19:26 — status: íntegro

**Achados**

1. (alta) Usuário sem conta (Superadmin da plataforma) não tem tenant: como administrador, o lote alcançava, pelo UUID,
   envelopes de qualquer conta (eliminar, restaurar, mover).
2. (média) O **Desfazer** do eliminar mandava todos os ids selecionados: restaurava também envelopes que já estavam em
   Eliminados antes da ação.
3. (média) Mover para uma pasta eliminada, de outra pessoa ou inexistente tirava os envelopes da pasta em que estavam e
   avisava "movido(s)"; mover para uma pasta também não conferia a funcionalidade `folders`, que a tela exige.
4. (média) As caixas de seleção e a barra apareciam sem a funcionalidade: o clique em Eliminar, Restaurar ou Mover
   caía no 403 "Funcionalidade não disponível no seu plano."
5. (baixa) `ids.*` sem validação: um item que não fosse texto (lista aninhada) virava erro 500 na consulta.
6. (baixa) A pasta de destino era consultada uma vez por envelope do lote.
7. (baixa) O módulo não tinha nenhum teste.

**Correções**

- `EnvelopeController::bulk`: 403 sem conta; `ids.*` como UUID; pasta conferida uma vez antes do lote (inválida =
  aviso de erro e nada muda; pôr numa pasta exige `folders`); Desfazer só com os ids eliminados.
- `Envelopes/Index.vue`: caixas de seleção e barra só com `bulk_actions`.
- Central de ajuda (`acoes-em-lote`, `pastas`) e referência do assistente (`envelopes-lista`): caixas que não aparecem
  sem o plano, o Desfazer e o aviso da pasta que não existe mais.
- `docs/pendencias.md`: a pasta única por envelope quando um administrador move envelopes de colegas.
- Testes novos: `tests/Feature/EnvelopeBulkActionsTest.php` (6 testes).

**Verificações executadas**: `php artisan test` (713 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
