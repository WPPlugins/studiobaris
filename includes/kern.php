<?php
/**
 * StudioBaris: alle code van de plugin. Geladen vanuit het hoofdbestand.
 */

if (!defined('ABSPATH')) { exit; }

define('STUDIOBARIS_CACHE_TTL', 5 * MINUTE_IN_SECONDS);
// Bij een storing aan onze kant: hoe lang de site de fout onthoudt, en hoe lang
// hij maximaal op StudioBaris wacht. Zo wordt een klantsite nooit traag als
// app.studiobaris.nl even niet bereikbaar is (sinds 1.1.19).
define('STUDIOBARIS_FOUT_TTL', 5 * MINUTE_IN_SECONDS);
define('STUDIOBARIS_TIMEOUT', 3);
// Het adres van de StudioBaris-server. Normaal app.studiobaris.nl. Voor een
// testsite kan wp-config.php het overschrijven (sinds 1.1.19), bijvoorbeeld:
//   define('STUDIOBARIS_SERVER', 'https://studiobaris-git-test-gerritbaris-9432s-projects.vercel.app');
// Dan praat de site met de testomgeving en de testdatabase.
if (!defined('STUDIOBARIS_SERVER')) define('STUDIOBARIS_SERVER', 'https://app.studiobaris.nl');
define('STUDIOBARIS_API_BASE', rtrim(STUDIOBARIS_SERVER, '/') . '/api/v1/embed/');

/**
 * LiteSpeed Cache (en compatibele full-page caches): beperk de cache van pagina's
 * met StudioBaris-inhoud tot 5 minuten. Zo verschijnen nieuwe projecten/reviews vanzelf
 * snel voor uitgelogde bezoekers, zonder handmatig de cache te legen. Doet niets als
 * er geen LiteSpeed actief is.
 */
function studiobaris_ls_ttl() {
    // This action belongs to LiteSpeed Cache; we only call it.
    do_action('litespeed_control_set_ttl', 300);
    if (method_exists('LiteSpeed\\API', 'set_ttl')) {
        \LiteSpeed\API::set_ttl(300);
    }
}

/* ------------------------------------------------------------------
 * Settings (Instellingen → StudioBaris)
 * ------------------------------------------------------------------ */

// Sinds 1.2.0: link "Settings" bij de plugin in de pluginlijst.
add_filter('plugin_action_links_' . plugin_basename(STUDIOBARIS_HOOFDBESTAND), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=studiobaris')) . '">' . esc_html__('Settings', 'studiobaris') . '</a>');
    return $links;
});

// Sinds 1.2.0: na activeren één melding met de volgende stap, tot de site gekoppeld is.
register_activation_hook(STUDIOBARIS_HOOFDBESTAND, function () {
    if (!get_option('studiobaris_license')) set_transient('studiobaris_net_actief', 1, DAY_IN_SECONDS);
});
add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || !get_transient('studiobaris_net_actief')) return;
    $scherm = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($scherm && $scherm->id === 'settings_page_studiobaris') { delete_transient('studiobaris_net_actief'); return; }
    if (get_option('studiobaris_license')) { delete_transient('studiobaris_net_actief'); return; }
    echo '<div class="notice notice-info is-dismissible studiobaris-net-actief"><p><strong>StudioBaris:</strong> '
        . esc_html__('Connect this site to StudioBaris to show your projects and reviews.', 'studiobaris')
        . ' <a class="button button-primary" style="margin-left:6px" href="' . esc_url(admin_url('options-general.php?page=studiobaris')) . '">' . esc_html__('Connect to StudioBaris', 'studiobaris') . '</a></p></div>';
    // Wegklikken onthouden: het kruisje stuurt een seintje, daarna komt de melding niet terug.
    wp_register_script('studiobaris-melding', false, array(), STUDIOBARIS_VERSION, true);
    wp_enqueue_script('studiobaris-melding');
    wp_add_inline_script('studiobaris-melding', 'document.addEventListener("click",function(e){if(e.target&&e.target.closest(".studiobaris-net-actief .notice-dismiss")){var d=new FormData();d.append("action","studiobaris_verberg_melding");d.append("_wpnonce",' . wp_json_encode(wp_create_nonce('studiobaris_verberg_melding')) . ');fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",body:d,credentials:"same-origin"});}});');
});
add_action('wp_ajax_studiobaris_verberg_melding', function () {
    check_ajax_referer('studiobaris_verberg_melding');
    if (current_user_can('manage_options')) delete_transient('studiobaris_net_actief');
    wp_send_json_success();
});

add_action('admin_menu', function () {
    add_options_page('StudioBaris', 'StudioBaris', 'manage_options', 'studiobaris', 'studiobaris_settings_page');
});

add_action('admin_init', function () {
    register_setting('studiobaris', 'studiobaris_slug',    ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('studiobaris', 'studiobaris_license', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('studiobaris', 'studiobaris_projecten_bestaand', ['sanitize_callback' => 'absint']);
    register_setting('studiobaris', 'studiobaris_projecten_naam', ['sanitize_callback' => 'sanitize_text_field']);
    // Sinds 1.1.18: projectpagina's aan of uit. Standaard aan; uit voor sites
    // die alleen de shortcodes willen (zoals een testpagina op studiobaris.nl).
    // Sinds 15 dec 2026: een kleine "via StudioBaris"-regel onderaan de site. Staat
    // standaard uit; alleen de eigenaar van de site kan hem aanzetten
    // (WordPress.org-richtlijn 10).
    register_setting('studiobaris', 'studiobaris_vermelding', [
        'default'           => '0',
        'sanitize_callback' => function ($v) { return $v === '1' ? '1' : '0'; },
    ]);
    register_setting('studiobaris', 'studiobaris_projectpaginas', [
        'default'           => '1',
        'sanitize_callback' => function ($v) { return $v === '1' ? '1' : '0'; },
    ]);
});

/**
 * Voorgestelde tekst voor de privacyverklaring van de site (sinds 1.2.0).
 * WordPress toont hem onder Instellingen > Privacy > Handleiding.
 */
add_action('admin_init', function () {
    if (!function_exists('wp_add_privacy_policy_content')) return;
    $tekst = '<p>' . esc_html__('This site shows projects and customer reviews through StudioBaris (studiobaris.nl). Visitors load the photos directly from the StudioBaris storage (Supabase, Frankfurt, Germany), which processes their IP address.', 'studiobaris') . '</p>'
        . '<p>' . esc_html__('Customers who write a review do so on a StudioBaris page. Their first name, rating and text are shown on this site. StudioBaris processes this data on behalf of this business.', 'studiobaris') . '</p>';
    wp_add_privacy_policy_content('StudioBaris', wp_kses_post($tekst));
});

// QR-code (data-URI) naar de StudioBaris-app. Statisch en zonder externe
// request, zodat 'ie overal werkt (ook offline in wp-admin).
// Taal van de site als code van 2 letters voor de juridische pagina's (nl, en, de, fr, es).
function studiobaris_taal_kort() {
    $taal = strtolower(substr((string) get_locale(), 0, 2));
    return in_array($taal, array('nl', 'en', 'de', 'fr', 'es'), true) ? $taal : 'en';
}

function studiobaris_app_qr() {
    return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyNDAiIGhlaWdodD0iMjQwIiB2aWV3Qm94PSIwIDAgMjkgMjkiIHNoYXBlLXJlbmRlcmluZz0iY3Jpc3BFZGdlcyI+PHBhdGggZmlsbD0iI2ZmZmZmZiIgZD0iTTAgMGgyOXYyOUgweiIvPjxwYXRoIHN0cm9rZT0iIzFBMkU0MCIgZD0iTTIgMi41aDdtMSAwaDJtMSAwaDFtMiAwaDFtMyAwaDdNMiAzLjVoMW01IDBoMW0xIDBoMW03IDBoMW0xIDBoMW01IDBoMU0yIDQuNWgxbTEgMGgzbTEgMGgxbTEgMGgxbTEgMGgybTEgMGg0bTEgMGgxbTEgMGgzbTEgMGgxTTIgNS41aDFtMSAwaDNtMSAwaDFtMyAwaDFtMiAwaDFtMSAwaDJtMSAwaDFtMSAwaDNtMSAwaDFNMiA2LjVoMW0xIDBoM20xIDBoMW0xIDBoM20zIDBoMW0xIDBoMW0xIDBoMW0xIDBoM20xIDBoMU0yIDcuNWgxbTUgMGgxbTIgMGgxbTEgMGgxbTEgMGgxbTIgMGgxbTEgMGgxbTUgMGgxTTIgOC41aDdtMSAwaDFtMSAwaDFtMSAwaDFtMSAwaDFtMSAwaDFtMSAwaDdNMTQgOS41aDNtMSAwaDFNMiAxMC41aDFtMiAwaDZtMiAwaDFtMiAwaDRtMiAwaDFtMSAwaDNNMyAxMS41aDFtMiAwaDJtMyAwaDFtMSAwaDFtMiAwaDJtMSAwaDFtMSAwaDVNMyAxMi41aDZtMSAwaDNtMyAwaDhtMiAwaDFNNSAxMy41aDNtMyAwaDNtMiAwaDFtMiAwaDJtMiAwaDRNMyAxNC41aDFtNCAwaDNtMyAwaDFtMiAwaDFtMiAwaDJtNCAwaDFNMiAxNS41aDFtMSAwaDFtMSAwaDJtMiAwaDJtMiAwaDJtMSAwaDNtMiAwaDFtMiAwaDFNMiAxNi41aDVtMSAwaDFtMiAwaDFtMiAwaDFtMiAwaDJtMSAwaDFtMSAwaDVNMiAxNy41aDFtMSAwaDFtNCAwaDNtNCAwaDFtMyAwaDJtMSAwaDJtMSAwaDFNMiAxOC41aDFtMSAwaDFtMiAwaDRtMyAwaDJtMSAwaDZtMSAwaDJNMTAgMTkuNWgxbTEgMGgxbTIgMGgxbTEgMGgybTMgMGgxbTEgMGgyTTIgMjAuNWg3bTEgMGgxbTIgMGg0bTEgMGgxbTEgMGgxbTEgMGgxbTMgMGgxTTIgMjEuNWgxbTUgMGgxbTEgMGgxbTEgMGgybTEgMGgxbTEgMGgybTMgMGgxTTIgMjIuNWgxbTEgMGgzbTEgMGgxbTEgMGgxbTIgMGgybTEgMGg3TTIgMjMuNWgxbTEgMGgzbTEgMGgxbTEgMGgxbTEgMGgybTMgMGgxbTIgMGgxbTQgMGgyTTIgMjQuNWgxbTEgMGgzbTEgMGgxbTMgMGg2bTEgMGgxbTIgMGg1TTIgMjUuNWgxbTUgMGgxbTMgMGgxbTMgMGgybTMgMGgybTEgMGgzTTIgMjYuNWg3bTEgMGgybTIgMGgxbTEgMGgxbTEgMGgybTMgMGgxbTIgMGgxIi8+PC9zdmc+Cg==';
}

function studiobaris_settings_page() {
    $domain = studiobaris_current_domain();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('StudioBaris settings', 'studiobaris'); ?></h1>
        <?php if (isset($_GET['studiobaris_welkom']) && get_option('studiobaris_license')) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-success"><p><strong><?php esc_html_e('Your account has been created and this site is connected.', 'studiobaris'); ?></strong> <?php esc_html_e('Check your email for the link to the app.', 'studiobaris'); ?></p></div>
        <?php endif; ?>
        <?php if (STUDIOBARIS_SERVER !== 'https://app.studiobaris.nl'): ?>
            <div class="notice notice-warning"><p><strong><?php esc_html_e('Test server:', 'studiobaris'); ?></strong> <?php
                /* translators: %s: server address */
                echo esc_html(sprintf(__('this site talks to %s instead of app.studiobaris.nl (set in wp-config.php).', 'studiobaris'), STUDIOBARIS_SERVER)); ?></p></div>
        <?php endif; ?>
        <p><?php echo wp_kses_post(__('Connect your WordPress site to StudioBaris. Your projects and reviews from the app then appear on your site, on a projects page and with the <code>[studiobaris-projecten]</code> and <code>[studiobaris-reviews]</code> shortcodes.', 'studiobaris')); ?></p>
        <?php
        // Sinds 1.2.0: wie nog niet gekoppeld is, ziet eerst "account maken";
        // de app, de instellingen en de status komen pas na het koppelen.
        $studiobaris_gekoppeld = (bool) get_option('studiobaris_license');
        if (!$studiobaris_gekoppeld) :
            $studiobaris_waarden = get_transient('studiobaris_aanmeld_waarden');
            if (!is_array($studiobaris_waarden)) $studiobaris_waarden = array();
            delete_transient('studiobaris_aanmeld_waarden');
        ?>
        <div style="background:#fff;border:2px solid #1A2B3D;border-radius:10px;padding:16px 20px;margin:14px 0 22px;max-width:780px">
            <h2 style="margin:0 0 6px"><?php esc_html_e('No StudioBaris account yet?', 'studiobaris'); ?></h2>
            <p style="margin:0 0 10px"><?php esc_html_e('Create one in one click. This site is connected right away and your projects page is set up. Free: 3 projects and 3 reviews on your site. Want more? You activate a subscription in the app.', 'studiobaris'); ?></p>
            <?php
            $studiobaris_melding = get_transient('studiobaris_aanmeld_melding');
            if ($studiobaris_melding) {
                delete_transient('studiobaris_aanmeld_melding');
                echo '<div class="notice notice-error inline"><p>' . esc_html($studiobaris_melding) . '</p></div>';
            }
            $studiobaris_hulp = get_transient('studiobaris_aanmeld_hulp');
            if (is_array($studiobaris_hulp)) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html__('Not working? StudioBaris can help. We send your name, business name, email address, the address of this site and the reason the check failed, and we reply by email.', 'studiobaris') . '</p>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0 0 10px"><input type="hidden" name="action" value="studiobaris_hulp">';
                wp_nonce_field('studiobaris_hulp');
                echo '<button type="submit" class="button">' . esc_html__('Ask StudioBaris for help', 'studiobaris') . '</button></form></div>';
            }
            $studiobaris_hulp_ok = get_transient('studiobaris_hulp_verstuurd');
            if ($studiobaris_hulp_ok) {
                delete_transient('studiobaris_hulp_verstuurd');
                echo '<div class="notice notice-success inline"><p>' . esc_html(sprintf(
                    /* translators: %s: email address */
                    __('Thanks. StudioBaris has your request and will reply to %s.', 'studiobaris'), $studiobaris_hulp_ok)) . '</p></div>';
            }
            ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="studiobaris_aanmelden">
                <?php wp_nonce_field('studiobaris_aanmelden'); ?>
                <p><label><?php esc_html_e('Your first name', 'studiobaris'); ?><br><input type="text" name="studiobaris_voornaam" class="regular-text" required value="<?php echo esc_attr($studiobaris_waarden['voornaam'] ?? ''); ?>"></label></p>
                <p><label><?php esc_html_e('Your business name', 'studiobaris'); ?><br><input type="text" name="studiobaris_naam" class="regular-text" required value="<?php echo esc_attr($studiobaris_waarden['naam'] ?? get_bloginfo('name')); ?>"></label></p>
                <p><label><?php esc_html_e('Email address', 'studiobaris'); ?><br><input type="email" name="studiobaris_email" class="regular-text" required value="<?php echo esc_attr($studiobaris_waarden['email'] ?? get_option('admin_email')); ?>"></label></p>
                <?php studiobaris_paginakeuze_velden(); ?>
                <p><label><input type="checkbox" name="studiobaris_akkoord" value="1" required> <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: 1: terms URL, 2: data processing agreement URL, 3: privacy policy URL */
                            __('I agree to the <a href="%1$s" target="_blank" rel="noopener">terms of use</a> and the <a href="%2$s" target="_blank" rel="noopener">data processing agreement</a>, and to the <a href="%3$s" target="_blank" rel="noopener">privacy policy</a>.', 'studiobaris'),
                            'https://app.studiobaris.nl/gebruiksvoorwaarden?taal=' . studiobaris_taal_kort(),
                            'https://app.studiobaris.nl/verwerkersovereenkomst?taal=' . studiobaris_taal_kort(),
                            'https://app.studiobaris.nl/privacy?taal=' . studiobaris_taal_kort()
                        ),
                        array('a' => array('href' => true, 'target' => true, 'rel' => true))
                    ); ?></label></p>
                <p class="description"><?php
                    /* translators: %s: domain of this site */
                    echo esc_html(sprintf(__('We send your name, business name, email address and the address of this site (%s) to StudioBaris. StudioBaris then briefly checks with this site that the request really comes from here.', 'studiobaris'), studiobaris_current_domain())); ?></p>
                <?php submit_button(__('Create my StudioBaris account', 'studiobaris'), 'primary', 'submit', false); ?>
            </form>
        </div>

        <?php // Sinds 1.2.4: gratis hulp, zolang de site niet gekoppeld is. Gewone links: er gaat niets weg tot iemand klikt. ?>
        <div style="background:#F1F5F9;border:1px solid #dbe3ec;border-radius:10px;padding:14px 20px;margin:0 0 22px;max-width:780px;box-sizing:content-box">
            <h2 style="margin:0 0 4px"><?php esc_html_e('Stuck?', 'studiobaris'); ?></h2>
            <p style="margin:0 0 8px"><?php esc_html_e('We will connect your site for you, free of charge. Send us a message.', 'studiobaris'); ?></p>
            <?php // In het Engels mail voorop: in de VS gebruikt bijna niemand WhatsApp. ?>
            <?php if (strpos(get_user_locale(), 'en') === 0) : ?>
            <p style="margin:0"><a href="mailto:info@studiobaris.nl">info@studiobaris.nl</a> &nbsp;&middot;&nbsp; <a href="https://wa.me/31616732105" target="_blank" rel="noopener">WhatsApp</a></p>
            <?php else : ?>
            <p style="margin:0"><a href="https://wa.me/31616732105" target="_blank" rel="noopener">WhatsApp</a> &nbsp;&middot;&nbsp; <a href="mailto:info@studiobaris.nl">info@studiobaris.nl</a></p>
            <?php endif; ?>
        </div>

        <details style="max-width:780px;margin:0 0 22px">
            <summary style="cursor:pointer;font-weight:600"><?php esc_html_e('Already have an account? Connect with your slug and key', 'studiobaris'); ?></summary>
            <p><?php esc_html_e('For example after reinstalling the plugin, or when your account was made in the app. Log in to the app, open "Connect your website" and copy your slug and key from there.', 'studiobaris'); ?></p>
            <p><a href="<?php echo esc_url(STUDIOBARIS_SERVER . '/koppelen'); ?>" target="_blank" rel="noopener" class="button"><?php esc_html_e('Open "Connect your website" in the app', 'studiobaris'); ?></a></p>
            <form method="post" action="options.php">
                <?php settings_fields('studiobaris'); ?>
                <input type="hidden" name="studiobaris_projectpaginas" value="<?php echo esc_attr(get_option('studiobaris_projectpaginas', '1')); ?>">
                <input type="hidden" name="studiobaris_projecten_bestaand" value="<?php echo esc_attr((string) get_option('studiobaris_projecten_bestaand', 0)); ?>">
                <input type="hidden" name="studiobaris_projecten_naam" value="<?php echo esc_attr((string) get_option('studiobaris_projecten_naam', '')); ?>">
                <table class="form-table" role="presentation">
                    <?php studiobaris_sleutel_velden(); ?>
                </table>
                <?php submit_button(__('Connect', 'studiobaris')); ?>
            </form>
        </details>
    </div>
        <?php return; endif; ?>

        <div style="background:#F1F5F9;border:1px solid #dbe3ec;border-radius:10px;padding:16px 20px;margin:14px 0 22px;max-width:780px;display:flex;gap:22px;align-items:center;flex-wrap:wrap">
            <img src="<?php echo esc_attr(studiobaris_app_qr()); ?>" alt="<?php esc_attr_e('QR code for the StudioBaris app', 'studiobaris'); ?>" width="150" height="150" style="flex:0 0 auto;border-radius:6px;background:#fff">
            <div style="flex:1 1 260px;min-width:240px">
                <h2 style="margin:0 0 6px"><?php esc_html_e('Put the StudioBaris app on your phone', 'studiobaris'); ?></h2>
                <p style="margin:0 0 8px"><?php esc_html_e('With the app you post your jobs and collect reviews right from the job site. They then appear on this website by themselves.', 'studiobaris'); ?></p>
                <p style="margin:0 0 8px"><strong><?php esc_html_e('Scan the QR code with your phone', 'studiobaris'); ?></strong>, <?php esc_html_e('log in, and choose "Add to Home Screen".', 'studiobaris'); ?></p>
                <p style="margin:0;color:#64748B;font-size:13px"><?php esc_html_e('iPhone: Share button, then "Add to Home Screen". Android: menu (three dots), then "Add to Home screen".', 'studiobaris'); ?></p>
                <p style="margin:10px 0 0"><a href="https://app.studiobaris.nl" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e('Open the app', 'studiobaris'); ?></a></p>
            </div>
        </div>

        <?php studiobaris_reviewvraag(); ?>

        <form method="post" action="options.php">
            <?php settings_fields('studiobaris'); ?>
            <table class="form-table" role="presentation">
                <?php studiobaris_sleutel_velden(); ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Project pages', 'studiobaris'); ?></th>
                    <td>
                        <input type="hidden" name="studiobaris_projectpaginas" value="0">
                        <label><input name="studiobaris_projectpaginas" type="checkbox" value="1" <?php checked(get_option('studiobaris_projectpaginas', '1'), '1'); ?>>
                        <?php esc_html_e('Turn every job from the app into its own project page', 'studiobaris'); ?></label>
                        <p class="description"><?php esc_html_e('Off = only show projects through the shortcodes. No project pages are created then.', 'studiobaris'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('StudioBaris credit', 'studiobaris'); ?></th>
                    <td>
                        <input type="hidden" name="studiobaris_vermelding" value="0">
                        <label><input name="studiobaris_vermelding" type="checkbox" value="1" <?php checked(get_option('studiobaris_vermelding', '0'), '1'); ?>>
                        <?php esc_html_e('Show a small line at the bottom of your site: "Projects and reviews via StudioBaris".', 'studiobaris'); ?></label>
                        <p class="description"><?php esc_html_e('Off by default. You decide.', 'studiobaris'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Projects page', 'studiobaris'); ?></th>
                    <td><?php studiobaris_paginakeuze_velden(); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Connected domain', 'studiobaris'); ?></th>
                    <td>
                        <code><?php echo esc_html($domain); ?></code>
                        <p class="description"><?php esc_html_e('The domain the plugin sends to StudioBaris. It must match the domain registered for your account.', 'studiobaris'); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <h2><?php esc_html_e('Shortcodes', 'studiobaris'); ?></h2>
        <ul style="list-style:disc;padding-left:1.5em">
            <li><code>[studiobaris-projecten]</code> - <?php esc_html_e('latest 12 projects with before and after photos.', 'studiobaris'); ?></li>
            <li><code>[studiobaris-projecten limit="6"]</code> - <?php esc_html_e('your own number (max 50).', 'studiobaris'); ?></li>
            <li><code>[studiobaris-projecten layout="grid"]</code> <?php esc_html_e('or', 'studiobaris'); ?> <code>layout="list"</code>.</li>
            <li><code>[studiobaris-reviews]</code> - <?php esc_html_e('latest 5 reviews that customers chose to place on the website.', 'studiobaris'); ?></li>
            <li><code>[studiobaris-reviews limit="3"]</code> - <?php esc_html_e('your own number.', 'studiobaris'); ?></li>
        </ul>
        <?php
        $studiobaris_hb = get_option('studiobaris_homepage_blok', false);
        if ($studiobaris_hb === 'gezet') {
            echo '<p>' . esc_html__('Your 3 latest projects and your reviews are shown at the bottom of your homepage.', 'studiobaris') . '</p>';
        } elseif (in_array($studiobaris_hb, array('geen-pagina', 'paginabouwer', 'mislukt'), true)) {
            echo '<p>' . wp_kses_post(__('Want your 3 latest projects and your reviews on your homepage? Add a <strong>Shortcode</strong> block there with <code>[studiobaris-projecten limit="3" view="compact"]</code> and one with <code>[studiobaris-reviews limit="50"]</code>. If that does not work, send us a message through the app.', 'studiobaris')) . '</p>';
        }
        // Sinds 1.1.21: bestaande pagina gemaakt met een paginabouwer, die we niet aanraken.
        $studiobaris_bid = (int) get_option('studiobaris_projecten_pagina_bouwer', 0);
        if ($studiobaris_bid && get_post_status($studiobaris_bid) === 'publish') {
            echo '<p>' . wp_kses_post(sprintf(
                /* translators: 1: page link, 2: shortcode */
                __('You already have a page %1$s, built with a page builder. We have not changed it. Add a <strong>Shortcode</strong> block to it with %2$s to show your projects.', 'studiobaris'),
                '<a href="' . esc_url(get_permalink($studiobaris_bid)) . '" target="_blank" rel="noopener">' . esc_html(get_the_title($studiobaris_bid)) . '</a>',
                '<code>[studiobaris-projecten limit="50"]</code>'
            )) . '</p>';
        }
        ?>

        <h2><?php esc_html_e('Clear cache', 'studiobaris'); ?></h2>
        <p><?php esc_html_e('Data is cached for 5 minutes. Not seeing your latest projects?', 'studiobaris'); ?></p>
        <form method="post" style="display:inline">
            <?php wp_nonce_field('studiobaris_clear'); ?>
            <button name="studiobaris_clear" value="1" class="button"><?php esc_html_e('Clear cache', 'studiobaris'); ?></button>
        </form>

        <h2 style="margin-top:2em"><?php esc_html_e('Status', 'studiobaris'); ?></h2>
        <?php echo wp_kses_post(studiobaris_aios_melding()); ?>
        <?php studiobaris_status_check(); ?>

        <h2 style="margin-top:2em"><?php esc_html_e('Project pages', 'studiobaris'); ?></h2>
        <?php studiobaris_sync_ui(); ?>
    </div>
    <?php
}

/**
 * Velden voor slug en sleutel. Sinds 1.2.0 is de sleutel verborgen, met een
 * knop om hem te tonen: hij staat anders leesbaar op het scherm.
 */
function studiobaris_sleutel_velden() {
    ?>
    <tr>
        <th scope="row"><label for="studiobaris_slug"><?php esc_html_e('Account slug', 'studiobaris'); ?></label></th>
        <td>
            <input name="studiobaris_slug" id="studiobaris_slug" type="text" class="regular-text"
                value="<?php echo esc_attr(get_option('studiobaris_slug', '')); ?>"
                placeholder="<?php esc_attr_e('e.g. smith-builders', 'studiobaris'); ?>" required>
            <p class="description"><?php esc_html_e('The unique name of your business in StudioBaris. You find it in the app under "Connect your website".', 'studiobaris'); ?></p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="studiobaris_license"><?php esc_html_e('License key', 'studiobaris'); ?></label></th>
        <td>
            <input name="studiobaris_license" id="studiobaris_license" type="password" class="regular-text code" autocomplete="off"
                value="<?php echo esc_attr(get_option('studiobaris_license', '')); ?>"
                placeholder="<?php esc_attr_e('48 characters, only for your site', 'studiobaris'); ?>" required>
            <button type="button" class="button" id="studiobaris_toon_sleutel"><?php esc_html_e('Show', 'studiobaris'); ?></button>
            <?php
            wp_register_script('studiobaris-sleutel', false, array(), STUDIOBARIS_VERSION, true);
            wp_enqueue_script('studiobaris-sleutel');
            wp_add_inline_script('studiobaris-sleutel', 'document.getElementById("studiobaris_toon_sleutel").addEventListener("click",function(){var i=document.getElementById("studiobaris_license");i.type=i.type==="password"?"text":"password";});');
            ?>
            <p class="description"><?php esc_html_e('The personal key for this website. It is linked to this domain.', 'studiobaris'); ?></p>
        </td>
    </tr>
    <?php
}

function studiobaris_status_check() {
    $slug = get_option('studiobaris_slug');
    $license = get_option('studiobaris_license');
    if (!$slug || !$license) {
        echo '<p style="color:#b32d2e">&#9888; ' . esc_html__('Fill in both the slug and the license key.', 'studiobaris') . '</p>';
        return;
    }
    $cache_key = 'studiobaris_status_' . md5($slug);
    delete_transient($cache_key);
    $result = studiobaris_api_get('projecten', ['limit' => 1], $cache_key);
    if (isset($result['error'])) {
        $msg = studiobaris_explain_error($result['error']);
        echo '<p style="color:#b32d2e">&#9888; ' . esc_html__('Connection failed:', 'studiobaris') . ' <strong>' . esc_html($result['error']) . '</strong> &mdash; ' . esc_html($msg) . '</p>';
    } else {
        echo '<p style="color:#1d7d34">&#10003; ' . esc_html__('Connected to StudioBaris as', 'studiobaris') . ' <strong>' . esc_html($result['company']['name'] ?? $slug) . '</strong>.</p>';
    }
    delete_transient($cache_key);
}

function studiobaris_explain_error($code) {
    switch ($code) {
        case 'missing-slug':         return __('The slug is missing.', 'studiobaris');
        case 'missing-domain':       return __('The domain could not be determined.', 'studiobaris');
        case 'missing-license':      return __('The license key is missing.', 'studiobaris');
        case 'invalid-license':      return __('The license key does not match this slug.', 'studiobaris');
        case 'company-not-found':    return __('No account found for this slug.', 'studiobaris');
        case 'domain-not-allowed':   return __('This domain is not registered for this account.', 'studiobaris');
        case 'fetch-failed':         return __('Could not connect to StudioBaris.', 'studiobaris');
        case 'query-failed':         return __('StudioBaris has a problem right now. Please try again later.', 'studiobaris');
        default:                     return __('Unknown error.', 'studiobaris');
    }
}

add_action('admin_init', function () {
    if (isset($_POST['studiobaris_clear']) && check_admin_referer('studiobaris_clear')) {
        studiobaris_clear_cache();
        add_action('admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Cache cleared.', 'studiobaris') . '</p></div>';
        });
    }
});

