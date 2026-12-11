# Política de privacidade, Acordo de tratamento de dados e Termos de uso 2.17

**Situação:** **publicados em 11/12/2026**, por decisão do dono, vigentes desde o mesmo dia e sem a revisão do jurídico.
Substituíram a 2.16 (`textos-2.16.md`). Arquivos no site (Hostinger, `.odsign-runtime`): `resources/views/site/legal/`
(`privacy`, `dpa` e `terms.blade.php`) e `app/Support/LegalInfo.php` (versão e vigência); as cópias da 2.16 ficaram ao
lado, com o sufixo `.bak-20261211`. No mesmo dia, o chat (Chatwoot, já desligado) saiu do layout do site e o cookie
`cw_conversation` da lista de cookies (versão 4 do aviso).

**Por que muda:**

1. **Envio com IA** (`docs/integracoes/anthropic.md`): quando quem envia escolhe Enviar com IA ou Preencher com IA, o
   documento do envelope vai à Anthropic, só para sugerir quem assina. A Anthropic, que estava no Acordo desde 08/12/2026
   para o assistente do atendimento (encerrado em 11/12/2026, sem nunca ter consultado envelopes), passou a ser
   suboperadora para essa leitura.
2. **Assinatura pelo WhatsApp** (`docs/integracoes/whatsapp.md`): a Meta passa a receber também o PDF e o CPF digitado no
   Flow, e lemos só os botões e a confirmação da assinatura (exceção à regra dos canais). Cláusula nova nos Termos (19.6).
3. **Fim do chat e do atendimento pelo WhatsApp** (11/12/2026): saíram o chat, o assistente virtual, a consulta da conta
   pelo assistente, a IA no trabalho da equipe e o Google Analytics da central de ajuda (a central do Libredesk não tem
   medição); o número do WhatsApp não tem atendimento e o que chega a ele é descartado.
4. Termos: envio com IA (3.4, com o limite de 1,5 vez os envelopes do Plano), assinatura pelo WhatsApp (19.1 e 19.6) e
   o cadastro confirmado pelo e-mail (4.1, desde 07/12/2026).

## Riscos aceitos pelo dono

- **30 dias de aviso de suboperador** (Acordo 7.2): a inclusão da Anthropic no envio com IA e a ampliação do uso da Meta
  valem desde a publicação, sem o prazo. O Acordo mantém o direito de oposição e o cancelamento sem multa, com reembolso
  proporcional, e o administrador pode desligar a IA da conta.
- **Sem a revisão do jurídico**: a base legal da leitura pela IA nos dados do envelope ficou como a escolhida pelo
  cliente controlador; a transferência internacional segue a 7.2 da Política (art. 33, IX, e as garantias contratuais
  dos fornecedores, com a Resolução CD/ANPD nº 19/2024). Conferir quando houver o jurídico: as cláusulas da ANPD no
  contrato de dados da Anthropic e os prazos de retenção dela na data da publicação.

## Aviso aos administradores

Sai na publicação desta versão do app, pela migração `2026_12_11_140000_go_live_ai_whatsapp_signing`
(`php artisan legal:notify`): e-mail e sino (`account.legal_changed`), uma vez por pessoa, aos administradores ativos,
sem a conta de demonstração da Apple. O texto está em `App\Console\Commands\LegalNotify::LINES`.
