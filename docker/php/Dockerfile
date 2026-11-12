FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev \
        libsqlite3-dev libonig-dev qpdf ghostscript \
        # OCR local da autenticação por documento pessoal (as fotos não saem do servidor)
        tesseract-ocr tesseract-ocr-por \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pdo_sqlite zip gd intl bcmath exif pcntl mbstring opcache \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

# Claude Code CLI: conexão da integração Anthropic pela assinatura Claude (token de `claude setup-token`).
# Instalador oficial; o link em /usr/local/bin deixa o `claude` no PATH de qualquer usuário. Sem auto-update:
# a versão muda ao recriar a imagem.
ENV DISABLE_AUTOUPDATER=1
RUN apt-get update && apt-get install -y --no-install-recommends curl ca-certificates \
    && curl -fsSL https://claude.ai/install.sh | bash -s stable \
    && ln -sf "$(readlink -f /root/.local/bin/claude)" /usr/local/bin/claude \
    && claude --version \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-odsign.ini

WORKDIR /var/www/html