function studiobaris_clear_cache() {
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('_transient_studiobaris_') . '%',
        $wpdb->esc_like('_transient_timeout_studiobaris_') . '%'
    ));
}

/* ------------------------------------------------------------------
 * StudioBaris API call
 * ------------------------------------------------------------------ */

function studiobaris_current_domain() {
    $url = home_url();
    $parsed = wp_parse_url($url);
    return $parsed['host'] ?? $url;
}

function studiobaris_api_get($endpoint, $params, $cache_key) {
    $cached = get_transient($cache_key);
    if ($cached !== false) return $cached;

    $slug    = get_option('studiobaris_slug');
    $license = get_option('studiobaris_license');
    $domain  = studiobaris_current_domain();

    if (!$slug)    return ['error' => 'missing-slug'];
    if (!$license) return ['error' => 'missing-license'];

    $query = array_merge(['slug' => $slug, 'domain' => $domain], $params);
    $url = STUDIOBARIS_API_BASE . $endpoint . '?' . http_build_query($query);

    $res = wp_remote_get($url, [
        'timeout' => STUDIOBARIS_TIMEOUT,
        'headers' => [
            'X-SB-License'        => $license,
            'X-SB-Plugin-Version' => STUDIOBARIS_VERSION,
            'Accept'              => 'application/json',
        ],
    ]);

    // Een fout onthouden we ook (korter), zodat niet elke bezoeker opnieuw
    // moet wachten op een StudioBaris die even niet antwoordt.
    if (is_wp_error($res)) return studiobaris_onthoud_fout($cache_key, 'fetch-failed');
    $code = wp_remote_retrieve_response_code($res);
    $body = json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($body)) return studiobaris_onthoud_fout($cache_key, 'fetch-failed');
    if ($code !== 200) {
        return studiobaris_onthoud_fout($cache_key, isset($body['error']) && is_string($body['error']) ? $body['error'] : 'http-' . (int) $code);
    }

    // Alleen opgeschoonde velden bewaren, nooit het ruwe antwoord (sinds 1.2.3).
    $schoon = studiobaris_schoon_antwoord($body);
    set_transient($cache_key, $schoon, STUDIOBARIS_CACHE_TTL);
    return $schoon;
}

/** Tekstveld uit het antwoord van de server: alleen tekst, anders leeg. */
function studiobaris_schoon_tekst($waarde, $regels = false) {
    if (!is_scalar($waarde)) return '';
    return $regels ? sanitize_textarea_field((string) $waarde) : sanitize_text_field((string) $waarde);
}

/** Lijst met fotoadressen: alleen geldige https-adressen. */
function studiobaris_schoon_fotos($lijst) {
    $uit = array();
    foreach (is_array($lijst) ? $lijst : array() as $adres) {
        $adres = is_string($adres) ? esc_url_raw($adres, array('https')) : '';
        if ($adres !== '') $uit[] = $adres;
    }
    return $uit;
}

/**
 * Het antwoord van de StudioBaris-server opschonen voordat we het bewaren of
 * gebruiken (sinds 1.2.3). We nemen alleen de velden over die de plugin kent;
 * al het andere valt weg.
 */
function studiobaris_schoon_antwoord($body) {
    $schoon = array();
    if (isset($body['company']) && is_array($body['company'])) {
        $schoon['company'] = array('name' => studiobaris_schoon_tekst($body['company']['name'] ?? ''));
    }
    if (isset($body['projects']) && is_array($body['projects'])) {
        $schoon['projects'] = array();
        foreach ($body['projects'] as $p) {
            if (!is_array($p)) continue;
            $project = array(
                'id'             => studiobaris_schoon_tekst($p['id'] ?? ''),
                'name'           => studiobaris_schoon_tekst($p['name'] ?? ''),
                'ai_text'        => studiobaris_schoon_tekst($p['ai_text'] ?? '', true),
                'photos_version' => sanitize_key(studiobaris_schoon_tekst($p['photos_version'] ?? '')),
                'before_photos'  => studiobaris_schoon_fotos($p['before_photos'] ?? array()),
                'during_photos'  => studiobaris_schoon_fotos($p['during_photos'] ?? array()),
                'after_photos'   => studiobaris_schoon_fotos($p['after_photos'] ?? array()),
            );
            // Ontbreekt het veld, dan laten we op de site alles staan (zie de sync).
            foreach (array('location', 'meta_description') as $veld) {
                if (array_key_exists($veld, $p)) $project[$veld] = studiobaris_schoon_tekst($p[$veld]);
            }
            $schoon['projects'][] = $project;
        }
    }
    if (isset($body['reviews']) && is_array($body['reviews'])) {
        $schoon['reviews'] = array();
        foreach ($body['reviews'] as $r) {
            if (!is_array($r)) continue;
            $schoon['reviews'][] = array(
                'id'            => studiobaris_schoon_tekst($r['id'] ?? ''),
                'customer_name' => studiobaris_schoon_tekst($r['customer_name'] ?? ''),
                'stars'         => is_numeric($r['stars'] ?? null) ? min(5, absint($r['stars'])) : 0,
                'comment'       => studiobaris_schoon_tekst($r['comment'] ?? '', true),
                'submitted_at'  => studiobaris_schoon_tekst($r['submitted_at'] ?? ''),
            );
        }
    }
    return $schoon;
}

function studiobaris_onthoud_fout($cache_key, $code) {
    $fout = ['error' => sanitize_key((string) $code)];
    set_transient($cache_key, $fout, STUDIOBARIS_FOUT_TTL);
    return $fout;
}

/**
 * Wat een bezoeker ziet als er iets mis is: niets. Alleen wie de site beheert
 * (ingelogd en mag bewerken) ziet de melding, zodat hij weet wat er speelt.
 */
function studiobaris_fout_html($code) {
    if (function_exists('current_user_can') && current_user_can('edit_posts')) {
        return '<div class="studiobaris-empty">StudioBaris: ' . esc_html(studiobaris_explain_error($code)) . ' (' . esc_html__('only visible to administrators', 'studiobaris') . ')</div>';
    }
    return '<!-- StudioBaris: ' . esc_html($code) . ' -->';
}

/* ------------------------------------------------------------------
 * Shortcode: [studiobaris-projecten]
 * ------------------------------------------------------------------ */

add_shortcode('studiobaris-projecten', function ($atts) {
    $atts = shortcode_atts([
        'limit'  => 12,
        'layout' => 'grid',
        'view'   => 'full',
        'link'   => '',
    ], $atts, 'studiobaris-projecten');

    $limit   = max(1, min(50, intval($atts['limit'])));
    $layout  = $atts['layout'] === 'list' ? 'list' : 'grid';
    $compact = ($atts['view'] === 'compact');
    $link    = $atts['link'] ? esc_url($atts['link']) : '';

    $cache_key = 'studiobaris_projects_' . md5(get_option('studiobaris_slug') . '_' . $limit);
    $result = studiobaris_api_get('projecten', ['limit' => $limit], $cache_key);

    if (isset($result['error'])) {
        return studiobaris_fout_html($result['error']);
    }

    $projects = $result['projects'] ?? [];
    if (empty($projects)) {
        return '<div class="studiobaris-empty">' . esc_html__('No projects to show yet.', 'studiobaris') . '</div>';
    }

    ob_start();
    studiobaris_ls_ttl();
    studiobaris_styles_once();
    if ($compact) {
        studiobaris_scripts_once();
        studiobaris_schuif_open();
        echo '<div class="studiobaris-compact-grid studiobaris-schuif-rij">';
        foreach ($projects as $p) {
            studiobaris_render_project_compact($p, $link);
        }
        echo '</div>';
        studiobaris_schuif_dicht();
    } else {
        studiobaris_scripts_once();
        echo '<div class="studiobaris-projects studiobaris-' . esc_attr($layout) . '">';
        foreach ($projects as $p) {
            studiobaris_render_project($p);
        }
        echo '</div>';
    }
    // Volledige projectenlijst: zo breed als het thema toestaat (alignwide), zodat
    // er ook in smalle thema's twee of drie kaarten naast elkaar passen (15 dec 2026).
    return '<div class="studiobaris-root' . ($compact ? '' : ' alignwide') . '">' . ob_get_clean() . '</div>';
});


