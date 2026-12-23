# Modelos (`templates`)

Modelos guardam documentos, funções (papéis) dos destinatários e as formas de envio e de autenticação, para reenviar em
segundos. Um modelo é um `envelopes` com `is_template = true`: usa a mesma tela Preparar e o mesmo `EnvelopeService`
dos envelopes. Destinatário de modelo usa `role_name` (a função), e o nome e o e-mail podem ficar em branco para quem
usa preencher. Funcionalidade do plano `templates` (desde o Team no catálogo à venda; cadeado com o plano mais barato
quando falta, `PlanLocks`); o envio em massa (`bulk_send`) depende dela (`FeatureManager::REQUIRES`) e está em
[bulk-send.md](bulk-send.md).

## Pontos de entrada

- **Rotas web** (`routes/web.php`, grupo `feature:templates`):
  - `templates.index` (`GET /modelos`): lista com as visões Todos e Meus (`?view=`; a Lixeira saiu em 02/12/2026), a pesquisa (`?q=`) e a
    ordenação (`sort`/`dir`).
  - `templates.store` (`POST /modelos`, portão `send`): cria o modelo em branco ("Modelo sem título") e abre Preparar.
  - `templates.use` (`POST /modelos/{template}/usar`, portão `send`): cria o envelope a partir do modelo
    (`EnvelopeService::duplicate` com `fromTemplate`) e soma o uso.
  - `templates.duplicate` (`POST /modelos/{template}/copiar`, portão `send`): cópia do modelo com "(cópia)" no nome.
  - `envelopes.duplicate` com o id de um modelo também exige `feature:templates` (403 com o plano que tem Modelos): o modelo
    que sobrou de um plano maior continua guardado e pode ser excluído, mas não vira envelope.
  - `templates.destroy`: exclui de vez (02/12/2026), com confirmação antes; sem Lixeira, Restaurar nem Desfazer. O
    modelo sai com documentos, destinatários, campos e arquivos (`App\Services\Erasure::envelope`).
  - `envelopes.save-template` (`POST /envelopes/{envelope}/salvar-modelo`, `feature:templates` e portão `send`):
    modelo a partir de um envelope que a pessoa enxerga (`Envelope::visibleTo`).
  - Edição do modelo: `envelopes.prepare`/`envelopes.update` e `documents.*` (mesma tela e regras do envelope; o
    "Enviar" de um modelo só salva e volta à lista com "Modelo salvo.").
- **Binding**: `{template}` resolve só modelos da conta (`Route::bind('template', …)` em `AppServiceProvider`).
- **Controller**: `App\Http\Controllers\TemplateController`; a busca do cabeçalho em `SearchController`.
- **Serviço**: `EnvelopeService::createDraft(template: true)`, `duplicate(asTemplate|fromTemplate)`.
- **Telas**: `resources/js/Pages/Templates/Index.vue`; Preparar (`Pages/Envelopes/Prepare.vue`) para editar; o atalho
  "Usar modelo" no Início (`Home.vue`), o menu lateral (`AppLayout.vue`), a busca do cabeçalho (`GlobalSearch.vue`) e
  "Salvar como modelo" no menu do envelope (`EnvelopeActions.ts`).
- **API v1** (`App\Http\Controllers\Api\TemplateApiController`, roadmap v3 P0.1): modelos expostos com os escopos dos
  envelopes (`envelopes:read` para listar e detalhar, `envelopes:write` para criar a partir do modelo) e a
  funcionalidade `templates` do plano:
  - `GET /api/v1/templates`: lista paginada da conta (`?q=`, `?per_page=`, `?page=`).
  - `GET /api/v1/templates/{template}`: detalhe (o formato de envelope, mais `roles`, `uses` e `last_used_at`); 404 se
    não for modelo ou for de outra conta.
  - `POST /api/v1/templates/{template}/envelopes`: cria o envelope a partir do modelo (cópia com `duplicate`
    `fromTemplate`), com os destinatários por `role_name` e as variáveis mínimas de `App\Services\TemplateVariables`
    (`nome`, `cpf`, `cnpj`, `valor`, `data`, `cidade`, por rótulo ou tipo do campo). Com `send=true`, envia em seguida.
- **Apps do celular** (`App\Http\Controllers\Mobile\TemplateController`, 16/12/2026): lista, modelo e Usar modelo, com o
  envio em seguida (`docs/modulos/app-menu-e-configuracoes.md`).

## Regras importantes

- **Conta**: modelos são compartilhados na conta (todos da conta veem e usam). Sem conta (Superadmin da plataforma) não
  há tenant: o `TemplateController` recusa com 403 ("Os modelos pertencem a uma conta.") e a busca do cabeçalho não traz
  modelos, como em Contatos e Envios em massa.
- **Quem faz o quê**: usar, criar, duplicar e salvar um envelope como modelo pedem o portão `send` (perfil que envia e
  `envelopes.send`). O Visualizador só consulta a lista. Editar e excluir ficam com quem criou o modelo e
  com os administradores (`isAdmin`), mesmo que quem criou tenha virado Visualizador. A tela segue a mesma regra
  (`canSend` e `canManage` em `Index.vue`), e o menu ⋮ some quando não sobra nenhuma ação.
- **Usar** só com documento: a lista desabilita o botão e o servidor volta com "Adicione um documento ao modelo para
  usá-lo.". O envelope criado leva documentos, destinatários, papéis, rubrica, pedidos de documentos, formas de envio e
  de autenticação, lembretes e prazo; o número digitado do CPF ou CNPJ e os arquivos enviados por quem assinou, nunca.
- **Usos** (`template_use_count`, `template_last_used_at`) somam sem mexer na "Última alteração" (`updated_at`), que
  é a data mostrada e a ordenação padrão da lista.
