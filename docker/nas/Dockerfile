FROM php:8.3-fpm-bookworm

ARG APP_UID=1026
ARG APP_GID=100
ARG NVM_VERSION=v0.41.0

ENV NVM_DIR=/usr/local/nvm

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        default-mysql-client \
        git \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        openssh-client \
        unzip \
        xz-utils \
        zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        sockets \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN mkdir -p "${NVM_DIR}" \
    && curl -fsSL "https://raw.githubusercontent.com/nvm-sh/nvm/${NVM_VERSION}/install.sh" | PROFILE=/dev/null bash \
    && bash -c 'source "${NVM_DIR}/nvm.sh" \
        && nvm install 20 \
        && nvm install 22 \
        && nvm install 24 \
        && nvm alias default 22 \
        && nvm use default \
        && nvm cache clear \
        && DEFAULT_BIN_DIR="$(dirname "$(nvm which default)")" \
        && ln -sf "${DEFAULT_BIN_DIR}/node" /usr/local/bin/node \
        && ln -sf "${DEFAULT_BIN_DIR}/npm" /usr/local/bin/npm \
        && ln -sf "${DEFAULT_BIN_DIR}/npx" /usr/local/bin/npx \
        && ln -sf "${DEFAULT_BIN_DIR}/corepack" /usr/local/bin/corepack' \
    && printf 'export NVM_DIR="%s"\n[ -s "$NVM_DIR/nvm.sh" ] && . "$NVM_DIR/nvm.sh"\n' "${NVM_DIR}" > /etc/profile.d/nvm.sh \
    && if ! getent group "${APP_GID}" >/dev/null; then groupadd -g "${APP_GID}" appgroup; fi \
    && APP_GROUP="$(getent group "${APP_GID}" | cut -d: -f1)" \
    && usermod -u "${APP_UID}" -g "${APP_GID}" -d /var/www -s /bin/bash www-data \
    && sed -i "s/^group = .*/group = ${APP_GROUP}/" /usr/local/etc/php-fpm.d/www.conf \
    && mkdir -p /var/www/.composer /var/www/.npm /var/www/.ssh /var/www/html \
    && printf 'export NVM_DIR="%s"\n[ -s "$NVM_DIR/nvm.sh" ] && . "$NVM_DIR/nvm.sh"\n' "${NVM_DIR}" > /var/www/.bashrc \
    && git config --system --add safe.directory /var/www/html \
    && git config --system core.fileMode false \
    && chown -R "${APP_UID}:${APP_GID}" /var/www "${NVM_DIR}"

COPY docker/nas/php/php.ini /usr/local/etc/php/conf.d/99-nas.ini
COPY docker/nas/php/zz-nas-pool.conf /usr/local/etc/php-fpm.d/zz-nas-pool.conf

WORKDIR /var/www/html
