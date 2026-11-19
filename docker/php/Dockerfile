FROM php:8.5-cli

RUN curl -fsSL https://pecl.php.net/get/redis-6.3.0.tgz -o /tmp/redis.tgz \
    && echo "0d5141f634bd1db6c1ddcda053d25ecf2c4fc1c395430d534fd3f8d51dd7f0b5  /tmp/redis.tgz" | sha256sum -c - \
    && mkdir /tmp/redis && tar -xzf /tmp/redis.tgz -C /tmp/redis --strip-components=1 \
    && docker-php-ext-install -j2 /tmp/redis \
    && rm -rf /tmp/redis /tmp/redis.tgz

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev \
        libpq-dev libsqlite3-dev libonig-dev qpdf ghostscript \
        # OCR local da autenticação por documento pessoal (as fotos não saem do servidor)
        tesseract-ocr tesseract-ocr-por \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"2" pdo_pgsql pdo_mysql pdo_sqlite zip gd intl bcmath exif pcntl mbstring \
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
