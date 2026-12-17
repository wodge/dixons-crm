<?php

/**
 * @file
 * Production settings for crm.dixonsfuneral.com.
 *
 * Everything secret comes from the environment (.env on the server, which is
 * never committed). Copied over web/sites/default/settings.php in the image.
 */

$databases['default']['default'] = [
  'database' => getenv('DB_NAME'),
  'username' => getenv('DB_USER'),
  'password' => getenv('DB_PASSWORD'),
  'host' => getenv('DB_HOST') ?: 'db',
  'port' => '3306',
  'driver' => 'mysql',
  'prefix' => '',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];

$settings['hash_salt'] = getenv('HASH_SALT');
$settings['config_sync_directory'] = '../config/sync';

// Uploads about families live outside the web root.
$settings['file_private_path'] = '/opt/drupal/private';

$settings['trusted_host_patterns'] = ['^crm\.dixonsfuneral\.com$'];

// Traefik sits in front and terminates HTTPS. Only Traefik can reach this
// container (no published ports), so trust whoever is connecting.
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = [$_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'];

$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['entity_update_batch_size'] = 50;
$settings['update_free_access'] = FALSE;
$config['system.logging']['error_level'] = 'hide';
