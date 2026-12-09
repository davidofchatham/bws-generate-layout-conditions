=== BWS GP Layout Conditions ===
Contributors: bridgewebsolutions
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds Theme condition types to GB Pro so blocks can be hidden when a corresponding theme element is disabled via Layout or post-level settings.

== Description ==

GeneratePress **Disable Element** settings don't integrate well with Block Elements that replace your theme sections: the settings in a Layout Element don't apply at all, and the post-level metabox uses `display:none` on whole wrappers like `.site-header`, which may hide more than you intend.

This plugin detects the applicable settings from both Layout Elements and posts at render time, and gives you two options for better integration:

* **Conditions** — two GenerateBlocks Pro condition types, **Theme Element Status** and **Theme Sidebar**. Add one to a block inside an Element to hide it when the matching theme element is disabled. *Nothing is hidden automatically;* you configure conditions yourself, per block.
* **`body` classes** — `gp-no-{component}` for each disabled state, allowing for a custom CSS approach.

It also disables GeneratePress's post-level `display:none`, leaving the PHP hook-based disabling in place.

Additional documentation, including the condition/body-class reference table and known limitations, are in the project README on GitHub: https://github.com/davidofchatham/bws-generate-layout-conditions

== Dependencies ==

* **GeneratePress Premium** — required. Plugin will not activate without it.
* **GenerateBlocks Pro** — optional. The `gp_theme_element` / `gp_theme_sidebar` conditions require GB Pro; disabling the post-level `display:none` and adding the `body` classes work without it.

== Installation ==

1. Ensure **GeneratePress Premium** is installed and active — this plugin will not activate without it.
2. Upload the plugin folder to `/wp-content/plugins/`, or install the zip via Plugins → Add New → Upload.
3. Activate the plugin through the Plugins screen.
4. For the conditions, ensure **GenerateBlocks Pro** is active.
5. Add a **Theme Element Status** or **Theme Sidebar** condition to the blocks inside your Block Elements that should hide when the matching theme element is disabled.

== Changelog ==

= Unreleased =
* Fixed: per-post Disable Elements toggles saved while GP Premium's Disable Elements module was on kept taking effect after the module was switched off. GeneratePress ignores them once the module is off, but this plugin still removed the featured image, secondary navigation, and mobile header, and still reported the header, footer, secondary nav, and featured image as disabled to conditions and body classes. These toggles are now ignored whenever the module is off, as GeneratePress does. The content-title toggle is unaffected, because GeneratePress applies that one itself. Layout Element settings are also unaffected.
* Changed: Layout Element disables now come from GeneratePress's own list of the Elements that apply to the page, instead of being worked out a second time by this plugin. Detection therefore follows GeneratePress's language handling and Element filters, and saves up to four database queries per page view. Where WordPress renders outside a normal page load (REST, custom AJAX, or cron), conditions now treat Layout Element disables as not set.

