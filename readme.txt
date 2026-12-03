=== Conforme FR – French Compliance for WooCommerce ===
Contributors: facilitech
Tags: woocommerce, france, omnibus, compliance, withdrawal
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Helps French WooCommerce shops show the Omnibus reference price and the pre-purchase information French consumer law asks for.

== Description ==

Conforme FR helps WooCommerce shops that sell in France display information that French consumer law asks for. It is free, works on its own, and its interface is in French.

= Omnibus reference price =

* Records the price history of your products.
* On products on sale, shows the lowest price of the 30 days before the promotion started next to the discount, as the EU Omnibus directive requires.
* Shortcode `[wccfr_prix_reference]` and a block for page builders and custom templates.

= Pre-purchase information =

* Shows the right of withdrawal on product pages and at checkout, including the block-based checkout.
* Tells your customers whether and how their reviews are checked: shortcode `[wccfr_verification_avis]`.
* Finds paid product options that are pre-selected by default, which French law does not allow, and lets you fix them in one click. The change can be undone.
* Shortcode `[wccfr_retractation]` and blocks, with a position to choose on the product page.

= Dashboard =

One screen shows what is in place and what is left to do, with a link to each setting.

= Companion plugins =

Legal pages, AGEC product information, the accessibility statement and electronic invoicing (Factur-X) are separate paid plugins, sold on [conforme-wp.fr](https://conforme-wp.fr/). They install next to this one and never replace it. This free plugin does not contain or lock any of their features.

Conforme FR helps you display information required by law. It does not replace legal advice.

== Installation ==

1. Install and activate WooCommerce.
2. In WordPress, go to Plugins > Add New, search for "Conforme FR", then install and activate it.
3. Open the "Conforme FR" menu: the dashboard lists what to set up.

== Frequently Asked Questions ==

= Is WooCommerce required? =

Yes. Every feature works on WooCommerce products, prices and checkout. WordPress asks you to install WooCommerce first.

= Is the interface available in English? =

The interface is in French, as the plugin follows French law and targets shops selling in France.

= Does the plugin send data to an external server? =

Not by itself. It only contacts the Facilitech licensing service if you enter a license key for one of the paid companion plugins. See "External services" below.

= Do I need to remove this plugin to use a companion plugin? =

No. The companion plugins require this one and add their own features to it.

== Screenshots ==

1. Dashboard: what is in place and what to fix, with the fix proposed.
2. Settings: license, modules and their options on one screen.
3. Pre-purchase information: a product whose pre-selected option costs more than the price shown in lists, fixed in one click.
4. Product page: lowest price of the 30 days before the promotion, right of withdrawal and review verification notice.

== External services ==

This plugin connects to the Facilitech licensing service (https://api.facilitech.fr) only after you enter a license key for one of the paid companion plugins, in Conforme FR > Réglages > Licence. Nothing is sent before that.

* When: when you activate, check or deactivate the key, and once a day while a key is saved, to confirm it is still valid.
* What is sent: the license key, the site address and its domain, the admin address, the versions of the plugin, WordPress, WooCommerce and PHP, whether the site is a multisite, and whether it looks like a local test site.
* Why: to check that the license is valid for this site and to unlock the companion plugins it covers.

The service is provided by Facilitech: [terms of sale](https://conforme-wp.fr/cgv), [privacy policy](https://conforme-wp.fr/confidentialite).

== Changelog ==

= 1.0.4 =

* Omnibus: on a shop that shows its prices without tax, the reference price is shown without tax too, like the struck-through price next to it. It was shown as entered, with tax.
* Omnibus block: its description gives the rule as the plugin applies it, the lowest price of the 30 days before the promotion.
* Blocks are found in the inserter by typing "Conforme FR" (or "conformité").

= 1.0.3 =

* The admin menu and page headers are named after the plugin, "Conforme FR" (formerly "Conformité FR"). The paid companion plugins are now called Conforme FR Pro and Conforme FR – Facturation électronique.

= 1.0.2 =

* Omnibus: the reference price is the lowest price of the 30 days before the promotion started, as the law says, instead of the last 30 days. Long promotions keep their notice; with successive reductions, the period comes before the first one.
* Omnibus: a promotion whose reference price is unknown (it started before the plugin recorded the price) is listed on the dashboard instead of silently showing no notice.
* Omnibus: the daily check records only the prices that changed, and runs once a day. The history is kept for 400 days.
* Withdrawal form: it now gives the store's postal address and email, as the model form requires.
* Declares compatibility with the WooCommerce Cart and Checkout blocks.

= 1.0.1 =

* Settings: the advanced section is gone. Checking or deactivating the license now sits in the License card, and deactivation asks for confirmation.

= 1.0.0 =

* First release on WordPress.org, under the name Conforme FR (formerly "WC Conformité FR").
* Omnibus reference price, right of withdrawal, review verification notice, pre-selected paid options check, dashboard.
* Fix: with a block theme, the Omnibus notice no longer appears twice on the product page.
* Fix: the default review verification notice gets its accents back, unless you changed it.
