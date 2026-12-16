=== EveryChan Chat Widget ===
Tags: chat widget, customer support
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect your EveryChan workspace and display its chat widget on your WordPress website.

== Description ==

EveryChan Chat Widget lets visitors chat with your team on public WordPress pages.

Sign into EveryChan, choose a workspace and optionally a team, then return to WordPress and explicitly enable the widget. No account password, API key, or persistent access token is stored in WordPress. An EveryChan account and administrator access to a workspace are required. EveryChan is an external service and may require a paid subscription.

Manage widget appearance, routing, messages, availability, consent and allowed domains in EveryChan. This plugin supports one workspace and optional team per site, including separate settings for individual WordPress multisite subsites. It does not identify logged-in WordPress users or synchronize WordPress content.

== Installation ==

1. Install and activate EveryChan Chat Widget.
2. Open Settings → EveryChan.
3. Choose the region where your EveryChan account is hosted: United States, European Union or Singapore.
4. Choose Connect EveryChan, sign into an EveryChan administrator account and approve a workspace and optional team for the displayed website.
5. Back in WordPress, review the external-service disclosure, check Enable EveryChan on this site and save.
6. Clear any WordPress page and CDN cache, then open a public page to verify the widget.

Your website and WordPress administration must use HTTPS and share an origin. Subdirectory WordPress installations are supported. Remove previous manual EveryChan snippets to avoid conflicting configuration. Network administrators configure each multisite subsite separately.

== External service and privacy ==

This plugin connects to EveryChan, a hosted customer support service that provides the chat widget. Activation alone does not contact EveryChan.

When an administrator chooses Connect EveryChan, WordPress sends the website URL, callback URL and temporary security values to the selected regional EveryChan service. The administrator signs in on EveryChan's website. A one-time exchange returns the selected workspace and team identifiers and names to WordPress. The temporary setup expires within ten minutes; approved codes expire within five minutes and can be exchanged only once.

When the administrator explicitly enables the widget, visitors' browsers load EveryChan's hosted widget script. The existing widget communicates with EveryChan to provide chat, visitor presence and configured proactive messages. This can transmit visitor IP/network information, page URLs and titles, referrer, page activity, browser/device information, chat messages and information visitors submit. Widget functionality can use browser storage. Disabling or disconnecting stops future plugin script output; cached pages and already open tabs must also be refreshed or purged.

Production service origins:

* United States: https://app.everychan.com and https://everychan.com
* European Union: https://app.eu.everychan.com and https://eu.everychan.com
* Singapore: https://app.sg.everychan.com and https://sg.everychan.com

The widget's existing consent behavior is configured in EveryChan. This plugin does not automatically integrate with WordPress consent managers or guarantee that all service requests wait for visitor consent. Site administrators are responsible for configuring appropriate disclosures and consent for their website.

* Service: https://everychan.com
* Terms: https://everychan.com/terms
* Privacy policy: https://everychan.com/privacy

The plugin has no separate telemetry or custom updater.

== Frequently Asked Questions ==

= Where do I customize the widget? =

In EveryChan's Chat Widget settings. The plugin installs the existing hosted widget; it does not duplicate its configuration controls.

= Why is the widget still off after connecting? =

Connecting only saves the public configuration. Enable EveryChan on this site and save to begin loading the widget.

= The setup link expired. What should I do? =

Start a new connection from Settings → EveryChan. Select the same region as your EveryChan account. Failed or cancelled connections preserve your existing settings.

= Why is the widget missing? =

Check that it is enabled in WordPress and active in EveryChan, and that your site's URL is permitted by existing widget domain and security rules. Clear caches, remove old manual snippets, and check whether a browser extension, content security policy or script optimization plugin is blocking the widget.

= What happens when I disconnect or uninstall? =

Disconnect removes this site's saved widget configuration. Deactivation retains configuration but stops script output. Uninstall deletes plugin options and pending setup state for each subsite. Conversations and your EveryChan account are not deleted. Public widget IDs cannot be remotely revoked by disconnecting; use EveryChan domain restrictions to control where a copied configuration runs.

== Screenshots ==

1. WordPress settings after connecting, before explicitly enabling the widget. Names are illustrative.
2. Select a workspace and optional team in EveryChan, with the destination website and account visible. Names are illustrative.

== Changelog ==

= 1.0.0 =
* Initial release: secure one-time setup, regional workspace/team selection and explicit sitewide widget activation.
