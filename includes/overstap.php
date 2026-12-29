<?php
/**
 * Overstap van de eerdere plugin "SB Embed" naar deze plugin (sinds 1.2.3).
 *
 * SB Embed is de voorganger, buiten WordPress.org om verspreid, met andere namen
 * voor instellingen, shortcodes en blokken. Staat er nog een koppeling van die
 * plugin op de site, dan nemen we die een keer over: instellingen, projectpagina's
 * en de shortcodes en blokken op pagina's. Er wordt niets toegevoegd aan de site.
 */

if (!defined('ABSPATH')) { exit; }

/** Oude shortcodes en blokken in een tekst omzetten naar de nieuwe namen. */
function studiobaris_overstap_tekst($tekst) {
    if (!is_string($tekst) || strpos($tekst, 'sb-') === false) return $tekst;
    $tekst = preg_replace('#\[(/?)sb-(projecten|reviews)(?=[\s\]])#', '[$1studiobaris-$2', $tekst);
    return preg_replace('#wp:sb-embed/(projecten|reviews)(?=[\s/])#', 'wp:studiobaris/$1', $tekst);
}

function studiobaris_overstap() {
    if (get_option('studiobaris_overstap')) return;
    if (get_option('sb_embed_license', false) === false || get_option('studiobaris_license')) {
        update_option('studiobaris_overstap', 'niet-nodig');
        return;
    }
    global $wpdb;
    $GLOBALS['studiobaris_overstap_bezig'] = true;

    // 1. Shortcodes en blokken op pagina's, in sjablonen en in Elementor.
    $zoek = array();
    foreach (array('[sb-projecten', '[sb-reviews', 'wp:sb-embed/') as $s) $zoek[] = '%' . $wpdb->esc_like($s) . '%';
    $berichten = $wpdb->get_results($wpdb->prepare(
        "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)",
        $zoek[0], $zoek[1], $zoek[2]
    ));
    foreach ($berichten as $b) {
        $nieuw = studiobaris_overstap_tekst($b->post_content);
        if ($nieuw === $b->post_content) continue;
        $wpdb->update($wpdb->posts, array('post_content' => $nieuw), array('ID' => (int) $b->ID));
        clean_post_cache((int) $b->ID);
    }
    $elementor = $wpdb->get_results($wpdb->prepare(
        "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s)",
        $zoek[0], $zoek[1]
    ));
    foreach ($elementor as $m) {
        $wpdb->update($wpdb->postmeta, array('meta_value' => studiobaris_overstap_tekst($m->meta_value)), array('meta_id' => (int) $m->meta_id));
        clean_post_cache((int) $m->post_id);
    }

    // 2. Widgets.
    foreach (array('widget_block', 'widget_text', 'widget_custom_html') as $optie) {
        $widgets = get_option($optie);
        if (!is_array($widgets)) continue;
        $nieuw = $widgets;
        array_walk_recursive($nieuw, function (&$waarde) { $waarde = studiobaris_overstap_tekst($waarde); });
        if ($nieuw !== $widgets) update_option($optie, $nieuw);
    }

    // 3. Kenmerken van projectpagina's en foto's: zelfde gegevens, nieuwe naam.
    foreach (array('project_id', 'ext_url', 'voor_url', 'na_url', 'meta_description', 'afdruk') as $veld) {
        $wpdb->update($wpdb->postmeta, array('meta_key' => '_studiobaris_' . $veld), array('meta_key' => '_sb_' . $veld));
    }

    // 4. Instellingen. De oude verdwijnen pas als de nieuwe er staan.
    $velden = array(
        'projectpaginas', 'vermelding', 'projecten_bestaand', 'projecten_naam', 'projecten_pagina', 'projecten_pagina_nieuw',
        'projecten_pagina_bouwer', 'reviews_pagina', 'reviews_pagina_nieuw', 'homepage_blok', 'homepage_toegevoegd',
        'reviews_op_projecten', 'last_sync', 'last_sync_count', 'slug', 'license',
    );
    foreach ($velden as $veld) {
        $waarde = get_option('sb_embed_' . $veld, null);
        if ($waarde === null) continue;
        if (is_array($waarde)) {
            array_walk_recursive($waarde, function (&$w) { $w = studiobaris_overstap_tekst($w); });
        }
        update_option('studiobaris_' . $veld, $waarde);
    }
    update_option('studiobaris_overstap', gmdate('Y-m-d H:i:s'));
    foreach ($velden as $veld) delete_option('sb_embed_' . $veld);

    wp_clear_scheduled_hook('sb_embed_sync_cron');
    wp_clear_scheduled_hook('sb_embed_privacy_ververs');
    wp_cache_flush();
    unset($GLOBALS['studiobaris_overstap_bezig']);
}
add_action('init', 'studiobaris_overstap', 0);
