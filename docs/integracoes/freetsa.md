# Carimbo do tempo — FreeTSA (RFC 3161)

Carimbo do tempo **independente da ICP-Brasil** sobre o PDF final de cada envelope concluído. Integração global
(tipo `freetsa`), sem credenciais: Superadmin › Integrações › FreeTSA › ativar.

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
  (`TestFreeTsa`) e mostra o resultado quando termina.
- Tempo limite de 15 s (conexão 5 s). Falha de rede, HTTP diferente de 2xx, tipo de conteúdo inesperado ou
  `timeNotAvailable/systemFailure` são passageiras: a prova fica **pendente** (`next_attempt_at`, `last_error`) e a fila
  tenta de novo com espera crescente (15 s, 1 min, 5 min, 15 min, 30 min, 1 h, 1 h, 2 h, 2 h; 10 tentativas,
  `FREETSA_TRIES`). Depois disso, ou numa recusa definitiva (resposta que não confere), vira `failed` com o motivo.
- `proofs:sweep` (a cada 10 min) devolve à fila provas pendentes sem tentativa recente. O remetente pode
  **Reprocessar** na página do envelope (`POST /envelopes/{id}/provas/timestamp/reprocessar`).
- A conclusão do envelope nunca espera a FreeTSA.

## Downloads e verificação
- `GET /envelopes/{id}/baixar/timestamp` (remetente), `/assinar/{token}/baixar/timestamp` (signatário) e
  `GET /api/v1/envelopes/{id}/documents/timestamp` (API) entregam o `.tsr` (`application/timestamp-reply`). O ZIP
  (`package`, e `combined` quando há prova emitida) leva o `.tsr`, os certificados públicos da FreeTSA e o comando:
  `openssl ts -verify -data contrato.pdf -in contrato.pdf.tsr -CAfile verificacao/freetsa-cacert.pem -untrusted verificacao/freetsa-tsa.crt`.
- `/verificar`: com o PDF enviado, o carimbo é conferido de novo sobre os bytes recebidos (`FreeTsa::verifyFile`,
  `-attime genTime`).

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
(uma requisição) e grava os arquivos em `FREETSA_LIVE_OUT`.
