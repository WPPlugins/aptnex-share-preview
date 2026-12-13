=== Aptnex Share Preview ===
Contributors: aptnex
Tags: preview, draft, sharing, expiry, editorial
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Share unpublished posts, pages and public custom post types with expiring, revocable preview links.

== Description ==

Aptnex Share Preview lets authorized editors share the latest saved version of unpublished content with reviewers who do not have a WordPress account.

* Block Editor and Classic Editor controls.
* Posts, pages and public, viewable custom post types with their own permissions.
* Site-wide default expiry and per-link duration or exact site-time deadline.
* Durations from one minute to 90 days; no permanent links.
* One active link per item, explicit regeneration and immediate origin revocation.
* Tools > Preview Links dashboard with permission-aware status filters.
* Settings > Share Preview for expiry defaults and allowed content types.
* Random tokens stored only as hashes; preview responses request no caching or indexing.

Changing the default expiry affects new links only. Regenerating invalidates the old link. Publishing, making content private or trashing it revokes sharing; changing it back to a draft does not restore the old link. Deactivating and reactivating the plugin invalidates existing links.

= Source code and build tools =

Complete human-readable PHP, JavaScript and CSS source is included in this plugin. No frontend compilation, bundling or minification is used. README.md documents the included deterministic Python packaging script. Optional development-only code-quality tools are not needed to build or run this plugin and are excluded from the distribution. No private repository access or build step is needed to use or modify the runtime source.

= Important sharing limits =

Anyone possessing the link can read the preview until it expires or is revoked. Forwarding, saved copies and already authorized requests cannot be recalled. The preview shows saved content, not unsaved editor changes. Uploaded media is not made private.

The URL is shown once after creation. Copy it before leaving the screen. After reloading, regenerate to obtain a new URL; previously shared links will stop working.

JavaScript, first-party cookies and HTTPS are required in every environment. Share credentials use a URL fragment and are exchanged by a same-origin POST for a Secure, HttpOnly, host-only viewer cookie. The isolated entry page removes the fragment before loading the rendered content. Ordinary HTTP request URLs no longer contain the credential. Configure page caches and CDNs to bypass aptnex_share entry URLs, aptnex_view content URLs and the preview session exchange endpoint. PHP headers cannot prevent a response already served by a cache. Never log preview exchange request bodies or viewer Cookie/Set-Cookie values in server, CDN, WAF or diagnostic tools. A fragment may still be visible to browser extensions or link-handling applications before the entry page removes it. The entry page loads no theme or third-party scripts. Scripts on the rendered preview can still read its displayed content; HttpOnly cookies do not isolate content from scripts executing on that page.

Single-site installations only. Attachments, internal/nonpublic types, revisions, auto-drafts and custom post statuses are unsupported. Public Post Preview links are not imported. Page-builder-specific preview endpoints require separate compatibility testing.

= Permissions =

Managing a preview requires permission to edit the item and the content type's publish capability. Authors can share their own posts; contributors and subscribers cannot. Custom post types use their mapped WordPress capabilities. Only administrators with manage_options can change site settings.

= Privacy and data =

No external service, analytics, tracking, visitor history or outbound email is used. The plugin stores a token hash, content ID, creator user ID, UTC creation/expiry timestamps, version and revocation/activation metadata in its own database table. Current revoked/expired records remain for management until content deletion or plugin uninstall. Deactivation retains settings/metadata but invalidates links. Uninstall deletes the plugin table and options, never posts or media.

== Installation ==

1. Upload the aptnex-share-preview folder to /wp-content/plugins/, or upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate Aptnex Share Preview on a single-site installation.
3. Set the default expiry and allowed content types under Settings > Share Preview.
4. Save a draft, pending or scheduled item and open Share Preview in its editor.
5. Generate and copy the link. Revoke it when the review is complete.

== Frequently Asked Questions ==

= Where are the controls? =

In the Block Editor, expand Share Preview in the document settings. In Classic Editor, use the Share Preview side meta box. Save auto-drafts first and make sure your account has edit and publish permission.

= Can I retrieve a previously generated URL? =

No. Only its hash is stored. Regenerate to get a new link and invalidate the previous one.

= Does changing default expiry affect existing links? =

No. Each link has its own fixed UTC deadline.

= What happens when I remove a content type? =

Its links are revoked. Reenabling the type does not restore them. Selecting no types disables sharing.

= Are preview pages private or password protected? =

The link is a bearer credential. Existing WordPress post passwords are preserved, but this plugin does not add a separate reviewer password or make uploaded files private.

= Does it work with caching? =

Exclude every aptnex_share and aptnex_view URL, plus the POST session exchange endpoint, from page caching and your CDN. Incorrect cache rules can serve stale previews or cached copies after revocation.

= Browser access and compatibility =
The complete original shared link is required. Each post uses a browser cookie that expires at its preview deadline; regeneration and revocation invalidate it immediately even if the browser retains it. A viewer URL copied from the address bar does not grant access in a different browser. Appended tracking parameters and iframe entry are unsupported. The first-party entry script must be served from the same origin. Applications sharing that hostname must be trusted because server requests include the Path=/ viewer cookie.


== Screenshots ==

1. Choose a custom preview duration directly in the Block Editor.
2. Set an exact preview expiry using the site timezone.
3. Manage retained preview links and filter them by status.
4. Configure the site-wide expiry default and allowed content types.

== Changelog ==

= 0.2.2 =
* Return password-protected preview forms to the authorized viewer, preserving pagination.
* Support both legacy and current WordPress password return fields without exposing credentials.

= 0.2.1 =
* Retry the preview exchange after a same-tab fragment link change.
* Ignore stale exchange navigation and errors when a newer link is opened.

= 0.2.0 =
* Exchange fragment credentials through an isolated first-party entry page and same-origin POST.
* Render using Secure, HttpOnly viewer cookies without credentials in request URLs or pagination links.
* Invalidate existing 0.1.0 links on upgrade; JavaScript, cookies and HTTPS are required.

= 0.1.0 =
* Initial release with editor controls, configurable expiry, a preview dashboard and revocable sharing for posts, pages and public custom post types.

== Upgrade Notice ==

= 0.2.2 =
Fixes the page-not-found redirect after entering a correct post password. Existing 0.2.x preview links retain their current expiry.

= 0.2.1 =
Fixes opening a new shared link in the same tab after an entry failure. Existing 0.2.0 links remain valid.

= 0.2.0 =
Preview transport redesigned. Existing links are invalidated; generate new links. JavaScript, first-party cookies and HTTPS are required.

= 0.1.0 =
Initial release. Development-prototype links are not migrated; generate new links after installation.
