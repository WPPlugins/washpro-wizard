=== WashPro Wizard ===
Contributors: robinnc
Tags: quote, estimate, pressure washing, lead form, quote calculator
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Priced quote requests for pressure washers. Customers never measure; you size from one email, your prices fill in, you approve every quote.

== Description ==

Turn website visitors into priced quote requests. Customers give an address, choose services and leave contact details, and see a typical price range right away. You get one email with one-tap buttons: Size & Send Quote, Edit Quote, Call Customer and View on Satellite Map. Sending gives the customer your final quote with an Accept button. Nothing reaches a customer as a final price until you send it.

* Shortcode: `[washprowizard]`
* Look and wording you control: accent color (button text turns light or dark automatically so it stays readable), corner style, form headline, the line under it, and the final button text. Your accent color also colors the buttons in your quote emails
* Built for phones first: large tap targets, text that does not trigger zoom, the right keyboard for each field, and buttons that stack under the thumb on small screens. Quote and approval pages and emails are phone-friendly too
* Step-by-step form with a progress bar: address, residential or commercial (if you ask), services, a few quick taps about the home, then contact details, then the typical range or estimate. Each step is checked before the next opens, and it works well on phones
* No measurements, ever: customers never type a square footage or measure anything, and by default they are not asked for a size at all. They give an address and choose services, and see a typical price range right away. You open the satellite map, tap a size for each service, and your own price for that size fills in. One more tap sends the quote. Optionally, requests can be priced from the size cards the customer taps (for example, "1,500–2,300 sq ft" or "3–4 cars")
* Services: house wash, driveway, patio or deck, roof
* Home questions, one short screen each and only for the services chosen: "Tell Us About Your Home" (stories, approximate square footage, siding), "Your Driveway" (how many cars fit, side by side and end to end), "Your Patio or Deck", and an optional note and one photo. Every question has a "not sure" choice. Any "not sure", the largest size, or a photo marks the request for review: the customer's price is labeled "Estimate, confirmed after a quick call" with a call button, and your alert says what to check
* Price rules set in the settings screen: a price for each size, an optional extra for houses with two or more stories, a minimum job and a range percentage
* Owner approve and edit links work without logging in to WordPress
* Guided first-run setup that lists exactly what you need, lets you save and finish later or quit, and keeps the form hidden from visitors until your company details and prices are in. Includes presets, a one-click "Get a Quote" page, and export/import of your configuration
* Rules you set yourself: minimum job, per-service prices (a blank price means you do not offer it), what is included versus an extra charge (for example, the inside of enclosed patios), a residential or commercial question (commercial properties can get a call back with no price shown), unusual-shape review, and how the customer prefers to be reached
* Satellite map link in every owner email, so you can check the property before you approve
* Spam protection: honeypot, time check, per-IP rate limit
* Commercial funnel: when you turn on the residential or commercial question, commercial customers get their own steps built for property managers and owners (property type, how many properties, which areas need cleaning, how often, what is hardest to keep clean, timeline, insurance and proof-of-work needs). They never see a price. You get a scored lead (hot, warm or cool) so you can call the best ones first
* Bids for commercial jobs: turn a commercial request into a bid priced per visit. Set a price and a number of visits a year for each area, and the yearly and monthly totals are worked out for you. The customer gets a bid page with scope, schedule, terms and a typed acceptance (name, title and an authorization box). Build the bid from the email on your phone or from the quote screen, and preview it before you send it. The wording is a starting point: have an attorney review it before you use it
* Your data is yours: export every quote and lead to a CSV file any time (WashProWizard > Export), filtered by date, status or customer type. It opens in Excel and Google Sheets, and customer-entered text is protected against spreadsheet formula tricks
* Dashboard: funnel stages, drop-offs and conversions for residential, commercial or both, with requests per day, lead sources and a commercial pipeline
* Google Analytics 4 (off by default, opt-in): when you tick "Send form and call events to my Google Analytics", the form adds events for each funnel step (`quote_started`, `address_entered`, `quote_step`, `services_selected`, `lead_captured`) to the Google tag already on your site. Never for visitors who send Do Not Track or Global Privacy Control, and never from wp-admin
* Campaign data (UTM values, gclid, GA client and session ID) saved on every quote

