<?php
/**
 * Plugin Name: StudioBaris
 * Description: Show the projects and customer reviews you post with the StudioBaris app on your own WordPress site, on any theme.
 * Version: 1.2.3
 * Author: StudioBaris
 * Author URI: https://studiobaris.nl
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: studiobaris
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) { exit; }

// Staat de voorganger SB Embed nog aan, dan doet deze plugin niets behalve een
// melding tonen: anders stonden projecten en reviews dubbel op de site. Zodra
// SB Embed uit staat, neemt includes/overstap.php de koppeling over.
if (defined('SB_EMBED_VERSION')) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        echo '<div class="notice notice-warning"><p>' . esc_html__('Two versions of the StudioBaris plugin are active. Deactivate one of them. Your projects stay on your site.', 'studiobaris') . '</p></div>';
    });
    return;
}

define('STUDIOBARIS_VERSION', '1.2.3');
define('STUDIOBARIS_HOOFDBESTAND', __FILE__);

require_once __DIR__ . '/includes/kern.php';
require_once __DIR__ . '/includes/overstap.php';
