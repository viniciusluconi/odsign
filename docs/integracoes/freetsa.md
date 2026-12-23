# Carimbo do tempo — FreeTSA e DigiCert (RFC 3161)

Carimbo do tempo **independente da ICP-Brasil** sobre o PDF final de cada envelope concluído. Integração global
(tipo `freetsa`), sem credenciais: Superadmin › Integrações › FreeTSA › ativar.

## Reserva: DigiCert (07/12/2026)
Integração `digicert` (Superadmin › Integrações › DigiCert), sem credenciais, ligada na produção em 22/12/2026. Com ela
ligada e a FreeTSA desligada, o carimbo sai direto por ela (23/12/2026): há carimbo com ao menos uma das duas ligada
(`TimestampService::enabled`). Com as duas ligadas, qualquer falha da FreeTSA (fora do ar, recusa ou resposta que não confere) leva o pedido à DigiCert na
mesma tentativa (`TimestampService::stamp`). Com as duas falhando, a prova segue pendente com os dois motivos.
- `POST http://timestamp.digicert.com`: o servidor público só atende por HTTP. Só o SHA-256 e o nonce trafegam, e a
  resposta passa pelas mesmas conferências, até a raiz DigiCert Trusted Root G4 (`resources/certs/digicert/cacert.pem`,
  SHA-256 do DER `55:2F:7B:DC:…:99:88`, igual à de `cacerts.digicert.com`; validade até 15/01/2038). O certificado da
  TSA muda pelo menos a cada 15 meses e vem no carimbo: só a raiz fica guardada.
- Quem emitiu fica em `meta.authority` (`TimestampAuthority::of`) e aparece no envelope, no histórico, no comprovante,
  na Trilha completa (`verificacao/digicert-cacert.pem` e o comando próprio), na verificação pública e na API
  (`proofs.timestamp.provider`). Carimbo já emitido nunca é refeito.
- A DigiCert não publica limite, garantia nem condição de uso desse servidor para quem não é cliente: serve de reserva,
  no máximo 1 requisição por segundo. A Política de privacidade e o Acordo de
  tratamento de dados citam a DigiCert desde a 2.14 (08/12/2026); os Termos de uso (9.2) ainda citam só a FreeTSA.

## Integração desligada com provas na fila (22/12/2026)
Desligar a FreeTSA, a DigiCert ou o selo não reprova o que está na fila: a prova espera e sai quando religarem, dentro do prazo
das tentativas. Só o selo sem certificado (removido) falha na hora, com o motivo.

## Fluxo
1. `CompletionService` grava o contrato final em `envelopes/{conta}/{envelope}/final-{sha256[0..16]}.pdf` (caminho
   endereçado pelo conteúdo: conclusões simultâneas nunca sobrescrevem a versão da outra) e, na mesma transação da
   conclusão, registra a prova `envelope_proofs` (`kind = timestamp`, `status = pending`, `subject_sha256 = final_sha256`).
2. Depois do commit, `IssueTimestamp` (fila, único por prova) chama `TimestampService::issue`, que relê os bytes
   publicados, confere que o SHA-256 deles é o registrado e só então pede o carimbo.
3. `FreeTsa::stamp` monta o `TimeStampReq` DER: versão 1, `messageImprint` = SHA-256 **binário** dos bytes do arquivo
   (nunca o hash do texto hexadecimal), nonce aleatório de 64 bits e `certReq = true`. Só a requisição com o resumo é
   transmitida (`POST https://freetsa.org/tsr`, `Content-Type: application/timestamp-query`).
4. A resposta é conferida contra a requisição original: situação (`granted`), versão, algoritmo SHA-256, digest, nonce
   e, pelo `openssl ts -verify -queryfile`, assinatura, ESS e cadeia até a raiz da FreeTSA
   (`resources/certs/freetsa/cacert.pem` + `tsa.crt`). Só então a prova vira `issued` com o `.tsr` original guardado ao lado
   do PDF (`final-….tsr`), a `genTime` em `issued_at` (hora real da emissão, mesmo horas depois da conclusão) e os
   dados públicos em `meta` (série, política, digest, nonce, TSA, impressão do certificado, requisição em base64).

## Limite, tempo e tentativas
- Política de uso da FreeTSA: *"a maximum of one timestamping request per second per IP address is permitted"*.
  `EgressThrottle` (cache compartilhado, trava + último horário) garante no máximo uma requisição por vez e 1 s entre o
  início de duas, para todos os processos do servidor — inclusive o botão **Testar carimbo**, que vai pela fila
  (`TestTimestampAuthority`) e mostra o resultado quando termina.
- Tempo limite de 15 s (conexão 5 s). Falha de rede, HTTP diferente de 2xx, tipo de conteúdo inesperado ou
  `timeNotAvailable/systemFailure` são passageiras: a prova fica **pendente** (`next_attempt_at`, `last_error`) e a fila
  tenta de novo com espera crescente (15 s, 1 min, 5 min, 15 min, 30 min, 1 h, 1 h e depois a cada 2 h; 90 tentativas,
  `FREETSA_TRIES`, cerca de 7 dias). Depois disso, ou numa recusa definitiva (resposta que não confere), vira `failed`
  com o motivo. Eram 10 tentativas (cerca de 7 h) até 07/12/2026, quando a FreeTSA passou o dia respondendo HTTP 502
  (o site dela também) e um carimbo falhou de vez.
