# Build of the OSS Scanner (https://github.com/anthropics/oss-scanner), with the repository root as context.
# It mirrors the PHP 8.5 jobs of .github/workflows/ci.yml: `composer install` at the root and in each extra package,
# PHPUnit installed by `simple-phpunit install` for the core, and PHPUnit 11.3 for the extra packages.
# The extra packages load twig/twig from the repository root, so their tests run against the scanned code, through
# /opt/twig: a link to the root itself would make PHPUnit walk the extras' vendor directories in a loop.
# The scan runs without network access: every dependency is installed here.
FROM php:8.5-cli-trixie

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    SYMFONY_PHPUNIT_DISABLE_RESULT_CACHE=1 \
    LANG=en_US.UTF-8

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions intl xsl zip \
    && echo memory_limit=-1 > /usr/local/etc/php/conf.d/zz-ci.ini

ADD --chmod=755 https://phar.phpunit.de/phpunit-11.3.phar /usr/local/bin/phpunit

COPY . /src
WORKDIR /src

RUN composer install --no-progress \
    && vendor/bin/simple-phpunit install

RUN version="$(php -r 'require "vendor/autoload.php"; echo Twig\Environment::MAJOR_VERSION;').x-dev" \
    && mkdir /opt/twig && ln -s /src/composer.json /src/src /opt/twig/ \
    && composer --working-dir=extra/twig-extra-bundle require --no-update 'symfony/translation-contracts:^1.1|^2.0' \
    && for p in extra/*/; do \
        composer --working-dir="$p" config repositories.twig \
            '{"type": "path", "url": "/opt/twig", "options": {"versions": {"twig/twig": "'"$version"'"}}}' \
        && composer --working-dir="$p" install --no-progress || exit 1; \
    done

RUN vendor/bin/simple-phpunit --exclude-group not-root || echo "WARNING: PHPUnit reported failures in the core"; \
    for p in extra/*/; do \
        (cd "$p" && phpunit) || echo "WARNING: PHPUnit reported failures in $p"; \
    done