/**
 * Staat deze foto in de StudioBaris-opslag (Supabase, openbare bucket)?
 */
function studiobaris_is_opslag($url) {
    return is_string($url) && strpos($url, '.supabase.co/storage/v1/object/public/') !== false;
}

/**
 * Het adres van een foto uit de StudioBaris-opslag, als kleine versie (tot en met
 * 800 pixels) of als origineel (1600 pixels).
 *
 * Sinds 1.2.2 zonder het render-endpoint van Supabase: dat rekent per foto per
 * maand af. De app zet bij elke projectfoto zelf al een kleine versie klaar
 * (<id>-thumb.webp of .jpg), dus die gebruiken we rechtstreeks. Andere foto's in de
 * opslag hebben geen kleine versie en krijgen altijd het origineel.
 */
function studiobaris_render_url($url, $breedte = 1600) {
    if (!studiobaris_is_opslag($url)) return $url;
    $url = preg_replace('/\?.*$/', '', $url);
    if ((int) $breedte > 800) return $url;
    return preg_replace(
        '#(/object/public/photos/[^/]+/new/(?:before|during|after)/[0-9a-f-]{36})(\.(?:webp|jpe?g))$#i',
        '$1-thumb$2',
        $url
    );
}

/**
 * Projectteksten die voor 1.2.2 zijn opgeslagen, bevatten nog render-adressen.
 * Bij het tonen zetten we die om, zodat er niets opnieuw gesynchroniseerd hoeft.
 */
function studiobaris_oude_fotoadressen($html) {
    if (!is_string($html) || strpos($html, '/storage/v1/render/image/public/') === false) return $html;
    return preg_replace_callback(
        '~(https://[a-z0-9-]+\.supabase\.co/storage/v1/)render/image/public/([^"\'\s?<>]+)\?width=(\d+)(?:(?:&amp;|&#0?38;|&)[a-z]+=[a-z0-9]+)*~i',
        function ($m) { return studiobaris_render_url($m[1] . 'object/public/' . $m[2], (int) $m[3]); },
        $html
    );
}
add_filter('the_content', 'studiobaris_oude_fotoadressen', 99);

/**
 * Vangnet: bestaat de kleine versie van een foto niet, dan laadt de browser
 * vanzelf het origineel.
 */
add_action('wp_enqueue_scripts', function () {
    wp_register_script('studiobaris-foto', false, array(), STUDIOBARIS_VERSION, false);
    wp_enqueue_script('studiobaris-foto');
    wp_add_inline_script('studiobaris-foto', '(function(){var r=/(\/storage\/v1\/object\/public\/photos\/.+)-thumb(\.(?:webp|jpe?g))$/i;'
        . 'function h(i){if(!i||i.tagName!=="IMG"||!r.test(i.src))return;i.removeAttribute("srcset");i.src=i.src.replace(r,"$1$2");}'
        . 'document.addEventListener("error",function(e){h(e.target);},true);'
        . 'function a(){[].forEach.call(document.images,function(i){if(i.complete&&i.naturalWidth===0)h(i);});}'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",a);else a();})();');
});

/**
 * Genereert een <img> tag. Als photos_version='v2', wordt srcset gebouwd met
 * een 800px thumbnail (-thumb.webp) en de 1600px full versie. De browser kiest
 * automatisch welke geladen wordt op basis van de sizes-attribute en device.
 *
 * Bij oudere projecten (photos_version=NULL): valt terug op alleen de full URL.
 * data-studiobaris-lightbox krijgt altijd de full URL zodat de lichtbak ook bij thumbs
 * de scherpe versie laat zien.
 */
function studiobaris_img_tag($url, $alt, $version, $sizes = '(min-width: 768px) 400px, 100vw', $lightbox = true) {
    if (empty($url)) return '';
    // Foto's in de StudioBaris-opslag: in een overzicht volstaat de kleine versie
    // (800 pixels). Het origineel laadt pas als iemand de foto vergroot.
    if (studiobaris_is_opslag($url)) {
        $lb = $lightbox ? ' data-studiobaris-lightbox="' . esc_url(studiobaris_render_url($url, 1600)) . '"' : '';
        return '<img src="' . esc_url(studiobaris_render_url($url, 800)) . '" '
             . 'alt="' . esc_attr($alt) . '" loading="lazy"' . $lb . '>';
    }
    $alt_esc = esc_attr($alt);
    $full_esc = esc_url($url);
    $lb = $lightbox ? ' data-studiobaris-lightbox="' . $full_esc . '"' : '';

    if ($version === 'v2') {
        $thumb = preg_replace('/\.webp$/', '-thumb.webp', $url);
        $thumb_esc = esc_url($thumb);
        return '<img src="' . $thumb_esc . '" '
             . 'srcset="' . $thumb_esc . ' 800w, ' . $full_esc . ' 1600w" '
             . 'sizes="' . esc_attr($sizes) . '" '
             . 'alt="' . $alt_esc . '" loading="lazy"' . $lb . '>';
    }
    return '<img src="' . $full_esc . '" alt="' . $alt_esc . '" loading="lazy"' . $lb . '>';
}

/**
 * Rendert één project-kaart met voor/na-foto's, tekst, en eventuele tijdens-foto's.
 */
/**
 * Adres van de projectpagina die bij een app-project hoort (sinds 1.1.20).
 * Alleen als de plugin zelf het projecttype levert: op Vakman Pro- en
 * Emiel-sites blijven de kaarten precies zoals ze waren.
 */
function studiobaris_project_link($p) {
    static $kaart = null;
    if (!function_exists('studiobaris_eigen_projecttype') || !studiobaris_eigen_projecttype()) return '';
    $aid = isset($p['id']) ? (string) $p['id'] : '';
    if ($aid === '') return '';
    if ($kaart === null) {
        $kaart = array();
        $ids = get_posts(array(
            'post_type' => studiobaris_projecttype(), 'post_status' => 'publish', 'numberposts' => -1,
            'fields' => 'ids', 'meta_key' => '_studiobaris_project_id',
        ));
        foreach ($ids as $pid) {
            $kaart[(string) get_post_meta($pid, '_studiobaris_project_id', true)] = get_permalink($pid);
        }
    }
    return isset($kaart[$aid]) ? (string) $kaart[$aid] : '';
}

function studiobaris_render_project($p) {
    $voor    = !empty($p['before_photos'][0]) ? $p['before_photos'][0] : '';
    $na      = !empty($p['after_photos'][0])  ? $p['after_photos'][0]  : '';
    $tijdens = !empty($p['during_photos'])    ? array_filter($p['during_photos']) : [];
    // De eerste tijdens-foto komt als hoofdbeeld tussen voor en na te staan.
    $tijdens_hoofd = !empty($tijdens) ? array_shift($tijdens) : '';
    $extra_voor = array_slice(array_filter($p['before_photos'] ?? []), 1);
    $extra_na   = array_slice(array_filter($p['after_photos']  ?? []), 1);
    $version    = $p['photos_version'] ?? null;

    echo '<article class="studiobaris-project">';

    // Fasefoto's als hoofdbeeld. Voor + Na naast elkaar; is er maar één foto, dan
    // die ene op volle breedte, met het juiste label (Voor, Tijdens of Na).
    if ($voor || $na || $tijdens_hoofd) {
        echo '<div class="studiobaris-voorna">';
        if ($voor) {
            echo '<figure class="studiobaris-fase">';
            echo '<span class="studiobaris-fase-label">' . esc_html__('Before', 'studiobaris') . '</span>';
            echo wp_kses_post(studiobaris_img_tag($voor, __('Before the job', 'studiobaris'), $version, '(min-width: 768px) 200px, 50vw'));
            echo '</figure>';
        }
        if ($tijdens_hoofd) {
            echo '<figure class="studiobaris-fase">';
            echo '<span class="studiobaris-fase-label">' . esc_html__('During', 'studiobaris') . '</span>';
            echo wp_kses_post(studiobaris_img_tag($tijdens_hoofd, __('During the job', 'studiobaris'), $version, '(min-width: 768px) 200px, 50vw'));
            echo '</figure>';
        }
        if ($na) {
            echo '<figure class="studiobaris-fase">';
            echo '<span class="studiobaris-fase-label">' . esc_html__('After', 'studiobaris') . '</span>';
            echo wp_kses_post(studiobaris_img_tag($na, __('After the job', 'studiobaris'), $version, '(min-width: 768px) 200px, 50vw'));
            echo '</figure>';
        }
        echo '</div>';
    }

    // Tekst-body
    echo '<div class="studiobaris-body">';
    $eigen_link = studiobaris_project_link($p);
    if (!empty($p['name'])) {
        echo '<h3 class="studiobaris-title">'
           . ($eigen_link ? '<a href="' . esc_url($eigen_link) . '">' . esc_html($p['name']) . '</a>' : esc_html($p['name']))
           . '</h3>';
    }
    if (!empty($p['location'])) echo '<div class="studiobaris-loc">' . esc_html($p['location']) . '</div>';
    if (!empty($p['ai_text']))  echo '<div class="studiobaris-text">' . wp_kses_post(nl2br(esc_html($p['ai_text']))) . '</div>';

    // Extra foto's (tijdens, extra voor/na)
    if (!empty($tijdens) || !empty($extra_voor) || !empty($extra_na)) {
        echo '<div class="studiobaris-extra">';
        if (!empty($tijdens)) {
            studiobaris_render_thumbs(__('During', 'studiobaris'), $tijdens, $version);
        }
        if (!empty($extra_voor)) {
            studiobaris_render_thumbs(__('More before', 'studiobaris'), $extra_voor, $version);
        }
        if (!empty($extra_na)) {
            studiobaris_render_thumbs(__('More after', 'studiobaris'), $extra_na, $version);
        }
        echo '</div>';
    }
    if ($eigen_link) {
        echo '<p class="studiobaris-meer"><a href="' . esc_url($eigen_link) . '">' . esc_html__('View this project', 'studiobaris') . ' &rarr;</a></p>';
    }
    echo '</div>';
    echo '</article>';
}

function studiobaris_render_thumbs($label, $urls, $version = null) {
    echo '<div class="studiobaris-extra-rij">';
    echo '<span class="studiobaris-extra-label">' . esc_html($label) . ':</span>';
    foreach ($urls as $f) {
        // Kleine thumbs van ongeveer 64px. Browser laadt thumb-versie als die er is.
        echo wp_kses_post(studiobaris_img_tag($f, $label, $version, '80px'));
    }
    echo '</div>';
}

/**
 * Compacte projectkaart (o.a. homepage): alleen foto + titel + ondertitel (plaats).
 * Linkt door naar de projectenpagina als $link is meegegeven. Bewust geen lightbox.
 */
function studiobaris_render_project_compact($p, $link = '') {
    $img = !empty($p['after_photos'][0]) ? $p['after_photos'][0]
         : (!empty($p['before_photos'][0]) ? $p['before_photos'][0]
         : (!empty($p['during_photos'][0]) ? $p['during_photos'][0] : ''));
    $version = $p['photos_version'] ?? null;
    $title = !empty($p['name'])     ? $p['name']     : '';
    $sub   = !empty($p['location']) ? $p['location'] : '';

    // Eigen projectpagina gaat voor een algemene link (sinds 1.1.20).
    $eigen = studiobaris_project_link($p);
    if ($eigen) $link = $eigen;
    echo $link ? '<a class="studiobaris-compact-card" href="' . esc_url($link) . '">' : '<article class="studiobaris-compact-card">';
    echo '<div class="studiobaris-compact-photo">';
    if ($img) {
        echo wp_kses_post(studiobaris_img_tag($img, $title, $version, '(min-width: 768px) 360px, 100vw', false));
    }
    echo '</div>';
    echo '<div class="studiobaris-compact-body">';
    if ($title) echo '<h3 class="studiobaris-compact-title">' . esc_html($title) . '</h3>';
    if ($sub)   echo '<div class="studiobaris-compact-sub">' . esc_html($sub) . '</div>';
    echo '</div>';
    echo $link ? '</a>' : '</article>';
}

/* ------------------------------------------------------------------
 * Shortcode: [studiobaris-reviews]
 * ------------------------------------------------------------------ */

add_shortcode('studiobaris-reviews', function ($atts) {
    // kop (sinds 1.1.21): kop boven de reviews; zonder reviews tonen we dan helemaal niets.
    $atts = shortcode_atts(['limit' => 5, 'kop' => ''], $atts, 'studiobaris-reviews');
    $kop  = trim((string) $atts['kop']);
    $limit = max(1, min(50, intval($atts['limit'])));

    $cache_key = 'studiobaris_reviews_' . md5(get_option('studiobaris_slug') . '_' . $limit);
    $result = studiobaris_api_get('reviews', ['limit' => $limit], $cache_key);

    if (isset($result['error'])) {
        return studiobaris_fout_html($result['error']);
    }

    $reviews = $result['reviews'] ?? [];
    if (empty($reviews)) {
        if ($kop !== '') return '';
        return '<div class="studiobaris-empty">' . esc_html__('No reviews to show yet.', 'studiobaris') . '</div>';
    }

    ob_start();
    studiobaris_ls_ttl();
    studiobaris_styles_once();
    studiobaris_scripts_once();
    if ($kop !== '') echo '<h2 class="wp-block-heading studiobaris-kop">' . esc_html($kop) . '</h2>';
    // Kaarten op één rij met pijltjes aan de zijkant (15 dec 2026, Gerrit).
    studiobaris_schuif_open();
    echo '<div class="studiobaris-reviews studiobaris-schuif-rij">';
    foreach ($reviews as $r) {
        $stars = max(0, min(5, intval($r['stars'] ?? 0)));

        echo '<article class="studiobaris-review">';
        echo '<div class="studiobaris-stars" aria-label="' . esc_attr($stars . ' / 5') . '">' . esc_html(str_repeat('★', $stars) . str_repeat('☆', 5 - $stars)) . '</div>';
        if (!empty($r['comment'])) {
            echo '<blockquote class="studiobaris-quote">' . esc_html($r['comment']) . '</blockquote>';
        }
        // Naam en datum samen onderaan de kaart, zodat alle kaarten gelijk uitlijnen.
        // Sinds 1.2.0: de datum erbij, zodat lezers zien hoe recent een review is.
        $studiobaris_datum = !empty($r['submitted_at']) ? strtotime((string) $r['submitted_at']) : false;
        echo '<div class="studiobaris-review-voet">';
        if (!empty($r['customer_name'])) {
            echo '<cite class="studiobaris-author">' . esc_html($r['customer_name']) . '</cite>';
        }
        if ($studiobaris_datum) {
            echo '<time class="studiobaris-datum" datetime="' . esc_attr(gmdate('Y-m-d', $studiobaris_datum)) . '">' . esc_html(date_i18n(get_option('date_format'), $studiobaris_datum)) . '</time>';
        }
        echo '</div>';
        echo '</article>';
    }
    echo '</div>';
    studiobaris_schuif_dicht();
    // Sinds 1.2.0: hoe de reviews verzameld worden. Verplicht in de EU (richtlijn
    // 2005/29/EG art. 7 lid 6) voor wie reviews toont; zonder link (WordPress-richtlijn 10).
    echo '<p class="studiobaris-reviewuitleg" style="font-size:.85em;opacity:.75;margin-top:.75em">' . esc_html__('These reviews come from customers who received a personal link after their job. The business cannot choose, change or remove reviews. Not all reviews may be shown here.', 'studiobaris') . '</p>';
    return '<div class="studiobaris-root">' . ob_get_clean() . '</div>';
});

/* ------------------------------------------------------------------
 * Gutenberg-blokken (dynamisch). Invoegen via de blok-editor in plaats
 * van een shortcode typen. Ze renderen server-side via dezelfde
 * shortcodes, dus met exact dezelfde afgeschermde opmaak.
 * ------------------------------------------------------------------ */

// Vertalingen laden (.mo-bestanden in /languages).
add_action('init', function () {
    load_plugin_textdomain('studiobaris', false, dirname(plugin_basename(STUDIOBARIS_HOOFDBESTAND)) . '/languages');
});

// Sinds 1.2.0: Belgische, Oostenrijkse, Zwitserse en andere varianten van onze
// talen (nl_BE, fr_BE, de_AT, de_CH, de_DE_formal, es_MX, ...) vallen terug op
// de meegeleverde basistaal, als er voor die variant geen eigen bestand is.
add_filter('plugin_locale', function ($locale, $domain) {
    if ($domain !== 'studiobaris') return $locale;
    if (file_exists(dirname(STUDIOBARIS_HOOFDBESTAND) . '/languages/studiobaris-' . $locale . '.mo')) return $locale;
    $basis = array('nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR', 'es' => 'es_ES');
    $taal = strtolower(substr((string) $locale, 0, 2));
    return isset($basis[$taal]) ? $basis[$taal] : $locale;
}, 10, 2);

// Opmaak en scripts staan sinds 1.2.3 als gewone bestanden in assets/.
add_action('init', function () {
    wp_register_style('studiobaris', plugins_url('assets/css/studiobaris.css', STUDIOBARIS_HOOFDBESTAND), array(), STUDIOBARIS_VERSION);
    wp_register_script('studiobaris', plugins_url('assets/js/studiobaris.js', STUDIOBARIS_HOOFDBESTAND), array(), STUDIOBARIS_VERSION, true);
    wp_add_inline_script('studiobaris', 'window.studiobarisLightbox = ' . wp_json_encode(array('close' => esc_attr__('Close', 'studiobaris'), 'previous' => esc_attr__('Previous', 'studiobaris'), 'next' => esc_attr__('Next', 'studiobaris'))) . ';', 'before');
}, 5);

// Staat er een blok of shortcode op de pagina, dan de opmaak al in de <head> laden
// (anders komt hij pas onderaan en springt de pagina even).
add_action('wp_enqueue_scripts', function () {
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) return;
    $heeft = get_post_meta($post->ID, '_studiobaris_project_id', true) !== ''
        || strpos($post->post_content, '[studiobaris-') !== false
        || strpos($post->post_content, '<!-- wp:studiobaris/') !== false;
    if ($heeft) wp_enqueue_style('studiobaris');
});

