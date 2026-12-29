<?php
/**
 * Opruimen bij verwijderen (niet bij uitschakelen).
 *
 * Besluit StudioBaris (10 dec 2026): wordt de plugin verwijderd, dan gaat alles
 * weg wat de plugin op de site zette. De gegevens bij StudioBaris zelf blijven
 * bestaan tot het account wordt verwijderd.
 *
 * Weg: de projectberichten uit de app, hun foto-koppelingen, de pagina's die de
 * plugin zelf maakte, de blokken die hij op bestaande pagina's en de homepage
 * zette, en al zijn instellingen en tijdelijke gegevens.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

/** Haalt de blokken met onze shortcodes uit een stuk pagina-inhoud. */
function studiobaris_uninstall_strip($inhoud) {
    // Shortcode-blokken van de blokeditor.
    $inhoud = preg_replace('#\s*<!-- wp:shortcode -->\s*\[studiobaris-(projecten|reviews)[^\]]*\]\s*<!-- /wp:shortcode -->#', '', $inhoud);
    // Blokken van de blokeditor zelf (studiobaris/projecten, studiobaris/reviews).
    $inhoud = preg_replace('#\s*<!-- wp:studiobaris/[a-z-]+ [^>]*/-->#', '', $inhoud);
    $inhoud = preg_replace('#\s*<!-- wp:studiobaris/[a-z-]+ /-->#', '', $inhoud);
    // Losse shortcodes in de klassieke editor.
    $inhoud = preg_replace('#\[studiobaris-(projecten|reviews)[^\]]*\]#', '', $inhoud);
    return rtrim($inhoud);
}

function studiobaris_uninstall() {
    global $wpdb;

    // 0. StudioBaris laten weten dat deze site niet meer gekoppeld is (Sinds 1.2.0),
    //    zodat de app "Nog niet gekoppeld" toont. Kort, en verwijderen gaat altijd door.
    $studiobaris_slug    = (string) get_option('studiobaris_slug', '');
    $studiobaris_licentie = (string) get_option('studiobaris_license', '');
    if ($studiobaris_slug !== '' && $studiobaris_licentie !== '') {
        $studiobaris_server = defined('STUDIOBARIS_SERVER') ? STUDIOBARIS_SERVER : 'https://app.studiobaris.nl';
        $studiobaris_domein = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        wp_remote_post(add_query_arg(array('slug' => rawurlencode($studiobaris_slug), 'domain' => rawurlencode($studiobaris_domein)), rtrim($studiobaris_server, '/') . '/api/plugin/ontkoppel'), array(
            'timeout' => 5,
            'headers' => array('X-SB-License' => $studiobaris_licentie),
        ));
    }

    // 1. Projectberichten uit de app en hun foto-koppelingen. Rechtstreeks uit de
    // database: bij verwijderen is het berichttype "project" vaak niet meer
    // geregistreerd, en dan slaat get_posts() ze over.
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s)",
        '_studiobaris_project_id', '_studiobaris_ext_url'
    ));
    foreach ($ids as $pid) {
        // Foto's: alleen de koppeling; het bestand staat bij StudioBaris, niet op de site.
        wp_delete_post((int) $pid, true);
    }

    // 2. Wat de plugin op de homepage zette.
    $home = get_option('studiobaris_homepage_toegevoegd');
    if (is_array($home) && !empty($home['id']) && isset($home['blok'])) {
        $post = get_post((int) $home['id']);
        if ($post && strpos($post->post_content, $home['blok']) !== false) {
            wp_update_post(wp_slash(array('ID' => $post->ID, 'post_content' => str_replace($home['blok'], '', $post->post_content))));
        }
    }

    // 3. Pagina's: zelf gemaakt = weg; bestaande pagina = alleen onze blokken eruit.
    foreach (array('studiobaris_projecten_pagina', 'studiobaris_reviews_pagina') as $optie) {
        $pid = (int) get_option($optie);
        if (!$pid) continue;
        if (get_option($optie . '_nieuw')) {
            wp_delete_post($pid, true);
            continue;
        }
        $post = get_post($pid);
        if ($post) {
            $schoon = studiobaris_uninstall_strip($post->post_content);
            if ($schoon !== $post->post_content) {
                wp_update_post(wp_slash(array('ID' => $pid, 'post_content' => $schoon)));
            }
        }
    }

    // 4. Overige pagina's met onze shortcodes of blokken.
    $paginas = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('page', 'post') AND (post_content LIKE %s OR post_content LIKE %s)",
        '%' . $wpdb->esc_like('[studiobaris-') . '%',
        '%' . $wpdb->esc_like('wp:studiobaris/') . '%'
    ));
    foreach ($paginas as $pid) {
        $post = get_post((int) $pid);
        if (!$post) continue;
        $schoon = studiobaris_uninstall_strip($post->post_content);
        if ($schoon !== $post->post_content) {
            wp_update_post(wp_slash(array('ID' => $post->ID, 'post_content' => $schoon)));
        }
    }

    // 5. Instellingen, tijdelijke gegevens en de geplande taak.
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('studiobaris_') . '%',
        $wpdb->esc_like('_transient_studiobaris_') . '%',
        $wpdb->esc_like('_transient_timeout_studiobaris_') . '%'
    ));
    wp_clear_scheduled_hook('studiobaris_sync_cron');
    flush_rewrite_rules(false);

    // Sinds 1.2.1: wie de beveiligingsmelding wegklikte (per gebruiker).
    delete_metadata('user', 0, 'studiobaris_aios_weg', '', true);
    // Sinds 1.2.4: wie de reviewvraag wegklikte (per gebruiker).
    delete_metadata('user', 0, 'studiobaris_reviewvraag_weg', '', true);
}
studiobaris_uninstall();
