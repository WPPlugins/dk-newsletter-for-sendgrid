=== DK Newsletter for SendGrid ===
Contributors: douglaskarr, adamsmall
Tags: newsletter, email, sendgrid, campaigns, subscribers
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lists, subscriber preferences, campaigns, and email templates, sent through your own SendGrid account. Sending stays off until you enable it.

== Description ==

DK Newsletter for SendGrid is an independent plugin by DK New Media. It is not affiliated with, endorsed by, or sponsored by Twilio Inc., SendGrid, or Twilio SendGrid. Twilio, SendGrid, and Twilio SendGrid are trademarks of Twilio Inc. or its affiliates.

The plugin keeps newsletter data in WordPress and can send mail through the SendGrid API using your own API key. Outbound sending stays off until you turn it on. Until a key is saved, the plugin does not contact SendGrid. After a key is saved, saving that key, bounce sync, and click sync can contact SendGrid even while sending is off.

It adds a **DK Newsletter** admin menu with these screens:

* **Dashboard:** list growth and campaign delivery stats. Delivery stats stay at zero while sending is off.
* **Campaigns:** one-off and recurring campaigns, including a date-ordered digest of recent posts. Preview a campaign as a specific subscriber.
* **Lists and Subscribers:** lists, consent, and category preferences. New subscribers get the WordPress subscriber role when they do not already have an account.
* **Emails:** transactional, marketing, or newsletter templates built with email blocks.
* **Log:** delivery attempts and blocked sends.
* **Settings:** your SendGrid API key, sending toggle, sender identity, postal address, privacy policy URL, and optional routing of WordPress email through SendGrid.

Other features:

* Preference and subscribe shortcodes.
* Optional Formidable Forms action that adds an entry to a list.
* CAN-SPAM footer: physical address, unsubscribe link, and preference link.
* Optional routing of `wp_mail` through the SendGrid API. Off by default, and it does nothing while sending is off or no key is saved.

Until you save an API key:

* Campaigns, tests, and WordPress email are not sent through SendGrid.
* The plugin does not contact api.sendgrid.com.

After a key is saved, sending can stay off. In that state:

* Campaigns, tests, and WordPress email are still not sent through SendGrid.
* The hourly job does not deliver a campaign.
* Saving a new API key checks that key with SendGrid.
* If bounce suppression is on, the hourly job can read SendGrid bounce records.
* After a campaign has already been sent, the hourly job can read SendGrid message activity for click counts.

= Privacy and external services =

This plugin connects to **api.sendgrid.com** (the SendGrid API v3, a Twilio SendGrid service) only after an administrator saves a SendGrid API key, or when the key is defined in wp-config.php as `DKNM_NLSG_API_KEY`. Outbound mail is sent only when sending is enabled.

What is sent:

* The API key, in the `Authorization: Bearer` request header.
* On save, a check against `GET /v3/scopes` so a rejected key is not stored.
* When sending is on: the from name and email, reply-to, recipient addresses and names, subject, and HTML or text content, posted to `POST /v3/mail/send`.
* When bounce suppression is on and a key is saved: bounce records requested from `GET /v3/suppression/bounces`.
* After a campaign has been sent: message activity requested from `GET /v3/messages` so click counts can be shown.

Requests happen when an administrator saves a new API key, sends a campaign or a test, or when WP-Cron runs the hourly job. The hourly job can sync bounces and clicks whenever a key is saved. It delivers a due campaign or a confirmation reminder only when sending is on. WordPress system email is sent through SendGrid only when routing, sending, a key, and a transactional email are all set.

The API key is stored in your WordPress database in an option that is not autoloaded, or in wp-config.php, and is never shown on a settings page. Keep it secret: anyone who has it can send mail from your SendGrid account.

Twilio's terms and privacy policy apply to use of the SendGrid API:

* Terms of Service: https://www.twilio.com/en-us/legal/tos
* Privacy Notice: https://www.twilio.com/en-us/legal/privacy
* Trademark Usage Guidelines: https://www.twilio.com/en-us/legal/trademark

