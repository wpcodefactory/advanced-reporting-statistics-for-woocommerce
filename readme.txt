=== Advanced Reporting and Statistics for WooCommerce ===
Contributors: wpcodefactory
Tags: woocommerce reports, sales report, woocommerce analytics, statistics, export
Stable tag: 6.0.1
Requires at least: 6.2
Requires PHP: 7.4
Tested up to: 7.2
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Clear WooCommerce sales reports: sales, orders, products, categories, countries, coupons, tax and refunds, compared with the period before.

== Description ==

See how your store is doing on one page. Pick dates, compare with the period before or last year, and read sales, net sales, orders, average order, items sold, refunds, tax and shipping at a glance. Every number has a short note that says what it counts.

The numbers follow WooCommerce Analytics: refunds count on the day they were made, coupons and refunds come off net sales, dates are in your store's time zone, and each currency is reported on its own.

= Reports =

* Overview with tiles, a chart by day, week, month or year, top products and where orders came from
* Compare with the period before or the same dates last year
* Tables by period, orders, products (with variations), categories, countries, payment methods, coupons, tax, refunds and order status
* Products: sold, net sales and change, with stock left
* Stock: out of stock and running low
* Export any table to CSV (opens in Excel and Google Sheets)
* Dashboard widget: today and month so far
* Choose which order statuses count, and whether orders count on the day they were placed or paid
* Your dates, comparison and tab are remembered for you
* Works with HPOS order tables and the older order storage

= AI summary (optional) =

Click "Summarize this period" and get a few plain sentences on what changed and why, written from the report's totals. It runs on WPFactory AI credits: connect the site once with your email address; each account gets free credits every month on a live site. No customer details are sent. Nothing is sent until an administrator connects the site and you click the button.

= Pro =