add_action('init', function () {
    if (!function_exists('register_block_type')) return;

    wp_register_script(
        'studiobaris-blocks',
        plugins_url('assets/js/studiobaris-blocks.js', STUDIOBARIS_HOOFDBESTAND),
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'],
        STUDIOBARIS_VERSION,
        true
    );
    // Vertalingen voor het blokscript (inline script, dus niet via JSON-bestanden).
    wp_add_inline_script('studiobaris-blocks', 'window.studiobarisBlockTexts = ' . wp_json_encode(array('StudioBaris projects' => __('StudioBaris projects', 'studiobaris'), 'Shows your StudioBaris projects with before and after photos.' => __('Shows your StudioBaris projects with before and after photos.', 'studiobaris'), 'Projects' => __('Projects', 'studiobaris'), 'Number' => __('Number', 'studiobaris'), 'Layout' => __('Layout', 'studiobaris'), 'Grid' => __('Grid', 'studiobaris'), 'List' => __('List', 'studiobaris'), 'Style' => __('Style', 'studiobaris'), 'Full (before/after)' => __('Full (before/after)', 'studiobaris'), 'Compact' => __('Compact', 'studiobaris'), 'StudioBaris reviews' => __('StudioBaris reviews', 'studiobaris'), 'Shows your StudioBaris reviews.' => __('Shows your StudioBaris reviews.', 'studiobaris'), 'Reviews' => __('Reviews', 'studiobaris'))) . ';', 'before');
    if (function_exists('wp_set_script_translations')) {
        wp_set_script_translations('studiobaris-blocks', 'studiobaris');
    }

    register_block_type('studiobaris/projecten', [
        'api_version'     => 2,
        'editor_script'   => 'studiobaris-blocks',
        'style'           => 'studiobaris',
        'attributes'      => [
            'limit'  => ['type' => 'number', 'default' => 12],
            'layout' => ['type' => 'string', 'default' => 'grid'],
            'view'   => ['type' => 'string', 'default' => 'full'],
            'link'   => ['type' => 'string', 'default' => ''],
        ],
        'render_callback' => function ($a) {
            $limit  = max(1, min(50, intval($a['limit'] ?? 12)));
            $layout = ($a['layout'] ?? 'grid') === 'list' ? 'list' : 'grid';
            $view   = ($a['view'] ?? 'full') === 'compact' ? 'compact' : 'full';
            $link   = esc_url_raw((string) ($a['link'] ?? ''));
            return do_shortcode('[studiobaris-projecten limit="' . $limit . '" layout="' . $layout . '" view="' . $view . '"' . ($link ? ' link="' . esc_attr($link) . '"' : '') . ']');
        },
    ]);

    register_block_type('studiobaris/reviews', [
        'api_version'     => 2,
        'editor_script'   => 'studiobaris-blocks',
        'style'           => 'studiobaris',
        'attributes'      => [
            'limit' => ['type' => 'number', 'default' => 5],
            'kop'   => ['type' => 'string', 'default' => ''],
        ],
        'render_callback' => function ($a) {
            $limit = max(1, min(50, intval($a['limit'] ?? 5)));
            $kop   = sanitize_text_field((string) ($a['kop'] ?? ''));
            return do_shortcode('[studiobaris-reviews limit="' . $limit . '"' . ($kop !== '' ? ' kop="' . esc_attr($kop) . '"' : '') . ']');
        },
    ]);
});


/* ------------------------------------------------------------------
 * Inline styles + lightbox script (eenmalig per pagina)
 * ------------------------------------------------------------------ */


function studiobaris_styles_once() {
    static $klaar = false;
    wp_enqueue_style('studiobaris');
    if ($klaar) return;
    $klaar = true;
    // Eigen projecttype (geen projectthema): blokken net zo breed als de tekst van het thema.
    if (studiobaris_eigen_projecttype()) {
        wp_add_inline_style('studiobaris', '.is-layout-constrained > .studiobaris-root{max-width:var(--wp--style--global--content-size,100%);margin-left:auto !important;margin-right:auto !important}');
    }
}


// Schuifrij (reviews en het homepageblok met projecten): kaarten naast elkaar,
// met pijltjes aan de zijkant in plaats van een scrollbalk (15 dec 2026).
function studiobaris_schuif_open() {
    echo '<div class="studiobaris-schuif"><button type="button" class="studiobaris-pijl studiobaris-pijl-vorige" hidden aria-label="' . esc_attr__('Previous', 'studiobaris') . '">&#8249;</button>';
}
function studiobaris_schuif_dicht() {
    echo '<button type="button" class="studiobaris-pijl studiobaris-pijl-volgende" hidden aria-label="' . esc_attr__('Next', 'studiobaris') . '">&#8250;</button></div>';
}


function studiobaris_scripts_once() {
    wp_enqueue_script('studiobaris');
}


/* ------------------------------------------------------------------
 * Sync: projecten uit de app -> echte WordPress projectpagina's (CPT 'project')
 * Zo krijgt elke geposte klus een eigen mooie pagina (/projecten/{naam}/),
 * kaarten op de homepage en op de projectenpagina. Draait automatisch via
 * wp-cron en kan handmatig gestart worden bij Instellingen -> StudioBaris.
 * ------------------------------------------------------------------ */

// Cron-interval van 10 minuten.
add_filter('cron_schedules', function ($s) {
    if (!isset($s['studiobaris_10min'])) {
        $s['studiobaris_10min'] = ['interval' => 600, 'display' => __('Every 10 minutes (StudioBaris)', 'studiobaris')];
    }
    return $s;
});

add_action('init', function () {
    if (!wp_next_scheduled('studiobaris_sync_cron')) {
        wp_schedule_event(time() + 120, 'studiobaris_10min', 'studiobaris_sync_cron');
    }
});
add_action('studiobaris_sync_cron', 'studiobaris_sync_cron_run');

/**
 * Controle elke 10 minuten (sinds 1.1.21): kwam er iets bij, veranderde er iets
 * of verdween er iets, dan legen we de paginacache. Anders niets, zodat de
 * cache op een gewone dag gewoon blijft staan.
 */
function studiobaris_sync_cron_run() {
    $r = studiobaris_sync_projects();
    $wijziging = is_array($r) && !empty($r['gewijzigd']);
    if (studiobaris_reviews_gewijzigd()) $wijziging = true;
    if ($wijziging) {
        studiobaris_clear_cache();          // onze eigen tijdelijke kopie (5 min)
        studiobaris_leeg_paginacaches();    // de paginacache van de site
    }
}

/** Zijn de reviews veranderd sinds de vorige controle? (sinds 1.1.21) */
function studiobaris_reviews_gewijzigd() {
    $sleutel = 'studiobaris_reviewcheck_' . md5((string) get_option('studiobaris_slug'));
    delete_transient($sleutel);
    $res = studiobaris_api_get('reviews', array('limit' => 50), $sleutel);
    delete_transient($sleutel);
    if (!is_array($res) || isset($res['error'])) return false; // storing: niets doen
    $afdruk = md5(wp_json_encode(isset($res['reviews']) ? $res['reviews'] : array()));
    $vorige = get_option('studiobaris_reviews_afdruk', '');
    if ($afdruk === $vorige) return false;
    update_option('studiobaris_reviews_afdruk', $afdruk, false);
    return $vorige !== ''; // de allereerste keer alleen onthouden
}

// Waar we de voor-foto en de plaats bewaren: altijd onder onze eigen sleutel. Levert
// het thema zelf het projecttype (Vakman Pro en verwante thema's), dan ook onder de
// sleutels die dat thema leest, anders toont het de foto en de plaats niet.
function studiobaris_voor_meta_keys() {
    $sleutels = array('_studiobaris_voor_image');
    if (!studiobaris_eigen_projecttype()) array_push($sleutels, '_vakman_voor_image', '_emiel_voor_image');
    return $sleutels;
}
function studiobaris_plaats_meta_keys() {
    $sleutels = array('_studiobaris_plaats');
    if (!studiobaris_eigen_projecttype()) $sleutels[] = '_vakman_plaats';
    return $sleutels;
}

/**
 * Maak een "virtueel" media-item dat rechtstreeks naar de foto in de
 * StudioBaris-opslag wijst, zónder het bestand te downloaden. Zo hoeft
 * WordPress niets te importeren (dat faalt op sommige servers) en tonen de
 * projectpagina's de foto direct uit onze opslag. Werkt samen met de
 * image_downsize-filter hieronder. Bestaat er al een item voor deze exacte
 * URL, dan hergebruiken we dat i.p.v. steeds een nieuw te maken.
 */
function studiobaris_ext_attachment($post_id, $url) {
    if (empty($url)) return 0;

    $gevonden = get_posts(array(
        'post_type'   => 'attachment',
        'post_status' => 'inherit',
        'numberposts' => 1,
        'fields'      => 'ids',
        'meta_key'    => '_studiobaris_ext_url',
        'meta_value'  => $url,
    ));
    if (!empty($gevonden)) return (int) $gevonden[0];

    $naam = basename(wp_parse_url($url, PHP_URL_PATH));
    if (!$naam) $naam = 'projectfoto.webp';
    $ft   = wp_check_filetype($naam);
    $mime = !empty($ft['type']) ? $ft['type'] : 'image/webp';

    $att_id = wp_insert_post(array(
        'post_type'      => 'attachment',
        'post_parent'    => (int) $post_id,
        'post_title'     => sanitize_file_name($naam),
        'post_status'    => 'inherit',
        'post_mime_type' => $mime,
        'guid'           => esc_url_raw($url),
    ));
    if (!$att_id || is_wp_error($att_id)) return 0;

    update_post_meta($att_id, '_studiobaris_ext_url', esc_url_raw($url));
    // Minimale metadata zodat WordPress-functies niet struikelen. De app levert
    // 1600x1200; dat is prima voor de weergave (object-fit doet de rest).
    update_post_meta($att_id, '_wp_attachment_metadata', array(
        'width'  => 1600,
        'height' => 1200,
        'file'   => sanitize_file_name($naam),
        'sizes'  => array(),
    ));
    return (int) $att_id;
}

/**
 * Hoort deze foto bij de projectpagina die nu open staat? Alleen daar tonen we het
 * origineel; in overzichten, op de homepage en in het beheer de kleine versie.
 */
function studiobaris_foto_groot($id) {
    if (is_admin() || !did_action('wp') || !is_singular()) return false;
    $pagina = (int) get_queried_object_id();
    if (!$pagina) return false;
    return (int) wp_get_post_parent_id($id) === $pagina || (int) get_post_thumbnail_id($pagina) === (int) $id;
}

// Serveer virtuele media-items rechtstreeks vanuit de StudioBaris-opslag, voor
// elk formaat dat het thema opvraagt (featured image, voor-foto, srcset).
add_filter('image_downsize', function ($out, $id, $size) {
    $url = get_post_meta($id, '_studiobaris_ext_url', true);
    if (!$url) return $out;
    // Kleine formaten (thumbnail/medium) zijn altijd klein; de rest is alleen groot
    // op de eigen projectpagina.
    $klein   = is_string($size) && in_array($size, array('thumbnail', 'medium', 'medium_large'), true);
    $breedte = (!$klein && studiobaris_foto_groot($id)) ? 1600 : 800;
    return array(studiobaris_render_url($url, $breedte), $breedte, (int) round($breedte * 0.75), false);
}, 10, 3);

add_filter('wp_get_attachment_url', function ($url, $id) {
    $ext = get_post_meta($id, '_studiobaris_ext_url', true);
    return $ext ? studiobaris_render_url($ext, studiobaris_foto_groot($id) ? 1600 : 800) : $url;
}, 10, 2);

/**
 * De foto's die een projectpagina zelf niet toont (de tweede voor- en na-foto en
 * alle tijdens-foto's) zetten we onder de projecttekst. Zo verschijnen ze op ELK
 * thema, want elk thema toont de tekst van een project. Inline stijlen, dus er is
 * geen thema-CSS voor nodig. Met data-studiobaris-lightbox doet de doorklik-galerij mee.
 */
function studiobaris_extra_fotos_html($p) {
    $voor = array_values(array_filter(isset($p['before_photos']) ? (array) $p['before_photos'] : []));
    $na   = array_values(array_filter(isset($p['after_photos'])  ? (array) $p['after_photos']  : []));
    $tijd = array_values(array_filter(isset($p['during_photos']) ? (array) $p['during_photos'] : []));

    // De eerste voor- en na-foto staan al bovenaan de pagina; die slaan we over.
    // Beschrijvende alt-tekst: wat en waar (helpt Google Afbeeldingen en schermlezers).
    $wat    = !empty($p['name']) ? trim($p['name']) : __('Job', 'studiobaris');
    $plaats = !empty($p['location']) ? trim($p['location']) : '';
    /* translators: 1: job title, 2: place */
    if ($plaats !== '' && stripos($wat, $plaats) === false) $wat = sprintf(__('%1$s in %2$s', 'studiobaris'), $wat, $plaats);

    $items = array();
    foreach (array_slice($voor, 1) as $u) { $items[] = array(__('Before', 'studiobaris'), $u); }
    foreach ($tijd as $u)                 { $items[] = array(__('During', 'studiobaris'), $u); }
    foreach (array_slice($na, 1) as $u)   { $items[] = array(__('After', 'studiobaris'), $u); }
    if (empty($items)) return '';

    $h  = '<div class="studiobaris-meer-fotos" style="margin:2em 0 0">';
    $h .= '<h3 style="font-size:1.1em;margin:0 0 .6em">' . esc_html__('More photos of this job', 'studiobaris') . '</h3>';
    $h .= '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px">';
    foreach ($items as $it) {
        $label = $it[0];
        $u  = esc_url(studiobaris_render_url($it[1], 600));
        $lb = esc_url(studiobaris_render_url($it[1], 1600));
        $h .= '<figure style="margin:0">';
        $h .= '<img src="' . $u . '" alt="' . esc_attr($wat . ' (' . $label . ')') . '" loading="lazy" data-studiobaris-lightbox="' . $lb . '" style="width:100%;height:140px;object-fit:cover;border-radius:8px;display:block;cursor:zoom-in">';
        $h .= '<figcaption style="font-size:.8em;color:#6b7280;margin-top:.3em">' . esc_html($label) . '</figcaption>';
        $h .= '</figure>';
    }
    $h .= '</div></div>';
    return $h;
}

// Op een losse projectpagina staat onze fotogalerij in de tekst. Daar hoort
// dezelfde stijl en doorklik-galerij bij als bij de shortcode.
add_action('wp_footer', function () {
    if (function_exists('is_singular') && is_singular(studiobaris_projecttype())) {
        studiobaris_styles_once();
        studiobaris_scripts_once();
    }
});


// Zet platte AI-tekst om in nette paragrafen met witregels.
function studiobaris_text_to_html($text) {
    $text = trim((string) $text);
    if ($text === '') return '';
    $text = str_replace("\r\n", "\n", $text);
    $blocks = preg_split('/\n\s*\n/', $text);
    $out = '';
    foreach ($blocks as $b) {
        $b = trim($b);
        if ($b === '') continue;
        $out .= '<p style="margin:0 0 1em">' . nl2br(esc_html($b)) . "</p>\n";
    }
    return $out;
}

/**
 * Mag de plugin projectpagina's aanmaken op deze site? (sinds 1.1.19)
 *
 * Alleen als het projecttype van ons thema is. Andere thema's (bijvoorbeeld
 * portfolio-thema's) gebruiken soms dezelfde naam 'project' voor hun eigen
 * portfolio; daar schrijven we niet tussen. Toegestaan als:
 *  - het actieve thema (of het hoofdthema) Vakman Pro is, of
 *  - de site al projectpagina's van ons heeft (bestaande klanten, ook op een
 *    afgeleid maatwerk-thema, blijven dus gewoon werken), of
 *  - iemand het bewust aanzet met de filter 'studiobaris_sync_toestaan'.
 */
function studiobaris_sync_toegestaan() {
    if (!post_type_exists(studiobaris_projecttype())) return false;
    if (get_option('studiobaris_projectpaginas', '1') === '0') return false;

    // Sinds 1.1.20: het projecttype komt van de plugin zelf (geen Vakman Pro).
    if (studiobaris_eigen_projecttype()) return (bool) apply_filters('studiobaris_sync_toestaan', true);

    $thema = function_exists('wp_get_theme') ? wp_get_theme() : null;
    if ($thema) {
        $namen = strtolower($thema->get('Name') . ' ' . $thema->get_template() . ' ' . $thema->get_stylesheet());
        if (strpos($namen, 'vakman') !== false) return (bool) apply_filters('studiobaris_sync_toestaan', true);
    }

    $al_van_ons = get_posts([
        'post_type'   => studiobaris_projecttype(),
        'post_status' => 'any',
        'numberposts' => 1,
        'fields'      => 'ids',
        'meta_key'    => '_studiobaris_project_id',
    ]);
    return (bool) apply_filters('studiobaris_sync_toestaan', !empty($al_van_ons));
}

/* ------------------------------------------------------------------
 * Eigen projecttype (sinds 1.1.20)
 * ------------------------------------------------------------------
 * Zo werkt de plugin op elk thema, niet alleen op Vakman Pro. Levert het
 * thema zelf al een type 'project' (Vakman Pro, Emiel Vakman, of een
 * portfolio-thema), dan doen we niets: dat type gaat voor. Alleen als er
 * geen projecttype is én projectpagina's aanstaan, maken we er zelf een.
 * We registreren op init prioriteit 20, dus na het thema (standaard 10).
 * ------------------------------------------------------------------ */

function studiobaris_eigen_projecttype() {
    return !empty($GLOBALS['studiobaris_eigen_cpt']);
}

/**
 * Het berichttype voor projectpagina's (sinds 1.2.1). Levert het thema 'project'
 * (Vakman Pro, Emiel Vakman, portfolio-thema's), dan schrijven we daarin. Anders
 * gebruiken we ons eigen type met voorvoegsel, zodat we nooit botsen met een
 * type van een ander thema of andere plugin (eis van WordPress.org).
 */
function studiobaris_projecttype() {
    return studiobaris_eigen_projecttype() ? 'studiobaris_project' : 'project';
}

