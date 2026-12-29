=== StudioBaris ===
Contributors: gerritbaris
Tags: portfolio, projects, reviews, contractor, before after
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Post finished jobs from your phone to your WordPress site, and to Facebook and Instagram too. Collect customer reviews along the way.

== Description ==

StudioBaris connects your WordPress site to your StudioBaris account. Tradespeople post a finished job (before, during and after photos plus a short story) or ask a customer for a review from their phone, using the StudioBaris app. StudioBaris shows those projects and reviews on your website, as real indexable HTML in your own theme.

**What it does**

* Every project from the app becomes a page on your site, with photos, place and text.
* A projects overview page and a "recent projects" block for your homepage are set up for you.
* Customer reviews from the app appear in a reviews block.
* Share the same job on your Facebook page and business Instagram account from the app. You see the text first and can change it. This runs in the StudioBaris app, not in the plugin.
* Works with the block editor and with shortcodes: `[studiobaris-projecten]` and `[studiobaris-reviews]`.
* Scoped styling, so it looks tidy on any theme. Built-in lightbox for photos.
* Search-friendly: descriptive alt texts, page titles with the place of the job, and structured data for each project page.

**Requires a StudioBaris account**

StudioBaris is the website part of the StudioBaris service. Without an account it shows nothing. You can create an account from the plugin's settings page.

* Free: 3 projects and 3 reviews on your website.
* Want more? You activate a subscription in the StudioBaris app, outside this plugin. The plugin itself has no paid features and nothing to unlock: it always shows what your StudioBaris account provides.

Prices and how it works: https://studiobaris.nl/en/app/
Terms of use: https://app.studiobaris.nl/gebruiksvoorwaarden?taal=en

== External services ==

This plugin relies on the StudioBaris service. It contacts external servers only when you create or connect an account on the settings page, and after that.

* **Creating an account (app.studiobaris.nl).** Only when you press "Create my StudioBaris account", the plugin sends your first name, business name, email address, your site's domain, your site language and a one-time code to https://app.studiobaris.nl/api/plugin/aanmelden. StudioBaris then calls your site once at /wp-json/studiobaris/v1/bevestig (or ?rest_route=) with that code, to check the request really comes from your site. The code is valid for 10 minutes.

* **Asking for help (app.studiobaris.nl).** Only if creating an account fails because StudioBaris could not check your site, and you then press "Ask StudioBaris for help": the plugin sends your first name, business name, email address, your site's domain, the reason the check failed, your site language and your WordPress and PHP versions to https://app.studiobaris.nl/api/plugin/hulp. StudioBaris replies by email.

* **StudioBaris API (app.studiobaris.nl).** The plugin fetches your projects and reviews from https://app.studiobaris.nl/api/v1/embed/. With each request it sends your account slug, your license key and your site's domain. It does this when a page with projects or reviews is shown (cached for 5 minutes), and every 10 minutes in the background to keep project pages up to date. The app can also ask your site to refresh right away, through the REST route /wp-json/studiobaris/v1/ververs, protected by your license key.
* **Review links (app.studiobaris.nl).** Review requests from the app link to your own domain (/review/CODE or ?studiobaris_review=CODE). Your site forwards the visitor to the review form on https://app.studiobaris.nl/r/. The plugin sends nothing itself.
* **Deleting the plugin (app.studiobaris.nl).** When you delete the plugin, it tells StudioBaris once that this site is no longer connected (https://app.studiobaris.nl/api/plugin/ontkoppel, with your account slug, license key and domain). Your account and data at StudioBaris stay.
* **Photo storage (Supabase, Frankfurt, Germany).** Project photos are loaded by your visitors' browsers directly from the StudioBaris storage at *.supabase.co. Your visitors' IP addresses are processed for that.

StudioBaris terms of use: https://app.studiobaris.nl/gebruiksvoorwaarden?taal=en
StudioBaris data processing agreement: https://app.studiobaris.nl/verwerkersovereenkomst?taal=en
StudioBaris privacy policy: https://app.studiobaris.nl/privacy?taal=en
StudioBaris review policy: https://app.studiobaris.nl/reviewbeleid?taal=en

The plugin adds suggested text to your site's privacy policy guide (Settings > Privacy).

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > StudioBaris.
3. Connect your StudioBaris account. The plugin then creates a projects page and adds the projects and reviews blocks to your homepage, if your homepage is a regular page.
4. Install the StudioBaris app on your phone with the QR code on the settings page and post your first project.

== Frequently Asked Questions ==

= Does it work with my theme or page builder? =

Yes on most themes. If a page is built with Elementor, Divi or WPBakery, the plugin leaves it alone and shows you where to place the block or shortcode yourself.

= My new project does not show up right away. =

Usually it appears within a minute. If a security plugin or firewall blocks requests to your site, it can take up to 10 minutes. Some hosting caches can delay it further.

= What happens when I delete the plugin? =

Deactivating leaves everything in place. Deleting the plugin removes everything it added to your site: project pages, the pages it created, its blocks on your pages and all its settings. Your data at StudioBaris stays until you delete your account.

= Does the plugin add a link to StudioBaris on my site? =

No, not unless you want it. Under Settings > StudioBaris you can turn on a small line at the bottom of your site ("Projects and reviews via StudioBaris"). It is off by default.

== Screenshots ==

1. Post a finished job on your phone. It appears on your own website, and on Facebook and Instagram if you like.
2. Your projects page fills itself with the jobs you post from the app.
3. Every job gets its own project page, with photos, place and the story.
4. Customer reviews collected with the app, shown on your site (example reviews).
5. Settings page: create a free StudioBaris account and connect your site in one step.

== Changelog ==

= 1.2.3 =
* Every name the plugin uses in WordPress (functions, settings, shortcodes, blocks, REST route) now starts with studiobaris. The shortcodes are now `[studiobaris-projecten]` and `[studiobaris-reviews]`. A site that used our earlier SB Embed plugin is moved over automatically.
* All data from the StudioBaris service is sanitized before it is stored.
* Styles and scripts are separate files.
* The remaining Dutch messages can now be translated, and structured data follows the language of the site.
* Clearer text below the reviews; suggested privacy text corrected.

= 1.2.2 =
* Photos in overviews load faster: the small version of each photo is served directly. Project pages show the original.

= 1.2.1 =
* Own project pages now use the prefixed post type studiobaris_project (existing pages are moved over automatically; addresses stay the same). Themes that provide their own project post type keep using it.
* Safer output of structured data (JSON-LD).
* The security plugin warning on the dashboard can now be dismissed.

= 1.2.0 =
* Create a StudioBaris account from the settings page in one click; the settings page shows account creation first and everything else after connecting.
* English source texts, Dutch, German, French and Spanish translations included.
* Blocks instead of shortcodes on the pages the plugin sets up, so nothing shows as plain text when the plugin is off.
* Reviews go under the projects when the homepage cannot be set up (block themes, page builders).
* Project pages get a link back to all projects, and a contact button when the site has a /contact/ page.
* License key hidden on the settings page.
* Works with plain permalinks.
* Updates now come from WordPress.org; the own update channel is removed.
* Error messages are only shown to logged-in editors.
* Deleting the plugin removes everything it added to the site.
* Suggested privacy policy text.

= 1.1.21 =
* Projects page and homepage blocks are set up automatically on any theme; existing pages are reused.
