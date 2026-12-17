=== SL Cart Funnel ===
Contributors: govindseo
Tags: woocommerce, checkout, sales funnel, upsell, abandoned cart
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 2.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sales funnels for WooCommerce: custom checkout, order bumps, one-click upsells, abandoned cart recovery emails, A/B tests and analytics. All free.

== Description ==

SL Cart Funnel turns your WooCommerce store into a sales funnel machine. Build a landing page, a focused checkout, order bumps, upsells and a thank you page in a few clicks, then recover the sales you lose with automatic abandoned cart emails.

There is no Pro version. Every feature below is included, with no limits and no upgrade popups.

Made by [Govind Jangra](https://profiles.wordpress.org/govindseo/) at [SEO Lands](https://seolands.com/).

= Funnel builder =

* Funnels made of steps: Landing, Optin (lead), Checkout, Upsell, Downsell and Thank You.
* Drag and drop to reorder steps.
* 15 designed templates, built natively in Elementor or the block editor: product launch, online course, digital product, low-price offer, store checkout, real estate enquiry, B2B demo, local service quote, free consultation, free trial and webinar.
* Save any funnel as your own template, or import and export templates as JSON.
* Steps are normal pages: edit them with the block editor, Elementor or any page builder.
* Blank canvas, full width or theme templates for each step.
* Duplicate, export and import funnels.
* Turn a whole funnel on or off with one switch.

= High-converting checkout =

* Pre-filled products with special prices (percent off, amount off or fixed price).
* Product options: let customers pick one or more products and change quantities on the checkout.
* Layouts: modern (clean cards with a sticky summary), two columns, one column, or multi-step (details, then payment).
* Checkout field editor: show, hide, rename, reorder and require fields, plus add custom fields that are saved on the order.
* Place order button with custom text, padlock icon and order total.
* Hide the coupon field or the order notes.
* Replace the default WooCommerce checkout for the whole store (Store Checkout).
* Optional instant "Buy Now" button on product pages.

= Order bumps and offers =

* Unlimited order bumps per checkout, each with its own price, design, position and display rules (cart total, products in cart).
* Pre-checkout offer popup shown when the customer clicks Place Order.
* Upsells and downsells after checkout. With Cash on Delivery, bank transfer and cheque the offer is added in one click. With online gateways the customer confirms the offer on a quick payment page.
* Offers can create a separate order (recommended) or be added to the main order.
* Variable products show an option picker on offer pages.

= Abandoned cart recovery =

* Carts are saved as soon as the customer types an email or phone number on the checkout.
* Email automation: as many reminder emails as you like, each with its own delay, subject, message and minimum cart total.
* Unique single-use discount coupons created automatically and applied when the customer clicks the link.
* One-click recovery link restores the cart and the customer details.
* Personalisation tags: name, cart table, cart total, coupon, recovery link, unsubscribe link and more.
* Reports: recoverable revenue, recovered revenue, recovery rate, emails sent.
* WhatsApp button to message customers with their recovery link.
* Unsubscribe link, optional GDPR notice with "No thanks" opt-out, role exclusion and automatic clean-up.
* Admin email when a cart is recovered.

= Analytics, A/B testing and tracking =

* Visits, unique visitors, conversions, conversion rate, checkout revenue, bump revenue and offer revenue for each funnel and step.
* A/B split testing with traffic weights and a "declare winner" button.
* Facebook (Meta) Pixel, Google Analytics 4, Google Tag Manager and TikTok Pixel with PageView, InitiateCheckout, Purchase and Lead events.
* Server-side tracking: Meta Conversions API and GA4 Measurement Protocol, so sales count even when the browser blocks the pixel. Upsell and downsell offers are tracked as their own purchases, and each sale counts once.
* Webhooks for new leads, funnel orders, abandoned carts and recovered carts (Zapier, Pabbly Connect, Make, n8n, any CRM).
* Leads list with CSV export.

= Lead generation =

* Lead forms with your own questions (text, dropdown or long answer), saved with every lead.
* Leads list with answers, CSV export and webhooks to your CRM.
* Sticky mobile bar with Call, WhatsApp and your main button.

= Conversion boosters =

* Free-shipping progress bar on cart and checkout.
* Prepaid discount for paying online instead of Cash on Delivery.
* Recent sales popup from real orders (first name and city only).
* One-tap post-purchase survey.
* Course access buttons for Tutor LMS, LearnDash and Sensei products.

= Reports, Google data and AI tools =

* One chart with tick boxes: visits, unique visitors, orders, leads, revenue, upsells and carts. Tick to show a line, untick to hide it.
* Google Search Console and GA4 lines when Site Kit by Google is connected.
* Built-in MCP server and WordPress Abilities so AI apps can build funnels and read reports (admins only, off by default).
* Elementor widgets for checkout, lead form, offers, countdown, survey and more.
* Import funnels, designs, offers and abandoned carts from a supported funnel plugin, with redirects for old links.

= Built to be safe =

* Every feature can be switched on or off under Settings > Features. Recommended features are on after install.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).
* No tracking, no external calls and no ads. Marketing pixels and webhooks load only after you add your own IDs or URLs.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin through Plugins > Add New > Upload Plugin, or install it from the WordPress plugin directory, then activate it.
3. Go to SL Cart Funnel > Funnels and click "Create funnel".
4. Choose a template, pick your product and click "Create funnel".
5. Open each step's Settings to add order bumps, offers and design options.