- **Papéis pela API** (22/12/2026): o papel é casado pelo nome (`role_name`; sem ele, o nome da pessoa, como na lista) e,
  entre papéis iguais (duas testemunhas), na ordem do modelo. Papel não enviado continua como está: o envio parcial nunca
  tira ninguém. O contato é sempre o do pedido: o e-mail, o celular e a ligação com a agenda de quem estava no modelo não
  passam para a pessoa nova, e a forma de envio do modelo só vale quando há o celular para ela (a mesma regra do envio em
  massa).
- **Variáveis** (API, roadmap v3 P0.1): `TemplateVariables` só preenche campos de texto em branco do envelope criado, pelo
  rótulo ou pelo tipo do campo; não há substituição de texto dentro do PDF (sem o editor de campos não há como saber onde o
  texto está no documento). O valor aparece preenchido para quem assina, que confirma ou corrige, e sai no documento. O
  CPF/CNPJ da variável só vai para o campo: o `tax_id` digitado por quem assina nunca é preenchido por variável.
- **Excluir** é definitivo (02/12/2026): o modelo deixa de existir (404 em usar, duplicar ou abrir) e só volta pelo
  backup (`docs/backup.md`). Os envelopes já criados a partir dele não mudam.
- **Pesquisa** em nome e descrição (`Envelope::templatesMatching`, a mesma na lista, no cabeçalho, na API v1 e nos apps):
  todas as palavras, em qualquer ordem, sem diferença de acentos, com `%` e `_` tratados como texto (22/12/2026).
- **Busca do cabeçalho**: quem pode editar o modelo abre Preparar; os demais vão para a lista já filtrada pelo nome
  (Preparar daria 403).

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026 e citam a Lixeira e o Restaurar da época.

### Revisão de 28/11/2026 03:52: íntegro

Revisados: rotas do módulo e o binding `{template}`, `TemplateController`, a parte de modelos do `EnvelopeController`
(Preparar, salvar, "Enviar" de modelo, descartar o modelo em branco, excluir e "Salvar como modelo"),
`EnvelopeService::createDraft` e `duplicate`, `Envelope` (escopos, visibilidade, edição), `SearchController`,
`BatchController` (escolha do modelo), `FeatureManager`/`PlanLocks`, as telas `Templates/Index.vue`, `Home.vue`,
`AppLayout.vue`, `GlobalSearch.vue` e `EnvelopeActions.ts`, e os testes `TemplateListTest`, `EnvelopeFlowTest`,
`GlobalSearchTest`, `BulkSendTest` e `TenantIsolationTest`. O isolamento entre contas com tenant (binding só de
modelos da conta), a validação da edição (a mesma de Preparar) e a cópia sem dados de quem assinou estavam corretos,
com exceção dos achados abaixo.

Achados e correções:

1. **Modelos de todas as contas para quem não tem conta (alta, corrigido).** O `TemplateController` não tinha a
   barreira que Contatos e Envios em massa têm. Para um usuário sem conta (Superadmin da plataforma), o tenant fica
   vazio e o escopo `BelongsToAccount` não vale. A lista mostrava os modelos de todas as contas, e usar, duplicar,
   excluir e restaurar valiam para eles. A busca do cabeçalho também listava esses modelos. Agora o controller recusa
   com 403 e a busca não traz modelos sem conta.
2. **Visualizador criando modelos (média, corrigido).** `templates.store`, `templates.duplicate` e
   `envelopes.save-template` não pediam o portão `send`. A tela escondia "Salvar como modelo" de quem não envia, mas
   mostrava "Criar modelo" e "Duplicar" ao Visualizador, que só acompanha a conta. Agora as três rotas pedem `send` e a
   lista esconde as duas ações. Editar e excluir o que é seu continua com quem criou o modelo.
3. **Link da busca do cabeçalho que dava 403 (média, corrigido).** O resultado de modelo sempre abria Preparar. Para
   um remetente com o modelo de um colega, ou para o Visualizador, isso dava 403. Agora quem não edita o modelo vai
   para a lista filtrada pelo nome.
4. **Ações em modelo da lixeira (baixa, corrigido).** O binding aceita a lixeira por causa do restaurar, e duplicar e
   excluir não conferiam isso. Dava para duplicar um modelo excluído, e excluir de novo trocava a data e oferecia outro
   "Desfazer". Agora as duas ações dão 404, como usar.
5. **"Usar" sem documento (baixa, corrigido).** A lista desabilita o botão, mas o servidor criava um envelope vazio e
   contava o uso. Agora o servidor volta com a mesma orientação da tela.
6. **Usar mudava a "Última alteração" (baixa, corrigido).** A soma do uso gravava o `updated_at` do modelo. Isso mudava
   a data mostrada e a ordem padrão da lista sem nenhuma alteração. Agora o uso é somado numa gravação só, sem tocar
   no `updated_at`.
7. **Curingas na pesquisa da lista (baixa, corrigido).** `%` e `_` digitados viravam curingas do LIKE, e "%" listava
   todos os modelos. Agora valem como texto, como na busca do cabeçalho.

Testes: `tests/Feature/TemplateIntegrityTest.php` (novo, 5 casos): a barreira sem conta em todas as rotas e na busca,
o portão `send` para criar, duplicar e salvar como modelo (com quem criou e virou Visualizador ainda editando e
excluindo), a lixeira (usar, duplicar e excluir de novo dão 404; restaurar funciona), "Usar" sem documento e os usos
sem mudar a "Última alteração", e a pesquisa com curingas e o link da busca do cabeçalho. O
`GlobalSearchTest` existente segue conferindo o link para Preparar de quem edita.

Verificações executadas: `php artisan test` (suíte completa), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js` e `vite build`, todas passando.

Status: **íntegro**.
