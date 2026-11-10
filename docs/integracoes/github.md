# Integração GitHub (código-fonte)

Liga o código do aplicativo (o diretório do projeto montado no container, um repositório git) ao repositório no GitHub. Pelo painel do Superadmin, no modal **Alterar versão** do bloco Sistema, dá para fazer commit das alterações locais (agrupadas e descritas pela IA, integração Anthropic) e push para o GitHub (integrando antes o que estiver no remoto). Com `RELEASE_REQUIRE_GIT=true` (padrão, `services.github.require_sync`) a troca de versão só é aceita com o código igual ao do GitHub.

## Pontos de entrada

| Onde | O quê |
|---|---|
| Superadmin › Integrações › GitHub (`Superadmin\IntegrationController::index/update/test`, `Pages/Superadmin/Integrations.vue`) | token fine-grained (Contents: Read and write), mascarado (`••••` + 4 últimos) e cifrado (`encrypted:array`); mostra o `origin` (sem credenciais) e o branch atual. **Testar** roda `git ls-remote --heads origin` com o token salvo (mesmo com a integração desligada) |
| `App\Services\Git\GitRepository` | operações git (`run` com argumentos em lista, sem shell): `fromIntegration` (token da integração ativa ou `GITHUB_TOKEN`), `withToken`, `isRepo`, `branch`, `remoteUrl`, `pending`, `conflicts`, `operationInProgress`, `validBranch`, `problem`/`localProblem`, `fetch`, `aheadBehind`, `status`, `releaseBlocker`, `clean` |
| `App\Services\Git\GitAssistant` | `commit()` (plano de commits pela IA; cada arquivo em exatamente um commit; autor = superadmin logado) e `sync()` (fetch, merge de `origin/<branch>` com conflitos resolvidos pela IA, push sem force) |
| `Superadmin\ReleaseController` | `GET /superadmin/sistema/git` (situação), `POST /superadmin/sistema/git/commit` e `/push` (10/min), `POST /superadmin/sistema/versoes` (bloqueia com `releaseBlocker()` quando `require_sync`) — todas com o módulo `superadmin.system` |
| `resources/js/Components/Superadmin/SystemPanel.vue` | bloco "Código-fonte" do modal: branch, último commit, pendências, commits a enviar/receber, botões **Fazer commit** / **Push GitHub**, botão de confirmação desabilitado até sincronizar (quando obrigatório) |
| `App\Providers\AppServiceProvider` | `GitRepository` resolvido por `GitRepository::fromIntegration()` (também usado pela revisão de módulos para conferir o branch) |

## Regras importantes

- **Token**: só nas chamadas autenticadas (`fetch`, `push`, `ls-remote`), como cabeçalho `Authorization: Basic base64(x-access-token:TOKEN)` passado pelo **ambiente** do processo (`GIT_CONFIG_COUNT/KEY_0/VALUE_0`, git ≥ 2.31). Nunca na linha de comando (visível no `ps` e nas mensagens de tempo limite), no `.git/config`, em mensagens, logs ou respostas. `credential.helper` vazio e `GIT_TERMINAL_PROMPT=0` (nunca pede senha).
- **Mensagens**: erros do git passam por `clean()` (token, cabeçalho em base64 e `usuario:senha@` de URLs mascarados; até 400 caracteres); tempo limite esgotado vira "git <subcomando>: tempo limite de N s esgotado" sem a linha de comando. `remoteUrl()` devolve o `origin` sem credenciais.
- **Argumentos**: sempre em lista (sem interpolação em shell); caminhos de arquivo vêm do próprio `git status` e vão depois de `--`; arquivos citados pela IA só entram se estiverem na lista de pendentes. O branch vem do git e é validado (`git check-ref-format refs/heads/<branch>`, sem `HEAD`/`-` inicial) antes de sincronizar ou commitar.
- **Estados de borda** (mensagem clara, nada alterado no repositório):
  - sem remote `origin` → "O repositório não tem remote "origin"…" (situação, push, teste da integração e troca de versão);
  - HEAD destacado → situação/troca de versão bloqueadas, commit e push recusados (os commits ficariam fora de um branch);
  - merge/rebase/cherry-pick/revert interrompido ou arquivo em conflito (inclusive de `stash pop`) → commit e push recusados (o `reset` do commit gravaria os marcadores de conflito);
  - árvore suja → push recusado ("Use Fazer commit");
  - sem token → push recusado; `fetch` sem token num repositório privado vira "O GitHub pediu autenticação…";
  - branch divergente → `merge` (nunca rebase nem force); conflitos de texto resolvidos pela IA (sem marcadores, `php -l`, JSON válido); qualquer falha faz `merge --abort` e devolve o HEAD original.
