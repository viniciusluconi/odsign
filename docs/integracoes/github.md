# Integração GitHub (código-fonte)

Liga o código do aplicativo (o diretório do projeto montado no container, um repositório git) ao repositório no GitHub. Pelo painel do Superadmin, no modal **Alterar versão** do bloco Sistema, dá para fazer commit das alterações locais (agrupadas e descritas pela IA, integração Anthropic) e push para o GitHub (integrando antes o que estiver no remoto). Com `RELEASE_REQUIRE_GIT=true` (padrão, `services.github.require_sync`) a troca de versão só é aceita com o código igual ao do GitHub.

## Pontos de entrada

| Onde | O quê |
|---|---|
| Superadmin › Integrações › GitHub (`Superadmin\IntegrationController::index/update/test`, `Pages/Superadmin/Integrations.vue`) | token fine-grained (Contents: Read and write), mascarado (`••••` + 4 últimos) e cifrado (`encrypted:array`); mostra o `origin` (sem credenciais) e o branch atual. **Testar** roda `git ls-remote --heads origin` com o token salvo (mesmo com a integração desligada); recusa `origin` que não seja `https://github.com/...` (o token não seria usado) |
| `App\Services\Git\GitRepository` | operações git (`run` com argumentos em lista, sem shell): `fromIntegration` (token da integração ativa ou `GITHUB_TOKEN`), `withToken`, `isRepo`, `branch` (nome exato por `symbolic-ref`), `remoteUrl`, `remoteIsGitHub`, `pending`, `conflicts`, `operationInProgress`, `validBranch`, `problem`/`localProblem`, `fetch`, `aheadBehind`, `status`, `releaseBlocker`, `clean` |
| `App\Services\Git\GitAssistant` | `commit()` (plano de commits pela IA; cada arquivo em exatamente um commit; autor = superadmin logado) e `sync()` (fetch, merge de `origin/<branch>` com conflitos resolvidos pela IA, push sem force) |
| `Superadmin\ReleaseController` | `GET /superadmin/sistema/git` (situação), `POST /superadmin/sistema/git/commit` e `/push` (10/min; um por vez pela trava `GIT_LOCK`, o segundo recebe 409), `POST /superadmin/sistema/versoes` (bloqueia com `releaseBlocker()` quando `require_sync`) — todas com o módulo `superadmin.system` |
| `resources/js/Components/Superadmin/SystemPanel.vue` | bloco "Código-fonte" do modal: branch, último commit, pendências, commits a enviar/receber, botões **Fazer commit** / **Push GitHub**, botão de confirmação desabilitado até sincronizar (quando obrigatório) |
| `App\Providers\AppServiceProvider` | `GitRepository` resolvido por `GitRepository::fromIntegration()` (também usado pela revisão de módulos para conferir o branch) |

## Regras importantes

