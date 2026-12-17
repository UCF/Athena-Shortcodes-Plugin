=== Athena Shortcodes Plugin ===
Contributors: ucfwebcom
Tags: athena-framework, shortcodes
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 1.0.0-alpha.1
Requires PHP: 7.4
License: GPLv3 or later
License URI: http://www.gnu.org/copyleft/gpl-3.0.html

Provides shortcodes that support the use of the [Athena Framework](https://github.com/UCF/Athena-Framework).


== Description ==

Provides shortcodes that support the use of the [Athena Framework](https://github.com/UCF/Athena-Framework).


== Documentation ==

Head over to the [Athena Shortcodes Plugin wiki](https://github.com/UCF/Athena-Shortcodes-Plugin/wiki) for more detailed information about this plugin, including available shortcodes.


== Installation ==

= Manual Installation =
1. Upload the plugin files (unzipped) to the `/wp-content/plugins` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the "Plugins" screen in WordPress

= WP CLI Installation =
1. `$ wp plugin install --activate https://github.com/UCF/Athena-Shortcodes-Plugin/archive/master.zip`.  See [WP-CLI Docs](http://wp-cli.org/commands/plugin/install/) for more command options.


== Upgrading to Athena v2 ==

Version 1.0.0 supports both Athena v1 (Bootstrap 4) and Athena v2 (Bootstrap 5). Installing it changes nothing on its own: a site stays on v1 until it is migrated.

**Run `wp athena-sc migrate run` when the site moves to Athena v2, not later.** The migration assumes everything in the site's content was written for v1. Some classes mean different things in the two versions — `bg-secondary` is white in v1 and black in v2 — so the command rewrites `bg-secondary` to `bg-white`. Content written for v2 after the switch would be turned white too. That is why a second run is refused unless `--force` is given.

= The framework option =

Settings > Athena Shortcodes > Athena Framework version tells the plugin which version the theme runs. It defaults to Athena v1. The plugin uses it to choose the markup its shortcodes output (`data-bs-` attributes on v2), the editor stylesheet, the image alignment classes and the classes offered in the TinyMCE Formats menu.

Don't change it by hand. `migrate run` sets it to v2 when it finishes, and `migrate revert` sets it back to v1. If the option and the content disagree, the settings page shows a warning.

= Upgrade steps =

The migration commands need WordPress 6.2 or later, for its HTML Tag Processor. On a multisite network, run each command per site with `--url`. The audit can also cover every site at once with `--network`.

1. Back up the database.
2. Audit the site: `wp athena-sc migrate audit`. Add `--format=csv` for one row per finding. Nothing is changed.
3. Preview the changes: `wp athena-sc migrate run` prints every line it would rewrite, old above new, and writes nothing.
4. Migrate: `wp athena-sc migrate run --yes`. This rewrites the content and sets the site to Athena v2.
5. Review what the audit reported as `manual`, `brand` and `review`. The command doesn't change these; a person needs to.
6. Check rendered content: `wp athena-sc migrate audit --render` runs each post's content through `the_content` with the framework set to v2, and reports v1 markup that shortcodes and content filters add rather than stored content. It doesn't render theme templates, so headers, footers and sidebars have to be checked in a browser.

The command only changes class names and `data-` attribute values in post content, post and term meta (including ACF fields), nav menu item classes, term descriptions, widgets, ACF options pages and theme mods. Text, scripts and iframes are copied through as they are, and modified dates are left alone.

= What the migration can't fix =

Some v1 markup has no one-for-one v2 replacement, and some lives where the command can't safely edit it:

* **Responsive visibility classes** (`hidden-*-down`) have no single v2 class. Each needs `d-none` paired with a `d-{breakpoint}-*` display class.
* **Grid ordering** (`push-*`, `pull-*`) needs to be rebuilt with `order-*` and `offset-*`.
* **Card decks and card columns** (`card-deck`, `card-columns`) need to be rebuilt with grid columns or `row-cols-*`.
* **Stored CSS and JavaScript** can reference v1 classes. The audit lists Additional CSS and Page Assets files for review; scripts inside post content aren't checked.
* **Markup generated when a page renders** isn't stored in the database, so the command never sees it. `audit --render` reports what shortcodes and content filters add to post content. Markup from theme templates and other plugins outside the content area isn't checked by either command.

Because of these, **keep the theme's Athena v1 compatibility layer on after migrating** (Customizer > Athena Framework > Load the Athena v1 compatibility layer). It keeps v1 markup working on v2. Turn it off only once `audit --render` comes back clean and the manual findings have been fixed — and even then, check the site, since a clean audit is necessary but not sufficient.

= Reverting =

`wp athena-sc migrate revert` restores what `run` changed and sets the site back to Athena v1. Like `run`, it only lists what it would do until `--yes` is given.

A record is restored only if it still holds what `run` wrote. Records edited since the migration are listed and left alone, and their originals are kept. `revert --force` restores those too, discarding the edits.

If any records are skipped, the site is set back to v1 while those records still hold v2 markup, and the site stays marked as migrated. The settings page warns about this until it is resolved, either by running `revert --force --yes`, which restores those records and discards their edits, or by switching the framework option back to Athena v2 to keep the site migrated.


== Changelog ==

= 1.0.0-alpha.1 =
Adds support for Athena v2 (Bootstrap 5). Sites stay on Athena v1 until they are migrated; see "Upgrading to Athena v2" above.

Enhancements:
* Added an Athena Framework version setting, defaulting to v1. On v2 sites, shortcodes output v2 class names and `data-bs-*` attributes, and responsive embeds, captions and image alignment use v2 classes.
* Added an editor stylesheet for Athena v2 sites, and v2 classes in the TinyMCE Formats menu on those sites.
* Added `wp athena-sc migrate audit`, which reports v1 markup in a site's content, and `wp athena-sc migrate run` and `wp athena-sc migrate revert`, which rewrite it to v2 and restore it. Retired brand classes are rewritten to their brand-conforming v2 equivalents.
* Raised the minimum WordPress version to 6.2.
* Modernized the Sass tooling and replaced sass-lint.

Bug Fixes:
* Fixed a crash in `[nav-item]`'s lookahead on libxml 2.15.

= 0.7.12 =
Bug Fix:
* Updated the logic to see if there is more than 0 child nodes, then grab the first to see if it has a "data-toggle" attribute.

= 0.7.11 =
Bug Fix:
* Version bumped

= 0.7.10 =
Bug Fix:
* Text domain bug in WordPress 6.7 and above [issue #107] by @Ramin-Farhadi in https://github.com/UCF/Athena-Shortcodes-Plugin/pull/108

= 0.7.9 =
Bug Fix:
* Removed debugging message

= 0.7.8 =
Bug Fix:
* Added a setting that allows for ACF WYSIWYG content to be run through the default ACF the_content filter instead of rerouting to the built-in WordPress the_content filter.

= 0.7.7 =
Bug Fix:
* Bumped version so readme and plugin file versions match.

= 0.7.6 =
Enhancements:
* Added composer file.

= 0.7.5 =
Bug Fixes:
* Adds options for the collapse and collapse-toggle shortcodes to allow for proper role attributes to be applied.

= 0.7.4 =
Bug fixes:
* Unset absolute positioning on `.stretched-link` pseudo-element in WYSIWYG editor stylesheet to allow usage of this class on links contained within shortcode-generated containing blocks.

= 0.7.3 =
Bug fixes:
* Fixed bug with TinyMCE stylesheet cache busting

= 0.7.2 =
Enhancements:
* Upgraded packages, including the Athena Framework, to latest versions
* Updated usage of slash division in athena-editor-styles.scss

= 0.7.1 =
Enhancements:
* Updated role attribute on [nav-item]s to `role="presentation"` when the surrounding nav represents a dynamic tabbed interface
* Added `aria-label` to [nav] shortcode output when semantic `<nav>` element is in use
* Upgraded packages

= 0.7.0 =
Bug Fixes:
* Removed custom logic that inserted Athena float/alignment classes on `<img>` tags inserted via the Media Library in favor of using vanilla WordPress alignment classes (`alignleft`, `aligncenter`, `alignright`, `alignnone`).  This update ensures that alignment changes made after the image is inserted in the post content are consistent with what's displayed on the site frontend, and fixes buggy behavior when using image/text alignment buttons in TinyMCE.

  In order to support this change, this update also adds custom styles to TinyMCE's stylesheet and inline styles on the frontend to ensure **vanilla WP alignment classes take precedence over Athena alignment classes when both are present on an element**.

  **We recommend testing this update in a QA environment before upgrading in production to ensure alignment of existing images still works as expected.**  You may need to force-update alignment of some images after upgrading to this version.

= 0.6.0 =
Enhancements:
* Added style formats for font-size, line-height utils added in Athena Framework v1.1.0
* Upgraded packages, including Athena Framework, to latest versions

Bug Fixes:
* Updated logic for the `[nav]` and `[nav-link]` shortcodes to apply `aria-orientation` and `aria-selected` attributes as needed, respectively

= 0.5.3 =
Enhancements:
* Added plugin option that turns off the plugin's ability to strip `width`/`height` attributes from `<img>` elems (enabled by default for backward compatibility)
* Added absolute file includes in main plugin file
* Upgraded packages

Bug Fixes:
* Fixed issue with default plugin options not applying correctly
* Added fix for images within `<figure>` elems in IE11
* Fixed notices with PHP 7.4+

= 0.5.2 =
Documentation:
* Updated the contributing doc to reflect the switch from slack to teams.

= 0.5.1 =
Enhancements:
* Upgraded packages, including Athena Framework, to latest versions

= 0.5.0 =
Enhancements:
* Added the ability to let TinyMCE automatically add opt-in content classes (`.table` on `<table>`s, `.blockquote` on `<blockquote>`s.  By default this is enabled, but it can be disabled via plugin settings in case of third-party component conflicts.
* Updated the "Formats" dropdown in the WYSIWYG editor to exclude `.table` and `.blockquote` classes when automatic opt-in class insertion is enabled.
* Added a new `labelledby` shortcode attribute for `[tab-pane]`.
* Upgraded packages

Bug fixes:
* Fixed non-functional `option_{$option->option_name}` filters.  Plugin options are now properly formatted when returned via `get_option()`.
* Replaced `break` with `continue` in `ATHENA_SC_TinyMCE_Config::get_format_options()` to allow null format options to be passed in without breaking all other format options.

= 0.4.2 =
Enhancements:
* Add Github URI

= 0.4.1 =
Enhancements:
* Removed usage of `create_function()` in the plugin to support newer versions of PHP.
* Added a minimum PHP requirement for the plugin.

= 0.4.0 =
Enhancements:
* Adds a new settings page for the plugin, which allows users to adjust the plugin's TinyMCE + image formatting option, as well as a new option for enabling responsive wrappers around oEmbeds and videos.

  Responsive embeds are disabled by default to avoid conflicts with sites that already have `.embed-responsive` wrapper divs added around their embeds manually.  Site administrators should enable this setting on new sites, or audit and update any existing posts/pages to ensure embeds won't be double-wrapped after enabling this setting.

= 0.3.4 =
Enhancements:
* Added cache-busting for the WYSIWYG editor stylesheet
* Upgraded packages

= 0.3.3 =
Enhancements:
* Upgraded packages, linter configs, and gulpfile; added Github issue/PR templates and CONTRIBUTING file to the repo

Bug fixes:
* Removed alignment classes from `.figure-img` images (images with captions, within `<figure>`s); fixes various vertical spacing and float clearing issues when left- or right-alignment is set on the `<figure>`.
* Fixed incorrect class name `font-weight-italic` in WYSIWYG Formats dropdown > Font Weight/Style (now `font-italic`)

= 0.3.2 =
Enhancements:
* Added ID attribute support to container, row and col shortcodes.
* Added WYSIWYG format option support for mark and small classes.
* Renames the `[block-link]` shortcode to `[link]` for clarity, since this shortcode doesn't technically generate a block-level link. To maintain backward compatibility, the alias block-link has been added, so either shortcode name can be used interchangeably.

Bug fixes:
* Setting the `element_type` to "button" on the shortcode now generates a button element instead of an `<a>` tag.

= 0.3.1 =
Bug fixes:
* Added missing `max-width` styling on `<figure>` element markup modified by this plugin, which prevents figure caption text from spanning a width greater than the image's width.

= 0.3.0 =
Enhancements:
* Added shortcodes for alerts: `[alert]`, `[alert-heading]` and `[alert-link]`.
* Updated npm packages list.
* Upgraded admin css to latest verion of Athena Framework.

= 0.2.0 =
Enhancements:
* Added `[media-background-container]` and `[media-background]` shortcodes. `<img>` and `<video>` media backgrounds are currently supported.
* Added `[block-link]` shortcode for easier inclusion of generic block-level links in WordPress content.
* Added `[icon]` shortcode for easier inclusion of font icons. The shortcode is library-agnostic/relevant classes for FontAwesome, etc will need to be added to the `class` attribute wherever this shortcode is used.
* Added WP Shortcode Interface group name support for existing shortcodes.
* Upgraded admin css to latest version of Athena Framework.

= 0.1.0 =
* Initial release


== Upgrade Notice ==

= 1.0.0-alpha.1 =
Adds Athena v2 support. Existing sites stay on Athena v1 and should see no change. When a site moves to Athena v2, **run `wp athena-sc migrate run` at the same time, not later** — see "Upgrading to Athena v2" for the steps.

= 0.7.0 =
This version includes style updates on the frontend and backend to ensure vanilla WordPress alignment classes (`alignleft`, `aligncenter`, `alignright`, `alignnone`) take precedence over Athena alignment classes when both are present on an element.

**We recommend testing this update in a QA environment before upgrading in production to ensure alignment of existing images still works as expected.**  You may need to force-update alignment of some images after upgrading to this version.


== Development ==

Note that compiled, minified css files are included within the repo.  Changes to these files should be tracked via git (so that users installing the plugin using traditional installation methods will have a working plugin out-of-the-box.)

[Enabling debug mode](https://codex.wordpress.org/Debugging_in_WordPress) in your `wp-config.php` file is recommended during development to help catch warnings and bugs.

= Requirements =
* node 22 or later
* gulp-cli

= Instructions =
1. Clone the Athena-Shortcodes-Plugin repo into your local development environment, within your WordPress installation's `plugins/` directory: `git clone https://github.com/UCF/Athena-Shortcodes-Plugin.git`
2. `cd` into the new Athena-Shortcodes-Plugin directory, and run `npm install` to install required packages for development into `node_modules/` within the repo
3. Optional: If you'd like to enable [BrowserSync](https://browsersync.io) for local development, or make other changes to this project's default gulp configuration, copy `gulp-config.template.json`, make any desired changes, and save as `gulp-config.json`.

    To enable BrowserSync, set `sync` to `true` and assign `syncTarget` the base URL of a site on your local WordPress instance that will use this plugin, such as `http://localhost/wordpress/my-site/`.  Your `syncTarget` value will vary depending on your local host setup.

    The full list of modifiable config values can be viewed in `gulpfile.js` (see `config` variable).
3. Run `gulp default` to process front-end assets.
4. If you haven't already done so, create a new WordPress site on your development environment to test this plugin against.
5. Activate this plugin on your development WordPress site.
6. Run `gulp watch` to continuously watch changes to scss files.  If you enabled BrowserSync in `gulp-config.json`, it will also reload your browser when plugin files change.

= Other Notes =
* This plugin's README.md file is automatically generated. Please only make modifications to the README.txt file, and make sure the `gulp readme` command has been run before committing README changes.  See the [contributing guidelines](https://github.com/UCF/Athena-Shortcodes-Plugin/blob/master/CONTRIBUTING.md) for more information.


== Contributing ==

Want to submit a bug report or feature request?  Check out our [contributing guidelines](https://github.com/UCF/Athena-Shortcodes-Plugin/blob/master/CONTRIBUTING.md) for more information.  We'd love to hear from you!