Built by [DK New Media](https://dknewmedia.com/?utm_source=wordpress.org&utm_medium=plugin&utm_campaign=dk-newsletter-for-sendgrid&utm_content=readme-author). Visit [Martech Zone](https://martech.zone/?utm_source=wordpress.org&utm_medium=plugin&utm_campaign=dk-newsletter-for-sendgrid&utm_content=readme-docs) for updates on this plugin and other marketing tools.

== Installation ==

= 1. Install the plugin =

Install and activate the plugin from **Plugins → Add New**, or upload the `dk-newsletter-for-sendgrid` folder to `/wp-content/plugins/`. Then go to **DK Newsletter → Settings**.

= 2. Add your SendGrid API key =

1. Sign in to your Twilio SendGrid account and create an API key that can send mail.
2. Paste the key on **DK Newsletter → Settings** and click **Save settings**. The plugin checks the key with SendGrid and does not save it if SendGrid rejects it.
3. To keep the key out of the database, define it in wp-config.php instead:

    define( 'DKNM_NLSG_API_KEY', 'your-sendgrid-api-key' );

= 3. Finish the sender details =

1. Save your company name and postal address before you schedule a commercial campaign. They appear in the footer.
2. Save a privacy policy URL. Commercial mail links to that page.
3. Place the preferences shortcode on a published page:

    [dknm_nlsg_preferences]

4. Turn on **Enable sending** only when you are ready for mail to leave through SendGrid.

== Shortcodes ==

    [dknm_nlsg_preferences]

Shows the category preference form for the current subscriber.

    [dknm_nlsg_subscribe list="newsletter"]

Shows a consent form that joins a list. A hidden honeypot field helps ignore automated submissions. No message is sent by the form itself. If double opt-in is on, a confirmation email is sent only when sending is enabled and a key is saved.

The earlier `[wpsg_preferences]` and `[wpsg_subscribe]` shortcodes still work.

== Frequently Asked Questions ==

= Is this an official Twilio or SendGrid plugin? =

No. DK Newsletter for SendGrid is an independent plugin by DK New Media. It is not affiliated with, endorsed by, or sponsored by Twilio Inc., SendGrid, or Twilio SendGrid. Twilio, SendGrid, and Twilio SendGrid are trademarks of Twilio Inc. or its affiliates.

= Does the plugin send mail as soon as I install it? =

No. Sending defaults to off. Without a saved API key the plugin does not call SendGrid. You can still build lists, templates, and campaigns. After a key is saved, saving a replacement key, bounce sync, and click sync can contact SendGrid while sending stays off.

= What happens if I uninstall the plugin? =

Uninstalling drops the plugin's tables, removes the API key and other settings, clears cron events, transients, user meta, and capabilities, and also removes leftover data from the earlier WordPress SendGrid plugin if it is still present. It does not change anything on your SendGrid account.

= I used to run the WordPress SendGrid plugin. Will my data move over? =

Yes. On first load the plugin copies the old options, tables, cron event, and capability to the new names, then removes the old copies. Existing `[wpsg_preferences]` and `[wpsg_subscribe]` shortcodes still work.

= Can I keep the API key out of the database? =

Yes. Define `DKNM_NLSG_API_KEY` in wp-config.php as shown under Installation. The key is then never stored in the database and is never shown on the settings page.

== Screenshots ==

1. Settings before an API key is saved: the key field, the secrecy note, and the independent-plugin disclaimer.
2. The DK Newsletter dashboard while sending is off and no API key is saved.
3. Campaigns, including the starter weekly digest in draft.
4. Email templates for transactional and newsletter mail.
5. Lists, starting with the default Newsletter list.

== Changelog ==

= 1.0.2 =
* Add a hidden honeypot field to the public subscribe form so automated submissions are ignored.

= 1.0.1 =
* Describe when SendGrid is contacted: sending stays off until enabled, while key checks, bounce sync, and click sync can run after a key is saved.
* Sanitize stored email HTML, block output, and previews with an allowlist.
* Keep draft and private preferences pages unpublished unless an administrator publishes them.
* Limit uninstall of leftover WordPress SendGrid options to the known legacy names.

= 1.0.0 =
* Initial public release of DK Newsletter for SendGrid, based on the private WordPress SendGrid 0.4.21 plugin.
* Independent-plugin disclaimer for Twilio, SendGrid, and Twilio SendGrid.
* The API key is never printed on the settings page and can be kept in wp-config.php.
* Complete uninstall, including leftover WordPress SendGrid data.
* Automatic migration of options, tables, cron, and capabilities from the earlier plugin.
