<?php

/*
 * Onde o app roda (docs/hostinger.md).
 *
 * - docker (padrão): VPS com o docker compose, workers permanentes das filas e os agentes do host (troca de versão,
 *   verificações, host e backup) pelo systemd, como root (docs/instalacao.md).
 * - shared: hospedagem compartilhada (Hostinger), sem Docker nem root. O cron da hospedagem chama o agendador a cada
 *   minuto, e ele roda as duas filas e o agente da hospedagem (scripts/hostinger/agent.sh: troca de versão e
 *   verificações da revisão de módulo) como o próprio usuário. Os binários (qpdf, LibreOffice, Node, Claude Code)
 *   ficam na pasta do usuário, com os caminhos no .env.
 */
return [
    'mode' => env('HOSTING', 'docker'),

    // HMR só para o superadmin na VPS (docs/instalacao.md): `docker compose --profile hmr up -d vite`. A chave vai no
    // cookie ods_hmr de quem é superadmin e o Caddy só leva ao Vite os pedidos com ela. Sem a chave (ou com menos de
    // 32 caracteres), o Vite nem sobe e todos ficam no public/build.
    'hmr' => [
        'key' => env('HMR_KEY'),
        'server' => env('HMR_SERVER', 'vite:5173'),
    ],

    // PHP de linha de comando que o app usa para chamar o artisan (revisões de módulo, testes, lint). No servidor web da
    // Hostinger, PHP_BINARY é o lsphp, que não roda o artisan: informe o do painel (ex.: /opt/alt/php83/usr/bin/php).
    'php' => env('HOSTING_PHP_BIN'),

    // Composer e Node.js da pasta do usuário (troca de versão e verificações de frontend). Vazios: os do PATH.
    'composer' => env('HOSTING_COMPOSER_BIN'),
    'codex' => env('ODSIGN_CODEX_BIN'),
    'node' => env('HOSTING_NODE_BIN'),

    // Cada execução dos workers das filas pelo agendador (só na hospedagem compartilhada) dura até N segundos: o cron
    // chama o agendador a cada minuto e a seguinte só começa quando a anterior termina (withoutOverlapping).
    'queue_max_time' => (int) env('HOSTING_QUEUE_MAX_TIME', 55),

    // Backup diário do banco na própria hospedagem (scripts/hostinger/backup-db.sh): pasta (fora do public_html) e dias.
    'backup_dir' => env('HOSTING_BACKUP_DIR'),
    'backup_days' => (int) env('HOSTING_BACKUP_DAYS', 14),
];