== Frequently Asked Questions ==

= Is there a paid version? =

No. All features are free.

= Does it work with my page builder? =

Yes. Steps are normal pages that use shortcodes such as [slcf_checkout], [slcf_offer_layout] and [slcf_optin]. Use them in the block editor, Elementor (Shortcode widget) or any builder.

= Which payment gateways support one-click upsells? =

Cash on Delivery, Direct Bank Transfer and Cheque add the offer in one click. For card, UPI and wallet gateways (Razorpay, Stripe, PayPal and others) the customer confirms the offer on the WooCommerce payment page, so every gateway works.

= Why do funnel pages use /funnel/ in the URL? =

The default URL base for funnel steps is "funnel" (for example example.com/funnel/checkout/). You can change it under Settings > General. Do not use a base that another plugin already uses.

= When is a cart marked as abandoned? =

When the customer leaves the checkout and has not ordered after the time you choose (15 minutes by default). Reminder emails then follow your automation.

= Will the plugin change my store when I activate it? =

No. Your normal checkout keeps working until you create a funnel or switch on Store Checkout. Cart recovery starts saving carts at checkout, and you can turn it off under Settings > Features.

= Does cart recovery need a real cron job? =

It uses WP-Cron, which runs when your site has visitors. For exact timing on low-traffic sites, add a server cron job that loads wp-cron.php every 5 to 15 minutes.

== External services ==

SL Cart Funnel works fully on your own site. It only talks to an outside service when you switch that feature on and add your own account details. Nothing is sent to SEO Lands.

= Razorpay (COD advance, optional) =
Used when you collect a Cash on Delivery advance with the Razorpay popup (SL Cart Funnel > Orders & Shipping > Cash on Delivery). It uses the keys from your Razorpay payment plugin. The plugin creates a payment order through the Razorpay API and loads Razorpay Checkout (checkout.razorpay.com) on the order payment page. Sent: order number, amount, currency, and the customer's name, email and phone so the payment form is pre-filled. Sent only when a customer pays an advance.
Terms: https://razorpay.com/terms/ - Privacy: https://razorpay.com/privacy/

= Shiprocket (shipping, optional) =
Used when you connect Shiprocket under SL Cart Funnel > Orders & Shipping > Shipping & Tracking. The plugin logs in with the Shiprocket email and password you enter, pushes orders you ship (customer name, phone, email, shipping address, products, weight and order value) and reads back the courier, AWB number and tracking status.
Terms: https://www.shiprocket.in/terms-conditions/ - Privacy: https://www.shiprocket.in/privacy-policy/

= Google Analytics and Google Search Console (reports, optional) =
Used only when you connect Google through the Site Kit by Google plugin and open the SL Cart Funnel reports. The plugin asks the Google Analytics Data API and the Search Console API for traffic numbers of your own site, using your Site Kit connection. No visitor data is sent.
Terms: https://policies.google.com/terms - Privacy: https://policies.google.com/privacy

= Meta Conversions API and GA4 Measurement Protocol (optional) =
Used only after you add a Conversions API access token or a GA4 API secret under SL Cart Funnel > Settings > Tracking & Pixels. When an order is paid, or an optin or website form (Elementor, WPForms, Contact Form 7) is sent, your server sends the event to graph.facebook.com (Meta) or www.google-analytics.com (Google): order value, currency, product IDs, and hashed (SHA-256) email, phone, name, city, state, postcode and country, plus the visitor's IP address, browser user agent and the _fbp, _fbc and _ga cookie values. Meta terms: https://www.facebook.com/legal/terms/businesstools. Google terms: https://marketingplatform.google.com/about/analytics/terms/us/.