= 0.3.0 =
* Changed: **Featured Image Active** now reports one thing — whether you have switched the featured image off for that post with the per-post Disable Elements checkbox. It no longer reads a Layout Element's featured-image setting, the Customizer, or how GeneratePress has wired itself up at render time. If you draw the featured image from a Content Template or a Page Hero, you have to switch GeneratePress' own copy off to avoid a duplicate — and doing that used to make this rule report the image as disabled, which silently hid every block conditioned on it, including the block drawing the image. It no longer does. The rule is also now correct on a stock install: previously it reported "disabled" on every singular page unless you had set the Customizer image position to *Below title*, which is not what GeneratePress ships for either posts or pages.
* Changed: the rule is renamed in the editor to **Featured Image Active (post setting)**, so it is clear which layer it reflects. Saved conditions are unaffected — nothing needs re-selecting.
* **Removed, please check:** the archive behaviour added in 0.2.0. Featured Image Active used to report "disabled" on archives covered by a Layout Element with the featured-image setting on, and `gp-no-featured-image` appeared there. Neither happens now — the rule is always true off singular pages. This is deliberate: that setting is how a relocation is performed, and on an archive it is the only way to perform one, so reading it hid blocks on exactly the pages where you would be least likely to notice. If you have CSS keyed on `gp-no-featured-image` on archive pages, or a block conditioned on this rule there, audit it before upgrading.
* Added: a second featured-image rule, **Featured Image Slot Active (theme)**, answering the question the one above deliberately does not: does GeneratePress still have its own featured image wired up for this page? It is false when a Page Hero has taken the image over, when a Layout Element has switched it off, and on every non-singular page. One case it does *not* catch, and it is worth knowing before you build on it: a **Content Template** has no featured-image setting of its own, so it replaces the part of the page the image would have been drawn into without switching the image off. With the image position set to *Below title* or *Inside content* the result is that nothing renders while this rule still reports the slot active — so a block using *is not* to supply a fallback banner will not appear. Switching the image off in a Layout Element covering those pages fixes it, and is what a relocation normally does in any case. On sites running GP Premium's Blog module it also follows the Customizer's global image toggle; without that module GeneratePress has no such toggle and the rule is coarser, reporting the image slot active on any singular page nothing has explicitly switched off. Use it with *is not* to stop a block of your own duplicating GeneratePress' image, or to draw a fallback banner where nothing native is being drawn. Like every other rule it reports configuration, not pixels — on a post with no thumbnail it is still true, so a fallback image is not conditioned away. It adds no `body` class.
* Note: the two featured-image rules are nested. Switching the image off with the per-post checkbox also removes GeneratePress' own image callbacks, so the slot rule is false there too — "post setting off, slot active" cannot occur. Read the slot rule as "given you have not switched it off yourself, is GeneratePress drawing one?"
* Fixed: the per-post **Disable featured image** toggle did nothing on sites running GP Premium's Blog module. GeneratePress can render the featured image through either of two code paths, and the Blog module switches which one is used; 0.2.1 removed only the other one, so with this plugin's CSS override in place the image kept rendering under a toggle that was switched on. Both paths are now removed. If you set that toggle since 0.2.1 and the image stayed put, this is why.
* Added: **Secondary Nav Active** now detects a Layout Element's *Secondary Navigation* disable, not only the per-post toggle — including on archives, matching where GeneratePress applies it. If you have a Layout Element that disables the secondary nav, blocks conditioned on this rule will start hiding on the pages that element covers, and `gp-no-secondary-nav` will start appearing there.
* Changed: **Content Title Active** now reports whether you have *disabled* the page title, rather than whether GeneratePress renders it in its own slot. Building a Page Hero that contains a title no longer counts as disabling the title, so blocks inside that hero can be conditioned on Content Title Active and will render. Previously the "disable title" toggle you need to avoid a duplicate title also silently switched those blocks off. Only the per-post Disable Elements metabox and a Layout Element's content-title setting now turn it off.
* Changed: on archives, Content Title Active describes the heading at the top of the page instead of the titles on the loop cards, and is therefore always true there — no GeneratePress setting disables that heading. A block conditioned on this rule now behaves the same inside one sitewide Page Hero on a post and on a category archive.
* **CSS authors, please check before upgrading:** the `gp-no-content-title` body class follows the same change. On archive pages it currently appears when the loop-card titles are suppressed, and after this release it will not appear there at all. On singular pages it is unchanged except that it no longer appears when a Page Hero merely relocates the title. If any of your CSS keys on `gp-no-content-title`, audit it first.
* Note: there is no longer any condition for "does the theme's own title slot render the title?" — a block *outside* a hero avoiding a duplicate title has no rule to key on. This is a deliberate trade: the previous behaviour failed by hiding blocks with nothing on screen to explain why, while this one fails, at worst, by showing a duplicate you can see.

= 0.2.1 =
* Fixed: the post-level `display:none` was never actually being disabled. GP Premium defines the function this plugin overrides earlier in the load process, so the override never took effect on any request and GeneratePress kept hiding wrappers with CSS. The override now loads early enough to win. As part of this, three per-post Disable Elements toggles (Featured Image, Secondary Navigation, and the mobile header bar under Primary Navigation) are now properly removed from the page rather than merely hidden with CSS, so they keep working once that CSS is gone and the content is genuinely absent rather than just invisible.
* The fix no longer depends on plugin load order. If anything ever loads GP Premium first — a folder rename, a must-use loader, a plugin-order manager — a fallback unhooks the CSS at the point GeneratePress prints it, which has no ordering requirement. The suppression keeps working either way; an admin notice reports when the fallback is the one doing the work.

= 0.2.0 =
* Featured Image disable is now detected on archive and other non-singular pages, matching how Layout Elements disable it there (previously singular-only).
* Internal: single canonical signal table drives conditions, body classes, and detection; environment seam under the detector with a PHPUnit test suite. No change to condition names, rules, or body-class names.

= 0.1.0 =
* Initial release.
