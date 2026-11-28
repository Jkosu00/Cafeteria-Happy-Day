FROM node:24-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

FROM alpine:3.23
RUN apk add --no-cache ca-certificates tzdata unzip postgresql17-client \
    php84 php84-bcmath php84-ctype php84-curl php84-dom php84-fileinfo php84-gd php84-iconv \
    php84-intl php84-mbstring php84-opcache php84-openssl php84-pdo_pgsql php84-phar php84-session \
    php84-simplexml php84-tokenizer php84-xml php84-xmlreader php84-xmlwriter php84-zip \
    && ln -s /usr/bin/php84 /usr/local/bin/php
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && composer install --no-interaction --prefer-dist --optimize-autoloader
COPY --from=frontend /app/public/build /app/public/build
EXPOSE 8000
CMD ["php", "-d", "opcache.enable_cli=1", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]