- **releaseBlocker** (só com `require_sync`): repositório inexistente, qualquer problema acima ou falha do `fetch` → bloqueia com o motivo; pendências → "Use Fazer commit"; à frente, atrás ou branch inexistente no GitHub → "Use Push GitHub". O frontend usa a mesma regra (`gitSynced`: sem erro, sem pendências, 0 a enviar/receber, branch no remoto).
- **Privacidade com a IA**: conteúdo de `docs/engenharia-reversa/` e `.env*` não é enviado para planejar commits (só o nome); `.env` está no `.gitignore`.

## Testes

- `tests/Feature/GitAssistantTest.php` (repositórios git temporários: um `bare` como "GitHub" e clones locais; nenhuma rede, nenhum push real, o repositório do projeto não é tocado): agrupamento de commits e sobras, push quando à frente, merge com conflito resolvido pela IA, `merge --abort` quando a IA deixa marcadores, push exige token e árvore limpa (nada enviado nem perdido), bloqueio da troca de versão até commit e push, IA não configurada, token só no ambiente das chamadas autenticadas (`Process::fake`), git lendo o cabeçalho do ambiente sem gravá-lo no `.git/config`, tempo limite sem token na mensagem, mascaramento de token e de credenciais em URL, sem `origin`, HEAD destacado, conflito de `stash pop`, merge interrompido, prioridade do token da integração ativa, teste da integração pelo painel (token salvo, sem token, sem `origin`).

## Integridade

### Revisão de 10/11/2026 13:39 — status: ÍNTEGRO

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | O cabeçalho com o token (base64 de `x-access-token:TOKEN`, reversível) ia como `-c http.extraHeader=…` na linha de comando. Quando o git estourava o tempo limite (`fetch`/`push`/`ls-remote`), o `ProcessTimedOutException` trazia a linha de comando inteira na mensagem sem passar por `clean()`: o token ia para o log (`report`), para a resposta JSON do push e para o `last_error` da integração (que também entra no activity log). Também ficava visível no `ps` do host | cabeçalho passado pelo ambiente (`GIT_CONFIG_*`); tempo limite capturado e convertido em mensagem sem a linha de comando |
| 2 | média | `clean()` não removia credenciais embutidas em URLs (`https://usuario:token@…`) das mensagens de erro do git | `stripUrlCredentials()` aplicado em `clean()` e em `remoteUrl()` |
| 3 | média | "Fazer commit" com arquivo em conflito (ex.: `stash pop`) ou merge/rebase interrompido fazia `git reset` e commitava os marcadores de conflito (ou desfazia o estado do merge) | `commit()` e `sync()` recusam com mensagem clara (`localProblem()`), sem alterar arquivos nem HEAD; a situação do modal e a troca de versão mostram o motivo |
| 4 | média | HEAD destacado: a situação comparava com `origin/HEAD`, o commit criava commits fora de qualquer branch e a troca de versão pedia "Push GitHub", que depois falhava | `aheadBehind()` não compara HEAD destacado; situação/`releaseBlocker` mostram "HEAD destacado"; commit recusado; branch validado com `check-ref-format` antes de sincronizar |
| 5 | baixa | Sem remote `origin`, a situação e o push mostravam o erro cru do git ("'origin' does not appear to be a git repository") | `problem()` verifica o `origin` antes do `fetch`, com mensagem clara (situação, push, troca de versão) |
| 6 | baixa | Mensagens de erro de comandos com `-c` (commit/merge) saíam como "git -c: …" | rótulo do subcomando ignora as opções `-c` |
| 7 | baixa | O teste da integração e a tela criavam `new GitRepository` direto (sem teste possível sem tocar no repositório do projeto); repositório não-git caía em mensagem genérica | `app(GitRepository::class)->withToken(...)`; mensagem "não é um repositório git"; testes do endpoint com repositório temporário |

**Verificações executadas**: `php artisan test` (175 testes; `GitAssistantTest` com 17, sendo 10 novos e 1 ampliado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- O cabeçalho pelo ambiente exige git ≥ 2.31 (imagem atual: Debian bookworm, git 2.39); o teste `test_git_reads_the_auth_header_from_the_environment` falha se o git do ambiente for mais antigo.
- O teste da integração (`ls-remote`) confirma a leitura; a permissão de escrita (Contents: Read and write) só é verificada no primeiro push.
- Com HEAD sem nenhum commit (repositório recém-criado), a tela de Integrações e a situação do modal ainda dependem de `git rev-parse HEAD`; não ocorre no aplicativo instalado.
- Durante a verificação, o `pint` (modo de correção) ajustou o estilo de `app/Models/WhatsappCode.php`, arquivo fora desta integração (só formatação).