[Reporting & Statistics Pro](https://wpfactory.com/item/woocommerce-advanced-reporting-and-statistics/) adds filters by product, category, country, payment method and customer; a Customers report with new and returning buyers; stock pace (days of stock left at the current rate); a scheduled sales report email; and a setting for which user role can see reports.

== Installation ==

1. Install and activate the plugin from Plugins > Add New.
2. Open WPFactory > Reporting & Statistics.
3. Pick a date range. That is all.

== Frequently Asked Questions ==

= Why do my numbers differ from what I saw in version 5? =
Version 6 follows WooCommerce Analytics: refunds are counted on the day they were made (not on the order's day), coupons and refunds come off net sales, and dates are in your store's time zone. Settings > "Orders that count as sales" lets you choose the statuses.

= Where did the next month forecast go? =
The chart shows a dotted trend line when it covers at least six full months. It is a straight-line fit of those months, not a promise.

= Does the AI see my customers? =
No. Only report totals (sales, orders, products, countries, coupons) are sent, and only when you click "Summarize this period".

= Where do I report security bugs found in this plugin? =
Please report security bugs found in the source code of the plugin through the [Patchstack Vulnerability Disclosure Program](https://patchstack.com/database/vdp/9e5fc701-d85e-4678-a0b4-5d5f26c56bf8). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

== External services ==

This plugin can use WPFactory AI (https://ai.wpfactory.com), a service by WPFactory, for its AI features, paid with WPFactory credits. Nothing is sent until a site administrator connects the site on the AI Credits screen with an email address and a 6-digit code sent to it. When connecting, the site address and that email address are sent. After that, the text of each AI request the plugin makes is sent when a user starts it; WPFactory AI passes it to Anthropic, its AI provider, to produce the answer. WPFactory AI keeps only numbers about each request (tokens, credits, time), never its content. Terms: https://wpfactory.com/terms-conditions/#wpfactory-ai Privacy: https://wpfactory.com/privacy-policy/#wpfactory-ai

For the AI summary, this plugin sends the report's totals for the chosen dates: sales, orders and refunds by period, top products, countries, payment methods and coupon codes. It never sends customer names, email or postal addresses.

== Screenshots ==

1. Overview: tiles, chart with the compared period, top products and countries.
2. Report tables with CSV export.
3. Products with stock left.
4. Settings: orders that count and which date to use.

== Changelog ==

= 6.0.1 - 27/12/2026 =
* Fix - Order fees count in gross sales, net sales and sales, as in WooCommerce Analytics; a full refund of an order with a fee now adds up to zero.
* Fix - The period before: Today, Yesterday, week and 7, 30 and 90 day ranges that start on the 1st now compare with the days just before.
* Fix - Group by goes back to automatic when the date range changes.
* Fix - Export CSV keeps cleared filters instead of taking filters from another browser tab.
* Fix - Stock: variations whose stock is kept on the parent no longer show as extra rows.
* Fix - Paid date with older order storage: the right hour and day when the database is not set to UTC.

= 6.0.0 - 22/12/2026 =
* New: a rebuilt reports page with tiles, a comparison with the period before or last year, a chart by day, week, month or year, and tables for every report.
* New: numbers follow WooCommerce Analytics (refunds on their own day, store time zone, one currency at a time).
* New: Products and Stock screens, CSV export of any table, dashboard widget.
* New: optional AI summary on WPFactory AI credits.
* New: your dates and tabs are remembered.
* Fix: every report request now checks a security token and the user's permission.
* Removed: the deactivation survey and the "More plugins" popup (they contacted extend-wp.com).
* Removed: the old orders text file and its scheduled task; reports read orders directly.
* Requires WordPress 6.2 and WooCommerce 8.0 or newer.
* Tested up to: 7.2.
* Dev - WPFactory Cross-Selling - Library updated (to v1.2.4).
* Tested with WooCommerce 11.3.

= 5.4.5 - 23/11/2026 =
* WC tested up to: 11.3.

= 4.2.0 - 02/11/2026 =
* Dev - Coding standards improved.

= 4.1.9 - 02/11/2026 =
* Fix - Overlapping chart titles fixed (`webd_chart_title_plugin` removed).
* Dev - AJAX JSON responses escaped.
* Dev - JS code formatting improved.
* Requires PHP: 7.4.

= 4.1.8 - 29/10/2026 =
* Fix - Out of date libraries upgraded: Chart.js 4.6.1, WPFactory Admin Menu 1.1.4 and WPFactory Cross-selling 1.1.7.
* Dev - Documented the ExtendWP external services with terms and privacy links.
* Dev - "Requires at least" WordPress version set to major-only format (4.6).
* Dev - "Requires PHP" raised to 7.0 to match the actual code requirements.
* Dev - Free/Pro separation: removed the PRO-only product and category report filtering implementation from the free `get_products` and `get_categories` AJAX handlers (the filter UI stays as a PRO-only upsell).
* Dev - Added `wpfactory_wc_ars_report_sql_filter` filter for report query extensibility (default behavior unchanged).
* Dev - Code refactoring.
* Dev - `get_products`/`get_categories` now return an empty response when no order IDs are posted.
* Fix - Activation no longer deactivates the Pro version automatically (not allowed by the WordPress.org plugin guidelines). While Pro is active, the free version now stays activated but dormant, with an explanatory notice on the Plugins screen.
* Fix - WooCommerce HPOS compatibility is now declared from the main plugin file, so the plugin is not listed as incompatible with WooCommerce features while the Pro version is active.
* Fix - Deactivation survey strings now use the plugin's own text domain instead of the bundled library's `codecabin` domain (Plugin Check i18n requirement).
* Dev - AJAX action names prefixed with `webd_wc_ars_` and the `OrderProcessorHelp` helper class renamed to `WPFactory_WC_ARS_OrderProcessorHelp` (Plugin Check prefix requirement).

= 4.1.7 - 23/10/2026 =
* Fix - Improved escaping.
* Fix - AJAX requests now verify a nonce, and all request input is validated and sanitized.
* Fix - `date()` replaced with `gmdate()` for timezone-safe date handling.
* Fix - Deactivation survey scripts/styles enqueued with explicit versions and in the footer.
* Fix - Text domain updated to match the WordPress.org plugin slug (`webd-woocommerce-advanced-reporting-statistics`).
* Fix - Customer dropdown: blank labels fixed and the General tab customer filter now works.
* Fix - Customer filter now also matches guest orders placed with the customer's email.
* Fix - Customer names in reports fall back to display name or email.
* Dev - Language files (POT/PO/MO) renamed to the new text domain.
* Dev - Plugin renamed to "Advanced Reporting and Statistics for WooCommerce" for trademark compliance.
* Dev - Report SQL queries now use `$wpdb->prepare()` with placeholders.
* Dev - Minimum required WordPress version raised to 3.6.0.
* Dev - Removed the redundant `load_plugin_textdomain()` call (translations auto-load since WordPress 4.6).
* Dev - PHPCS / Plugin Check (PCP) security and code-quality issues addressed.
* Tested up to: 7.1.
* WC tested up to: 11.2.

= 4.1.6 - 24/05/2026 =
* Tested up to: 7.0.
* WC tested up to: 10.7.

= 4.1.5 - 09/02/2026 =
* Plugin name updated.
* WC tested up to: 10.5.

= 4.1.4 - 19/01/2026 =
* Fix - Security - "SQL Injection" vulnerability fixed (`wpdb::prepare()` applied).

= 4.1.3 - 14/01/2026 =
* Fix - Security - "SQL Injection" vulnerability fixed.
* Fix - Security - "Sensitive Data Exposure" vulnerability fixed.
* Dev - Code refactoring.
* Dev - Coding standards improved.

= 4.1.2 - 26/12/2025 =
* Fix - Security - Input sanitized.
* Dev - Code refactoring.

= 4.1.1 - 23/12/2025 =
* WC tested up to: 10.4.
* Tested up to: 6.9.

= 4.1.0 - 24/10/2025 =
* Fix - Security - Input sanitized.
* Fix - Text domain fixed.
* Dev - "More extensions" tab removed.
* Dev - Code refactoring and cleanup.
* Dev - Coding standards improved.
* WC tested up to: 10.3.

= 4.0.3 - 22/09/2025 =
* WC tested up to: 10.1.

= 4.0.2 - 10/06/2025 =
* Fix - Fix plugin icon.

= 4.0.1 - 06/06/2025 =
* Dev - Updated plugin icon and banner.

= 4.0.0 - 29/05/2025 =
* Fix - Translation loading fixed.
* Dev - PHP v8.2 compatibility (dynamic properties).
* Dev - Plugin settings moved to the "WPFactory" menu.
* Dev - "Recommendations" added.
* Dev - Code refactoring and cleanup.
* WC tested up to: 9.8.
* Tested up to: 6.8.

= 3.1 =
* Bug fixes.

= 3.0 =
* Bug fixes, include helper class file, check wp and woo latest compatibility.

= 2.9 =
* Bug fixes, include helper class file, check wp and woo latest compatibility.

= 2.8 =
* Code rewritten to handle larger orders queries - pagination added. No wp-cron required.

= 2.3 =
* Code rewritten to handle larger orders queries. Prerequisite is active wp-cron. Order data are saved in text file.
* Updates when new orders created or Order status updated.
* Added feature to query by Customer.
* Check WooCommerce - WP compatibility.

= 2.2 =
* Fix css issues.

= 2.1 =
* Fix disabled in js.
* Show sign up on plugin page only.

= 2.0 =
* Fix countries bar chart labels.

= 1.9 =
* Fix order edit link.

= 1.8 =
* Fix sorting on months report.

= 1.7 =
* Compatible with HPOS WooCommerce custom Orders table.

= 1.6 =
* Added feature to get Orders by Status - dropdown.
* Fixed get_used_coupons checking WooCommerce Version.
* Fixed isset php warnings.
* Fixed issue in customers tab.
* Fixed issue in forecast function.

= 1.5 =
* Check compatibility, fix translation ready strings.

= 1.4 =
* manage_options capability changed to manage_woocommerce so shop_manager role can access the plugin.

= 1.2 =
* Check wp compatibility - remove wp-load call.

= 1.1 =
* Fix sort table function breaking wp table sorting.

= 1.0 =
* Initial release.

== Upgrade Notice ==

= 3.1 =
Bug fixes.
