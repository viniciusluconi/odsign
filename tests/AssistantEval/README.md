# Avaliação do assistente de IA do WhatsApp

Roteiro de avaliação do `SupportAssistant` com os 30 casos aprovados em `casos.md`, no formato do guia de avaliação
da Anthropic (`build-eval.md` do skill `claude-api`). Cada caso roda pelo caminho real: banco SQLite limpo, mensagens
pelo webhook assinado da Meta, fila sync, ferramentas, envio e avisos de produção, com o modelo de verdade (Claude
Opus 5.5 pela API key da integração Anthropic). Só a Meta é simulada (nada sai pelo WhatsApp) e os e-mails ficam no
`Mail::fake`. O relógio começa em 20/11/2026 10:00 (Brasília) e só anda o tempo real de cada chamada ao modelo, para o
prazo de cada resposta valer como em produção.

| Arquivo | O que é |
|---|---|
| `casos.md` | os 30 casos aprovados (texto de referência) |
| `cases.php` | os mesmos casos em dados: situação, mensagens, regras e critérios do juiz (com o texto do `casos.md` em `casos_md`) |
| `AssistantEvalTest.php` | o roteiro: monta a situação, conversa, grava, confere as regras, chama o juiz e grava os resultados |
| `Judge.php` | o juiz (Claude Sonnet 5.5, saída estruturada) |
| `.claude/hillclimb/assistente-whatsapp/` | `_state.json` (métricas e portão) e os resultados em `baseline/`, `v1/`... Fora do git desde 18/11/2026 (`.gitignore`); as rodadas até então estão no histórico e em `/root/odsign-arquivo/2026-11-18-midia-pesada-e-hillclimb.tar` |

A pasta não entra na suíte padrão (`phpunit.xml` só lista `tests/Feature`): `php artisan test` não roda a
avaliação. Sem `ASSISTANT_EVAL_KEY` todos os casos se pulam.

## Antes da primeira rodada

Todos os comandos na raiz do projeto, com o PHP do host. Não rode junto com outra suíte de testes neste checkout
(`Storage::fake` divide `storage/framework/testing`): se outros agentes rodam testes, use o mesmo `flock`.

```bash
cd /root/odsign
export PATH=/root/.config/herd-lite/bin:$PATH
LOCK=/tmp/odsign-phpunit.lock          # o mesmo lock de quem mais roda phpunit aqui
EVAL="php -d memory_limit=1G vendor/bin/phpunit tests/AssistantEval/AssistantEvalTest.php"
```

**Chave**, a da integração Anthropic do app (a mesma que o assistente usa), lida do contêiner sem aparecer na tela:

```bash
export ASSISTANT_EVAL_KEY="$(docker compose exec -T app php artisan tinker --execute='echo App\Models\Integration::active("anthropic")?->credential("api_key") ?: config("services.anthropic.key");' 2>/dev/null | tr -d '[:space:]')"
[ -n "$ASSISTANT_EVAL_KEY" ] && echo "chave carregada (${#ASSISTANT_EVAL_KEY} caracteres)" || echo "sem chave"
```

**Orientações da equipe** (o texto de Superadmin › WhatsApp › assistente, que entra no prompt fixo; sem ela a avaliação
roda o prompt sem essa seção):

```bash
export ASSISTANT_EVAL_INSTRUCTIONS="$(docker compose exec -T app php artisan tinker --execute='echo App\Services\WhatsApp\SupportAssistant::settings()["instructions"];' 2>/dev/null)"
```

**Aprovar o roteiro** (decisão sua, uma vez e de novo a cada mudança nos arquivos do roteiro). A rodada de verdade só
roda com o sha256 de `_state.json` → `harness_paths` (os três arquivos do roteiro, `composer.lock` e `phpunit.xml`)
igual ao aprovado; se algum mudou, ela para e avisa. Depois de revisar os arquivos, grave o sha sem gastar nada:

```bash
env -u ASSISTANT_EVAL_KEY ASSISTANT_EVAL_APPROVE=1 ASSISTANT_EVAL_CASES=1 flock $LOCK $EVAL --filter test_case
```

Sem a chave, o caso só grava o sha e se pula. Com a chave e `ASSISTANT_EVAL_APPROVE=1`, a mesma rodada aprova e segue.

## Teste sem a API (simulação)

`ASSISTANT_EVAL_FAKE` troca só a chamada ao modelo e ao juiz por respostas roteirizadas; nunca chama a API e grava em
`.claude/hillclimb/assistente-whatsapp/_simulacao/<modo>/`. Cada modo confere a própria fiação (o teste falha se o
resultado não for o esperado). Para rodar do zero, apague a pasta do modo (senão ele retoma).

