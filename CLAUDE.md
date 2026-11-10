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
