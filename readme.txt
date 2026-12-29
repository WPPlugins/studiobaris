=== StudioBaris: Before & After Projects and Reviews ===
Contributors: gerritbaris
Tags: portfolio, before after, reviews, contractor, projects
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your best work is already on your phone. Put it on your website, Facebook and Instagram in one go, and ask for a review right away.

== Description ==

For painters, gardeners, builders, roofers and other tradespeople. You finish a job, take a photo and post it from your phone. Within a few minutes it is on your own website, with the photos, the town and your story. On Facebook and Instagram too, if you like.

**How it works**

1. **Pick your photos.** One is enough. Before and after is even better.
2. **Say what you did.** Talk or type. The app turns it into a tidy text. You read it first and change what you want.
3. **Publish and ask for a review.** Send your customer a link by WhatsApp or email.

**What you get on your website**

* A page for every job, with photos, town and story. Google can read it.
* A projects page and your latest work on your homepage. The plugin sets this up for you.
* Reviews from your customers. You cannot choose, change or remove them, and that is why people believe them.
* It takes over the look of your theme. No shortcodes needed, but you can use them: `[studiobaris-projecten]` and `[studiobaris-reviews]`.

**Can't get it installed?**

We do it for you, free of charge. Email info@studiobaris.nl or send a WhatsApp message to +31 6 16 73 21 05.

**What it costs**

* **Free:** 3 projects and 3 reviews on your website, for as long as you like. Those 3 projects can go on Facebook and Instagram too. No card needed.
* **Unlimited:** €39.95 a month or €399.50 a year, excluding VAT. In the UK the same amount in pounds, in the US in dollars. The monthly plan can be cancelled every month.

You need a StudioBaris account. You create it from the plugin's settings page. A subscription is for the StudioBaris service and you arrange it outside this plugin. The plugin itself has no paid features and nothing to unlock: it always shows what your account provides.

[Prices and how it works](https://studiobaris.nl/en/app/) | [Terms of use](https://app.studiobaris.nl/gebruiksvoorwaarden?taal=en) | [Privacy policy](https://app.studiobaris.nl/privacy?taal=en) | [Review policy](https://app.studiobaris.nl/reviewbeleid?taal=en)

== External services ==

This plugin relies on the StudioBaris service. It contacts external servers only when you create or connect an account on the settings page, and after that.

* **Creating an account (app.studiobaris.nl).** Only when you press "Create my StudioBaris account", the plugin sends your first name, business name, email address, your site's domain, your site language and a one-time code to https://app.studiobaris.nl/api/plugin/aanmelden. StudioBaris then calls your site once at /wp-json/studiobaris/v1/bevestig (or ?rest_route=) with that code, to check the request really comes from your site. The code is valid for 10 minutes.

* **Asking for help (app.studiobaris.nl).** Only if creating an account fails because StudioBaris could not check your site, and you then press "Ask StudioBaris for help": the plugin sends your first name, business name, email address, your site's domain, the reason the check failed, your site language and your WordPress and PHP versions to https://app.studiobaris.nl/api/plugin/hulp. StudioBaris replies by email. Prefer to write to us yourself? Email info@studiobaris.nl.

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

= Do I need a new website? =

No. You keep your own WordPress website and your own hosting. You only need to be able to install plugins.

= I have an iPhone. Does it work? =

Yes. Open StudioBaris in Safari and add it to your home screen. On Android you can also get the app from Google Play.

= What do I need for Facebook and Instagram? =

A Facebook page for your business and a business account on Instagram. You connect them once, in the app.

= What happens if I stop paying? =

Your 3 oldest projects and 3 oldest reviews stay on your website. The rest goes offline, but we keep it for as long as you have an account.

= Does it work with my theme or page builder? =

Yes on most themes. If a page is built with Elementor, Divi or WPBakery, the plugin leaves it alone and shows you where to place the block or shortcode yourself.

= My new project does not show up right away. =

Usually it appears within a minute. If a security plugin or firewall blocks requests to your site, it can take up to 10 minutes. Some hosting caches can delay it further.

= What happens when I delete the plugin? =

Deactivating leaves everything in place. Deleting the plugin removes everything it added to your site: project pages, the pages it created, its blocks on your pages and all its settings. Your data at StudioBaris stays until you delete your account.

= Does the plugin add a link to StudioBaris on my site? =

No, not unless you want it. Under Settings > StudioBaris you can turn on a small line at the bottom of your site ("Projects and reviews via StudioBaris"). It is off by default.

== Screenshots ==

1. Post it on your phone. See it on your website.
2. Your projects page fills itself with the jobs you post. These are real jobs by a gardener in the Netherlands.
3. Every job gets its own page, with photos, town and story.
4. Customer reviews on your site. The reviews in this picture are examples.
5. Settings page: create a free account and connect your site in one step.

== Changelog ==

= 1.2.4 =
* The StudioBaris settings page asks once for a review when two or more of your projects are on your site. One click and it does not come back.
* Not connected yet? The settings page now shows that we can connect your site for you, free of charge.
* German translation: formal address (Sie) throughout.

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
