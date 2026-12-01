<?php
/**
 * The "Connect Google Analytics 4" help article, shown on WashProWizard > Help.
 * Returns HTML; {{EVENTS}} is replaced with the list of event names. Kept as a PHP file (not .html) for WordPress.org packaging.
 */
defined( 'ABSPATH' ) || exit;

return '<h2>Connect Google Analytics 4</h2>
<p><strong>What this does.</strong> When you turn it on, WashProWizard adds events for your quote form steps, quote requests and (if you count them) phone number clicks to your own Google Analytics 4 property, so you can see where requests come from and where visitors drop off. It is <strong>off by default</strong>.</p>
<p><strong>What it never does.</strong> The plugin never loads Google scripts itself, never sends anything from your admin screens, and never sends events for visitors whose browser sends Do Not Track or Global Privacy Control.</p>
<p><strong>Before you start.</strong> Your site needs a Google Analytics tag (gtag.js) or Google Tag Manager already installed, for example through Site Kit or your theme. You need a Google Analytics account that you own. If you manage Analytics for clients, open the account switcher and make sure the property is in your own account, not a client\'s.</p>
<h3>Step 1: Create a property and a web data stream</h3>
<ol>
<li>In Analytics, open Admin, choose Create, then Property.</li>
<li>Enter a property name, your reporting time zone, and your currency.</li>
<li>Answer the business questions. Choose "Generate leads" as the objective.</li>
<li>Under data collection, choose Web. Enter your site\'s address and a stream name, then add the Google tag to your site.</li>
</ol>
<h3>Step 2: Turn the events on in WashProWizard</h3>
<p>Go to WashProWizard, Settings, Google Analytics 4. Tick "Send form and call events to my Google Analytics" and click Save Changes.</p>
<h3>Premium: events after the visitor has left</h3>
<p>WashPro Wizard Premium can also send events from your site when you approve a quote or a customer accepts one. Open your data stream, copy the Measurement ID (it looks like G-XXXXXXXXXX), then open Measurement Protocol API secrets, choose Create and copy the value. <strong>Keep it private.</strong> Paste both into WashProWizard, Settings, and click Send test event to check them.</p>
<h3>What to expect</h3>
<p>Events can take 24 to 48 hours to appear in Analytics\' standard reports. Check Reports and the Events list after a day.</p>
<h3>What gets sent</h3>
{{EVENTS}}
<h3>Privacy</h3>
<p>Your quote form collects names, phone numbers, addresses, and a visitor\'s IP address, and turning on Analytics sends event data to Google. Tell visitors in your privacy policy. This is not legal advice.</p>
<h3>If nothing shows up</h3>
<p>Check that the Google tag is on the page where the form is, that you ticked the box and saved, and that you are not testing from a browser that sends Do Not Track or Global Privacy Control. Wait a full day before changing anything.</p>';
