# Servidor MCP do atendimento (08/12/2026)

Liga o assistente do Chatwoot da equipe (`docs/integracoes/chatwoot.md`) ao ODSign, pelo protocolo MCP: ele consulta a conta
da pessoa, descobre por que um envelope está parado e resolve o que é seguro resolver. **Nasce desligado** e, desligado,
responde 404.

- **Endereço**: `POST /api/mcp/atendimento` (Streamable HTTP, sem sessão; 120 pedidos por minuto). Fora do contrato público da
  API v1.
- **Código**: `App\Http\Controllers\Api\SupportMcpController` (protocolo), `App\Services\Support\SupportTools` (ferramentas),
  `SupportMcp` (situação). Teste: `tests/Feature/SupportMcpTest.php`.

## Ferramentas

| Ferramenta | O que faz | Dados |
|---|---|---|
| `resumo_da_conta` | perfil, plano, situação, uso do mês, últimas cobranças (só administrador), funcionalidades fora do plano | conta |
| `buscar_envelopes` | até 10 envelopes que a pessoa vê | envelopes |
| `ver_envelope` | diagnóstico: destinatários, entregas, provas, o que impede o envio, últimos eventos | envelopes |
| `reenviar_convite` | reenvia a quem falta assinar na vez atual, no máximo uma vez a cada 10 minutos por envelope | envelopes |
| `reprocessar_prova` | devolve à fila o carimbo do tempo ou o selo com falha | envelopes |

Fora de propósito: excluir, anular, corrigir, plano, cobrança, cupom, senha, e-mail de login, celular, link de assinatura,
documentos, fotos e códigos.

## Segurança

- **Quem é a pessoa**: o parâmetro `email` de toda ferramenta é preenchido pelo Chatwoot com o e-mail confirmado por código na
  conversa (`verified.email`), nunca pelo modelo. O ODSign confia no Chatwoot para isso: quem tem o token do servidor consulta
  qualquer usuário comum, então ele vale como credencial de produção.
- **O que ela pode**: a ferramenta age como a pessoa, na conta dela, com as mesmas regras de visão do app. Reenviar e
  reprocessar, só quem enviou ou administra a conta.
- **Recusados**: superadmin e quem usa a verificação em duas etapas, porque o código por e-mail não pode valer mais que o
  segundo fator.
- **Token**: no ODSign fica só o hash SHA-256; o token fica no Chatwoot (Captain › Servidores MCP).

## Dados de envelopes e o Acordo de tratamento de dados

Os dados dos envelopes são Dados do Cliente. O Acordo (7.2) exige publicar um suboperador novo com pelo menos 30 dias de
antecedência, e a IA do assistente é um. Por isso as quatro ferramentas de envelope ficam fechadas até a data informada em
`--envelopes-from`, que é o fim do aviso publicado. Sem data, ficam fechadas.

Antes de ligar o assistente para clientes, com a revisão do dono: a Política de privacidade (3.4 diz que o assistente virtual
foi encerrado), a lista de suboperadores e o artigo "Falar com o suporte" da central (diz que o atendimento é feito por
pessoas).

## Operar

```bash
php artisan support:mcp                                   # situação
php artisan support:mcp --token-hash=<sha256> --on        # define o token e liga
php artisan support:mcp --envelopes-from=aaaa-mm-dd       # fim do aviso de 30 dias; "nunca" fecha
php artisan support:mcp --off                             # desliga na hora
```

Mudou o nome, a descrição ou os parâmetros de uma ferramenta? O Chatwoot para de usá-la até alguém aprovar a nova definição em
Captain › Servidores MCP.
