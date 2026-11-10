# OdSign — notas para agentes

- Stack: Laravel 13, Inertia 2, Vue 3 + TS, Tailwind 4, pdf.js no frontend; FPDI + TCPDF 6 (fixo em ^6, a v7 é incompatível) + qpdf para aplicar campos no PDF; DomPDF para o certificado.
- Multi-tenant: trait `BelongsToAccount` + `App\Support\Tenant`; `SetTenant` roda antes do route model binding (prioridade em `bootstrap/app.php`). Rotas públicas de assinatura limpam o tenant em `SigningService::resolve()`.
- Modelos são `envelopes` com `is_template = true` (reusa preparar/editor). Destinatário de modelo usa `role_name`.
- Coordenadas de campos: pontos PDF, origem superior esquerda (mesma convenção do pdf.js escala 1).
- Funcionalidades: `feature('chave')` (backend) e `useFeature()` (frontend); prioridade usuário > conta > plano > global.
- Excluir = soft delete + flash `undo` (toast com "Desfazer").
- Senha mínima 6 (decisão de produto): `Password::defaults()` e `resources/js/lib/validation.ts`.
- Antes de concluir algo: `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vendor/bin/pint --test`.
- Estado e próximos passos: `docs/pendencias.md`. Instalação: `docs/instalacao.md`.
- Evidências da engenharia reversa devem continuar mascaradas: `node scripts/sanitize-evidence.mjs --check`.
- Em placeholders de templates Vue evite `//` literal (quebra o vue-tsc); use texto sem "https://".
- Cores: só a paleta oficial (branco, nanquim, ultramar, luz, névoa, grafite, selo + linha `#E4E3E4`; exceção: as cores de feedback `success/danger/warning/info-*` mantêm os tons antigos para alertas, banners, toasts, badges e status) em `resources/css/tokens.css`/`tokens.json`; a paleta padrão do Tailwind foi removida (`--color-*: initial`). Não use hex soltos nem `bg-[#...]`: use os tokens (`ink-*`, `accent-*`, `success-*`...) ou tintas da paleta. Links usam `accent-600` (ultramar), não `info-600`.
- Avatares: pessoas usam `UiAvatar` (foto de perfil `avatar_url` ou iniciais); contas usam `UiIconAvatar` com `Building2` e planos com `Package`. Sempre `:color-index` = id da entidade e tamanho `md` em todas as listas (`sm` só fora de listas: menu do cabeçalho, chip).
- Foco: estilo único (halo 2px accent-100, borda inalterada) definido em `resources/css/app.css`; não adicione `focus:`/`focus-visible:`/`outline-none` nos componentes.
- Cursor: mãozinha em tudo que é clicável e "não permitido" quando desabilitado, definido uma vez em `resources/css/app.css`; não adicione `cursor-pointer` nos componentes.
- Tooltips: visual único (fundo nanquim, texto branco) em `resources/js/lib/tooltip.ts`. Use a diretiva `v-tooltip` (`.truncated` para texto cortado, `.bottom` para abrir abaixo) ou `<UiTooltip>` em botões desabilitados; não use o atributo `title` como dica.
- WhatsApp da plataforma (Cloud API da Meta): exclusivo do Superadmin, um único número para todas as contas (ninguém conecta o próprio); ações em `App\Services\WhatsApp\WhatsAppActions`, envio por `WhatsAppService` (nunca chame a Graph API direto), celular sempre por `App\Support\Phone` (dígitos com DDI), cota por plano `max_whatsapp_month`. Detalhes: `docs/integracoes/whatsapp.md`.
