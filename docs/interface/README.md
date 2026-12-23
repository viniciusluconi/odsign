# Interface (UI/UX) — registro de integridade (histórico)

> **Não use para mexer nas telas.** Os arquivos desta pasta param em novembro de 2026, antes do Material 3 (04/12/2026), da
> HubSpot Sans e do menu lateral atual (12 a 16/12/2026), fora as linhas com data de 22 ou 23/12/2026 em
> `celular-e-acessibilidade.md` e `painel-superadmin.md`. As regras em vigor estão em
> [`docs/design-system.md`](../design-system.md).

Um arquivo por área da interface, criado e atualizado pelas **Revisões de IA** (Superadmin › Revisões de IA › Interface)
até 01/12/2026, quando as revisões saíram por decisão do dono. Os arquivos ficam como histórico do que cada área cobre,
dos padrões adotados e dos achados; ninguém mais os atualiza automaticamente. As áreas eram:

| Área | Chave | Registro |
|---|---|---|
| Componentes e design system | `ui.components` | `componentes-e-design-system.md` |
| Painel Superadmin | `ui.superadmin` | `painel-superadmin.md` |
| App dos clientes | `ui.app` | `app-dos-clientes.md` |
| Assinatura e acesso | `ui.signing` | `assinatura-e-acesso.md` |
| Celular e acessibilidade | `ui.access` | `celular-e-acessibilidade.md` |

A IA não via as telas: revisava pelo código, tendo como referência o `CLAUDE.md`, `docs/design-system.md`
e `docs/identidade-visual/12-handoff-claude-code`. Centralizava o que se repete em componentes do kit
(`resources/js/Components/ui`) ou do Superadmin, mantinha o visual do que já segue o padrão e não mudava regras de negócio
nem decisões de produto. Cada arquivo descreve o que a área cobre, os padrões e componentes adotados e tem a seção
"Integridade" com o histórico das revisões (data, achados, correções, verificações executadas, status e o que ficou
"Para decidir"). As regras atuais de visual ficam em `docs/design-system.md`.