add_action('init', function () {
    if (post_type_exists('project')) return;
    if (get_option('studiobaris_projectpaginas', '1') === '0') return;
    // Zonder koppeling heeft een eigen type geen zin (er komt toch niets in).
    if (!get_option('studiobaris_slug') || !get_option('studiobaris_license')) return;

    $adres = trim((string) apply_filters('studiobaris_projecten_adres', studiobaris_gekozen_adres()), '/');
    if ($adres === '') $adres = 'projecten';

    register_post_type('studiobaris_project', array(
        'labels' => array(
            'name'          => __('Projects', 'studiobaris'),
            'singular_name' => __('Project', 'studiobaris'),
            'all_items'     => __('All projects', 'studiobaris'),
            'edit_item'     => __('Edit project', 'studiobaris'),
            'view_item'     => __('View project', 'studiobaris'),
            'search_items'  => __('Search projects', 'studiobaris'),
            'not_found'     => __('No projects yet', 'studiobaris'),
        ),
        'description'   => __('Jobs from the StudioBaris app', 'studiobaris'),
        'public'        => true,
        // Geen archief: /projecten/ is een gewone pagina met ons raster (zie
        // "Pagina's vanzelf"), zodat het er op elk thema hetzelfde uitziet.
        'has_archive'   => false,
        'rewrite'       => array('slug' => $adres, 'with_front' => false),
        'menu_icon'     => 'dashicons-hammer',
        'menu_position' => 21,
        'supports'      => array('title', 'editor', 'thumbnail', 'excerpt'),
        'show_in_rest'  => true,
    ));
    $GLOBALS['studiobaris_eigen_cpt'] = true;

    // Eenmalig (1.2.1): projectpagina's die een eerdere versie als 'project' aanmaakte,
    // overzetten naar het nieuwe type. Alleen berichten van ons (met _studiobaris_project_id),
    // en alleen omdat er hier geen ander type 'project' bestaat. Adressen blijven gelijk.
    if (get_option('studiobaris_cpt_migratie') !== '1.2.1') {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s SET p.post_type = %s WHERE p.post_type = %s",
            '_studiobaris_project_id', 'studiobaris_project', 'project'
        ));
        update_option('studiobaris_cpt_migratie', '1.2.1');
        if (function_exists('wp_cache_flush')) wp_cache_flush();
        delete_option('studiobaris_cpt_adres');
    }

    // Adressen (/projecten/...) één keer laten werken na het aanzetten.
    if (get_option('studiobaris_cpt_adres') !== $adres) {
        flush_rewrite_rules(false);
        update_option('studiobaris_cpt_adres', $adres);
    }
}, 20);

// Wordt projectpagina's uitgezet, dan bij de volgende keer de adressen opnieuw opbouwen.
function studiobaris_adressen_opnieuw() {
    delete_option('studiobaris_cpt_adres');
    add_action('shutdown', function () { flush_rewrite_rules(false); });
}
add_action('update_option_studiobaris_projectpaginas', 'studiobaris_adressen_opnieuw');
add_action('add_option_studiobaris_projectpaginas', 'studiobaris_adressen_opnieuw');

/**
 * Op ons eigen projecttype toont geen enkel thema de voor-foto (dat doet alleen
 * Vakman Pro, via _vakman_voor_image). Daarom zetten we bovenaan de tekst zelf
 * een voor/na-paar, en de plaats. De na-foto is ook de uitgelichte afbeelding;
 * die tonen de meeste thema's al, dus zonder voor-foto voegen we niets toe.
 */
add_filter('the_content', function ($content) {
    if (!studiobaris_eigen_projecttype() || !is_singular(studiobaris_projecttype()) || !in_the_loop() || !is_main_query()) return $content;
    $id = get_the_ID();
    if (!$id || !get_post_meta($id, '_studiobaris_project_id', true)) return $content;

    $voor   = (string) get_post_meta($id, '_studiobaris_voor_url', true);
    $na     = (string) get_post_meta($id, '_studiobaris_na_url', true);
    $plaats = trim((string) get_post_meta($id, '_studiobaris_plaats', true));
    $wat    = get_the_title($id);

    $kop = '';
    if ($plaats !== '') {
        $kop .= '<p class="studiobaris-plaats" style="margin:0 0 1em;color:#6b7280">&#128205; ' . esc_html($plaats) . '</p>';
    }
    if ($voor !== '' && $na !== '' && $voor !== $na) {
        $kop .= '<div class="studiobaris-voor-na" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:0 0 1.5em">';
        foreach (array(array(__('Before', 'studiobaris'), $voor), array(__('After', 'studiobaris'), $na)) as $f) {
            $kop .= '<figure style="margin:0">'
                  . '<img src="' . esc_url(studiobaris_render_url($f[1], 800)) . '" alt="' . esc_attr($wat . ' (' . $f[0] . ')') . '"'
                  . ' data-studiobaris-lightbox="' . esc_url(studiobaris_render_url($f[1], 1600)) . '" loading="lazy"'
                  . ' style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:8px;display:block;cursor:zoom-in">'
                  . '<figcaption style="font-size:.85em;color:#6b7280;margin-top:.3em">' . esc_html($f[0]) . '</figcaption>'
                  . '</figure>';
        }
        $kop .= '</div>';
    } elseif ($na !== '') {
        // Sinds 1.1.21: maar een foto (geen voor/na-paar)? Dan tonen we die zelf,
        // want niet elk thema toont de uitgelichte afbeelding (Hello Elementor niet).
        $kop .= '<figure class="studiobaris-hoofdfoto" style="margin:0 0 1.5em">'
              . '<img src="' . esc_url(studiobaris_render_url($na, 1200)) . '" alt="' . esc_attr($wat) . '"'
              . ' data-studiobaris-lightbox="' . esc_url(studiobaris_render_url($na, 1600)) . '"'
              . ' style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:8px;display:block;cursor:zoom-in">'
              . '</figure>';
    }

    // Sinds 1.2.0: onderaan terug naar alle projecten, en naar de contactpagina
    // als de site er een heeft (adres /contact/).
    $voet = '';
    $alle = studiobaris_projectenpagina_link();
    $contact = get_page_by_path('contact', OBJECT, 'page');
    $contact_url = ($contact && $contact->post_status === 'publish') ? get_permalink($contact) : '';
    if ($alle || $contact_url) {
        $voet .= '<p class="studiobaris-projectvoet" style="margin:2em 0 0;display:flex;gap:1em;flex-wrap:wrap;align-items:center">';
        if ($alle) $voet .= '<a href="' . esc_url($alle) . '">&larr; ' . esc_html__('All projects', 'studiobaris') . '</a>';
        if ($contact_url) $voet .= '<a class="wp-element-button" href="' . esc_url($contact_url) . '">' . esc_html__('Get in touch', 'studiobaris') . '</a>';
        $voet .= '</p>';
    }
    return $kop . $content . $voet;
}, 9);

/**
 * Toont de projectpagina zelf de foto's (voor/na-paar of de ene hoofdfoto)? (sinds 1.1.21)
 * _studiobaris_na_url is de hoofdfoto: de na-foto, anders de voor- of tijdens-foto.
 */
function studiobaris_toont_voor_na($id) {
    return (string) get_post_meta($id, '_studiobaris_na_url', true) !== '';
}

// Punt 4 (sinds 1.1.21): staat het voor/na-paar al bovenaan, dan niet nog eens
// de na-foto als grote uitgelichte afbeelding van het thema. Alleen op de
// losse projectpagina zelf, alleen op ons eigen projecttype.
add_filter('post_thumbnail_html', function ($html, $post_id) {
    if (!studiobaris_eigen_projecttype() || is_admin() || !is_singular(studiobaris_projecttype())) return $html;
    if ((int) $post_id !== (int) get_queried_object_id()) return $html;
    if (!get_post_meta($post_id, '_studiobaris_project_id', true) || !studiobaris_toont_voor_na($post_id)) return $html;
    return '';
}, 10, 2);

// Punten 5 en 6 (sinds 1.1.21): blokthema's tonen bij een bericht de schrijver,
// categorieen en "Meer berichten". Voor ons eigen projecttype geven we een
// eenvoudige pagina: kop, titel, foto's en tekst, voet. Een thema dat zelf een
// sjabloon single-project heeft, gaat altijd voor.
add_action('init', function () {
    if (!studiobaris_eigen_projecttype() || !function_exists('register_block_template')) return;
    if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) return;
    register_block_template('studiobaris//single-studiobaris_project', array(
        'title'       => __('Project (StudioBaris)', 'studiobaris'),
        'description' => __('Single project page from the StudioBaris app.', 'studiobaris'),
        'post_types'  => array(studiobaris_projecttype()),
        'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
            . '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->'
            . '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">'
            . '<!-- wp:post-title {"level":1} /-->'
            . '<!-- wp:post-featured-image {"aspectRatio":"4/3"} /-->'
            . '<!-- wp:post-content {"layout":{"type":"constrained"}} /-->'
            . '</main><!-- /wp:group -->'
            . '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
    ));
}, 30);

/* ------------------------------------------------------------------
 * Pagina's vanzelf (sinds 1.1.20)
 * ------------------------------------------------------------------
 * Zodra iemand de plugin voor het eerst koppelt (slug en licentie ingevuld),
 * zet de plugin alles klaar, zodat niemand een shortcode hoeft te kennen:
 *  1. als het thema geen eigen projectpagina's heeft: een pagina "Projecten"
 *     (/projecten/) met het projectenraster; elke kaart linkt naar de eigen
 *     projectpagina van die klus;
 *  2. onderaan de homepage "Recente projecten" (3 stuks) met een knop naar
 *     alle projecten, en daaronder "Wat klanten zeggen" met alle reviews, als
 *     de homepage een gewone pagina is;
 *  (Het menu laat de plugin aan de klant; de instellingenpagina zegt waar dat kan.)
 * (Een aparte reviewpagina was er in 1.1.20; sinds 1.1.21 niet meer.)
 * Dit gebeurt één keer. Wat er al is, laten we staan (een bestaande pagina
 * met reviews of projecten wordt gebruikt); wat de klant weggooit, komt niet
 * terug. Sites die al gekoppeld waren vóór 1.1.20 krijgen niets extra's.
 * ------------------------------------------------------------------ */

function studiobaris_pagina_link($optie) {
    $id = (int) get_option($optie, 0);
    if (!$id || get_post_status($id) !== 'publish') return '';
    return (string) get_permalink($id);
}
function studiobaris_reviewpagina_link()   { return studiobaris_pagina_link('studiobaris_reviews_pagina'); }
function studiobaris_projectenpagina_link() { return studiobaris_pagina_link('studiobaris_projecten_pagina'); }

/** Zoek een gepubliceerde pagina waar al een van onze shortcodes/blokken op staat. */
function studiobaris_zoek_pagina($shortcode, $blok) {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts}
         WHERE post_type = 'page' AND post_status = 'publish'
           AND (post_content LIKE %s OR post_content LIKE %s)
         ORDER BY ID ASC LIMIT 20",
        '%[' . $wpdb->esc_like($shortcode) . '%',
        '%wp:' . $wpdb->esc_like($blok) . '%'
    ));
    // Sinds 1.1.21: de homepage en pagina's met alleen het kleine blok "Recente
    // projecten" (view="compact") tellen niet als projecten- of reviewpagina.
    $voorpagina = (get_option('show_on_front') === 'page') ? (int) get_option('page_on_front') : 0;
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id === $voorpagina || $id === (int) get_option('page_for_posts')) continue;
        $inhoud = (string) get_post_field('post_content', $id);
        if (preg_match_all('/\[' . preg_quote($shortcode, '/') . '\b[^\]]*\]/', $inhoud, $m)) {
            foreach ($m[0] as $sc) { if (stripos($sc, 'compact') === false) return $id; }
        }
        if (strpos($inhoud, 'wp:' . $blok) !== false && stripos($inhoud, 'compact') === false) return $id;
    }
    return 0;
}

/**
 * Is de pagina echt bijgewerkt? wp_update_post() meldt een fout als de pagina een
 * sjabloon van een eerder thema heeft (invalid_page_template), terwijl de inhoud wel
 * is opgeslagen. Daarom kijken we naar wat er nu in de database staat (sinds 1.1.21).
 */
function studiobaris_bijgewerkt($resultaat, $id, $kenmerk) {
    if (!is_wp_error($resultaat)) return true;
    clean_post_cache($id);
    return strpos((string) get_post_field('post_content', $id), $kenmerk) !== false;
}


/* ------------------------------------------------------------------
 * Naam van de projectenpagina (sinds 1.2.0)
 * ------------------------------------------------------------------
 * De klant kiest een bestaande pagina of een naam voor een nieuwe pagina.
 * Kiest hij niets, dan zoeken we eerst een pagina met een gangbare naam
 * (Portfolio, Ons werk, Realisaties, ...) voordat we "Projecten" maken.
 * ---------------------------------------------------------------- */

/** Gangbare namen per taal, voor de suggesties in het formulier. */
function studiobaris_naam_suggesties() {
    $taal = substr(get_locale(), 0, 2);
    $lijst = array(
        'nl' => array('Projecten', 'Portfolio', 'Ons werk', 'Realisaties', 'Referenties', 'Werkzaamheden'),
        'en' => array('Projects', 'Portfolio', 'Our Work', 'Gallery', 'Recent Work', 'Past Projects'),
        'de' => array('Projekte', 'Referenzen', 'Portfolio', 'Unsere Arbeiten', 'Galerie'),
        'fr' => array('Réalisations', 'Projets', 'Portfolio', 'Nos travaux', 'Galerie'),
        'es' => array('Proyectos', 'Trabajos', 'Portafolio', 'Nuestros trabajos', 'Galería'),
    );
    return isset($lijst[$taal]) ? $lijst[$taal] : $lijst['en'];
}

/** Adressen van bestaande pagina's die waarschijnlijk al voor het werk zijn. */
function studiobaris_bekende_adressen() {
    return array('projecten', 'portfolio', 'ons-werk', 'realisaties', 'referenties', 'werkzaamheden',
        'projects', 'our-work', 'gallery', 'recent-work', 'projekte', 'referenzen', 'unsere-arbeiten',
        'realisations', 'projets', 'nos-travaux', 'proyectos', 'trabajos', 'nuestros-trabajos');
}

/** Het adres van de projectenpagina volgens de keuze van de klant. */
function studiobaris_gekozen_adres() {
    $bestaand = (int) get_option('studiobaris_projecten_bestaand', 0);
    if ($bestaand && get_post_status($bestaand) === 'publish') {
        $naam = get_post_field('post_name', $bestaand);
        if ($naam) return $naam;
    }
    $naam = trim((string) get_option('studiobaris_projecten_naam', ''));
    if ($naam !== '') {
        $adres = sanitize_title($naam);
        if ($adres !== '') return $adres;
    }
    // Geen keuze: een bestaande pagina met een gangbare naam gaat voor.
    foreach (studiobaris_bekende_adressen() as $adres) {
        $p = get_page_by_path($adres, OBJECT, 'page');
        if ($p && $p->post_status === 'publish') return $adres;
    }
    return sanitize_title(_x('projects', 'URL slug of the projects page', 'studiobaris'));
}

/** De titel voor een nieuwe projectenpagina. */
function studiobaris_gekozen_titel() {
    $naam = trim((string) get_option('studiobaris_projecten_naam', ''));
    return $naam !== '' ? $naam : __('Projects', 'studiobaris');
}

/** Formulierveld: bestaande pagina of nieuwe naam. */
function studiobaris_paginakeuze_velden() {
    $bestaand = (int) get_option('studiobaris_projecten_bestaand', 0);
    // Sinds 1.2.0: na het koppelen staat de pagina die we gebruiken al gekozen.
    if (!$bestaand && get_option('studiobaris_license')) {
        $huidig = (int) get_option('studiobaris_projecten_pagina', 0);
        if ($huidig && get_post_status($huidig) === 'publish') $bestaand = $huidig;
    }
    $naam = (string) get_option('studiobaris_projecten_naam', '');
    echo '<p><label>' . esc_html__('Where should your projects go?', 'studiobaris') . '<br>';
    // 'echo' => 0: wp_dropdown_pages geeft alleen terug; uitvoer hieronder via wp_kses().
    $keuzelijst = wp_dropdown_pages(array(
        'name'              => 'studiobaris_projecten_bestaand',
        'selected'          => absint($bestaand),
        'show_option_none'  => esc_html__('Create a new page', 'studiobaris'),
        'option_none_value' => '0',
        'echo'              => 0,
    ));
    echo wp_kses($keuzelijst, array(
        'select' => array('name' => true, 'id' => true, 'class' => true),
        'option' => array('value' => true, 'selected' => true, 'class' => true),
    ));
    echo '</label></p>';
    echo '<p><label>' . esc_html__('Name of the new page', 'studiobaris') . '<br>';
    echo '<input type="text" name="studiobaris_projecten_naam" class="regular-text" list="studiobaris-namen" value="' . esc_attr($naam) . '" placeholder="' . esc_attr(studiobaris_naam_suggesties()[0]) . '"></label>';
    echo '<datalist id="studiobaris-namen">';
    foreach (studiobaris_naam_suggesties() as $s) echo '<option value="' . esc_attr($s) . '">';
    echo '</datalist></p>';
    echo '<p class="description">' . esc_html__('Already have a page for your work? Choose it; otherwise we create a new page with this name. The address follows the name.', 'studiobaris') . '</p>';
}

/** Maak (één keer) een pagina met een shortcode. Geeft het pagina-ID, of 0. */
function studiobaris_maak_pagina($optie, $titel, $adres, $intro, $shortcode, $zoek_sc, $zoek_blok) {
    if (get_option($optie, false) !== false) return (int) get_option($optie); // al eens gedaan
    $bestaand = studiobaris_zoek_pagina($zoek_sc, $zoek_blok);
    if ($bestaand) { update_option($optie, $bestaand, false); return $bestaand; }

    // Sinds 1.1.21: staat er al een pagina op dit adres (vaak een lege "Projecten"
    // of "Reviews" uit een thema of van de klant zelf), dan gebruiken we die in
    // plaats van een tweede pagina (/projecten-2/) en een dubbel menu-item.
    $zelfde = get_page_by_path($adres, OBJECT, 'page');
    if ($zelfde && $zelfde->post_status === 'publish') {
        $pid = (int) $zelfde->ID;
        $bouwer = get_post_meta($pid, '_elementor_edit_mode', true) === 'builder'
            || strpos($zelfde->post_content, '[et_pb_') !== false
            || strpos($zelfde->post_content, '[vc_row') !== false;
        if ($bouwer) {
            // Gemaakt met een paginabouwer: wat wij toevoegen zou onzichtbaar blijven.
            // Niet aanraken; de instellingenpagina toont een tip om het blok zelf te plaatsen.
            update_option($optie . '_bouwer', $pid, false);
            update_option($optie, 0, false);
            return 0;
        }
        $blok = studiobaris_als_blok($shortcode);
        $leeg = trim(wp_strip_all_tags(strip_shortcodes($zelfde->post_content))) === '';
        $inhoud = $leeg
            ? "<!-- wp:paragraph -->\n<p>" . esc_html($intro) . "</p>\n<!-- /wp:paragraph -->\n\n" . $blok
            : rtrim($zelfde->post_content) . "\n\n" . $blok;
        $ok = wp_update_post(wp_slash(array('ID' => $pid, 'post_content' => $inhoud)), true);
        if (studiobaris_bijgewerkt($ok, $pid, $shortcode)) { update_option($optie, $pid, false); return $pid; }
    }

    $id = wp_insert_post(wp_slash(array(
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => $titel,
        'post_name'    => $adres,
        'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html($intro) . "</p>\n<!-- /wp:paragraph -->\n\n"
                        . studiobaris_als_blok($shortcode),
    )));
    $id = ($id && !is_wp_error($id)) ? (int) $id : 0;
    update_option($optie, $id, false);
    // Sinds 1.2.0: onthouden dat wij deze pagina maakten, zodat verwijderen hem opruimt.
    if ($id) update_option($optie . '_nieuw', 1, false);
    return $id;
}

