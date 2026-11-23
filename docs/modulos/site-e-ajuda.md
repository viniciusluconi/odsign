# API pública do site e da central de ajuda

O site e a central de ajuda são hospedados fora do app. As rotas em `routes/api.php` chegam ao `PublicSiteController` e atendem às páginas públicas, ao Fale conosco, ao atendimento pelo chat e à medição agregada de visitas e cliques.

| Entrada | Contrato |
|---|---|
| `GET /api/public/site` | Marca, links, dados legais públicos, planos, eventos de webhook, referência da API e disponibilidade do chat. Cache público de 60 segundos. |
| `GET /api/openapi.json` e `GET /api/openapi.yaml` | Contrato de `OpenApiSpec`, com leitura entre origens e cache público de 300 segundos. |
| `POST /api/public/site/contact` | Envia o contato aos superadmins ativos. Limite de cinco pedidos em dez minutos por IP de visitante. |
| `POST /api/public/site/chat/start` | Abre uma conversa do canal site. Há limites por IP, celular e total diário. |
| `GET` e `POST /api/public/site/chat`, `POST /api/public/site/chat/rate` e `POST /api/public/site/chat/offers` | Consultam a conversa, enviam mensagens, registram nota ou preferência de ofertas. A conversa é identificada por `X-Chat-Token`. |
| `POST /api/public/site/metrics` | Soma visitas e cliques nos domínios configurados do site e da central. |

`SiteApiKey` compara `X-Site-Key` com `SITE_API_KEY` usando `hash_equals`. Chave ausente ou incorreta recebe 401. Integração sem chave configurada recebe 503. As respostas protegidas usam `no-store`. O site repassa o visitante em `X-Visitor-Ip` e `X-Visitor-Agent` para os limites e o registro do aceite.

`PlanCatalog` monta ofertas com os planos públicos ativos de Superadmin › Planos. O comparativo apresenta as diferenças entre as ofertas. `HelpCenter` lê `https://{DOCS_DOMAIN}/artigos.json` para o assistente e o painel Ajuda. Conserva os artigos por uma hora em cache e guarda a última cópia válida no disco local. Se a central estiver indisponível e faltar a cópia, a consulta retorna vazia e o cache expira em cinco minutos.

## Integridade

### 22/11/2026 às 21:43

- A medição interpretava a URL antes de validar seu tipo. Agora uma entrada inválida recebe 204 e não gera contagem.
- O middleware passou a aplicar `no-store` também às respostas de validação. O teste de contato confere o cabeçalho em uma resposta 422.
- Uma resposta remota sem artigos aproveitáveis podia substituir a cópia local. A central agora filtra os artigos antes de gravar. O teste confere que a cópia continua legível e intacta.
- O comparativo repetia limites iguais e armazenamento em todas as colunas. Agora só inclui linhas com valores diferentes.
- Passaram os 11 testes de `PublicSiteApiTest`, `PlanPresentationTest` e `HelpCenterTest` (149 asserções), Pint, vue-tsc, ESLint e a build de produção.
- A suíte PHP completa passou com 840 testes aprovados, um ignorado e 14.035 asserções. Duas execuções anteriores apresentaram falhas intermitentes na leitura de documentos de teste. O teste de acesso por código de WhatsApp também passou isoladamente.
- **Status da revisão:** íntegro nas verificações executadas.
