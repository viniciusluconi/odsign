# Interface (UI/UX) — registro de integridade

Um arquivo por área da interface, criado e atualizado pelas **Revisões de IA** (Superadmin › Revisões de IA › Interface;
ver `docs/superadmin.md`). As áreas ficam em `App\Services\Review\InterfaceReviewCatalog`, na ordem da **Revisão completa**,
que põe todas na fila, uma por vez:

| Área | Chave | Registro |
|---|---|---|
| Componentes e design system | `ui.components` | `componentes-e-design-system.md` |
| Painel Superadmin | `ui.superadmin` | `painel-superadmin.md` |
| App dos clientes | `ui.app` | `app-dos-clientes.md` |
| Assinatura e acesso | `ui.signing` | `assinatura-e-acesso.md` |
| Celular e acessibilidade | `ui.access` | `celular-e-acessibilidade.md` |

A IA não vê as telas: revisa pelo código, tendo como referência o `CLAUDE.md`, `docs/engenharia-reversa/DESIGN-SYSTEM.md`
e `docs/identidade-visual/12-handoff-claude-code`. Centraliza o que se repete em componentes do kit
(`resources/js/Components/ui`) ou do Superadmin, mantém o visual do que já segue o padrão e não muda regras de negócio
nem decisões de produto. Cada arquivo descreve o que a área cobre, os padrões e componentes adotados e tem a seção
"Integridade" com o histórico das revisões (data, achados, correções, verificações executadas, status e o que ficou
"Para decidir"). Confira as telas no navegador depois de cada revisão: as verificações automáticas (tipos, lint, build e
testes) não veem o visual.