/**
 * Sinds 1.2.0: wat we op pagina's zetten is een blok in plaats van een shortcode.
 * Staat de plugin uit, dan toont WordPress een onbekend blok niet, terwijl een
 * shortcode als kale tekst "[studiobaris-projecten]" op de pagina bleef staan.
 * Kale shortcodes (oude aanroepen) worden nog in een shortcode-blok gezet.
 */
function studiobaris_als_blok($inhoud) {
    return strpos($inhoud, '<!-- wp:') === 0 ? $inhoud : "<!-- wp:shortcode -->\n" . $inhoud . "\n<!-- /wp:shortcode -->";
}

/** Heeft het thema zelf projectpagina's (Vakman Pro, Emiel, portfolio-thema)? */
function studiobaris_thema_heeft_projecten() {
    return post_type_exists('project') && !studiobaris_eigen_projecttype();
}

function studiobaris_zet_alles_klaar() {
    if (!get_option('studiobaris_slug') || !get_option('studiobaris_license')) return;

    // Sinds 1.1.21: geen aparte reviewpagina. De reviews komen, net als op de
    // StudioBaris-sites, op de homepage in het blok "Wat klanten zeggen".

    $proj = 0;
    if (!studiobaris_thema_heeft_projecten() && get_option('studiobaris_projectpaginas', '1') === '1') {
        $proj = studiobaris_maak_pagina(
            'studiobaris_projecten_pagina', studiobaris_gekozen_titel(), studiobaris_gekozen_adres(),
            __('A selection of our work. Click a project for the photos and the story.', 'studiobaris'),
            '<!-- wp:studiobaris/projecten {"limit":50} /-->', 'studiobaris-projecten', 'studiobaris/projecten'
        );
        // De pagina neemt /projecten/ over: adressen opnieuw opbouwen.
        if ($proj) flush_rewrite_rules(false);
    }

    studiobaris_homepage_blok($proj);

    // Sinds 1.2.0: lukt het niet de reviews op de homepage te zetten (blokthema,
    // homepage met berichten, paginabouwer), dan komen ze onder de projecten op de
    // projectenpagina. Zo staan ze altijd ergens op de site.
    if ($proj && get_option('studiobaris_homepage_blok') !== 'gezet' && get_option('studiobaris_projecten_pagina_nieuw')
        && get_option('studiobaris_reviews_op_projecten', false) === false) {
        $p = get_post($proj);
        if ($p && strpos($p->post_content, 'studiobaris/reviews') === false && strpos($p->post_content, 'studiobaris-reviews') === false) {
            $erbij = "\n\n" . '<!-- wp:studiobaris/reviews ' . wp_json_encode(array('limit' => 50, 'kop' => __('What customers say', 'studiobaris'))) . ' /-->';
            $ok = wp_update_post(wp_slash(array('ID' => $proj, 'post_content' => $p->post_content . $erbij)), true);
            update_option('studiobaris_reviews_op_projecten', studiobaris_bijgewerkt($ok, $proj, 'studiobaris/reviews') ? 'gezet' : 'mislukt', false);
        }
    }
    // Sinds 1.1.21 zet de plugin niets in het menu: de klant doet dat zelf (tip op de instellingenpagina).
}

/**
 * "Recente projecten" onderaan de homepage, één keer. Alleen als de homepage
 * een gewone pagina is (Instellingen → Lezen → Een statische pagina) en er nog
 * geen projecten op staan. Laat het thema de homepage zelf opbouwen (laatste
 * berichten, of een vast sjabloon), dan zetten we niets: dat staat dan als tip
 * op de instellingenpagina.
 */
function studiobaris_homepage_blok($projectenpagina) {
    if (get_option('studiobaris_homepage_blok', false) !== false) return;
    $home = (get_option('show_on_front') === 'page') ? (int) get_option('page_on_front') : 0;
    $post = $home ? get_post($home) : null;
    if (!$post || $post->post_status !== 'publish') { update_option('studiobaris_homepage_blok', 'geen-pagina', false); return; }
    // Gebouwd met een paginabouwer (Elementor, Divi, WPBakery)? Dan toont die
    // zijn eigen opslag en zou ons blok onzichtbaar blijven. Niet aanraken.
    if (get_post_meta($home, '_elementor_edit_mode', true) === 'builder'
        || strpos($post->post_content, '[et_pb_') !== false
        || strpos($post->post_content, '[vc_row') !== false) {
        update_option('studiobaris_homepage_blok', 'paginabouwer', false);
        return;
    }
    $heeft_projecten = strpos($post->post_content, 'studiobaris-projecten') !== false || strpos($post->post_content, 'studiobaris/projecten') !== false;
    $heeft_reviews   = strpos($post->post_content, 'studiobaris-reviews') !== false || strpos($post->post_content, 'studiobaris/reviews') !== false;
    if ($heeft_projecten && $heeft_reviews) {
        update_option('studiobaris_homepage_blok', 'stond-er-al', false);
        return;
    }

    $blok = '';
    if (!$heeft_projecten) {
        $alle = $projectenpagina ? get_permalink($projectenpagina) : '';
        $blok .= "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__('Recent projects', 'studiobaris') . "</h2>\n<!-- /wp:heading -->\n\n"
               . '<!-- wp:studiobaris/projecten ' . wp_json_encode(array_filter(array('limit' => 3, 'view' => 'compact', 'link' => $alle ? esc_url_raw($alle) : ''))) . ' /-->';
        if ($alle) {
            $blok .= "\n\n<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\""
                   . esc_url($alle) . "\">" . esc_html__('All projects', 'studiobaris') . "</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";
        }
    }
    if (!$heeft_reviews) {
        // Sinds 1.1.21: alle reviews op de homepage, zoals op de StudioBaris-sites.
        // De kop zit in het reviewblok zelf: zolang er nog geen reviews zijn, staat er niets.
        $blok .= "\n\n" . '<!-- wp:studiobaris/reviews ' . wp_json_encode(array('limit' => 50, 'kop' => __('What customers say', 'studiobaris'))) . ' /-->';
    }
    $kenmerk = !$heeft_reviews ? 'studiobaris/reviews' : 'studiobaris/projecten';
    $ok = wp_update_post(wp_slash(array('ID' => $home, 'post_content' => $post->post_content . $blok)), true);
    $gezet = studiobaris_bijgewerkt($ok, $home, $kenmerk);
    update_option('studiobaris_homepage_blok', $gezet ? 'gezet' : 'mislukt', false);
    // Sinds 1.2.0: precies onthouden wat we toevoegden, zodat verwijderen het weer weghaalt.
    if ($gezet) update_option('studiobaris_homepage_toegevoegd', array('id' => $home, 'blok' => $blok), false);
}

// Alleen bij de eerste koppeling: de licentie was leeg en is nu ingevuld.
// Uitvoeren aan het eind van het verzoek, zodat slug én licentie allebei zijn opgeslagen.
function studiobaris_eerste_koppeling($oud, $nieuw) {
    if (!empty($GLOBALS['studiobaris_overstap_bezig'])) return; // overstap: de site is al ingericht
    if (trim((string) $oud) !== '' || trim((string) $nieuw) === '') return;
    add_action('shutdown', 'studiobaris_zet_alles_klaar');
}
add_action('update_option_studiobaris_license', function ($oud, $nieuw) { studiobaris_eerste_koppeling($oud, $nieuw); }, 10, 2);
add_action('add_option_studiobaris_license', function ($optie, $waarde) { studiobaris_eerste_koppeling('', $waarde); }, 10, 2);

// Hoofd-sync: haalt projecten op en zet ze in de CPT 'project'.
function studiobaris_sync_projects() {
    if (!post_type_exists(studiobaris_projecttype())) return ['error' => 'geen-cpt'];
    if (!studiobaris_sync_toegestaan()) return ['error' => 'ander-thema'];
    $slug = get_option('studiobaris_slug');
    $license = get_option('studiobaris_license');
    if (!$slug || !$license) return ['error' => 'geen-config'];

    // We vragen ALLE projecten op. Dat is geen luxe: hieronder gooien we projecten
    // weg die niet meer in de app staan. Zouden we maar een deel ophalen, dan zou
    // de plugin de oudere projecten van de klant in de prullenbak gooien.
    $limiet = 500;
    $cache_key = 'studiobaris_sync_' . md5($slug);
    delete_transient($cache_key);
    $result = studiobaris_api_get('projecten', ['limit' => $limiet], $cache_key);
    if (isset($result['error'])) return $result;
    $projects = isset($result['projects']) ? $result['projects'] : [];
    // Kregen we er precies zoveel als we vroegen, dan is de lijst mogelijk afgekapt
    // en weten we niet zeker wat er niet meer bestaat. Dan ruimen we niets op.
    $lijst_is_volledig = count($projects) < $limiet;
    // Veiligheidsrem (sinds 1.1.19): een lege lijst is bijna altijd een storing
    // of fout aan onze kant, geen klant die ineens alles heeft weggehaald. Dan
    // gooien we niets weg; de projectpagina's blijven gewoon staan.
    $leeg_ontvangen = empty($projects);

    $seen = [];
    $gewijzigd = false;
    foreach ($projects as $p) {
        $aid = isset($p['id']) ? (string) $p['id'] : '';
        if ($aid === '') continue;
        $seen[] = $aid;
        // Vingerafdruk van wat de app stuurt (sinds 1.1.21). Gelijk aan de vorige
        // keer: dan is er niets veranderd en slaan we dit project over.
        $afdruk = md5(wp_json_encode(array(
            isset($p['name']) ? $p['name'] : '', isset($p['ai_text']) ? $p['ai_text'] : '',
            isset($p['location']) ? $p['location'] : '', isset($p['meta_description']) ? $p['meta_description'] : '',
            isset($p['before_photos']) ? $p['before_photos'] : array(), isset($p['during_photos']) ? $p['during_photos'] : array(),
            isset($p['after_photos']) ? $p['after_photos'] : array(), STUDIOBARIS_VERSION,
        )));

        $found = get_posts([
            'post_type'   => studiobaris_projecttype(),
            'post_status' => 'any',
            'numberposts' => 1,
            'fields'      => 'ids',
            'meta_key'    => '_studiobaris_project_id',
            'meta_value'  => $aid,
        ]);
        $pid = $found ? (int) $found[0] : 0;
        if ($pid && get_post_status($pid) === 'publish' && get_post_meta($pid, '_studiobaris_afdruk', true) === $afdruk) continue;
        $gewijzigd = true;

        $arr = [
            'post_type'    => studiobaris_projecttype(),
            'post_status'  => 'publish',
            'post_title'   => studiobaris_project_titel($p),
            'post_content' => studiobaris_text_to_html(isset($p['ai_text']) ? $p['ai_text'] : '') . studiobaris_extra_fotos_html($p),
        ];
        if ($pid) {
            $arr['ID'] = $pid;
            wp_update_post(wp_slash($arr));
        } else {
            $pid = wp_insert_post(wp_slash($arr));
            if ($pid && !is_wp_error($pid)) update_post_meta($pid, '_studiobaris_project_id', $aid);
        }
        if (!$pid || is_wp_error($pid)) continue;
        update_post_meta($pid, '_studiobaris_afdruk', $afdruk);

        if (!empty($p['location'])) {
            foreach (studiobaris_plaats_meta_keys() as $mk) { update_post_meta($pid, $mk, sanitize_text_field(trim($p['location']))); }
        } elseif (array_key_exists('location', $p)) {
            // De vakman haalde de plaats weg in de app (sinds 1.1.21). Alleen als de app
            // het veld echt leeg meestuurt; ontbreekt het veld, dan laten we alles staan.
            foreach (studiobaris_plaats_meta_keys() as $mk) { delete_post_meta($pid, $mk); }
        }
        // Omschrijving voor Google (gemaakt door de app). Leeg = het thema maakt er zelf een.
        if (!empty($p['meta_description'])) {
            update_post_meta($pid, '_studiobaris_meta_description', sanitize_text_field($p['meta_description']));
        } else {
            delete_post_meta($pid, '_studiobaris_meta_description');
        }

        $voor    = !empty($p['before_photos'][0]) ? $p['before_photos'][0] : '';
        $na      = !empty($p['after_photos'][0])  ? $p['after_photos'][0]  : '';
        $tijdens = !empty($p['during_photos'][0]) ? $p['during_photos'][0] : '';
        // Voor-foto onthouden voor de voor/na-vergelijking in het thema.
        // We vergelijken met de foto die er NU hangt: is dat nog een oude
        // (mislukte) import of een ander beeld, dan zetten we hem opnieuw als
        // rechtstreeks opslag-beeld. Zo herstelt elke bestaande site zichzelf.
        if ($voor) {
            $huidig_voor = (int) get_post_meta($pid, '_studiobaris_voor_image', true);
            $voor_ext    = $huidig_voor ? get_post_meta($huidig_voor, '_studiobaris_ext_url', true) : '';
            if ($voor_ext !== $voor) {
                // Nieuwe of gewijzigde voor-foto (of nog een oude mislukte import):
                // (her)maak het rechtstreekse opslag-beeld.
                $nieuw = studiobaris_ext_attachment($pid, esc_url_raw($voor));
                if ($nieuw) { $huidig_voor = $nieuw; update_post_meta($pid, '_studiobaris_voor_url', esc_url_raw($voor)); }
            }
            // Zorg dat elke themavariant naar het juiste beeld wijst (zelfhelend,
            // ook als de sleutel eerder onder een andere naam ontbrak).
            if ($huidig_voor) {
                foreach (studiobaris_voor_meta_keys() as $mk) { update_post_meta($pid, $mk, $huidig_voor); }
            }
        } else {
            // Geen voor-foto (meer): oude verwijzing weghalen, geen zwart vak.
            foreach (studiobaris_voor_meta_keys() as $mk) { delete_post_meta($pid, $mk); }
            delete_post_meta($pid, '_studiobaris_voor_url');
        }
        // Uitgelichte afbeelding: bij voorkeur de na-foto, anders voor, anders tijdens.
        // Zo krijgt ook een project met maar één foto (welke fase dan ook) een beeld.
        $hoofd = $na ?: ($voor ?: $tijdens);
        if ($hoofd) {
            $huidig_na = get_post_thumbnail_id($pid);
            $na_ext    = $huidig_na ? get_post_meta($huidig_na, '_studiobaris_ext_url', true) : '';
            if ($na_ext !== $hoofd) {
                $n = studiobaris_ext_attachment($pid, esc_url_raw($hoofd));
                if ($n) { set_post_thumbnail($pid, $n); update_post_meta($pid, '_studiobaris_na_url', esc_url_raw($hoofd)); }
            }
        }
    }

    // Projecten die wij eerder maakten maar nu niet meer in de app staan: naar prullenbak.
    // Alleen als we zeker weten dat we de volledige lijst hebben.
    $verwijderd = 0;
    if (!$lijst_is_volledig || $leeg_ontvangen) {
        update_option('studiobaris_last_sync', time());
        update_option('studiobaris_last_sync_count', count($seen));
        return ['ok' => true, 'aantal' => count($seen), 'verwijderd' => 0, 'gewijzigd' => $gewijzigd, 'let_op' => $leeg_ontvangen ? 'lege-lijst' : 'lijst-afgekapt'];
    }
    $ours = get_posts([
        'post_type'   => studiobaris_projecttype(),
        'post_status' => 'any',
        'numberposts' => -1,
        'fields'      => 'ids',
        'meta_key'    => '_studiobaris_project_id',
    ]);
    foreach ($ours as $pid) {
        $aid = (string) get_post_meta($pid, '_studiobaris_project_id', true);
        if ($aid !== '' && !in_array($aid, $seen, true)) { wp_trash_post($pid); $verwijderd++; $gewijzigd = true; }
    }

    update_option('studiobaris_last_sync', time());
    update_option('studiobaris_last_sync_count', count($seen));
    return ['ok' => true, 'aantal' => count($seen), 'verwijderd' => $verwijderd, 'gewijzigd' => $gewijzigd];
}

// Handmatige sync-knop verwerken.
add_action('admin_init', function () {
    if (isset($_POST['studiobaris_sync_now']) && check_admin_referer('studiobaris_sync')) {
        $r = studiobaris_sync_projects();
        set_transient('studiobaris_sync_result', $r, 60);
        wp_safe_redirect(admin_url('options-general.php?page=studiobaris&sync=1'));
        exit;
    }
});

