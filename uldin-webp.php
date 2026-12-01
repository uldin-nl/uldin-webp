<?php

/**
 * Plugin Name:       Uldin WebP
 * Description:       Zet geüploade PNG-afbeeldingen automatisch om naar WebP. Bestaande afbeeldingen omzetten kan met `wp uldin-webp convert`.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Uldin
 * Author URI:        https://uldin.nl
 * License:           MIT
 * Text Domain:       uldin-webp
 */

declare(strict_types=1);

namespace Uldin\WebP;

if (! defined('ABSPATH')) {
    exit;
}

const VERSION = '1.0.0';

require_once __DIR__ . '/src/Converter.php';
require_once __DIR__ . '/src/Uploads.php';
require_once __DIR__ . '/src/Library.php';

add_action('plugins_loaded', static function (): void {
    $converter = new Converter();

    (new Uploads($converter))->register();

    if (defined('WP_CLI') && WP_CLI) {
        require_once __DIR__ . '/src/Cli.php';

        \WP_CLI::add_command('uldin-webp', new Cli(new Library($converter)));
    }
});