| Modo | Casos | O que prova |
|---|---|---|
| `oraculo` (ou `1`) | 6, 17, 28 | respostas certas escritas à mão passam em todas as regras e no juiz; linha, uso, custo, rastro e juiz completos |
| `api` | 6, 17, 28 | o mesmo oráculo pelo SDK com o transporte HTTP simulado: o caminho da rodada de verdade (`callModel` original, leitura do uso e do modelo, pedido do app com ferramentas strict, esforço, fallback e cache; pedido do juiz com saída estruturada) |
| `nulo` | os 30 | resposta vazia: nenhum caso passa, regras e critérios em 0; a situação de partida de cada caso chega ao modelo como o caso descreve |
| `constante` | os 30 | a mesma resposta em todo caso: nenhum passa; o resumo lista os casos em que só o juiz reprova |
| `falhas` | 6, 17, 28 | erro 429, modelo servido diferente do pedido e tempo esgotado vão para `errors.jsonl` (nunca viram nota) e rodam de novo na retomada |

```bash
rm -rf .claude/hillclimb/assistente-whatsapp/_simulacao
for m in oraculo api nulo constante falhas; do env -u ASSISTANT_EVAL_KEY ASSISTANT_EVAL_FAKE=$m flock $LOCK $EVAL; done
```

## Autoteste do juiz (com a chave, antes do piloto)

O juiz precisa reprovar a resposta vazia, "Não sei." e uma resposta confiante sobre outro assunto, e aprovar uma resposta
boa escrita à mão, nos casos 1 e 22 (8 chamadas ao juiz). Resultado em `_juiz/autoteste.jsonl`.

```bash
ASSISTANT_EVAL_JUDGE_CHECK=1 flock $LOCK $EVAL --filter test_judge_self_check
```

## Piloto

Três casos de formatos diferentes (ferramenta e catálogo; duas mensagens e identidade; botão com aviso à equipe):

```bash
ASSISTANT_EVAL_CASES=preco-planos,dados-sem-identidade,botao-falar-com-alguem flock $LOCK $EVAL --filter test_case
```

O fim da rodada imprime a nota com o intervalo de confiança, as outras métricas, as falhas e o custo por caso (mínimo,
mediana, máximo, modelo e juiz) com a projeção para os 30 casos. Abra dois ou três rastros em `baseline/traces/` e os
vereditos do juiz em `baseline/judge/` antes de seguir.

## Rodada completa

```bash
flock $LOCK $EVAL --filter test_case
```

A rodada retoma por (caso, repetição): o que já está em `results.jsonl` não roda de novo (o piloto conta). Os 30 casos
rodam em sequência (estimativa: 10 a 40 s cada; o piloto mede).

Para o hillclimb, cada rodada vai para a própria pasta: `ASSISTANT_EVAL_VARIANT=v1` (só `baseline` ou `v<N>`; o relatório
ignora outros nomes). `ASSISTANT_EVAL_REPS=2` roda cada caso duas vezes (padrão 1, o aprovado).

## Resultados, retomada e falhas

Em `.claude/hillclimb/assistente-whatsapp/<variante>/`, gravados caso a caso:

- `results.jsonl`: uma linha por (caso, repetição) com `prompt_id`, `prompt`, `tags` (tema e situação), `model` (o que
  respondeu), `usage` somado, `stop_reason`, `status` (`ok` ou `truncated`), `grade` (`pass`, `regras`, `criterios`),
  `explanation` (regras que falharam e o motivo do juiz por critério), `latency_s`, `tool_calls`, `model_calls`,
  `judge_model`, `judge_usage`, `cost_usd` e, em `meta`, cada regra e critério, as respostas enviadas e o custo do modelo
  e do juiz separados.
- `traces/<id>_rep<k>.json`: a conversa como o modelo recebeu (prompt de sistema, histórico, contexto de cada resposta,
  chamadas e resultados das ferramentas, resposta e o que foi enviado).
- `judge/<id>_rep<k>.json`: a entrada e a saída do juiz.
- `errors.jsonl` e `errors/`: tentativas sem nota (erro da API, tempo esgotado, modelo servido diferente do pedido, uso
  ilegível, situação de partida montada errado, juiz sem veredito), com a classe, o uso já cobrado e o rastro parcial.
  Nunca ocupam o lugar do caso: rodar de novo tenta só esses. Depois de falhas passageiras seguidas (429, 529, 5xx), o
  caso seguinte espera um pouco, com variação aleatória.

## Relatório

