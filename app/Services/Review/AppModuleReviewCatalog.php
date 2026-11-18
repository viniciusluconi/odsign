<?php

namespace App\Services\Review;

/**
 * Módulos do app que não têm chave de funcionalidade (não se ligam por plano), mas podem ser revisados pela IA como os
 * demais (Superadmin › Revisões de IA › Outros módulos). Chave "module.<nome>", com o escopo de cada um: arquivos e
 * métodos, onde o módulo aparece e o que conferir. O registro da integridade fica em docs/modulos/<doc>.md.
 */
final class AppModuleReviewCatalog
{
    public const PREFIX = 'module.';

    /** @var array<string, array{name: string, description: string, doc: string, terms: list<string>, guidance: string}> */
    public const TARGETS = [
        'proofs' => [
            'name' => 'Provas do envelope concluído',
            'description' => 'Carimbo do tempo e selo eletrônico na conclusão, downloads em ZIP, reprocessamento e verificação pública.',
            'doc' => 'provas-do-envelope',
            'terms' => ['ProofManager', 'ProofPackage', 'EnvelopeProof', 'envelope_proofs', 'hasIssuedProofs', 'retryProof', 'proofs:sweep', 'VerifyController'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Proofs\ProofManager: register (uma prova de cada tipo por envelope na conclusão), dispatch, queue, retry (reprocessar falha/pendente), sweep (comando proofs:sweep no agendador); ProofPackage (slug, file, zip: contrato final, comprovante, carimbo e manifesto).
            - Modelo EnvelopeProof (tabela envelope_proofs: kind timestamp|seal, status, subject_sha256 = final_sha256, tentativas, erro), Envelope::proofs/proof/hasIssuedProofs; jobs IssueTimestamp e SealCompletionCertificate.
            - CompletionService (conclusão: PDF final em caminho endereçado pelo conteúdo final-{sha16}.pdf, certificado, registro das provas), EnvelopeController (download final|certificate|combined|original|timestamp|package e retryProof, POST /envelopes/{envelope}/provas/{kind}/reprocessar), SigningController e Api\EnvelopeApiController (mesmos downloads para o signatário e pela API), VerifyController (GET/POST /verificar), páginas Envelopes/Show.vue, Signing/Show.vue e Verify.vue, resources/views/pdf/certificate.blade.php.
            Aplicações: provas independentes de cada envelope concluído (FreeTSA e selo ICP-Brasil, revisados também como integrações), download completo em ZIP quando há prova emitida, reprocessamento pelo remetente, verificação pública do documento.
            O que conferir:
            - Uma prova de cada tipo por envelope, sem duplicar em conclusões simultâneas, reentregas de fila ou reprocessamentos em paralelo; subject_sha256 sempre igual ao hash do contrato final baixado.
            - Download "combined": ZIP com prova emitida, PDF combinado sem ela; nomes de arquivo seguros; cada tipo de download só para quem tem acesso (remetente/conta, signatário com token válido, token da API da conta) e sem vazar entre contas.
            - Reprocessar só para quem pode ver o envelope, só em prova com falha ou pendente, com throttle; proofs:sweep retoma pendentes sem refazer as emitidas.
            - Verificação pública: aceita o PDF ou o hash, mostra só o necessário (sem dados pessoais além do que o comprovante já mostra), confere carimbo e selo e não permite enumerar envelopes.
            - Falha de FreeTSA ou do selo nunca impede a conclusão do envelope nem o download do contrato final.
            - Testes em tests/Feature/Proofs/* (DevPki e TSA de desenvolvimento, Http::fake). Não chame serviços reais.
            TXT,
        ],
        'site' => [
            'name' => 'Site público e central de ajuda',
            'description' => 'odsign.com.br e docs.odsign.com.br: páginas, preços dos planos, Fale conosco, artigos, busca, sitemap e robots.',
            'doc' => 'site-e-ajuda',
            'terms' => ['PlanCatalog', 'PageController', 'SeoController', 'DocsController', 'DocsRepository', 'routes/site.php', 'routes/docs.php', 'site.domain', 'site.docs_domain'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - routes/site.php e routes/docs.php (rotas por domínio, registradas antes das do app), bootstrap/app.php e config/site.php.
            - App\Http\Controllers\Site\PageController (home, pricing, features/feature, solutions/solution, security, integrations, faq, contact/sendContact com throttle, about, terms, privacy, notFound) e SeoController (siteSitemap, docsSitemap, siteRobots, docsRobots, appRobots).
            - App\Services\Site\PlanCatalog: offers, maxSavings, unlimited, unlimitedPhrase, included, comparison, toArray, featureLabel, checkoutUrl, publicPlans (cartões e comparativo só com o que muda; o que vale em todos em "Incluído em todos os planos"; preços só de Superadmin › Planos; anual sempre é a seleção inicial; economia calculada dos preços).
            - App\Http\Controllers\Docs\DocsController (home, category, article, search, index = busca.json, notFound) e App\Services\Docs\DocsRepository (categories, articles, find, bySlug, searchIndex, search, normalize, render, split) sobre resources/docs/<categoria>/<slug>.md (formato no README de lá).
            - Views Blade em resources/views/site e resources/views/docs, resources/css/site.css e resources/js/site.ts (sem Vue, sem sessão). Testes em tests/Feature/SiteTest.php.
            Aplicações: site comercial com preços e contratação (/contratar/{plano}), páginas legais, formulário Fale conosco, central de ajuda com artigos, capturas e busca instantânea, sitemaps e robots próprios.
            O que conferir:
            - Rotas por domínio não vazam para o app nem o contrário (sitemap e robots corretos em cada domínio, telas logadas fora da indexação); páginas sem sessão, sem cookies de app e sem CSRF quebrado no Fale conosco.
            - Preços e limites vêm só dos planos públicos (nada fixo no Blade), anual pré-selecionado, economia coerente com os preços; plano fora de venda não aparece nem é contratável.
            - Artigos: Markdown renderizado sem XSS (HTML do arquivo, links e imagens), slugs e categorias validados (sem acesso a arquivos fora de resources/docs), só funcionalidades reais, links artigo: e captura: resolvidos, 404 próprio.
            - Fale conosco: validação, throttle, armadilha para robôs, e-mail pelo Notifier/layout único, sem cabeçalho injetável.
            - Busca: índice sem conteúdo interno, normalização de acentos, sem erro com termos vazios ou longos.
            TXT,
        ],
        'signup' => [
            'name' => 'Cadastro público',
            'description' => 'Experimente grátis em /cadastro: e-mail, dados e código por SMS; a conta só nasce depois do código.',
            'doc' => 'cadastro-publico',
            'terms' => ['SignupService', 'SignupController', 'Signup::', 'signup_verification', 'signup:prune', 'signup.enabled', "route('signup"],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\SignupService: enabled, plan (plano das novas contas), termsUrl, privacyUrl, issues/available (ligado, plano, SMS pronto), brazilianMobile, guardSms (limites por IP e por número contra SMS pumping), complete (conta + administrador numa transação, com conferências repetidas), prune (comando signup:prune).
            - App\Http\Controllers\SignupController: show, start (e-mail), details (dados), verify (código), resend, edit, restart; rotas /cadastro* com throttle; modelo Signup (tabela signups).
            - Código por SMS: SmsService::sendNow('signup_verification'), SmsCodes/VerificationCodes. Configuração em Superadmin › Configurações gerais › Cadastro público (SettingsController::signupPreview) e a página do cadastro no Vue; CheckoutController::start manda visitantes do site para cá.
            Aplicações: criação de conta sem convite, no plano gratuito à venda (ou o escolhido no Superadmin), com celular confirmado por SMS; contratação a partir do site.
            O que conferir:
            - Nada é criado (conta, usuário, assinatura) antes do código certo; código com validade, tentativas, intervalo e uso único; o cadastro desligado no meio do caminho barra a conclusão.
            - Corrida: dois cadastros com o mesmo e-mail ou celular não criam duas contas (conferência dentro da transação); e-mail já cadastrado não revela mais do que o necessário.
            - Só celular brasileiro; limites por IP e por número; armadilha para robôs; throttle das rotas.
            - Senha segue Password::defaults() (mínimo 6); links de Termos de Uso e Privacidade da configuração; a sessão do cadastro não permite pular etapas.
            - prune remove só cadastros não concluídos antigos.
            - Testes com Http::fake (os do cadastro estão em tests/Feature/SmsIntegrationTest.php). Não envie SMS real.
            TXT,
        ],
        'checkout' => [
            'name' => 'Contratação online',
            'description' => 'Configurações › Plano e cobrança e /contratar/{plano}: pedido pendente no Asaas e plano trocado só depois do pagamento.',
            'doc' => 'contratacao-online',
            'terms' => ['CheckoutController', 'BillingService::checkout', '->checkout(', 'activatePending', 'cancelPending', 'firstInvoiceUrl', 'firstPayment', 'reconcile', 'pixFor', 'boletoFor', 'AsaasUncertainException', 'Settings/Checkout', 'settings.plan', 'checkout.start'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Http\Controllers\CheckoutController: start (GET /contratar/{plano}, vindo do site: cadastro ou Plano e cobrança), show (Configurações › Plano e cobrança: plano atual, uso, cobranças), store (POST, throttle), cancel (pedido pendente), siteUrl, supportUrl, validDocument/formatDocument (CPF/CNPJ).
            - App\Services\Billing\BillingService: checkout (pedido pendente, assinatura no Asaas), firstInvoiceUrl, cancelPending, activatePending (o plano só muda quando o pagamento entra), handleWebhook/applyPaymentEvent; AsaasClient; modelos Subscription, Payment, Plan, Account.
            - Página resources/js/Pages/Settings/Plan.vue, middleware can:account-admin, App\Services\Site\PlanCatalog (preços e ciclo anual/mensal). Testes em tests/Feature/CheckoutTest.php.
            Aplicações: troca e contratação de plano pela própria conta, anual por padrão, a partir do app ou do site.
            O que conferir:
            - Só administradores da conta contratam; um usuário de outra conta nunca vê nem cancela pedidos alheios; plano fora de venda, sem contratação online ou inexistente não é contratável (o plano Interno nunca é alterado).
            - O plano muda só depois do pagamento confirmado (webhook idempotente); pedido cancelado ou expirado não ativa nada; dois pedidos simultâneos não geram duas assinaturas.
            - Valores e ciclo vêm do plano (anual ↔ mensal correspondente), CPF/CNPJ validados, mensagens de erro do Asaas claras e sem a API key.
            - Uso e limites exibidos batem com os do plano e da conta.
            - Testes com Http::fake. Não chame a API real do Asaas.
            TXT,
        ],
        'notifications' => [
            'name' => 'Central de notificações',
            'description' => 'Sino do cabeçalho (app e Superadmin): avisos do envelope, da conta e da plataforma, página Notificações e preferências.',
            'doc' => 'central-de-notificacoes',
            'terms' => ['NotificationCenter', 'NotificationCatalog', 'EnvelopeAlerts', 'AccountAlerts', 'PlatformAlerts', 'UserNotification', 'user_notifications', 'notification_preferences', 'NotificationController', 'NotificationBell', 'notifications:sweep', 'notifications:prune'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Notifications\NotificationCatalog: TYPES (categoria, público, ícone, tom, silent, email, locked, module), CATEGORIES, relevant/typesFor/categoriesFor (papel na conta, Superadmin e módulos), wants/emailEnabled/normalizePreferences (users.notification_preferences, só o que difere do padrão), present/text (título, texto e link montados na hora a partir de data).
            - App\Services\Notifications\NotificationCenter: send (pessoa ativa e relevante, preferência ligada; group junta o aviso não lido do mesmo assunto; once grava um só por group), merge, summary (novas e não lidas), feed (cursor "segundos-id"), markSeen, apply (read, unread, archive, unarchive; all = "Marcar todas como lidas"/"Arquivar lidas"), resolve, prune (90 dias), safely (falha nunca interrompe quem chamou).
            - Disparos: EnvelopeAlerts (SigningService::open/finish/decline, CompletionService::notifyCompleted, EnvelopeService::send/activateRoutingOrder/void, ProcessEnvelopeSchedules, deliveryFailures), AccountAlerts (EnvelopeService::send, BillingService), PlatformAlerts (SignupService::complete, BillingService, WhatsAppInbound::notifySupport, Site\PageController::sendContact, SmsProviders::pause, eventos de WhatsappTemplate, ModuleReview e AppRelease, sealExpiring); comandos notifications:sweep (5 min) e notifications:prune (diário) em routes/console.php e bootstrap/app.php; e-mails do remetente que respeitam a preferência em Notifier (completed, declined, viewedBySender).
            - App\Http\Controllers\NotificationController (index, feed, summary, seen, update, preferences, updatePreferences), rotas notifications.* e settings.notifications*, prop compartilhada notifications em HandleInertiaRequests; frontend resources/js/lib/notifications.ts, Components/Notifications/* (NotificationBell, NotificationList, NotificationItem), Pages/Notifications/Index.vue e Pages/Settings/Notifications.vue. Testes em tests/Feature/NotificationCenterTest.php.
            Aplicações: sino no cabeçalho do app e do Superadmin com contador de novas, painel lateral encostado à direita, página completa com Todas, Não lidas e Arquivadas, preferências por tipo (no app e por e-mail), título da aba com o contador.
            O que conferir:
            - Cada pessoa só vê e só marca os próprios avisos (ids de outra pessoa ignorados); avisos da plataforma só para Superadmins com o módulo; nada de dados de uma conta no sino de outra.
            - Quem age não recebe aviso da própria ação; remetente que também assina só recebe "Chegou a sua vez" quando outra pessoa assinou antes; avisos "uma vez" (limites do mês, cobrança, falha de envio, prazo) não se repetem em reentregas, varreduras ou conclusões repetidas.
            - Informativos (silent) entram vistos e lidos; obrigatórios (locked) não desligam; e-mail do remetente desligado não sai, os do destinatário sempre saem; nenhum aviso novo pelo celular (WhatsApp/SMS).
            - "Acessar como" só leitura: abrir o painel não zera o contador e as marcações e preferências são recusadas.
            - Falha ao gravar um aviso nunca derruba a assinatura, a conclusão, o envio, a cobrança ou o webhook; a prop compartilhada nunca derruba a página.
            - Texto sem HTML (o nome em negrito é feito no front), links relativos do app (exceto o mailto do Fale conosco), datas no fuso de exibição.
            TXT,
        ],
    ];

    public static function target(string $name): ?ReviewTarget
    {
        $t = self::TARGETS[$name] ?? null;
        if (! $t) {
            return null;
        }

        return new ReviewTarget(
            key: self::PREFIX.$name,
            name: $t['name'],
            kind: 'module',
            scope: 'módulo do app sem chave de funcionalidade (Superadmin › Revisões de IA › Outros módulos)',
            docPath: 'docs/modulos/'.$t['doc'].'.md',
            terms: $t['terms'],
            guidance: $t['guidance'],
        );
    }

    /** Lista para a aba Outros módulos de Revisões de IA. @return list<array{key: string, name: string, description: string}> */
    public static function list(): array
    {
        return collect(self::TARGETS)->map(fn ($t, $name) => ['key' => self::PREFIX.$name, 'name' => $t['name'], 'description' => $t['description']])->values()->all();
    }
}