- `proofs:sweep` (a cada 10 min) devolve à fila provas pendentes sem tentativa recente. O remetente (ou admin da
  conta) pode **Reprocessar** na página do envelope (`POST /envelopes/{id}/provas/timestamp/reprocessar`, 20/min):
  zera as tentativas e enfileira na hora. Numa prova pendente à espera da próxima tentativa, o job devolvido à fila
  com atraso segura o bloqueio de job único (`ShouldBeUnique`, até 1 h); o Reprocessar solta esse bloqueio antes de
  enfileirar. Se o job atrasado rodar depois, encontra a prova emitida (ou a trava `proofs:timestamp:{id}`) e não
  pede outro carimbo. A varredura não solta o bloqueio (não duplica jobs com a fila atrasada).
- Botão **Testar carimbo**: job único por autoridade, `TestTimestampAuthority`, com validade de 6 min (`uniqueFor`); um job perdido não bloqueia
  os testes seguintes.
- A conclusão do envelope nunca espera a FreeTSA.

## Downloads e verificação
- O carimbo é sobre o **documento assinado** (o documento com a trilha de assinaturas no fim, bytes do `final_sha256`),
  o mesmo arquivo do download **Documento assinado** (`signed`) nos envelopes concluídos com a trilha. Com o selo
  ICP-Brasil ativo, esse arquivo já vem assinado digitalmente com o certificado da operadora (aplicado na conclusão,
  antes do SHA-256): o carimbo cobre o arquivo assinado.
- Nas telas, o `.tsr` não tem botão próprio: vai na **Trilha completa (.zip)** (`package`, oferecida em todo envelope
  concluído; o antigo `combined` também cai nela quando há prova emitida), com os certificados públicos da FreeTSA e o
  comando: `openssl ts -verify -data contrato.pdf -in contrato.pdf.tsr -CAfile verificacao/freetsa-cacert.pem -untrusted verificacao/freetsa-tsa.crt`.
  As rotas `GET /envelopes/{id}/baixar/timestamp` (remetente), `/assinar/{token}/baixar/timestamp` (signatário) e
  `GET /api/v1/envelopes/{id}/documents/timestamp` (API) continuam entregando só o `.tsr` (`application/timestamp-reply`).
- Verificação pública (`verificar.odsign.com.br`, `routes/verify.php`): com o PDF enviado (`POST /`, 20 por minuto por IP), o carimbo é conferido de novo sobre os bytes recebidos (`TimestampAuthority::verifyFile`,
  `-attime genTime`). Se o `.tsr` ou os certificados não puderem ser lidos no servidor, a página responde normalmente
  com "verificação do carimbo indisponível no momento" (nunca erro 500).
- Acesso: downloads e Reprocessar passam pelo tenant (outra conta = 404) e por `authorizeView`/`authorizeManage`
  (colega sem acesso = 403; visualizador baixa, mas não reprocessa); signatário só pelo próprio link (`locked`), API
  pelo dono do token.

## Certificados guardados (conferidos em 11/11/2026)
| Arquivo | SHA-256 do PEM (publicado pela FreeTSA) | SHA-256 do DER | Validade |
|---|---|---|---|
| `cacert.pem` (raiz, RSA 4096) | 2151b61137ffa86bf664691ba67e7da0b19f98c758e3d228d5d8ebf27e044438 | A6:37:9E:7C:…:AA:BC | 2016-03-13 → 2041-03-07 |
| `tsa.crt` (TSA, P-384, renovado em 2026) | 8bfb0305bb64e2571ca507552ef3245cb1c2fee8728e0ff8689225081ea13467 | 32:E8:41:A9:…:91:FC | 2026-02-15 → 2040-02-02 |

A FreeTSA publica renovações e revogações só no site: ao trocar `tsa.crt`, mantenha o antigo disponível para
verificar carimbos anteriores (`openssl ts -verify` usa a cadeia embutida no token; `-untrusted` é complementar).
A política no TSTInfo é `1.2.3.4.1` (padrão do OpenSSL, não documentada pela FreeTSA): não é fixada na validação.

## Testes
`tests/Feature/Proofs/EnvelopeProofsTest.php` e `SealAndTimestampIntegrationTest.php` (TSA de desenvolvimento
respondendo no lugar da FreeTSA, sob a PKI fictícia); `FreeTsaLiveTest.php` usa a FreeTSA real com `FREETSA_LIVE=1`
(uma requisição) e grava os arquivos em `FREETSA_LIVE_OUT`. `tests/Fixtures/tsa` guarda uma resposta real da DigiCert
para conferir a cadeia sem rede.