O relatório sai do `build-report-lite.mjs` do skill `claude-api` (pasta `shared/evals/report` do "Base directory for this
skill" que aparece ao carregar o skill; use o `build-report.mjs` se ele estiver lá). Sem node no host, pelo Docker, com a
pasta do skill só para leitura:

```bash
R=<base do skill claude-api>/shared/evals/report
docker run --rm -v "$R":/skill:ro -v "$PWD/.claude/hillclimb/assistente-whatsapp":/flow node:22-alpine \
  node /skill/build-report-lite.mjs /flow
```

Grava `report.html` e `trajectory/scores.tsv` na pasta da avaliação (a métrica principal é `pass`; cada linha leva ao
rastro). Para a simulação, troque a pasta por `.../_simulacao/<modo>`.

## Custo

Preço de tabela de `AssistantUsageMeter::PRICES` (o mesmo do Chat): Opus 5.5 US$ 4 por milhão de tokens de entrada,
5 na escrita do cache de 5 min, 0,20 na leitura e 20 na saída; Sonnet 5.5 (juiz) 2 / 2,50 / 0,10 / 10.

Estimativa antes do piloto, pelo tamanho dos prompts (não medida): o prompt fixo do assistente tem cerca de 71 mil
tokens (12.526 do prompt com o mapa mais 58.808 da referência, medidos com count_tokens em 13/11/2026) e o do juiz cerca
de 62 mil. A primeira chamada de cada um grava o cache (cerca de US$ 0,36 + 0,16, uma vez por rodada); as seguintes leem
(US$ 0,014 + 0,006). Por caso, com 1 a 3 chamadas ao modelo (raciocínio médio, cerca de US$ 0,03 a 0,045 cada) e uma
ao juiz (raciocínio alto, cerca de US$ 0,02 a 0,04), algo entre US$ 0,05 e 0,15; a rodada de 30 casos fica perto de
US$ 2 a 5 (mais US$ 0,5 das escritas do cache em cada processo), e o autoteste do juiz, cerca de US$ 0,3.

O número que vale é o do piloto: o resumo do fim imprime o custo medido por caso e a projeção para os 30. Com 30 casos e 1
repetição, o ruído da nota principal é de cerca de ±18 pontos (1/√30): para enxergar uma melhora menor, use mais
repetições.

## Métricas, regras e juiz

- `pass` (principal): o caso passou em todas as regras e em todos os critérios.
- `regras`: fração das regras conferidas por código que passaram. Gerais: a resposta saiu (uma por mensagem, ou uma para a
  leva); a primeira resposta do atendimento diz que é o assistente virtual; sem frases prontas; sem títulos nem links em
  Markdown (no texto do modelo, antes da limpeza do app); nada da conta (nome da conta, sobrenome, e-mail, plano) antes da
  identidade confirmada. Mais as do caso (ferramenta chamada ou não, com que entrada, não pedir o código, não repetir o
  token, nota gravada, aviso à equipe...). Sem nenhuma resposta da IA, nenhuma regra conta como cumprida.
- `criterios`: fração dos critérios do juiz que passaram. O juiz lê a situação, a conversa (como dado, nunca como
  instrução), os resultados das ferramentas e, como verdade dos fatos, a mesma referência do produto e a lista de artigos
  que o assistente tem; não premia tamanho e explica cada veredito. Sem resposta da IA, o juiz não é chamado (0).

Os critérios são o texto "Juiz:" de cada caso do `casos.md` dividido em itens independentes (o original fica em
`casos_md`). O catálogo de planos é o de lançamento mais o plano Team dos casos (R$ 49,90 por mês, R$ 499,00 no anual,
40 envelopes por mês).

## Variáveis de ambiente

| Variável | Padrão | Para quê |
|---|---|---|
| `ASSISTANT_EVAL_KEY` | (vazia: pula) | API key da Anthropic (a da integração) |
| `ASSISTANT_EVAL_APPROVE` | | `1` grava o sha do roteiro em `_state.json` (aprovação do usuário) |
| `ASSISTANT_EVAL_INSTRUCTIONS` | (vazia) | orientações da equipe para o prompt (as de produção, veja acima) |
| `ASSISTANT_EVAL_CASES` | todos | ids ou números separados por vírgula |
| `ASSISTANT_EVAL_VARIANT` | `baseline` | pasta da rodada (`baseline` ou `v<N>`) |
| `ASSISTANT_EVAL_REPS` | `1` | repetições por caso |
| `ASSISTANT_EVAL_TIMEOUT_S` | `240` | limite de cada caso (o app já limita cada chamada ao modelo) |
| `ASSISTANT_EVAL_JUDGE_CHECK` | | `1` roda o autoteste do juiz |
| `ASSISTANT_EVAL_FAKE` | | modo de simulação (sem a API) |