- **Token**: só nas chamadas autenticadas (`fetch`, `push`, `ls-remote`), como cabeçalho `Authorization: Basic base64(x-access-token:TOKEN)` passado pelo **ambiente** do processo (`GIT_CONFIG_COUNT/KEY_0/VALUE_0`, git ≥ 2.31) com escopo de URL (`http.https://github.com/.extraHeader`, `GitRepository::AUTH_URL`): `origin` em outro host, `http://` ou domínio parecido nunca recebe o token. Nunca na linha de comando (visível no `ps` e nas mensagens de tempo limite), no `.git/config`, em mensagens, logs ou respostas. `credential.helper` vazio e `GIT_TERMINAL_PROMPT=0` (nunca pede senha).
- **Mensagens**: erros do git passam por `clean()` (token, cabeçalho em base64 e `usuario:senha@` de URLs mascarados; até 400 caracteres); tempo limite esgotado vira "git <subcomando>: tempo limite de N s esgotado" sem a linha de comando. `remoteUrl()` devolve o `origin` sem credenciais.
- **Argumentos**: sempre em lista (sem interpolação em shell); caminhos de arquivo vêm do próprio `git status`, vão depois de `--` e são literais (`GIT_LITERAL_PATHSPECS=1`: `*.txt` ou `:(exclude)x` não viram padrão); arquivos citados pela IA só entram se estiverem na lista de pendentes. O branch vem do git pelo nome exato (`symbolic-ref HEAD`, não `rev-parse --abbrev-ref`, que devolve `heads/main` quando existe a tag `main`) e é validado (`git check-ref-format refs/heads/<branch>`, sem `HEAD`/`-` inicial) antes de sincronizar ou commitar; o remoto é sempre `refs/remotes/origin/<branch>`.
- **Estados de borda** (mensagem clara, nada alterado no repositório):
  - sem remote `origin` → "O repositório não tem remote "origin"…" (situação, push, teste da integração e troca de versão);
  - `origin` fora de `https://github.com/` → o teste da integração recusa (o token não vai para outro host); fetch/push seguem pelo que o servidor tiver (ex.: chave SSH);
  - HEAD destacado → situação/troca de versão bloqueadas, commit e push recusados (os commits ficariam fora de um branch);
  - repositório sem nenhum commit ou falha inesperada ao ler o git → a situação devolve `repo: false` com o motivo e a troca de versão fica bloqueada (nunca erro 500);
  - commit ou push já em andamento → o segundo pedido recebe 409, nada é tocado;
  - arquivo de ambiente pendente fora do `.gitignore` (`.env`, `.env.*`, em qualquer pasta, menos `.env.example`) → commit recusado sem chamar a IA;
  - merge/rebase/cherry-pick/revert interrompido ou arquivo em conflito (inclusive de `stash pop`) → commit e push recusados (o `reset` do commit gravaria os marcadores de conflito);
  - árvore suja → push recusado ("Use Fazer commit");
  - sem token → push recusado; `fetch` sem token num repositório privado vira "O GitHub pediu autenticação…";
  - branch divergente → `merge` (nunca rebase nem force); só conflitos de conteúdo (`UU`/`AA`) vão para a IA (sem marcadores, `php -l`, JSON válido); alterado de um lado e excluído do outro (`UD`/`DU`/`AU`/`UA`/`DD`: o git deixa o arquivo sem marcadores), arquivos privados, binários ou grandes pedem resolução manual; qualquer falha faz `merge --abort` e devolve o HEAD original.
- **releaseBlocker** (só com `require_sync`): repositório inexistente, qualquer problema acima ou falha do `fetch` → bloqueia com o motivo; pendências → "Use Fazer commit"; à frente, atrás ou branch inexistente no GitHub → "Use Push GitHub". O frontend usa a mesma regra (`gitSynced`: sem erro, sem pendências, 0 a enviar/receber, branch no remoto).
- **Privacidade com a IA**: conteúdo de `docs/engenharia-reversa/` e de arquivos de ambiente (`GitAssistant::isPrivate`) não é enviado nem para planejar commits (só o nome) nem para resolver conflitos (resolução manual); `.env`, `.env.backup` e `.env.production` estão no `.gitignore` e qualquer outro `.env*` pendente recusa o commit.

## Testes

- `tests/Feature/GitAssistantTest.php` (repositórios git temporários: um `bare` como "GitHub" e clones locais; nenhuma rede, nenhum push real, o repositório do projeto não é tocado): agrupamento de commits e sobras, push quando à frente, merge com conflito resolvido pela IA, `merge --abort` quando a IA deixa marcadores, push exige token e árvore limpa (nada enviado nem perdido), bloqueio da troca de versão até commit e push, IA não configurada, token só no ambiente das chamadas autenticadas (`Process::fake`), git lendo o cabeçalho do ambiente sem gravá-lo no `.git/config`, tempo limite sem token na mensagem, mascaramento de token e de credenciais em URL, sem `origin`, HEAD destacado, conflito de `stash pop`, merge interrompido, prioridade do token da integração ativa, teste da integração pelo painel (token salvo, sem token, `origin` fora do GitHub, sucesso e falha de autenticação com o `ls-remote` simulado por `Process::fake`, sem `origin`), cabeçalho só para `https://github.com/` (`config --get-urlmatch`), branch exato com tag de mesmo nome, conflito alterado/excluído e arquivo privado em conflito sem chamar a IA, commit recusando `.env*`, caminhos literais (`*.txt`), repositório sem commits sem erro 500, trava de uma operação por vez.

## Integridade