= Ad pixels: Meta Pixel, TikTok Pixel, Google tag and Google Tag Manager (optional) =
Loaded only when you enter your own pixel, tag or container ID under SL Cart Funnel > Settings > Tracking & Pixels: on funnel pages, or on every page of your website if you choose whole-website tracking (Tracking method). The visitor's browser then loads the script from that service (connect.facebook.net, analytics.tiktok.com, www.googletagmanager.com) and sends page views and funnel events such as add to cart and purchase (with order value and currency). You are responsible for any cookie consent these services need in your country.
Meta terms: https://www.facebook.com/legal/terms - Meta privacy: https://www.facebook.com/privacy/policy/
TikTok terms: https://www.tiktok.com/legal/page/global/terms-of-service/en - TikTok privacy: https://www.tiktok.com/legal/page/row/privacy-policy/en
Google terms: https://policies.google.com/terms - Google privacy: https://policies.google.com/privacy

= Webhooks (optional) =
If you add a webhook URL under SL Cart Funnel > Settings > Webhooks, new leads and orders (name, email, phone, products and totals) are posted as JSON to that address, for example to Zapier, Make or your CRM. Only the URL you enter receives the data.

= WhatsApp share and chat buttons =
These are plain links to wa.me. Nothing is sent until the visitor taps the button and WhatsApp opens.

== Screenshots ==

1. Dashboard with revenue, orders and recovered carts.
2. Funnel builder with drag and drop steps.
3. Checkout with an order bump.
4. Order bump settings.
5. Abandoned cart email automation.
6. Funnel analytics and A/B testing.

== Changelog ==

= 2.0.1 =
* Funnel steps no longer store or print custom CSS or scripts. CSS saved by an older version is moved to Appearance > Customize > Additional CSS automatically and still applies only to that step. Old scripts are kept as text (not run) so you can copy them into a code snippets plugin or your theme. Developers can use the new slcf_step_footer action.
* New setting "Wait for visitor consent" (Settings > Tracking & Pixels): tracking tags, the Conversions API and GA4 server events wait for marketing consent from a cookie banner that supports the WP Consent API. Off by default.
* Admin pages renamed from slf-* to slcf-*; old links redirect.
* Tracking scripts are added with the WordPress script functions. The Custom HTML block in emails always removes scripts.

= 2.0.0 =
* New: whole-website tracking in one place (Settings > Tracking & Pixels > Tracking method).
  * Google Tag Manager: the plugin loads GTM and sends every event to the dataLayer in GA4 ecommerce format. Download a ready container (GA4 + Meta Pixel, filled with your IDs) and import it in GTM.
  * Tags added by this plugin: fill GA4, Meta Pixel and TikTok IDs; no GTM needed.
  * Funnel pages only (classic): unchanged behaviour, and the default after updating.
* Events: product lists, product views, select item, add / remove cart, cart, checkout, shipping and payment info, purchase (WooCommerce thank-you page, funnel steps, upsell / downsell orders and offers added to an order), wishlist, form leads (Elementor, WPForms, Contact Form 7, optin, SL Smart Chat), email / phone / WhatsApp / social clicks, chat, login, sign up, checkout errors, order bumps.
* Meta Conversions API now also sends website form leads, with the same event id as the browser.
* Staff visits are marked traffic_type=internal for the GA4 internal-traffic filter.
* Site Kit keeps its reports, but its GA4 / GTM code is paused while the plugin handles tracking, so nothing is counted twice. Warnings for other tracking plugins.
* Works on websites without WooCommerce (service and lead websites) in tracking-only mode.
* Older "SL DataLayer" code in a theme's functions.php is switched off automatically when whole-website tracking is on.

