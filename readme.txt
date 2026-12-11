=== Bulko SMTP ===
Contributors: buildtm
Tags: smtp, email, wp_mail, bulko, email log
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress email through the Bulko SMTP relay. Includes a test email tool, a send log and a sending domain check.

== Description ==

Bulko SMTP connects WordPress to the SMTP relay of [Bulko](https://bulko.io/en/smtp-service/), a pay-as-you-go email platform. Once you enter your SMTP login, every email sent with `wp_mail()` (password resets, order emails, form notifications and so on) goes through `smtp.bulko.io` instead of your web host's mail function.

**This plugin needs a Bulko account.** The relay is a paid service: packages start at USD 5 for 5,000 emails, paid once, and credits do not expire. There is no free SMTP trial. The plugin itself is free and open source.

What the plugin does:

* Routes all `wp_mail()` messages through `smtp.bulko.io` on port 587 (STARTTLS), 465 (SSL/TLS) or 2525 (STARTTLS, for hosts that block 587).
* Lets you keep the SMTP username and password in `wp-config.php` instead of the database.
* Sets the From address and name, and can force them over values set by other plugins.
* Sends a test email and shows the result. If it fails, the SMTP error is explained in plain words, with the full SMTP transcript available (passwords are hidden).
* Keeps a log of the latest sent and failed emails (recipient, subject, status, error). You choose how many entries to keep, or turn the log off.
* Checks your sending domain. It shows the From domain and looks up the DKIM and Return-Path records with your server's own DNS resolver.
* Optionally shows your remaining Bulko credits, if you enter an API key.

Things to know before you start:

* Bulko sends only from a domain you have verified in your account (a DKIM record with selector `bk1` and a Return-Path CNAME `bnc`; a DMARC record is recommended). The From address must be on that domain. Setup steps are in the [WordPress guide](https://bulko.io/en/smtp-relay/wordpress/).
* The default limit is 2,000 emails per day per SMTP account.
* Bulko filters message content. Messages that look like phishing or malware are rejected with `554 5.7.1` and use no credit.
* The relay is for outgoing mail only. The plugin does not receive mail.

This plugin is not made by, or affiliated with, any other SMTP or email plugin.

== Installation ==

1. Upload the `bulko-smtp` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate it.
3. In your Bulko dashboard, open SMTP Access and copy the SMTP username (it starts with `smtp_`) and the password.
4. In WordPress go to Settings > Bulko SMTP, enter them, tick "Send through Bulko", and save.
5. Set a From email on your verified domain.
6. Use "Send a test email" to check that it works.

To keep credentials out of the database, add these lines to `wp-config.php`. When they are set, the matching fields on the settings page are hidden:

`define( 'BULKO_SMTP_USER', 'smtp_xxxxxxxxxxxxxxxx' );`
`define( 'BULKO_SMTP_PASS', 'your-smtp-password' );`

== Frequently Asked Questions ==

= Do I need a Bulko account? =

Yes. Without SMTP Access from a Bulko account the plugin has nothing to connect to. Pricing: [bulko.io/en/smtp-service](https://bulko.io/en/smtp-service/).

= Is there a free plan? =

No. There is no free SMTP trial. Packages start at USD 5 for 5,000 emails, paid once, and credits do not expire.

= Why does my test email say the sender was refused? =

Bulko sends only from domains you have verified. Verify the domain of your From address (DKIM selector `bk1` and a Return-Path CNAME `bnc`) and use an address on that domain. The "Sending domain" section of the settings page can check whether the records are visible from your server.

= The test fails with a connection timeout. =

Many hosts block outgoing port 587. Choose port 2525 in the settings. If that fails too, ask your host to allow outgoing SMTP connections.

= What does error 535 mean? =

The username or password is wrong. Copy them again from SMTP Access in the Bulko dashboard.

= What does error 554 5.7.1 mean? =

The Bulko content filter rejected the message because it looks like phishing or malware. No credit is used for rejected messages.

= Can I use the Bulko HTTP API to send? =

No. The relay accepts SMTP only, and so does this plugin.

= What does the optional API key do? =

It is used for one thing: when you press "Check remaining credits", the plugin asks `https://bulko.io/api/v1/account/balance` for your balance. Nothing is sent to the API otherwise, and nothing is sent at all if you leave the key empty.

= What data does the log store? =

For each email: the time, recipient addresses, subject, status and, for failures, the error message. It does not store the message body. The data stays in your own database table (`bulko_smtp_log`) and is deleted when you clear the log or uninstall the plugin. You can turn the log off.

= Does it work with other plugins that send mail? =

Yes, as long as they use `wp_mail()`. Plugins that send mail by their own means are not affected.

= What happens to my data when I uninstall? =

The settings, the log table and the plugin's user data are removed.

== Screenshots ==

1. The settings page with connection, sender and log options.
2. A successful test email.
3. A failed test email with a plain-language hint and the collapsed SMTP transcript.
4. The sending domain check showing DKIM and Return-Path results.
5. The email log.

== External services ==

This plugin connects to services run by Bulko (BuildTM LLC).

**Bulko SMTP relay (smtp.bulko.io)**

When the plugin is active and has credentials, every email that WordPress sends is handed to `smtp.bulko.io` over SMTP (port 587, 465 or 2525). This is the main purpose of the plugin. The data sent is the email itself (sender, recipients, subject, body, attachments) and your SMTP username and password for authentication. It is sent each time WordPress sends an email, including when you press "Send test email".

* Terms of service: https://bulko.io/en/terms-of-service/
* Privacy policy: https://bulko.io/en/privacy-policy/

**Bulko API (bulko.io/api/v1), optional**

Only if you enter a Bulko API key and press "Check remaining credits", the plugin sends one GET request to `https://bulko.io/api/v1/account/balance` with your API key as a Bearer token, and shows your email credit balance. Nothing else is sent. If you do not enter a key, the plugin never contacts the API.

* Terms of service: https://bulko.io/en/terms-of-service/
* Privacy policy: https://bulko.io/en/privacy-policy/

The DNS check in the "Sending domain" section uses your server's own DNS resolver (`dns_get_record`). It does not call any external service run by this plugin.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
