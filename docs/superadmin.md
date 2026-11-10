# Superadmin

Usuário comum de uma conta com `is_superadmin = true`. Vê o link "Superadmin" no topo e alterna sem novo login. "Acessar como" troca a sessão para o usuário escolhido, mostra uma faixa amarela e o botão "Voltar ao Superadmin" (rota `impersonate.stop`). Enquanto acessa como outro usuário, a área do Superadmin fica bloqueada.

| Menu | Rota | Recursos |
|---|---|---|
| Painel | `/superadmin` | contas ativas/suspensas, usuários, MRR, cobranças vencidas, status das integrações e do sistema, atividade recente |
| Contas | `/superadmin/contas` | busca, filtros, criar (com admin opcional), editar, suspender/reativar, plano, limites personalizados, funcionalidades por conta, usuários e consumo, lixeira, lote |
| Usuários | `/superadmin/usuarios` | criar com senha, editar, bloquear, senha/link, mover de conta, papel, Superadmin, encerrar sessões, lixeira, lote |
| Planos | `/superadmin/planos` | CRUD com preço, ciclo, limites e funcionalidades incluídas, lixeira |
| Cobranças | `/superadmin/cobrancas` | assinaturas (desconto, cortesia), avulsas, cancelar, reenviar link, marcar paga, webhook Asaas, suspensão automática após N dias (0 desliga) |
| Funcionalidades | `/superadmin/funcionalidades` | liga/desliga global + ajuste por usuário; prioridade usuário > conta > plano > global; `feature('chave')` no backend e `useFeature()` no frontend |
| Integrações | `/superadmin/integracoes` | Asaas, S3/compatível, E-mail (SMTP/SES), Webhooks; testar conexão, último erro; credenciais cifradas e mascaradas; banco > .env |
| Sistema | `/superadmin/sistema` | versões, banco, cache, Redis, filas, armazenamento, disco/RAM/CPU, últimos erros; limpar cache, reiniciar workers, reprocessar jobs, manutenção; nome/logo/remetente |

Tabelas: `accounts, users, plans, subscriptions, payments, features, feature_overrides, integrations, activity_log, settings`. Toda alteração em modelos principais é registrada automaticamente em `activity_log` (trait `LogsActivity`).