== External services ==

This plugin contacts a third-party service only if you turn it on.

**Photon address search, OpenStreetMap data** (OFF by default; it runs only after you tick "Suggest addresses as visitors type" in WashProWizard > Settings > Address suggestions). While a visitor types a property address into the quote form, the letters typed (at least three, and no more than 120) are sent from your website's server to https://photon.komoot.io/api, a free search service run by komoot that uses OpenStreetMap data, to get matching addresses back. The visitor's browser never contacts that service, and no name, email, phone number or browser details are sent. Your server's address and a descriptive user agent that includes your site address are visible to the service. Answers are cached on your site for six hours, and calls are limited per visitor and per day. If the service is slow or unavailable, the form simply shows no suggestions. The data is from OpenStreetMap contributors (https://www.openstreetmap.org/copyright), and the form shows that credit next to the suggestions. Service: https://photon.komoot.io (operated by komoot GmbH; project and fair-use notes: https://github.com/komoot/photon). Privacy policy: https://www.komoot.com/privacy . Data license: https://www.openstreetmap.org/copyright

**Google Analytics 4** (OFF by default; it runs only after you tick "Send form and call events to my Google Analytics" in WashProWizard > Settings > Google Analytics 4). The plugin does not load any Google script. When you opt in, the quote form and, if you also turned on "Count clicks on phone number links", phone number clicks add events to the Google Analytics tag (gtag.js) or Google Tag Manager that you have already installed on your site, which then sends them to Google from the visitor's browser. Data sent: the event name, the form step, the services chosen, the estimate value, the page and campaign details. No name, email, phone number or address is sent. Nothing is sent from wp-admin, and nothing is sent for visitors whose browser sends Do Not Track or Global Privacy Control. WashPro Wizard Premium can also send server-side events to https://www.google-analytics.com/mp/collect when you enter your own Measurement ID and API secret. Terms: https://marketingplatform.google.com/about/analytics/terms/us/ and privacy policy: https://policies.google.com/privacy

**Housecall Pro API** (optional, Premium only). In WashProWizard Premium, if you enter a Housecall Pro API key in WashProWizard > Settings, each new quote request is sent to https://api.housecallpro.com as a lead. Data sent: customer name, email, phone, property address, requested services and the estimate range. The Housecall Pro API key comes from a Housecall Pro plan that includes API access. Terms and privacy policy: https://www.housecallpro.com/terms/ and https://www.housecallpro.com/privacy/

**Webhook** (optional, Premium only). In WashProWizard Premium, if you enter a webhook address (https only) in WashProWizard > Settings, each new quote request is sent there as JSON, and optionally each accepted quote too. This lets tools such as Zapier or Make pick it up. Data sent: customer name, email, phone, property address, requested services, the estimate range and campaign details. It never includes private quote links or IP addresses. You choose the receiving service, and its own terms and privacy policy apply.

**Trustpilot TrustBox** (optional, OFF by default; it runs only after you turn on the reviews badge and paste your own TrustBox code in WashProWizard > Settings > Reviews badge). The quote form page then loads Trustpilot's widget script from https://widget.trustpilot.com in the visitor's browser, which shows your current Trustpilot star rating and review count. Trustpilot receives the visitor's IP address and browser details, as with any website widget. The plugin itself sends nothing to Trustpilot. Terms: https://corporate.trustpilot.com/legal/for-businesses/terms-of-use-and-sale-for-businesses and privacy policy: https://corporate.trustpilot.com/legal/for-reviewers/privacy-policy-end-user