= 1.9.0 =
* New: "Default checkout" setting (Settings > General). Pick the WooCommerce checkout, the ready "SL Cart Funnel default checkout" (Checkout + Thank You that uses the customer's cart, created for you) or any checkout from your funnels. Replaces the "Store checkout" funnel setting; your current choice is kept.
* New: reuse checkouts. When you create a funnel, or add a Checkout step to one, pick "use existing" to share a checkout you already built instead of making a new one. Change it once and every funnel that uses it is updated. After payment each customer continues to the next step of the funnel they came from.
* Shared checkouts show "Shared: used in N funnels". Deleting a funnel or a step never deletes a checkout that another funnel still uses.
* New: thank-you order details are a centred card, 800px wide by default (Settings > General > Thank-you page width).

= 1.8.1 =
* Purchases now say where the sale came from: order_source (funnel, store_checkout or store), funnel_name, funnel_id and offer_type (upsell or downsell). Use them in Meta custom conversions ("Purchase where funnel_name is ...") and GA4 reports. Sent by the browser pixel and the Conversions API.
* Funnel steps add {slcf: {funnel_id, funnel_name, step_type, order_source}} to the Google Tag Manager dataLayer, also when GTM is added by another plugin or the theme.

= 1.8.0 =
* New: Meta Conversions API. Purchase (and optin Lead) is also sent from your server with hashed email and phone, so sales count when ad blockers, iPhone tracking protection or a closed tab stop the browser pixel. Settings > Tracking & Pixels.
* New: optional GA4 Measurement Protocol backup for purchases the browser did not send.
* New: one-click upsells and downsells are tracked as their own Purchase, both for separate offer orders and for offers added to the main order.
* Browser pixel and server send the same event id (order_<number>), so Meta counts each sale once.
* New "Last server events" table on the Tracking & Pixels tab.
* Orders created by hand in wp-admin and orders older than 3 days are never sent as new conversions.

= 1.7.1 =
* Invoices: plain black design (no coloured bars, boxes or badges).
* Invoices: when no logo is chosen, your site logo is used automatically (Customizer logo, Site logo, then Site icon). WebP logos work too.
* Invoices: no "Ship to" block for orders with nothing to ship, and no stray comma when the city is empty.

= 1.7.0 =
* Code, settings, database tables and shortcodes now use the unique prefix "slcf" (for example [slcf_checkout]). Existing funnels, carts, leads, campaigns, settings and page shortcodes are moved automatically on update, and links in emails sent earlier keep working.
* Scripts and styles are now added through the WordPress script and style functions.
* Shipping updates: the tracking webhook now refuses requests without a token, and its address moved to /wp-json/slcf/v1/ (the old address keeps working).
* Uninstall (when "Delete data" is on) now also removes campaigns, email logs and all plugin options.
* Smaller download: the PDF library now ships only the DejaVu Sans fonts that invoices and labels use.
* Readme: new External services section.
* Tested with WordPress 7.1 and WooCommerce 11.2.

= 1.6.9 =
* COD advance now works with ANY online payment method on the store (Cashfree, Razorpay, PhonePe, CCAvenue...): a small linked advance order is paid on the normal WooCommerce pay page and confirms the COD order automatically. No gateway-specific code. The old Razorpay popup stays available as an option.
* Advance orders are kept out of customer emails, My Account, invoices, shipping and analytics.
* Emails: the WooCommerce app promo is never sent.

= 1.6.8 =
* Shipping label: prepaid orders show only PREPAID and Do not collect cash, without any amount.
* Analytics now shows all store orders, not only funnel orders: Orders tab filter (All / Funnel / Store / each funnel) with Channel and Source columns and summary cards.
* Overview: new Store sales section with orders, net sales, average order value, funnel share, daily store revenue and sales by source.

= 1.6.7 =
* Invoices and A4 packing slips now print at a readable size and use the full A4 page (they were rendered at about half size).
* 4x6 shipping labels fill the label and still fit on one page, including the courier tracking barcode.
* Fixed: the customer tracking page showed "There has been a critical error" for orders that had no shipment updates yet.
* Tracking page: the delivery truck now faces forward and rides above the progress line.

= 1.5.3 =
* Inbox check now confirms SPF allows your actual mail service (Google, Outlook, SendGrid and others) and looks for the Google DKIM key first when you send through Gmail.

= 1.5.2 =
* Abandoned carts list: customer name and email right after the checkout number, items count, "Sent 2 of 3" email progress, newest first by date, scrolls sideways on phones.

= 1.5.1 =
* Email editor layout: settings now sit in a row under the editor, no empty space next to the form. Stacks to one column on phones.

= 1.5.0 =
* New visual email editor: design right on the email. Click a block to edit it, drag blocks from the panel onto the email, drag to move, undo.
* Desktop and mobile view, and "show on desktop only / mobile only" for every block.
* Custom code block with live preview (animated GIFs, banners, your own HTML).
* Product picker with search for the Products block.
* Footer band block: brand-coloured strip with social icons, address, support email, unsubscribe and copyright.
* Prices in emails are now simple: old price in red, struck through, new price in green.
* Inbox check in Mail Marketing settings: sender address, mail service, SPF, DKIM and DMARC.
* Every email now has a plain-text part. Unsubscribe links ask for a click first, so link scanners cannot unsubscribe people by mistake. One-click unsubscribe header on reminder emails too.

= 1.4.0 =
* New: Mail Marketing. Send campaigns to customers and leads: best sellers, sales, new arrivals, product spotlight or a simple newsletter, all with drag and drop blocks and a Products block (best sellers, newest, on sale or picked by hand).
* New: audiences (all customers, customers and leads, leads, buyers of a product, recent or inactive customers), only people who agreed, and unsubscribed people always left out.
* New: send now or schedule, send a test to any address, save your own templates.
* New: campaign reports with opens, clicks, orders, sales, unsubscribes, opens per hour and every recipient.
* New: one-click unsubscribe link and header in every campaign email, and an optional "Email me news and offers" box on the checkout.
* New: Cart Recovery is now part of Mail Marketing (Automations and Abandoned carts tabs).
* New: abandoned carts list in a simple layout; click a checkout to see the cart, timeline, recovery report and to send a personal email.
* New: Orders in Analytics show only the key columns; click an order to see the customer, traffic source, funnel, journey and how it converted.
* Improved: the WooCommerce order screen shows the traffic source, the recovery email and the campaign.
* Improved: traffic sources are kept even when a cache removes UTM tags from the address.

= 1.3.1 =
* Fixed: after a free (no payment) order, a logged-in customer's cart kept the items.
* Fixed: the traffic source is saved as soon as a visitor lands, even when your own visits are excluded from the stats.
* New: leads keep their traffic source (shown in the Leads list and CSV).
* New: upsell orders keep the source of the main order.

= 1.3.0 =
* New: Explore report. Break down users, sessions, page views, key events, orders and revenue by traffic source, medium, campaign, referring site, device, funnel, page, date or event. Filter, sort, compare two dimensions and export CSV.
* New: traffic source tracking for every funnel visit (UTM tags, Google, Microsoft and TikTok ad click ids, Facebook, search engines, social sites and AI assistants). Orders keep their source.
* New: Orders tab in Analytics with funnel, items, source and status. Choose 10 to 500 rows per page.
* New: drag and drop email builder for cart recovery, with ready designs, plain emails and the store email style.
* New: open, click, order and revenue stats for every recovery email.
* New: the abandoned carts list shows which emails were sent and which email recovered the order.
* New: send test emails to any address.
* New: recommended 3-email recovery sequence (1 hour, 1 day, 2 days with a coupon).
* New: import from a second popular funnel builder, or from an SL Cart Funnel export file.
* New: add any page from the ready templates as a new step, built with Elementor or the block editor.
* New: Quick overview widget on the WordPress dashboard and a setup checklist with progress.
* Improved: light blue admin colours.
* Improved: lead form dropdowns and text areas match the other fields.
* Improved: template placeholder images have no captions.
* Fixed: a checkout without a page design now stays centred instead of touching the screen edges.

= 1.2.0 =
* New name: SL Cart Funnel.
* 15 designed templates for Elementor and the block editor, saved templates and JSON import / export.
* Lead forms with custom questions, sticky mobile bar and new lead templates.
* Boosters: free-shipping bar, prepaid discount, recent sales popup and survey.
* Tick-box report chart with Google Search Console and GA4 data.
* MCP server and WordPress Abilities for AI tools.
* Elementor widgets and a modern checkout layout.
* Funnel importer with redirects for old links.
* Funnel pages are never cached, so carts and offers always work behind page caches and CDNs.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 2.0.1 =
Custom CSS and scripts in funnel steps are moved out of the plugin (CSS to Additional CSS). New "Wait for visitor consent" setting.

= 2.0.0 =
Whole-website tracking (GTM or direct tags), form leads in the Conversions API and tracking-only mode for service websites. Tracking stays as before until you pick a new tracking method.

= 1.9.0 =
Default checkout setting, reusable checkouts across funnels and a tidier thank-you page.

= 1.8.1 =
Funnel name and order source on every purchase, for funnel-wise ad reporting.

= 1.8.0 =
Server-side Meta Conversions API and accurate upsell tracking. Nothing is sent until you add a token.

= 1.7.1 =
Cleaner black invoices and automatic site logo on invoices.

= 1.7.0 =
Internal names now start with "slcf". Your data and pages are moved automatically on update. Take a backup first, as with any update.
