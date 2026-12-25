<?php

/*
 * Links curtos (docs/modulos/links-curtos.md): os finais que ninguém escolhe em ods.li/final e os endereços que não viram link curto. O domínio é
 * de todos os clientes: um final que parece de banco, de órgão público ou do próprio ODSign serve para golpe e prejudica quem usa o domínio.
 */
return [
    'reserved' => [
        // O final inteiro, com ou sem hífen: pastas de public/, endereços do app e palavras que passam confiança a quem recebe o link.
        'whole' => [
            'brand', 'build', 'email', 'emails', 'img', 'licenses', 'storage', 'marca', 'robots', 'favicon', 'sitemap', 'index', 'home', 'inicio',
            'api', 'app', 'apps', 'admin', 'superadmin', 'www', 'web', 'site', 'webhook', 'webhooks', 'oauth', 'status', 'ftp', 'smtp', 'dns',
            'logout', 'signin', 'signup', 'entrar', 'sair', 'acesso', 'acessar', 'cadastro', 'recadastro', 'recadastramento', 'atualizar', 'atualizacao',
            'conta', 'contas', 'minhaconta', 'perfil', 'codigo', 'token', 'verificar', 'verificacao', 'validar', 'validacao', 'confirmar', 'confirmacao',
            'autenticar', 'autenticacao', 'desbloquear', 'desbloqueio', 'bloqueio', 'recuperar', 'redefinir', 'seguranca', 'suporte', 'ajuda', 'sac',
            'atendimento', 'contato', 'fale', 'faleconosco', 'denuncia', 'denunciar', 'ouvidoria',
            'assinar', 'assinatura', 'assinaturas', 'assine', 'documento', 'documentos', 'contrato', 'contratos', 'envelope', 'envelopes', 'comprovante',
            'certificado', 'certificadodigital', 'icp', 'icpbrasil', 'validador', 'termos', 'privacidade', 'planos', 'precos', 'indicacao', 'parceiro', 'parceiros',
            'pagamento', 'pagamentos', 'pagar', 'fatura', 'faturas', 'boleto', 'boletos', 'cobranca', 'cobrancas', 'pix', 'cartao', 'credito', 'debito',
            'reembolso', 'estorno', 'resgate', 'intimacao', 'processo', 'multa', 'multas', 'divida', 'dividas', 'imposto', 'impostos', 'cpf', 'cnpj', 'rg', 'cnh',
            'banco', 'safra', 'receita', 'policia', 'cartorio', 'ministerio', 'governo', 'justica', 'tribunal',
        ],

        // Também uma palavra do final, entre hifens ("trocar-senha", "fatura-itau"): o que os golpes mais usam e que, dentro de outra palavra, é
        // comum (amazonas, internet).
        'words' => [
            'senha', 'senhas', 'password', 'login', 'logon', 'bb', 'caixa', 'cef', 'itau', 'itaucard', 'inter', 'c6', 'btg', 'cielo', 'digio', 'iti', 'visa', 'amex',
            'spc', 'bacen', 'gov', 'rfb', 'ecac', 'inss', 'fgts', 'detran', 'sus', 'tse', 'stf', 'stj', 'tjsp', 'pje', 'pf', 'prf', 'correios', 'anatel', 'procon',
            'prefeitura', 'serpro', 'gmail', 'apple', 'itunes', 'outlook', 'hotmail', 'tiktok', 'amazon', 'americanas', 'ifood', 'uber', 'spotify', 'asaas',
        ],

        // Em qualquer parte do final ("nubankfatura"): nomes que não aparecem dentro de outra palavra.
        'anywhere' => [
            'bancodobrasil', 'bancobrasil', 'bradesco', 'santander', 'nubank', 'bancointer', 'c6bank', 'btgpactual', 'bancosafra', 'sicoob', 'sicredi', 'banrisul',
            'picpay', 'mercadopago', 'pagbank', 'pagseguro', 'infinitepay', 'getnet', 'paypal', 'bancopan', 'daycoval', 'bancooriginal', 'willbank', 'mastercard',
            'serasa', 'bancocentral', 'registrato', 'govbr', 'receitafederal', 'meuinss', 'caixatem', 'bolsafamilia', 'senatran', 'meusus', 'conectesus',
            'policiafederal', 'simplesnacional', 'whatsapp', 'google', 'icloud', 'microsoft', 'facebook', 'instagram', 'telegram', 'netflix', 'mercadolivre',
            'shopee', 'magalu', 'docusign', 'clicksign', 'zapsign', 'd4sign', 'hostinger',
        ],

        // Os nomes da casa, em qualquer parte: só a conta da operação os usa (Account::operatorAccount).
        'house' => ['odsign', 'orvya'],
    ],

    // Outros encurtadores: um link curto que leva a outro esconde o destino de quem o abre e da conferência.
    'shorteners' => [
        'bit.ly', 'bitly.com', 'tinyurl.com', 'tiny.cc', 't.co', 'goo.gl', 'ow.ly', 'is.gd', 'v.gd', 'buff.ly', 'cutt.ly', 'rebrand.ly', 'rb.gy', 'shorturl.at',
        'short.io', 'shorte.st', 'adf.ly', 'bl.ink', 't.ly', 'tny.im', 'x.gd', 's.id', 'dub.sh', 'dub.co', 'lnk.to', 'lnkd.in', 'encurtador.com.br', 'encurta.net',
        'abre.ai', 'l1nk.dev', 'l1nq.com', 'lnkd.dev', 'urlzs.com', 'shre.ink', 'migre.me', 'kutt.it', 'qr.ae', 'trib.al', 'soo.gd', 'clck.ru', 'u.to',
    ],

    // Finais de domínio que só existem dentro de uma rede.
    'internal' => ['local', 'localhost', 'internal', 'intranet', 'lan', 'home', 'corp', 'private', 'test', 'example', 'invalid', 'onion', 'arpa'],
];