### Revisão de 14/11/2026 16:57 — status: ÍNTEGRO

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | média | O cabeçalho com o token (`http.extraHeader`) valia para qualquer URL: um `origin` apontando para outro host (ou `http://`, ou domínio parecido) recebia o token do GitHub em cada `fetch`/`push`/`ls-remote`. O **Testar** ainda dizia "Acesso confirmado" com `origin` fora do GitHub, sem o token ter sido usado | cabeçalho com escopo de URL (`http.https://github.com/.extraHeader`, `GitRepository::AUTH_URL`); o teste da integração recusa `origin` que não seja `https://github.com/` (`remoteIsGitHub`), com mensagem clara; ajuda do campo do token atualizada |
| 2 | média | Conflito alterado/excluído no merge (`UD`/`DU`...): o git deixa o arquivo na árvore sem marcadores, o `is_file` passava, a IA "resolvia" e a exclusão feita de um dos lados era desfeita sem ninguém decidir | só conflitos de conteúdo (`UU`/`AA`) vão para a IA; os demais pedem resolução manual e o merge é desfeito (status vindo do `git status`) |
| 3 | média | Arquivo de `docs/engenharia-reversa/` ou `.env*` em conflito tinha o conteúdo inteiro enviado para a IA, ao contrário da regra do planejamento de commits | `GitAssistant::isPrivate` também na resolução de conflitos: resolução manual, nada enviado |
| 4 | média | "Fazer commit" levava para o GitHub qualquer arquivo de ambiente fora do `.gitignore` (`.env.local`, `.env.staging`, `config/.env...`), com as credenciais | commit recusado com a lista dos arquivos, antes de chamar a IA (`GitAssistant::isEnvFile`, `.env.example` liberado) |
| 5 | baixa | `branch()` usava `rev-parse --abbrev-ref HEAD`, que devolve `heads/main` quando existe uma tag `main`: a situação dizia "branch ainda não existe no GitHub" e o push criava `refs/heads/heads/main`. Num branch sem commits, falhava | `symbolic-ref --quiet HEAD` (nome exato; `HEAD` quando destacado); comparação, merge e log usam `refs/remotes/origin/<branch>` |
| 6 | baixa | Caminhos com caracteres de pathspec (`*`, `?`, `[`, `:(...)`) viravam padrão: `add -- '*.txt'` levava outros arquivos para o commit errado | `GIT_LITERAL_PATHSPECS=1` em todas as chamadas |
| 7 | baixa | Repositório sem commits (ou git falhando ao ler) derrubava o modal e a troca de versão com erro 500 | `status()` devolve `repo: false` com o motivo ("ainda não tem nenhum commit" pelo `problem()`), e `releaseBlocker()` bloqueia com ele |
| 8 | baixa | Dois "Fazer commit"/"Push GitHub" ao mesmo tempo (duas abas ou dois superadmins) intercalavam `reset`/`add`/`merge` no mesmo repositório | trava `ReleaseController::GIT_LOCK` (900 s, liberada no `finally`); o segundo recebe 409 com mensagem clara |

**Verificações executadas**: `php artisan test` (633 passaram, 1 pulado; `GitAssistantTest` com 24, sendo 7 novos e 2 ajustados), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram. Nenhuma chamada de rede: repositórios git temporários e `Process::fake` só para o `ls-remote` do teste com `origin` no GitHub.

**Observações**
- Na primeira execução completa da suíte, `ContactListTest` falhou num teste que não existia mais no arquivo (alterado ao mesmo tempo, fora desta integração); rodado de novo, passou, e a suíte completa final passou inteira. Numa verificação seguinte, testes que gravam e leem arquivos (conclusão do envelope, `signing.document`, arquivo do Chat do WhatsApp) falharam de forma variável entre execuções e passaram ao rodar de novo sem nenhuma mudança: sinal de outra execução de testes em paralelo disputando o mesmo disco falso (`storage/framework/testing`), fora do código desta integração.
- GitHub Enterprise ou outro host exigiria mudar `GitRepository::AUTH_URL` (hoje a integração é só do github.com). `origin` por SSH segue funcionando com a chave do servidor, sem o token.
- Mantida: a permissão de escrita (Contents: Read and write) só é verificada no primeiro push.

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
