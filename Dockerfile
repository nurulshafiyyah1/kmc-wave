FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql

RUN echo 'upload_max_filesize = 10M' > /usr/local/etc/php/conf.d/zz-kmc-uploads.ini \
    && echo 'post_max_size = 12M' >> /usr/local/etc/php/conf.d/zz-kmc-uploads.ini

ENV TZ=Asia/Kuala_Lumpur

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
        msmtp \
        ca-certificates \
        cron \
        logrotate \
        tzdata \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        imagemagick \
        libmagickwand-dev \
        libheif-dev \
    && rm -rf /var/lib/apt/lists/* \
    && ln -snf "/usr/share/zoneinfo/${TZ}" /etc/localtime \
    && echo "${TZ}" > /etc/timezone \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd \
    && pecl install imagick \
    && docker-php-ext-enable imagick

COPY msmtprc /app/msmtprc.template
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY docker/zz-kmc-security.conf /etc/apache2/conf-available/zz-kmc-security.conf

RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && a2enmod headers \
    && a2enconf zz-kmc-security

COPY esign-reminder.cron /etc/cron.d/esign-reminder
RUN chmod 644 /etc/cron.d/esign-reminder

COPY maintenance.cron /etc/cron.d/maintenance
RUN chmod 644 /etc/cron.d/maintenance

COPY esign-reminder.logrotate /etc/logrotate.d/esign-reminder

COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads/profile_pictures \
    && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