// UI-blok op de instellingenpagina.
function studiobaris_sync_ui() {
    if (!post_type_exists(studiobaris_projecttype())) {
        // Sinds 1.1.20 maakt de plugin zelf het projecttype aan; dit zie je dus
        // alleen als projectpagina's uit staan of de koppeling nog niet is ingevuld.
        if (get_option('studiobaris_projectpaginas', '1') === '0') {
            echo '<p>' . esc_html__('Project pages are off. Projects only appear through the shortcodes.', 'studiobaris') . '</p>';
        } else {
            echo '<p>' . esc_html__('Fill in the slug and license key above and save. The plugin then turns every job into its own project page.', 'studiobaris') . '</p>';
        }
        return;
    }
    if (!studiobaris_sync_toegestaan()) {
        if (get_option('studiobaris_projectpaginas', '1') === '0') {
            echo '<p>' . esc_html__('Project pages are off. Projects only appear through the shortcodes.', 'studiobaris') . '</p>';
        } else {
            echo '<p style="color:#b32d2e">&#9888; ' . esc_html__('Your theme already has its own \'project\' type (for example a portfolio). We do not write into it; use the shortcodes to show your projects.', 'studiobaris') . '</p>';
        }
        return;
    }
    if (studiobaris_eigen_projecttype() && ($studiobaris_pl = studiobaris_projectenpagina_link())) {
        echo '<p class="description">' . esc_html__('Your projects are on', 'studiobaris') . ' <a href="' . esc_url($studiobaris_pl) . '" target="_blank" rel="noopener">' . esc_html(preg_replace('#^https?://#', '', $studiobaris_pl)) . '</a>.</p>';
        // Sinds 1.1.21: de klant zet de pagina zelf in het menu; wij zeggen waar.
        if (function_exists('wp_is_block_theme') && wp_is_block_theme()) {
            $studiobaris_menu_url  = admin_url('site-editor.php?p=%2Fnavigation');
            $studiobaris_menu_stap = __('Go to <strong>Appearance &rarr; Editor &rarr; Navigation</strong>, open your menu, click <strong>+</strong> and choose your projects page. Then click <strong>Save</strong>.', 'studiobaris');
        } else {
            $studiobaris_menu_url  = admin_url('nav-menus.php');
            $studiobaris_menu_stap = __('Go to <strong>Appearance &rarr; Menus</strong>, tick your projects page under <strong>Pages</strong> on the left, click <strong>Add to Menu</strong> and then <strong>Save Menu</strong>. No menu on your site yet? Under <strong>Menu Settings</strong> at the bottom, tick the place where the menu should go (usually "Primary" or "Header").', 'studiobaris');
        }
        echo '<div class="notice notice-info inline" style="margin:10px 0;padding:10px 14px"><p><strong>' . esc_html__('Tip: add your projects to your menu.', 'studiobaris') . '</strong> ' . esc_html__('The plugin creates the page but does not add it to your menu.', 'studiobaris') . ' ' . wp_kses_post($studiobaris_menu_stap) . ' <a href="' . esc_url($studiobaris_menu_url) . '">' . esc_html__('Go to your menu', 'studiobaris') . ' &rarr;</a></p></div>';
    }
    if (get_option('studiobaris_projectpaginas', '1') === '0') {
        echo '<p>' . wp_kses_post(__('Project pages are off (see the setting above). You can show your projects with <code>[studiobaris-projecten]</code>.', 'studiobaris')) . '</p>';
        return;
    }
    if (!studiobaris_sync_toegestaan()) {
        echo '<p>' . wp_kses_post(__('This theme has its own project type. To leave your portfolio alone, StudioBaris creates no project pages here. Use <code>[studiobaris-projecten]</code> to show your projects.', 'studiobaris')) . '</p>';
        return;
    }
    $last = (int) get_option('studiobaris_last_sync', 0);
    $count = (int) get_option('studiobaris_last_sync_count', 0);
    // Alleen een melding tonen na een sync; er wordt hier niets verwerkt (de sync zelf heeft een nonce).
    if (isset($_GET['sync'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $r = get_transient('studiobaris_sync_result');
        if (is_array($r)) {
            if (isset($r['ok'])) {
                /* translators: %d: number of project pages */
                $studiobaris_tekst = sprintf(_n('Sync done: %d project page updated.', 'Sync done: %d project pages updated.', intval($r['aantal']), 'studiobaris'), intval($r['aantal']));
                /* translators: %d: number of removed project pages */
                if ($r['verwijderd']) $studiobaris_tekst .= ' ' . sprintf(__('%d removed.', 'studiobaris'), intval($r['verwijderd']));
                echo '<div class="notice notice-success"><p>&#10003; ' . esc_html($studiobaris_tekst) . '</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>&#9888; ' . esc_html__('Sync error:', 'studiobaris') . ' ' . esc_html($r['error']) . '</p></div>';
            }
        }
    }
    echo '<p>' . esc_html__('Every job from the app automatically becomes a real project page (with its own address, photos and text). This runs by itself every 10 minutes.', 'studiobaris') . '</p>';
    if ($last) {
        /* translators: 1: date and time, 2: number of projects */
        echo '<p class="description">' . esc_html(sprintf(__('Last sync: %1$s, %2$d projects.', 'studiobaris'), date_i18n('j M Y H:i', $last), intval($count))) . '</p>';
    }
    echo '<form method="post">';
    wp_nonce_field('studiobaris_sync');
    echo '<button name="studiobaris_sync_now" value="1" class="button button-primary">' . esc_html__('Sync now', 'studiobaris') . '</button>';
    echo '</form>';
}



/* ------------------------------------------------------------------
 * Account aanmaken met één klik (sinds 1.2.0)
 * ------------------------------------------------------------------
 * De plugin maakt een eenmalige code, stuurt naam, e-mail en domein naar
 * StudioBaris, en StudioBaris belt deze site terug op /bevestig met die code.
 * Klopt de code, dan krijgen we slug en sleutel terug en slaan die op. Dat
 * zet daarna vanzelf de projectenpagina en de homepageblokken klaar.
 * ---------------------------------------------------------------- */
add_action('admin_post_studiobaris_aanmelden', function () {
    if (!current_user_can('manage_options')) wp_die(esc_html__('No access.', 'studiobaris'));
    check_admin_referer('studiobaris_aanmelden');

    $terug = admin_url('options-general.php?page=studiobaris');
    $voornaam = isset($_POST['studiobaris_voornaam']) ? sanitize_text_field(wp_unslash($_POST['studiobaris_voornaam'])) : '';
    $naam  = isset($_POST['studiobaris_naam']) ? sanitize_text_field(wp_unslash($_POST['studiobaris_naam'])) : '';
    $email = isset($_POST['studiobaris_email']) ? sanitize_email(wp_unslash($_POST['studiobaris_email'])) : '';
    $akkoord = !empty($_POST['studiobaris_akkoord']);

    // Sinds 1.2.0: gaat er iets mis, dan staat wat de klant invulde er weer.
    set_transient('studiobaris_aanmeld_waarden', array('voornaam' => $voornaam, 'naam' => $naam, 'email' => $email), 5 * MINUTE_IN_SECONDS);

    if ($voornaam === '' || $naam === '' || !is_email($email) || !$akkoord) {
        set_transient('studiobaris_aanmeld_melding', __('Fill in your first name, business name and email address and agree to the terms.', 'studiobaris'), 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect($terug);
        exit;
    }

    $code = wp_generate_password(40, false, false);
    set_transient('studiobaris_bevestig_code', wp_hash_password($code), 10 * MINUTE_IN_SECONDS);

    $res = wp_remote_post(rtrim(STUDIOBARIS_SERVER, '/') . '/api/plugin/aanmelden', array(
        'timeout' => 30,
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode(array(
            'naam'    => $naam,
            'contact_naam' => $voornaam,
            'email'   => $email,
            'domein'  => studiobaris_current_domain(),
            'code'    => $code,
            'akkoord' => true,
            'taal'    => get_locale(),
        )),
    ));
    delete_transient('studiobaris_bevestig_code');

    if (is_wp_error($res)) {
        set_transient('studiobaris_aanmeld_melding', __('StudioBaris cannot be reached right now. Please try again shortly.', 'studiobaris'), 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect($terug);
        exit;
    }
    $data = json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($data) || empty($data['ok']) || empty($data['slug']) || empty($data['license'])) {
        $fout = is_array($data) && !empty($data['error']) ? sanitize_text_field((string) $data['error']) : __('Signing up did not work. Please try again shortly.', 'studiobaris');
        set_transient('studiobaris_aanmeld_melding', $fout, 5 * MINUTE_IN_SECONDS);
        // Sinds 14 dec 2026: lukte de controle van de site niet, dan kan de klant
        // StudioBaris om hulp vragen. We bewaren wat er nodig is voor die vraag.
        if (is_array($data) && !empty($data['hulp'])) {
            set_transient('studiobaris_aanmeld_hulp', array(
                'voornaam' => $voornaam, 'naam' => $naam, 'email' => $email,
                'reden' => isset($data['reden']) ? sanitize_key((string) $data['reden']) : '',
            ), HOUR_IN_SECONDS);
        } else {
            delete_transient('studiobaris_aanmeld_hulp');
        }
        wp_safe_redirect($terug);
        exit;
    }

    // Keuze voor de projectenpagina eerst opslaan: de koppeling zet de pagina klaar.
    update_option('studiobaris_projecten_bestaand', isset($_POST['studiobaris_projecten_bestaand']) ? absint($_POST['studiobaris_projecten_bestaand']) : 0);
    update_option('studiobaris_projecten_naam', isset($_POST['studiobaris_projecten_naam']) ? sanitize_text_field(wp_unslash($_POST['studiobaris_projecten_naam'])) : '');
    update_option('studiobaris_slug', studiobaris_schoon_tekst($data['slug']));
    update_option('studiobaris_license', studiobaris_schoon_tekst($data['license']));
    delete_transient('studiobaris_aanmeld_waarden');
    studiobaris_clear_cache();
    wp_safe_redirect(add_query_arg('studiobaris_welkom', '1', $terug));
    exit;
});

add_action('admin_post_studiobaris_hulp', function () {
    if (!current_user_can('manage_options')) wp_die(esc_html__('No access.', 'studiobaris'));
    check_admin_referer('studiobaris_hulp');
    $terug = admin_url('options-general.php?page=studiobaris');
    $h = get_transient('studiobaris_aanmeld_hulp');
    if (!is_array($h)) { wp_safe_redirect($terug); exit; }
    global $wp_version;
    $res = wp_remote_post(rtrim(STUDIOBARIS_SERVER, '/') . '/api/plugin/hulp', array(
        'timeout' => 15,
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode(array(
            'naam' => $h['naam'], 'contact_naam' => $h['voornaam'], 'email' => $h['email'],
            'domein' => studiobaris_current_domain(), 'reden' => $h['reden'],
            'taal' => get_locale(), 'wp' => (string) $wp_version, 'php' => PHP_VERSION,
        )),
    ));
    $data = is_wp_error($res) ? null : json_decode(wp_remote_retrieve_body($res), true);
    if (is_array($data) && !empty($data['ok'])) {
        delete_transient('studiobaris_aanmeld_hulp');
        set_transient('studiobaris_hulp_verstuurd', $h['email'], 5 * MINUTE_IN_SECONDS);
    } else {
        set_transient('studiobaris_aanmeld_melding', __('Your request could not be sent. Email us at info@studiobaris.nl.', 'studiobaris'), 5 * MINUTE_IN_SECONDS);
    }
    set_transient('studiobaris_aanmeld_waarden', array('voornaam' => $h['voornaam'], 'naam' => $h['naam'], 'email' => $h['email']), 5 * MINUTE_IN_SECONDS);
    wp_safe_redirect($terug);
    exit;
});

add_action('rest_api_init', function () {
    register_rest_route('studiobaris/v1', '/bevestig', array(
        'methods'             => 'GET',
        // Openbaar: StudioBaris belt dit aan zonder in te loggen. Het bewijs is de
        // eenmalige code die alleen deze site en StudioBaris kennen, 10 minuten geldig.
        'permission_callback' => '__return_true',
        'callback'            => function (WP_REST_Request $request) {
            $code  = (string) $request->get_param('code');
            $hash  = get_transient('studiobaris_bevestig_code');
            $klopt = $hash && $code !== '' && wp_check_password($code, $hash);
            return new WP_REST_Response(array('ok' => (bool) $klopt), $klopt ? 200 : 404);
        },
    ));
});


/* ------------------------------------------------------------------
 * Reviewlink op het eigen domein (sinds 1.2.0)
 * ------------------------------------------------------------------
 * De app stuurt eindklanten naar https://<deze site>/?studiobaris_review=<code> (of /review/<code>). Een link
 * op het domein van het bedrijf zelf oogt vertrouwder dan een onbekend adres.
 * Wij sturen door naar het reviewformulier van StudioBaris.
 * ---------------------------------------------------------------- */
add_action('init', function () {
    add_rewrite_rule('^review/([A-Za-z0-9]{8,64})/?$', 'index.php?studiobaris_review=$matches[1]', 'top');
    if (get_option('studiobaris_review_regel') !== STUDIOBARIS_VERSION) {
        flush_rewrite_rules(false);
        update_option('studiobaris_review_regel', STUDIOBARIS_VERSION, false);
    }
});
add_filter('query_vars', function ($vars) {
    $vars[] = 'studiobaris_review';
    return $vars;
});
add_action('template_redirect', function () {
    $code = get_query_var('studiobaris_review');
    if (!$code || !preg_match('/^[A-Za-z0-9]{8,64}$/', $code)) return;
    if (!get_option('studiobaris_license')) return;
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    // Vaste bestemming op de StudioBaris-server; alleen de code komt van buiten.
    add_filter('allowed_redirect_hosts', function ($hosts) {
        $hosts[] = wp_parse_url(STUDIOBARIS_SERVER, PHP_URL_HOST);
        return $hosts;
    });
    wp_safe_redirect(rtrim(STUDIOBARIS_SERVER, '/') . '/r/' . rawurlencode($code), 302, 'StudioBaris');
    exit;
});

/* Updates lopen via WordPress.org (sinds 1.2.0); geen eigen updatekanaal meer. */


/* ------------------------------------------------------------------
 * Direct bijwerken vanuit de app (push in plaats van pull)
 * ------------------------------------------------------------------
 *
 * WordPress heeft geen echte klok. Geplande taken draaien alleen als er
 * toevallig iemand op de site komt, en met een full-page cache draait de PHP
 * dan vaak niet eens. Een vakman met weinig bezoekers zag zijn nieuwe project
 * daardoor pas uren later op zijn site verschijnen.
 *
 * Daarom dit eindpunt: zodra de klant in de app op "plaatsen" tikt, belt de app
 * zijn site aan en halen we het meteen binnen. Beveiligd met dezelfde
 * licentiesleutel die de plugin al gebruikt.
 */
add_action('rest_api_init', function () {
    register_rest_route('studiobaris/v1', '/ververs', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => 'studiobaris_rest_ververs',
    ]);
});

/* ------------------------------------------------------------------
 * Beveiligingsplugins die het seintje van de app tegenhouden (sinds 1.1.21)
 * ------------------------------------------------------------------
 * All-In-One Security kan "onbevoegde REST-verzoeken" blokkeren. Dan komt het
 * seintje van de app (ververs) niet meer binnen.
 * We zetten die instelling bewust NIET zelf om (dat is de beveiliging van de
 * klant), maar tonen een duidelijke melding met wat er aangevinkt moet worden.
 * ------------------------------------------------------------------ */
function studiobaris_aios_blokkeert() {
    if (!defined('AIO_WP_SECURITY_VERSION') && !class_exists('AIO_WP_Security')) return false;
    $c = get_option('aio_wp_security_configs');
    if (!is_array($c) || empty($c['aiowps_disallow_unauthorized_rest_requests'])) return false;
    $lijst = isset($c['aios_whitelisted_rest_routes']) ? (array) $c['aios_whitelisted_rest_routes'] : array();
    foreach ($lijst as $route) { if (stripos((string) $route, 'studiobaris') !== false) return false; }
    return true;
}

function studiobaris_aios_melding($alleen_tekst = false) {
    if (!studiobaris_aios_blokkeert()) return '';
    $url = admin_url('admin.php?page=aiowpsec_firewall&subtab=wp-rest-api');
    $p = '<p><strong>' . esc_html__('Note: your security plugin is blocking the StudioBaris app.', 'studiobaris') . '</strong> '
        . esc_html__('All-In-One Security blocks requests from outside. New projects then only appear on your site after up to 10 minutes.', 'studiobaris') . ' '
        . wp_kses_post(__('Fix: go to <strong>AIOS &rarr; Firewall &rarr; PHP rules &rarr; WP REST API</strong>, turn on the switch for <strong>studiobaris</strong> under <strong>Allowlisted REST routes</strong> and click <strong>Save PHP firewall settings</strong>.', 'studiobaris')) . ' '
        . '<a href="' . esc_url($url) . '">' . esc_html__('Go to that setting', 'studiobaris') . ' &rarr;</a></p>';
    if ($alleen_tekst) return $p;
    return '<div class="notice notice-error inline" style="margin:10px 0;padding:10px 14px">' . $p . '</div>';
}

// Ook op het dashboard, zodat de klant het ziet zonder de StudioBaris-pagina te openen.
// Sinds 1.2.1 wegklikbaar (WordPress.org-richtlijn 11): na wegklikken 30 dagen niet
// meer op het dashboard; op de StudioBaris-instellingenpagina blijft hij staan.
add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    $scherm = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$scherm || !in_array($scherm->id, array('dashboard', 'plugins'), true)) return;
    $weg = (int) get_user_meta(get_current_user_id(), 'studiobaris_aios_weg', true);
    if ($weg && $weg > time() - 30 * DAY_IN_SECONDS) return;
    $melding = studiobaris_aios_melding(true);
    if ($melding === '') return;
    echo '<div class="notice notice-warning is-dismissible studiobaris-aios-weg">' . wp_kses_post($melding) . '</div>';
    wp_register_script('studiobaris-aios', false, array(), STUDIOBARIS_VERSION, true);
    wp_enqueue_script('studiobaris-aios');
    wp_add_inline_script('studiobaris-aios', 'document.addEventListener("click",function(e){if(e.target&&e.target.closest(".studiobaris-aios-weg .notice-dismiss")){var d=new FormData();d.append("action","studiobaris_aios_weg");d.append("_wpnonce",' . wp_json_encode(wp_create_nonce('studiobaris_aios_weg')) . ');fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",body:d,credentials:"same-origin"});}});');
});
add_action('wp_ajax_studiobaris_aios_weg', function () {
    check_ajax_referer('studiobaris_aios_weg');
    if (current_user_can('manage_options')) update_user_meta(get_current_user_id(), 'studiobaris_aios_weg', time());
    wp_send_json_success();
});

/* ------------------------------------------------------------------
 * Vraag om een review in de WordPress-store (sinds 1.2.4)
 * ------------------------------------------------------------------
 * Alleen op de eigen instellingenpagina, vanaf twee projecten uit de app, voor
 * iedereen met dezelfde tekst. Na een klik op een van de knoppen of het kruisje
 * komt de vraag bij die gebruiker niet meer terug. Er gaat niets naar StudioBaris.
 * ------------------------------------------------------------------ */

/** Hoeveel projecten uit de app er op deze site staan (tot 2 tellen is genoeg). */
function studiobaris_aantal_projecten() {
    if (studiobaris_sync_toegestaan()) return (int) get_option('studiobaris_last_sync_count', 0);
    // Zonder projectpagina's staan de projecten er via de shortcode of het blok.
    $antwoord = studiobaris_api_get('projecten', array('limit' => 2), 'studiobaris_projects_' . md5(get_option('studiobaris_slug') . '_2'));
    return isset($antwoord['projects']) && is_array($antwoord['projects']) ? count($antwoord['projects']) : 0;
}

