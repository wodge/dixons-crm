# Dixons CRM – production image.
# Based on the official Drupal image (Apache, PHP with gd/dom/mbstring,
# Composer included). Docroot /var/www/html -> /opt/drupal/web.
FROM drupal:11-apache

# Larger uploads for photos and documents; enough memory for PDFs.
COPY deploy/php.ini /usr/local/etc/php/conf.d/dixons.ini

WORKDIR /opt/drupal
RUN rm -rf /opt/drupal/*
COPY . /opt/drupal
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
 && cp deploy/settings.php web/sites/default/settings.php \
 && mkdir -p /opt/drupal/private web/sites/default/files \
 && chown -R www-data:www-data web/sites/default/files /opt/drupal/private