**RentCast property records** (WashPro Wizard Premium only, OFF by default; it runs only after you tick "Fill in home details from the property record" and save your own RentCast API key in WashProWizard > Settings > Home details). When a homeowner reaches "Tell Us About Your Home", your website's server sends the property address (and nothing else about the visitor) to https://api.rentcast.io/v1/properties to look up the public property record (number of stories, square footage and exterior type), so the homeowner only has to confirm it. The visitor's browser never contacts RentCast. Each address is looked up once and the answer is kept on your site for 30 days; lookups stop at the monthly limit you set (50 by default). The Test button in Settings makes one request with a sample address. Requests are billed to your own RentCast account under your plan. Terms: https://www.rentcast.io/terms-api and privacy policy: https://www.rentcast.io/privacy

**Freemius** (optional, only if you opt in). WashPro Wizard uses the Freemius SDK (https://freemius.com) for the optional usage opt-in and for Premium licensing. When you activate the plugin you are asked whether to share basic site information (site address, WordPress and PHP versions, plugin version, your admin name and email) to get security and feature updates. If you choose Skip, nothing is sent to Freemius. You can change this later from the plugin's Account screen. Terms: https://freemius.com/terms/ and privacy policy: https://freemius.com/privacy/

Counting phone number clicks (OFF by default) keeps the count on your own site; it is sent to Google Analytics only if you also opted in above.

== Source code ==

All of WashPro Wizard's own JavaScript and CSS is shipped unminified in the plugin (`assets/form.js`, `assets/capture.js`, `assets/sizing.js`, `assets/form.css`, `assets/admin.css`). There is no build step.

The plugin includes the Freemius WordPress SDK in `vendor/freemius`. Its compiled CSS is built from the SCSS files included in `vendor/freemius/assets/scss`. The SDK's full, human-readable source, including the scripts in `vendor/freemius/assets/js`, is public at https://github.com/Freemius/wordpress-sdk , and the source of its pricing page script (`vendor/freemius/assets/js/pricing/freemius-pricing.js`) is public at https://github.com/Freemius/pricing-page .

== Installation ==

1. Install WashPro Wizard from Plugins > Add New, or upload the plugin folder, and activate it.
2. Follow the "Finish setup" notice (or go to WashProWizard > Setup) and enter your company name, owner email, prices and rules.
3. Leave "Create a Get a Quote page" ticked, or add `[washprowizard]` to any page yourself.

== Upgrade Notice ==

= 0.5.15 =
Google Analytics events are now off until you turn them on (Settings > Google Analytics 4), and phone number clicks are no longer counted unless you turn that on. If you used them before, tick both boxes again.

= 0.5.14 =
Premium: commercial requests can carry their own lead source label in Housecall Pro.

= 0.5.13 =
Changes asked for by the WordPress.org plugin review: safer form handling and fewer Premium previews. The old [smartquote] shortcode is gone; use [washprowizard].

= 0.5.12 =
The Housecall Pro and Jobber connections (including the webhook for Zapier and Make) are now part of Premium.

= 0.5.10 =
Premium: the bonus download is stored in a scrambled form inside the plugin. Nothing changes for you.

= 0.5.9 =
Premium: a new "Your bonuses" page lets you download the Get Picked First marketing guide and the pressure washing website theme.

= 0.5.8 =
Code-quality fixes from the WordPress Plugin Check tool for the Premium edition. No change to the form or your settings.

= 0.5.7 =
Premium: when the property record answers the home questions, "Yes, that's right" goes straight to the next screen.

= 0.5.6 =
Google Analytics now shows where customers go back or leave the quote form, so you can build a step-by-step funnel report.

= 0.5.5 =
Code-quality fixes from the WordPress Plugin Check tool. No change to the form or your settings.

= 0.5.4 =
The home questions are now short separate screens, with a new approximate home size question and a driveway question that counts cars end to end.

= 0.5.3 =
Residential customers now answer a few picture cards about the home (stories, siding, driveway and patio size) instead of the bedrooms question. "Not sure" answers and photos are flagged for a quick call.

= 0.5.2 =
The reviews badge now shows your live Trustpilot rating instead of typed-in numbers: paste your TrustBox code in Settings to turn it back on. Choose a logo for your emails under Company.

= 0.5.1 =
Maintenance release. No changes to your settings or quotes.

= 0.5.0 =
New folder name (washpro-wizard). Your settings and quotes carry over. Address suggestions are now off until you turn them on.

== Frequently Asked Questions ==

= Do the approve links need a login? =
No. Each link is a random single-quote token, stored hashed, that expires. Opening a link only shows a confirmation page. The action runs when you press the button, so email security scanners cannot approve a quote by opening the link.

= Are the bid terms legal advice? =
No. The bid wording is a plain-language starting point. Insurance, wash water and photo-report promises appear only if you turn them on, and liability wording appears only if you add it. Have an attorney review your terms.

= How is it secured? =
Inside WordPress, every settings screen and quote action needs an administrator and a WordPress nonce. Only administrators can see quotes (they hold customer contact details), and quotes are never public or in the REST API.

Two kinds of pages work without logging in, through private links in emails: your Approve and Edit links, so you can send a quote from your phone, and your customer's link to view and accept the quote. Those links carry long random tokens that are stored only as hashes and expire. The pages act only when a button is pressed (so email link scanners cannot trigger them), every form on them also carries a WordPress nonce, and they cannot be shown inside another website's page. Anyone who has the link can use it, so do not forward your owner emails.

The public form has a honeypot, a time check and rate limits. Output is escaped and input is sanitized, database queries are prepared, and a quote cannot be emailed twice by a double tap. API keys are masked in Settings and never exported. Use HTTPS on your site.

= Can I connect it to Jobber or Housecall Pro? =
Yes, with WashProWizard Premium. Housecall Pro: paste an API key in Settings and each new request arrives in your Housecall Pro job inbox as a lead. Jobber: use the webhook setting with Zapier. In Zapier, start with a Catch Hook, paste its address into WashProWizard > Settings > Webhook address, then add Jobber's Create Client and Create Request actions and map the fields. Jobber's Zapier connection is only available on Jobber plans that include it.

= How do I export or erase one customer's data? =
Use WordPress's own tools: Tools > Export Personal Data and Tools > Erase Personal Data, with the customer's email address. Erasing deletes their requests but keeps accepted quotes, which can be company records, and tells you which it kept. To export everything at once as a spreadsheet, use WashProWizard > Export.

= What are the blurred previews on the Dashboard and Settings screens? =
The free plugin shows a small blurred picture of Premium features at the bottom of two of its own screens, Dashboard and Settings, with a link to the pricing page. They are pictures with sample text only: nothing is locked, no data is used, nothing loads from outside, and visitors never see them. Click "Hide these previews" on any of them and they stay hidden for you. Premium does not show them.

= Why does the plugin ask for a review? =
After two weeks of use and at least five quote requests, a slim bar on WashProWizard's own screens asks if you would leave a review on WordPress.org. Choose "Maybe later" to be asked again in 30 days, or "I already did" to stop it for good. It never appears on other WordPress screens.

= Can I delete everything? =
Yes. Tick "Delete all WashProWizard data when the plugin is deleted" in Settings. Without it, deleting the plugin keeps your records so a reinstall picks up where you left off.

= Does it track visitors? =
The Dashboard uses an anonymous step counter. For each visit it stores a random ID and the names of the steps reached (for example "address" or "contact") plus whether the visitor chose residential or commercial. It stores no IP address, name, email or other personal data, and nothing links a visit to a quote. It respects the browser's Do Not Track setting and deletes rows after 180 days.

= Does it store personal data? =
Yes. Name, email, phone, address, and a record of the customer's consent to be contacted are stored in your WordPress database as quote records. Add the form to your privacy policy.

== Screenshots ==

1. The quote form starts with the property address. Shown on a phone with the sample business Marc's Pressure Washing Service.
2. Customers choose the services they want cleaned.
3. A few quick taps about the home. Nobody is asked to measure anything.
4. Driveway size is counted in cars, side by side and end to end.
5. The customer sees a price range right away, and you confirm the exact price.
6. The Dashboard: requests, quotes sent, quotes won and each step of the funnel (sample data).

== Changelog ==

= 0.5.16 (build 20261201.1) =
* Settings is split into tabs: Company and emails, Prices, Form, Commercial bids, Analytics and tracking, and (in Premium) Connections. Saving on any tab keeps everything else, and you return to the same tab after saving.
* Settings now lists the shortcode for each form: [washprowizard] (or [washprowizard flow="residential"]) for Residential and [washprowizard flow="commercial"] for Commercial.
* Setup: the Connect tools step explains the Google Analytics events setting and what it adds, and the finish screen reminds you to turn it on if it is still off.
* Saving Settings in the free copy no longer clears settings that only Premium shows (such as connection keys), when both copies are installed.
* Tested up to WordPress 7.2.

= 0.5.15 (build 20261117.1) =
* Privacy: sending events to Google Analytics is now a separate opt-in setting, off by default ("Send form and call events to my Google Analytics"). Without it, nothing is sent to Google.
* Privacy: counting phone number clicks is now off by default. When it is on, the count stays on your site.
* Privacy: visitors whose browser sends Do Not Track or Global Privacy Control are never counted or tracked, by the form or by the phone click counter.
* Server-side Analytics events (Measurement Protocol) are now part of WashPro Wizard Premium only. The free plugin never sends anything to Google from your server or from wp-admin.
* The phone click and campaign script is now a readable file (assets/capture.js) loaded with wp_enqueue_script, and assets/sizing.js is no longer minified.
* The Google Analytics help article is a PHP file and explains the opt-in.
* Packaging: developer-only files from the Freemius SDK (patches, .example.env, phpstan.neon) are no longer included. New readme section: Source code.
* Author URI updated.

= 0.5.14 (build 20261113.1) =
* Premium: new optional setting "Housecall Pro lead source for commercial requests". When it is filled in, commercial leads use that label in Housecall Pro; when it is blank, they use the main lead source label as before.

= 0.5.13 (build 20261112.1) =
* Styles and scripts outside the quote form now load through WordPress's enqueue functions, including on the private Approve, Edit and customer pages.
* Forms on the private Approve, Edit and customer pages now carry a WordPress nonce as well as the private link's token. A page left open longer than a day asks you to open the link again.
* Posted fields are sanitized as soon as they arrive, before any of them reach the plugin's own filters. Imported settings are sanitized field by field.
* Premium previews now appear only at the bottom of the Dashboard and Settings screens (removed from Export, the bid builder and the quote screen). "Hide these previews" still hides them for good.
* The "Finish setup" notice shows only on the WordPress Dashboard, the Plugins screen and this plugin's own screens.
* Removed the old [smartquote] shortcode. Use [washprowizard].
* The photo upload loads only the WordPress files it uses.
* readme: clearer security answer (which pages work without logging in, and why), and corrected Trustpilot terms and privacy links.

= 0.5.12 (build 20261108.3) =
* Housecall Pro and the webhook (Zapier, Make, and Jobber through Zapier) are now Premium features. Free no longer includes them or their settings. Premium shows them under "(Premium)" headings and sends only with an active license.

= 0.5.11 (build 20261108.1) =
* Safer deletes: Free, Premium and older copies share the same quotes and settings. Deleting one copy now leaves all data and scheduled tasks alone while another copy is still installed, even with "Delete all data" ticked.
* Plugins screen: a warning when more than one copy is installed, and a red line under the plugin while "Delete all data" is on.
* Settings: turning on "Delete all data" now says it also erases data used by any other copy on the site.
* Help: new "Updating or removing an old copy" section.

= 0.5.10 (build 20261106.3) =
* Premium: the bonus file inside the plugin is now scrambled, so its own path only returns unreadable data; the "Download your bonuses" button unscrambles it for a licensed administrator. No change in Free.

= 0.5.9 (build 20261106.2) =
* Premium: new WashProWizard > Your bonuses page with a "Download your bonuses" button. It hands an administrator of a site with an active Premium license one zip with the Get Picked First marketing guide (PDF) and the pressure washing website theme. The file is never linked from any page and is sent with headers that tell search engines not to index or archive it. No change in Free.

= 0.5.8 (build 20261106.1) =
* Premium: code-quality fixes asked for by the WordPress Plugin Check tool. The satellite measuring script now loads through WordPress's script helper, follow-up links clean the request details before use, and the Premium text domain matches its folder. No change to how anything works.

= 0.5.7 (build 20261105.7) =
* Premium: when the property record fills in every home question (stories, size and siding) and the customer taps "Yes, that's right", the form moves straight to the next screen. If the record is missing an answer, the customer picks it as before. No change in Free.

= 0.5.6 (build 20261105.6) =
* Google Analytics: quote_step now also says whether the customer went forward or back, and how many steps their path has (direction, total_steps).
* New event quote_step_back when a customer goes back a step.
* New event quote_abandon, sent once when a customer starts the form and leaves before sending it, with the last step they reached (last_step_name). On phones, switching to another app also counts.
* Settings > Google Analytics lists the new events.

= 0.5.5 (build 20261105.5) =
* Code quality: request details and the won-job value are now cleaned before use, as the WordPress Plugin Check tool asks. No change to how the form, emails or settings work.

= 0.5.4 (build 20261105.4) =
* The home questions are now separate short screens, shown only for the services chosen: Tell Us About Your Home, Your Driveway, Your Patio or Deck, and Anything we should know.
* New question: "About how big is your home?" (Under 1,500, 1,500–2,300, 2,300–3,200, Over 3,200 sq ft, or Not sure). The ranges match your four house and roof sizes, so the sizing page starts from the customer's answer, and with "Let customers pick a size" on, house and roof washes are priced right away. "Not sure" and "Over 3,200 sq ft" are flagged for a quick call.
* Driveway question counts cars side by side and end to end: 1–2, 3–4, 5–6, or 7+ cars or a long driveway. "7+" and "Not sure" are flagged for a quick call.
* The patio cards show only their labels (the rough square-foot lines are gone).
* Settings: house and roof sizes are now named by square footage, and driveway sizes by number of cars.
* Premium: the property record also fills in the home size.


= 0.5.3 (build 20261105.3) =
* New Residential step "Tell Us About Your Home": stories (1, 2, 3+) and siding picture cards replace the bedrooms question, plus driveway and patio or deck size cards with rough square-foot guides and a "not sure" choice. Customers never measure anything.
* Optional note and one photo (JPG, PNG or WebP, up to 10 MB). Photos are saved to your media library, attached to the quote, and deleted with it. Photos that are never sent are removed after a day.
* Needs review: any "not sure", the largest size, or a photo labels the customer's price "Estimate, confirmed after a quick call" with a call button, puts "Needs review" in your alert's subject with the reasons, and marks the quote in All quotes. These requests are always sized by you.
* Your alert, the sizing page and the quote screen show the home details, the customer's note and photo. The sizing page starts from the customer's driveway and patio picks.
* Dashboard funnel: a "Told us about the home" stage.
* Premium: fills in home details from the public property record (RentCast, your own key, Settings > Home details, with a Test button and a monthly lookup limit). Requests that need review link straight to the satellite measuring tool and are never priced automatically.


= 0.5.2 (build 20261105.2) =
* Reviews badge: shows your current Trustpilot rating and review count from your own TrustBox. The typed-in rating, count and source fields are removed. If the widget cannot load, nothing shows.
* Add to Contacts: a contact card (vCard) link in the new-request email and on the quote screen.
* After sending a quote: a View all quotes button next to Return to Dashboard.
* Customer quote email: says how long the quote is valid, and shows your email address with your phone number.
* Logo for emails: choose it from the media library under Settings > Company (Free and Premium).
* Emails now come from your company name instead of "WordPress".
* The phone number is optional when the customer picks Email as the way to reach them.
* Before the one-time Freemius choice, plugin links open that choice screen instead of a WordPress permission error.

= 0.5.1 (build 20261105.1) =
* Uninstall cleanup now runs through the Freemius after_uninstall hook instead of uninstall.php. Behavior is unchanged: your data is deleted only if "Delete all WashProWizard data" is ticked in Settings.

= 0.5.0 (build 20261104.1) =
* New plugin folder and slug: washpro-wizard (display name WashPro Wizard). Settings and quotes carry over; if the old "washprowizard" copy is still active, it is switched off when this one is activated.
* Address suggestions are now opt-in: off by default, with a clear checkbox in Settings. Sites that had them on by default have them switched off once; turn them back on in Settings if you want them.
* Freemius SDK added for the optional usage opt-in and Premium licensing. Nothing is sent before you opt in.
* The last step of the quote form says "Back to our website" instead of "Return home".

= 0.4.0 (build 20261103.6) =
* Every email the plugin sends has a new look: a header with the company name (a logo in Premium), a clear title, the lines and total, a full-width button, and a footer that says who the email is for. It adapts to a phone and to dark mode, and each email also goes out with a plain-text version.
* Premium: a "What happens next" box in the quote email, with text you can edit.

= 0.3.1 (build 20261103.5) =
* The last step of the quote form has a button back to the site's front page, next to Start another quote.
* The pages an owner reaches at the end of approving a quote or a bid have a Return to WashProWizard Dashboard button.
* Premium: a flat dollar extra for a house with two or more stories, used instead of the percentage.

= 0.3.0 (build 20261103.4) =
* Premium: price by area. For a roof wash, a driveway, or a patio or deck, you enter the area in square feet when you size a quote and the price is the area times your rate. A roof also takes a pitch factor. Customers still never measure anything: they see a typical range worked out from the typical areas you set.

= 0.2.2 (build 20261103.3) =
* Email subjects are always plain text on one line.
* A clear notice when satellite analysis (Premium) is on but no key is saved.
* The Send test email and Send test event buttons have their own IDs.

= 0.2.1 (build 20261103.2) =
* Every build has its own version and build ID. This build replaces the two earlier builds that were both labeled 0.2.0 (build 20261103.1) by mistake.
* Residential and Commercial are used everywhere in the plugin's text.
* Saved and error banners across the plugin's screens, including the setup wizard.
* A Help screen inside the plugin (it always loads), with the Connect Google Analytics 4 article, and the names of the events the plugin sends.
* Analytics: the API secret is a password field, a Send test event button, and a log line for each event sent.
* The quote details screen shows every lead source value, and the range the customer saw.
* Phone number link clicks are counted (switch in Settings).
* Email delivery check: Send test email, a log of every send, and a warning when no SMTP mail plugin is set up.

= 0.2.0 (build 20261103.1) =
* Every build now has its own version and a build ID, shown in the Plugins list and in the plugin's header, and at the REST address /wp-json/pwiz/v1/build.
* The quote details screen shows the range the customer saw, with a per-service range and an accurate activity line.

= 0.1.0 =
* Webhook setting for Zapier, Make and similar tools (this is how requests reach Jobber).
* Works with WordPress's personal data export and erase tools, and adds suggested privacy policy wording.
* First development version.