function studiobaris_reviewvraag() {
    if (!current_user_can('manage_options')) return;
    if (get_user_meta(get_current_user_id(), 'studiobaris_reviewvraag_weg', true)) return;
    if (studiobaris_aantal_projecten() < 2) return;
    ?>
        <div id="studiobaris-reviewvraag" style="position:relative;background:#fff;border:1px solid #dbe3ec;border-left:4px solid #C79A56;padding:16px 48px 16px 20px;margin:0 0 22px;max-width:822px;box-sizing:border-box">
            <h2 style="margin:0 0 6px"><?php esc_html_e('What do you think of StudioBaris?', 'studiobaris'); ?></h2>
            <p style="margin:0 0 12px"><?php esc_html_e('Your projects are on your site. Would you write an honest review in the WordPress plugin directory about how it works for you? It helps other tradespeople.', 'studiobaris'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:0 0 10px">
                <input type="hidden" name="action" value="studiobaris_reviewvraag_weg">
                <?php wp_nonce_field('studiobaris_reviewvraag_weg'); ?>
                <a href="https://wordpress.org/support/plugin/studiobaris/reviews/#new-post" target="_blank" rel="noopener" class="button button-primary" id="studiobaris-review-schrijven"><?php esc_html_e('Write a review', 'studiobaris'); ?></a>
                <button type="submit" class="button"><?php esc_html_e('Do not show again', 'studiobaris'); ?></button>
                <button type="submit" style="position:absolute;top:8px;right:8px;width:32px;height:32px;padding:0;border:0;background:none;cursor:pointer;color:#50575e" aria-label="<?php esc_attr_e('Do not show again', 'studiobaris'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
            </form>
            <p class="description" style="margin:0"><?php
                esc_html_e('You need a free WordPress.org account for this. That is not the login of this website.', 'studiobaris');
                echo ' ';
                /* translators: %s: email address */
                echo wp_kses(sprintf(__('Something not working well? Email %s.', 'studiobaris'), '<a href="mailto:info@studiobaris.nl">info@studiobaris.nl</a>'), array('a' => array('href' => true)));
            ?></p>
        </div>
    <?php
    // Wie de reviewpagina opent, krijgt de vraag ook niet meer. De knoppen werken zonder script.
    wp_register_script('studiobaris-reviewvraag', false, array(), STUDIOBARIS_VERSION, true);
    wp_enqueue_script('studiobaris-reviewvraag');
    wp_add_inline_script('studiobaris-reviewvraag', '(function(){var k=document.getElementById("studiobaris-review-schrijven"),b=document.getElementById("studiobaris-reviewvraag");if(!k||!b)return;function weg(){var d=new FormData(b.querySelector("form"));fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",body:d,credentials:"same-origin",keepalive:true});setTimeout(function(){b.style.display="none";},300);}k.addEventListener("click",weg);k.addEventListener("auxclick",function(e){if(e.button===1)weg();});})();');
}

add_action('admin_post_studiobaris_reviewvraag_weg', function () {
    check_admin_referer('studiobaris_reviewvraag_weg');
    if (!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to do that.', 'studiobaris'), '', array('response' => 403));
    update_user_meta(get_current_user_id(), 'studiobaris_reviewvraag_weg', time());
    wp_safe_redirect(admin_url('options-general.php?page=studiobaris'));
    exit;
});
add_action('wp_ajax_studiobaris_reviewvraag_weg', function () {
    check_ajax_referer('studiobaris_reviewvraag_weg');
    if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
    update_user_meta(get_current_user_id(), 'studiobaris_reviewvraag_weg', time());
    wp_send_json_success();
});

function studiobaris_licentie_ok(WP_REST_Request $request) {
    $license = trim((string) get_option('studiobaris_license', ''));
    $gegeven = trim((string) $request->get_header('x-sb-license'));
    if ($license === '' || $gegeven === '') return false;
    return hash_equals($license, $gegeven);
}

/**
 * Alle bekende paginacaches legen (LiteSpeed, WP Rocket, W3TC, WP Fastest Cache
 * en meer). Gebruikt na het seintje van de app en, sinds 1.1.21, na de controle
 * elke 10 minuten als er iets veranderde.
 */
function studiobaris_leeg_paginacaches() {
    // The hooks and functions below belong to cache plugins and hosts; we only call them to clear their cache.
    do_action('litespeed_purge_all');
    if (function_exists('rocket_clean_domain')) {
        rocket_clean_domain();
    }
    if (function_exists('w3tc_flush_all')) {
        w3tc_flush_all();
    }
    if (function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache();
    }
    // Sinds 1.1.18: ook de caches die we op andermans hosting tegenkomen.
    // Een do_action zonder luisteraar doet niets, dus dit is altijd veilig.
    if (function_exists('sg_cachepress_purge_cache')) {
        sg_cachepress_purge_cache();               // SiteGround
    }
    do_action('breeze_clear_all_cache');           // Breeze (Cloudways)
    do_action('wphb_clear_page_cache');            // Hummingbird
    do_action('rt_nginx_helper_purge_all');        // Nginx Helper
    do_action('wpfc_clear_all_cache');             // WP Fastest Cache
    if (function_exists('wpo_cache_flush')) {
        wpo_cache_flush();                         // WP-Optimize
    }
    if (class_exists('autoptimizeCache') && method_exists('autoptimizeCache', 'clearall')) {
        autoptimizeCache::clearall();              // Autoptimize
    }
}

function studiobaris_rest_ververs(WP_REST_Request $request) {
    if (!studiobaris_licentie_ok($request)) {
        return new WP_REST_Response(['ok' => false, 'error' => 'invalid-license'], 403);
    }

    // Alles wat we van StudioBaris hadden onthouden weggooien.
    studiobaris_clear_cache();

    // Projecten meteen opnieuw ophalen en als paginas wegschrijven.
    $resultaat = studiobaris_sync_projects();

    // Full-page caches legen, anders blijven bezoekers de oude pagina zien.
    studiobaris_leeg_paginacaches();

    return new WP_REST_Response([
        'ok'      => true,
        'versie'  => STUDIOBARIS_VERSION,
        'sync'    => $resultaat,
    ], 200);
}


/* ------------------------------------------------------------------
 * Local SEO op projectpagina's (sinds 1.1.17)
 *
 * Alleen op losse projectpagina's die uit de app komen (_studiobaris_project_id).
 * We zetten in de <head>: de omschrijving voor Google, de deelgegevens
 * (Open Graph, met de projectfoto i.p.v. het logo) en gestructureerde data
 * die project, plaats en bedrijf aan elkaar koppelt. De titel krijgt
 * "in [plaats]" als de plaats er nog niet in staat.
 *
 * Werkt samen met Vakman Pro: dat thema vult alleen aan wat nog niet in de
 * head staat, dus het stapt hier vanzelf opzij. Op de homepage zetten we
 * bewust NIETS: daar staat het LocalBusiness-blok van het thema, en dat
 * verdwijnt zodra er al JSON-LD in de head staat.
 * ------------------------------------------------------------------ */

/** Titel voor een project zonder eigen naam: liever "Klus in Katwijk" dan "Project". */
function studiobaris_project_titel($p) {
    $naam = !empty($p['name']) ? trim(preg_replace('/\s+/', ' ', $p['name'])) : '';
    if ($naam !== '') return $naam;
    $plaats = !empty($p['location']) ? trim($p['location']) : '';
    /* translators: 1: job title, 2: place */
    return $plaats !== '' ? sprintf(__('%1$s in %2$s', 'studiobaris'), __('Job', 'studiobaris'), $plaats) : __('Project', 'studiobaris');
}

/** Is dit een losse projectpagina die uit de app komt? Geeft het post-ID of 0. */
function studiobaris_seo_project_id() {
    if (is_admin() || !is_singular(studiobaris_projecttype())) return 0;
    $id = (int) get_queried_object_id();
    return ($id && get_post_meta($id, '_studiobaris_project_id', true)) ? $id : 0;
}

/** Draait er een SEO-plugin die zelf altijd meta zet? Dan doen wij niets in de head. */
function studiobaris_seo_plugin_actief() {
    return defined('WPSEO_VERSION') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION')
        || (defined('RANK_MATH_VERSION') && apply_filters('studiobaris_rank_math_zet_meta', false));
}

/** Adres voor zoekmachines. Het land alleen als de taal van de site dat vastlegt. */
function studiobaris_seo_adres($plaats) {
    $adres = array('@type' => 'PostalAddress', 'addressLocality' => $plaats);
    $landen = array('nl_NL' => 'NL', 'nl_NL_formal' => 'NL', 'nl_BE' => 'BE');
    $taal = get_locale();
    if (isset($landen[$taal])) $adres['addressCountry'] = $landen[$taal];
    return $adres;
}

function studiobaris_seo_plaats($id) {
    return trim((string) get_post_meta($id, '_studiobaris_plaats', true));
}

// Titel: "Garage gebouwd" wordt "Garage gebouwd in Noordwijk".
add_filter('document_title_parts', function ($delen) {
    $id = studiobaris_seo_project_id();
    if (!$id || empty($delen['title'])) return $delen;
    $plaats = studiobaris_seo_plaats($id);
    if ($plaats !== '' && stripos($delen['title'], $plaats) === false) {
        /* translators: 1: job title, 2: place */
        $delen['title'] = sprintf(__('%1$s in %2$s', 'studiobaris'), $delen['title'], $plaats);
    }
    return $delen;
}, 20);

function studiobaris_seo_omschrijving($id) {
    $eigen = trim((string) get_post_meta($id, '_studiobaris_meta_description', true));
    if ($eigen !== '') return $eigen;
    $tekst = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(get_post_field('post_content', $id))));
    // De fotogalerij-kop hoort niet in de omschrijving.
    $tekst = trim(preg_replace('/(Meer foto\'s van deze klus|More photos of this job|' . preg_quote(__('More photos of this job', 'studiobaris'), '/') . ').*$/us', '', $tekst));
    if (function_exists('mb_strlen') && mb_strlen($tekst) > 155) {
        $tekst = mb_substr($tekst, 0, 152);
        $tekst = rtrim(mb_substr($tekst, 0, (int) mb_strrpos($tekst, ' ')), ' ,.;:') . '...';
    }
    return $tekst;
}

/** Alle foto's van het project (eerst de hoofdfoto), als originelen. */
function studiobaris_seo_fotos($id) {
    $urls = array();
    $hoofd = get_post_meta($id, '_studiobaris_na_url', true);
    if ($hoofd) $urls[] = $hoofd;
    $voor = get_post_meta($id, '_studiobaris_voor_url', true);
    if ($voor) $urls[] = $voor;
    $urls = array_values(array_unique(array_filter($urls)));
    return array_map(function ($u) { return studiobaris_render_url($u, 1200); }, $urls);
}

add_action('wp_head', function () {
    $id = studiobaris_seo_project_id();
    if (!$id || studiobaris_seo_plugin_actief()) return;

    // wp_get_document_title() geeft HTML-entiteiten terug (&#8211;); in JSON willen we gewone tekens.
    $titel  = html_entity_decode(wp_get_document_title(), ENT_QUOTES, 'UTF-8');
    $oms    = studiobaris_seo_omschrijving($id);
    $url    = get_permalink($id);
    $fotos  = studiobaris_seo_fotos($id);
    $plaats = studiobaris_seo_plaats($id);
    $home   = home_url('/');
    $bedrijf = get_bloginfo('name');

    // De omschrijving uit de app zetten we zelf; zonder die maakt het thema er een.
    // Sinds 1.1.21: op ons eigen projecttype maakt geen thema er een, dan nemen
    // we het begin van de projecttekst (punt 12).
    if ($oms !== '' && (get_post_meta($id, '_studiobaris_meta_description', true) || studiobaris_eigen_projecttype())) {
        echo '<meta name="description" content="' . esc_attr($oms) . '">' . "\n";
    }

    // Deelgegevens: WhatsApp, Facebook en LinkedIn tonen nu de projectfoto.
    $og = array(
        'og:type'      => 'article',
        'og:locale'    => get_locale(),
        'og:site_name' => $bedrijf,
        'og:title'     => $titel,
        'og:url'       => $url,
    );
    if ($oms !== '') $og['og:description'] = $oms;
    if (!empty($fotos)) $og['og:image'] = $fotos[0];
    foreach ($og as $k => $v) {
        printf('<meta property="%s" content="%s">' . "\n", esc_attr($k), esc_attr($v));
    }
    printf('<meta name="twitter:card" content="%s">' . "\n", !empty($fotos) ? 'summary_large_image' : 'summary');
    printf('<meta name="twitter:title" content="%s">' . "\n", esc_attr($titel));
    if ($oms !== '') printf('<meta name="twitter:description" content="%s">' . "\n", esc_attr($oms));
    if (!empty($fotos)) printf('<meta name="twitter:image" content="%s">' . "\n", esc_attr($fotos[0]));

    // Gestructureerde data: dit werk, op deze plek, door dit bedrijf.
    // Het @id van het bedrijf is hetzelfde als in het LocalBusiness-blok van
    // Vakman Pro op de homepage, zodat Google en AI-zoekers ze aan elkaar koppelen.
    $werk = array(
        '@type'       => 'CreativeWork',
        '@id'         => $url . '#project',
        'name'        => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'),
        'url'         => $url,
        'dateCreated' => get_the_date('c', $id),
        'creator'     => array('@id' => $home . '#bedrijf'),
        'inLanguage'  => get_bloginfo('language'),
    );
    if ($oms !== '') $werk['description'] = $oms;
    if (!empty($fotos)) $werk['image'] = $fotos;
    if ($plaats !== '') {
        $werk['contentLocation'] = array(
            '@type'   => 'Place',
            'name'    => $plaats,
            'address' => studiobaris_seo_adres($plaats),
        );
    }
    $data = array(
        '@context' => 'https://schema.org',
        '@graph'   => array(
            array(
                '@type'         => 'WebPage',
                '@id'           => $url . '#pagina',
                'url'           => $url,
                'name'          => $titel,
                'inLanguage'    => get_bloginfo('language'),
                'datePublished' => get_the_date('c', $id),
                'dateModified'  => get_the_modified_date('c', $id),
                'about'         => array('@id' => $url . '#project'),
                'isPartOf'      => array('@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => $bedrijf),
            ),
            $werk,
            array('@type' => 'LocalBusiness', '@id' => $home . '#bedrijf', 'name' => $bedrijf, 'url' => $home),
        ),
    );
    // JSON_HEX_TAG/AMP: een '</script>' in een projecttekst kan het blok niet afsluiten.
    echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
}, 5);



/* ------------------------------------------------------------------
 * Yoast SEO (sinds 1.1.21)
 *
 * Met Yoast actief zetten wij zelf niets in de head (zie hierboven), maar
 * geven we onze gegevens AAN Yoast via zijn eigen filters. Yoast blijft zo
 * de enige die tags schrijft: geen dubbele tags. Wat de klant in Yoast zelf
 * voor dit project heeft ingevuld, laten we altijd staan.
 * ------------------------------------------------------------------ */
function studiobaris_yoast_project_id() {
    if (!defined('WPSEO_VERSION')) return 0;
    return studiobaris_seo_project_id();
}

/** "Garage gebouwd - Bedrijf" wordt "Garage gebouwd in Noordwijk - Bedrijf". */
function studiobaris_yoast_titel($titel) {
    $id = studiobaris_yoast_project_id();
    if (!$id || !is_string($titel) || $titel === '') return $titel;
    if (trim((string) get_post_meta($id, '_yoast_wpseo_title', true)) !== '') return $titel;
    $plaats = studiobaris_seo_plaats($id);
    if ($plaats === '' || stripos($titel, $plaats) !== false) return $titel;
    $naam = get_the_title($id);
    foreach (array($naam, html_entity_decode($naam, ENT_QUOTES, 'UTF-8')) as $n) {
        if ($n !== '' && ($pos = strpos($titel, $n)) !== false) {
            /* translators: 1: job title, 2: place */
            return substr_replace($titel, sprintf(__('%1$s in %2$s', 'studiobaris'), $n, $plaats), $pos, strlen($n));
        }
    }
    return $titel;
}
add_filter('wpseo_title', 'studiobaris_yoast_titel', 20);
add_filter('wpseo_opengraph_title', 'studiobaris_yoast_titel', 20);
add_filter('wpseo_twitter_title', 'studiobaris_yoast_titel', 20);

/** Omschrijving: die van de klant in Yoast, anders die uit de app, anders de projecttekst. */
function studiobaris_yoast_omschrijving($oms) {
    $id = studiobaris_yoast_project_id();
    if (!$id) return $oms;
    if (trim((string) get_post_meta($id, '_yoast_wpseo_metadesc', true)) !== '') return $oms;
    $eigen = studiobaris_seo_omschrijving($id);
    return $eigen !== '' ? $eigen : $oms;
}
add_filter('wpseo_metadesc', 'studiobaris_yoast_omschrijving', 20);
add_filter('wpseo_opengraph_desc', 'studiobaris_yoast_omschrijving', 20);
add_filter('wpseo_twitter_description', 'studiobaris_yoast_omschrijving', 20);

/** Deelafbeelding: de projectfoto, tenzij de klant in Yoast zelf een afbeelding koos. */
add_filter('wpseo_add_opengraph_images', function ($container) {
    $id = studiobaris_yoast_project_id();
    if (!$id || !is_object($container) || !method_exists($container, 'add_image_by_url')) return $container;
    if (get_post_meta($id, '_yoast_wpseo_opengraph-image', true)) return $container;
    if (method_exists($container, 'has_images') && $container->has_images()) return $container;
    $fotos = studiobaris_seo_fotos($id);
    if (!empty($fotos)) $container->add_image_by_url($fotos[0]);
    return $container;
}, 20);
add_filter('wpseo_twitter_image', function ($img) {
    $id = studiobaris_yoast_project_id();
    if (!$id || get_post_meta($id, '_yoast_wpseo_twitter-image', true)) return $img;
    if (is_string($img) && $img !== '') return $img;
    $fotos = studiobaris_seo_fotos($id);
    return !empty($fotos) ? $fotos[0] : $img;
}, 20);

/** Gestructureerde data: plaats en foto's bij de pagina in Yoasts eigen schema. */
add_filter('wpseo_schema_webpage', function ($stuk) {
    $id = studiobaris_yoast_project_id();
    if (!$id || !is_array($stuk)) return $stuk;
    $plaats = studiobaris_seo_plaats($id);
    if ($plaats !== '') {
        $stuk['contentLocation'] = array(
            '@type'   => 'Place',
            'name'    => $plaats,
            'address' => studiobaris_seo_adres($plaats),
        );
    }
    return $stuk;
}, 20);


// "via StudioBaris" onderaan de site, alleen als de eigenaar dat zelf aanzette.
add_action('wp_footer', function () {
    if (get_option('studiobaris_vermelding', '0') !== '1') return;
    echo '<p class="studiobaris-vermelding" style="text-align:center;font-size:12px;opacity:.7;margin:8px 0">'
        . sprintf(
            /* translators: %s: link to studiobaris.nl */
            esc_html__('Projects and reviews via %s', 'studiobaris'),
            '<a href="https://studiobaris.nl" rel="noopener">StudioBaris</a>'
        )
        . '</p>';
});