## Pontos de entrada
- Serviços: `App\Services\Proofs\Timestamp\TimestampAuthority` (base de `FreeTsa` e `DigiCert`: of, url, buildRequest, newNonce, stamp, verifyResponse, verifyFile,
  publicInfo), `TimestampToken`, `TimestampService` (enabled, reserveEnabled, issue, test), `EgressThrottle::for()`, `OpenSsl`,
  `ProofException`, `ProofManager` (register, dispatch, queue, retry, sweep), `ProofPackage`.
- Filas: `App\Jobs\IssueTimestamp` (único por prova, tentativas contadas na prova, `Concerns\ProcessesProof`),
  `App\Jobs\TestTimestampAuthority`; comando `proofs:sweep` (agendado a cada 10 min em `bootstrap/app.php`).
- Rotas: `GET /envelopes/{envelope}/baixar/{kind}`, `POST /envelopes/{envelope}/provas/{kind}/reprocessar`,
  `GET /assinar/{token}/baixar/{kind}`, `GET /api/v1/envelopes/{id}/documents/{kind}`, `verificar.odsign.com.br` (`verify.show`/`verify.check`),
  `POST /superadmin/integracoes/{freetsa,digicert}/testar`.
- Telas: Superadmin › Integrações › FreeTSA (`Superadmin/Integrations.vue`), página do envelope (`Envelopes/Show.vue`,
  `ProofStatus`), assinatura concluída, verificação pública (`Verify.vue`), comprovante (`pdf/certificate.blade.php`).

## Integridade

### Revisão de 11/11/2026 09:41 — status: ÍNTEGRO
Conferido: só o SHA-256 binário sai (requisição < 100 bytes, sem PDF/nomes/dados do envelope); nonce de 64 bits,
`certReq`, imprint e algoritmo conferidos contra a requisição e `openssl ts -verify -queryfile` antes de gravar
`issued`; `subject_sha256 = final_sha256` e bytes relidos de `final-{sha16}.pdf` antes de pedir; uma prova por tipo
(índice único + `firstOrCreate` na transação da conclusão + trava `proofs:timestamp:{id}` + `ShouldBeUnique`);
`EgressThrottle` em todos os caminhos (emissão, teste, teste ao vivo); FreeTSA fora do ar = pendente/falha sem travar a
conclusão; jobs sem sessão usam `withoutGlobalScopes` e o `account_id` da própria prova; nenhuma credencial envolvida
(mensagens de erro sem dados sensíveis); a página pública oculta motivos técnicos.

Achados e correções:
1. **Média — Reprocessar não fazia nada numa prova pendente à espera de retentativa** (corrigido). O job devolvido à
   fila com atraso (`release`, até 2 h) segura o bloqueio de `ShouldBeUnique`; o novo envio do Reprocessar era
   descartado em silêncio e a tela dizia "enviado para reprocessamento". `ProofManager::retry` agora solta o bloqueio
   (`Illuminate\Bus\UniqueLock::release`) só nesse caso, antes de enfileirar; o job atrasado, se rodar depois, não
   carimba de novo. Vale também para o selo ICP-Brasil (mesmo `ProofManager`).
2. **Baixa — `TestFreeTsa` sem validade no bloqueio de job único** (corrigido): um job perdido (fila limpa, Redis
   reiniciado) bloqueava os testes seguintes indefinidamente (Redis) ou por 24 h (banco). `uniqueFor = 360`.
3. **Baixa — `/verificar` com PDF enviado dava erro 500** se o `.tsr` ou os certificados não pudessem ser lidos
   (armazenamento fora do ar) (corrigido): responde com "verificação do carimbo indisponível no momento".
4. Observação (sem mudança): disputa pela trava do `EgressThrottle` por mais de 20 s conta uma tentativa
   (transitória, com espera crescente); com poucos workers não ocorre. `TimestampToken::signerCertificate` usa o
   primeiro certificado do token (a FreeTSA só inclui o da TSA); só alimenta dados exibidos, a validação é do OpenSSL.

Testes novos: `EnvelopeProofsTest::test_reprocessing_a_pending_timestamp_waiting_for_backoff_runs_now_without_duplicating`
(falhava antes da correção), `test_timestamp_download_and_reprocessing_respect_envelope_access` (outra conta 404 na web
e na API, colega 403, visualizador não reprocessa, nenhuma requisição à FreeTSA sem permissão, tipo desconhecido 404),
`test_public_verification_survives_a_missing_timestamp_file`; `SealAndTimestampIntegrationTest::test_lost_freetsa_test_job_does_not_block_new_tests_forever`
(falhava antes) e `test_freetsa_test_failure_is_recorded_without_leaving_pending`. Tudo com `Http::fake` e a TSA de
desenvolvimento; a FreeTSA real não foi chamada.

Verificações: `php artisan test` (294 aprovados, 1 ignorado: `FreeTsaLiveTest` sem `FREETSA_LIVE=1`),
`vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`,
`node scripts/sanitize-evidence.mjs --check` — todas passando.
