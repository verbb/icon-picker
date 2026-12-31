# Changelog

## Unreleased

### Fixed
- Fixed waiting icon cache jobs stopping the rest of Craft’s queue while Icon Picker is disabled. Those jobs now fail instead, and can be retried from the queue manager once Icon Picker is enabled again.
- Fixed an error when reinstalling Icon Picker from the control panel in dev mode, if the icons folder had changed since it was uninstalled.
- Fixed code that’s deprecated in PHP 8.4 and later.

## 3.4.1 - 2026-12-28

### Changed
- Updated Plugin Kit to 2.6.2 and the frontend build toolchain to Vite 8.4.6.

## 3.4.0 - 2026-12-24

### Changed
- `craft.iconPicker.spritesheet()` now reads sprite sheets on the site’s own host from the web root, rather than requesting them from **Icons URL**. Sheets on another host, such as a CDN, are still requested.

### Fixed
- Fixed SVG Sprite and Feather icons in Redactor tables being lost when an entry was opened and saved again.
- Fixed Redactor removing icons from headings when pressing Backspace or Delete, or when changing a paragraph with an icon to a heading.
- Fixed SVG Sprite and Feather icons in Redactor fields showing XML text beside them after an entry was autosaved, saved on another site or duplicated. Resave affected entries to remove text that’s already there.
- Fixed text typed beside an icon in Redactor fields being added inside the icon.
- Fixed icons from CSS icon sets, such as Bootstrap Icons, being removed from a list item or paragraph with no text when pressing Enter or adding a table in Redactor.
- Fixed not being able to link an icon on its own in Redactor fields.
- Fixed not being able to delete or type over text that includes an SVG icon in Redactor fields.
- Fixed Web Font icons and icons from CSS icon sets, such as Bootstrap Icons, not being shown in Redactor fields when an entry was reopened. Web Font icons added before 3.1.0 still aren’t shown.
- Fixed SVG icons in Redactor content being shown very large in entry revisions.
- Fixed the picker showing no icons at all when one of a field’s icon sets, such as a Font Awesome Kit, couldn’t be loaded.
- Fixed element indexes and entry pages failing when a saved icon’s custom icon set couldn’t be loaded.
- Fixed SVG Sprite icons not showing in Matrix cards, relation field chips and cards, revisions and read-only entries.
- Fixed SVG Sprite and Feather icons showing a blank preview in the control panel after upgrading, when their icon set’s handle was changed in Icon Picker 3.0.
- Fixed saved icons being blank in the field when a custom icon set sets `cssAttribute` in `fetchIcons()` and returns `false` from `hasIconDisplayValues()`.
- Fixed css.gg icons being squashed in the field, cards, element indexes and read-only fields.
- Fixed entries with many saved sprite, font or CSS icons sending a separate request for each one when opened, which held up other requests such as saving a draft.
- Fixed picker searches starting at the end of the results after scrolling.
- Fixed the picker showing an empty grid in Safari when using the arrow keys after reopening it.
- Fixed the arrow keys no longer working in the picker after scrolling with Page Down or the mouse wheel.
- Fixed the left and right arrow keys being reversed in the picker for right-to-left languages.
- Fixed searching for an icon by name returning no matches when the name has a number next to a letter, such as “signal 5g” for `signal-5g`.
- Fixed accented letters being replaced with plain ones in the icon names shown in the picker, such as “Ano” for `año`.
- Fixed icon sets that were disabled before Icon Picker 3.1.0 showing as enabled.
- Fixed new icon sets being enabled when they were switched off and had to be saved again because of an error.
- Fixed saving a disabled icon set whose class is missing enabling it.
- Fixed Ionicons outline icons showing as solid shapes, and some icons such as `menu` and `add` not showing at all. Saved icons are corrected without resaving. Sets with **Package version** set to 4.x need version 5 or later.
- Fixed Web Font icon sets leaving out icons with code points above U+FFFF, such as all of those in the Material Design Icons font.
- Fixed Feather icon sets missing 50 icons, such as `check`, `download` and `arrow-left`.
- Fixed Ionicons (Legacy) icon sets listing 21 icons that showed as blank. Thirteen now show, including `toggle` and the radio buttons, and eight logos that aren’t in the icon font are no longer listed.
- Fixed Web Font and SVG Sprite icon sets having no icons when their file name contains square brackets, such as a variable font’s `[FILL,GRAD,opsz,wght]`.
- Fixed a metadata JSON file with a syntax error or a byte order mark breaking the icon picker and element indexes for every icon set in a field.
- Fixed a subfolder whose name isn’t valid UTF-8 in an SVG Folder icon set breaking the icon picker and element indexes for every icon set in a field.
- Fixed the picker showing an icon set’s old icons when the set was changed while other queue jobs were running.
- Fixed icon sets loaded from an **Icons Filesystem** showing no icons until caches were cleared or expired, when the filesystem couldn’t be read as their icons were loaded.
- Fixed the picker showing an icon set’s old icons after switching **Icons Filesystem** or **Filesystem Subpath** back, when the set was edited in between.
- Fixed icon, font and sprite sheet URLs including the site’s subfolder twice when **Icons Filesystem** uses a filesystem with a root-relative **Base URL**.
- Fixed Web Font icon sets loaded from an icons filesystem failing in dev mode when **Icons Path** was blank or couldn’t be created.
- Fixed the control panel failing to load in dev mode when **Icons Path** pointed to a folder that couldn’t be created.
- Fixed icon set edit pages failing to load when the **Icons Path** folder didn’t exist.
- Fixed Feed Me updating every element with a mapped Icon Picker field on each run, even when nothing had changed.
- Fixed Feed Me clearing an Icon Picker field when **Set Empty Values** is on and a feed item doesn’t include the icon.
- Fixed renaming or deleting an icon set failing with a memory error on sites with a lot of content.
- Fixed a missing sprite sheet making every page that loads it request the site itself, which could use up every PHP worker when the 404 page loads the same sheet.

## 3.3.0 - 2026-12-19

### Added
- Added `IconSet::hasIconDisplayValues()`, so a custom icon set can skip loading all its icons to show a saved one.

### Fixed
- Fixed an icon chosen in a Hyper link or Vizy block reverting when links or blocks were moved, or a Hyper link’s type was switched, before saving.
- Fixed the picker showing “Request failed.” and hiding every icon when one icon set’s stylesheet, script or sprite sheet couldn’t load. It now shows the other sets’ icons and names the set that failed.
- Fixed SVG Sprite and Feather icons selected in Craft 4 or Icon Picker 3.0.0 showing a blank preview in the control panel.
- Fixed rebuilding project config while a custom icon set’s class was unavailable replacing its type and settings.
- Fixed saving an Icon Picker field removing any of its icon sets that were disabled at the time.
- Fixed saving an SVG Folder, SVG Sprite or Web Font icon set switching to another folder or file when its own couldn’t be found.
- Fixed saving a Font Awesome Kit icon set removing its kits when the kit list couldn’t be loaded.
- Fixed element indexes and entry pages failing on older Craft 5 releases when an Icon Picker SVG icon could no longer be found.
- Fixed the control panel failing to load in dev mode with `enableCache` off when a Font Awesome Kit icon set couldn’t be loaded.
- Fixed icon catalogs regenerated from the command line, or changed through project config applied from the command line, not refreshing the icons shown in the control panel.
- Fixed local SVG icons inserted into Redactor fields moving out of their paragraph after reopening and saving the field.
- Fixed pressing Escape to close the picker in the Redactor Icon Picker modal also closing the modal.
- Fixed icon, font and sprite sheet URLs pointing at the wrong place when **Icons URL** is a relative URL.
- Fixed SVG, Web Font and SVG Sprite icons not loading when their file name contains `#` or `?`.
- Fixed SVG icons with consecutive dots in their file or folder name, such as `more...svg`, being cleared when an entry was saved.
- Fixed searching for an icon by its displayed name returning no matches when its file name has a separator, such as `arrow-left.svg`.
- Fixed element index and read-only previews ignoring a custom icon set’s `cssAttribute`.
- Fixed element indexes reading the icon catalog again for every row that shows an Icon Picker field.
- Fixed control panel pages loading every icon in large CSS icon sets, such as Material Design Icons, to show a saved icon.
- Fixed outputting an icon from a large remote SVG icon set, such as Tabler or Lucide, loading the whole icon set on every request.

### Removed
- Removed the **Package version** setting from css.gg icon sets, which had no effect.

## 3.2.0 - 2026-12-11

### Added
- Added the **Icons Filesystem** and **Filesystem Subpath** settings (`iconSetsFs` and `iconSetsSubpath`), to load SVG Folder, SVG Sprite and Web Font icon sets from a Craft filesystem, such as Amazon S3 or DigitalOcean Spaces. ([#65](https://github.com/verbb/icon-picker/issues/65))

## 3.1.11 - 2026-11-30

### Changed
- `craft.iconPicker.spritesheet()` now reads sprite sheets from disk when they're in the icon sets folder or elsewhere in the web root. Other sheets are still fetched from the Icon Sets URL, as long as that's an absolute URL that doesn't rely on an automatically detected `@web` alias. If a sheet that isn't a file on disk stops loading, set `@web` in your config or use a full URL for Icon Sets URL.

### Fixed
- Fixed a high-severity object injection vulnerability.
- Fixed a high-severity server-side request forgery vulnerability. ([GHSA-mj37-58v4-qp4h](https://github.com/verbb/icon-picker/security/advisories/GHSA-mj37-58v4-qp4h))
- Fixed a moderate-severity server-side request forgery vulnerability.
- Fixed SVG icons in folders symlinked into the icon sets folder not displaying.

## 3.1.10 - 2026-11-29

### Changed
- Run focused checks on push and keep the full test suite available manually.
- Update Vite and the selector parser for documentation builds.

## 3.1.9 - 2026-11-24

### Added
- Added an empty state to the Icon Picker field when its icon sets have no icons, which links admins to Icon Sets, in place of “No icons match your query.”
- Added an empty state to the Icon Sets settings page.

### Fixed
- Fixed the field settings warning “You must create at least one icon set to proceed.” not being translatable.

## 3.1.8 - 2026-11-05

### Removed
- Remove npm audit from the test workflow.

## 3.1.7 - 2026-11-01

### Fixed
- Fixed an error when running the troubleshooting utility with no icon sets selected.

## 3.1.6 - 2026-10-22

### Changed
- Updated Markdown-it to 14.3.3 and the frontend build toolchain to Vite 8.3.4.

## 3.1.5 - 2026-10-17

### Fixed
- Fixed the missing icon source service.

## 3.1.4 - 2026-10-15

### Fixed
- Fixed a low-severity cross-site scripting vulnerability.

## 3.1.3 - 2026-10-08

### Added
- Add Small, Default, and Large icon sizes and Hidden, Tooltip, and Below Icon label modes to field settings.
- Show headings between enabled icon sets, with optional subfolder headings for SVG Folder sets. ([#124](https://github.com/verbb/icon-picker/pull/124))

### Changed
- Require Verbb Base 3.0.20 or later so shared control-panel layouts use the current asset bundle namespace. ([verbb-base#3](https://github.com/verbb/verbb-base/issues/3))

### Fixed
- Allow Icon Picker fields rendered inside unsaved or nested elements, including Hyper links and Vizy Blocks, to load their configured icons without weakening saved-element permission checks. ([#121](https://github.com/verbb/icon-picker/issues/121))
- Prevent virtualized icon grids inside clipped containers, such as Hyper link cards, from rendering only part of the visible panel.
- Remove the extra vertical gap above Icon Picker field controls in Craft 5.

## 3.1.2 - 2026-10-05

### Fixed
- Avoid Verbb Base deprecation warnings by using its current control-panel asset bundle namespace. ([verbb-base#3](https://github.com/verbb/verbb-base/issues/3))

## 3.1.1 - 2026-10-02

### Changed
- Updated the required version of `verbb/base` to 3.0.19.

## 3.1.0 - 2026-09-29

### Added
- Built-in icon sets for Bootstrap Icons, Remix Icon, Material Design Icons, Phosphor, Lucide, Tabler Icons, Heroicons, and Octicons (CDN-backed catalogs — no icon files bundled in the plugin).
- **Ionicons** icon set (SVG from `ionicons@8`, outline / default / sharp variants). Legacy web-font set renamed **Ionicons (Legacy)**.
- Optional **Package version** field on remote CSS/SVG icon sets (`cdnVersion`).
- Add field setting for optional input placeholder text when no icon is selected.
- Icon grid supports arrow-key navigation (Left/Right, Up/Down by row, Home/End).

### Changed
- Field input rebuilt on [Plugin Kit](https://docs.verbb.io/plugin-kit/web/) (web components).
- SVG icon catalogs and resource requests now use lightweight URLs and metadata instead of embedding full SVG markup, reducing cache and picker payloads while isolating SVG IDs and styles. Existing caches are superseded on next load. ([#101](https://github.com/verbb/icon-picker/issues/101), [#103](https://github.com/verbb/icon-picker/issues/103)).
- Feather Icons no longer depend on remote `feather.min.js` / `feather.replace()`. Icon paths are bundled and cached as inline SVG for the CP. ([#85](https://github.com/verbb/icon-picker/issues/85)).
- Feather Icons renamed to **Feather Icons (Legacy)** with CP notice to prefer Lucide.
- Update the bundled provider catalogs for css.gg **2.1.4**, Bootstrap Icons **1.13.1**, Remix Icon **4.9.1**, Lucide **1.33.0**, Tabler Icons **3.46.0**, and Heroicons **2.2.0**.
- Route plugin settings through the plugin’s authorized settings controller while keeping utility actions restricted to admin POST requests.
- Clarify field setup, remote SVG output, custom Icon Sets, configuration overrides, and Web Font requirements in the documentation.

### Fixed
- Fixed a medium-severity resource exhaustion vulnerability.
- Fixed a low-severity information disclosure vulnerability.
- Fixed a cross-site scripting vulnerability.
- Preserve saved icon selections and previews when icon sets are renamed, disabled, deleted, or restricted to different collections, variants, or weights.
- Refresh icon catalogs, metadata, and resources when caches are regenerated or icon-set paths, URLs, handles, and project configuration change.
- Preserve Font Awesome style and collection selections, and load Kit resources and custom icons in element previews.
- Allow immediate retries after Font Awesome API failures, retain saved Kit previews during discovery outages, and respect the one-hour Kit cache duration.
- Keep SVG sprite collections distinct when symbols share names, and render nested references and gradients in field previews.
- Keep element previews usable when SVG spritesheets are empty or unavailable.
- Restore icon selection and insertion in Redactor fields, including correct handling of cleared selections and public sprite references.
- Import icons through Feed Me when a field uses all enabled icon sets.
- Validate icon-set names and unique handles, preserve their enabled state, fix reordering, and report deletions prevented by event handlers.
- Render mixed CSS icon sets with their own attributes and load each selected collection when multiple icon sets share a font name.
- Include the complete Material Design Icons catalog for the bundled font version.
- Render css.gg icons at the correct size and map the Vercel icon to its legacy stylesheet class.
- Load Material Icons fonts without glyph names and match fallback labels to the correct glyphs across font versions.
- Render custom fonts whose filenames contain spaces or punctuation.
- Render read-only fields without editable picker or Clear controls.
- Allow admins to regenerate caches and run diagnostics when admin changes are disabled.
- Fix false "leave page" warnings on icon set create/edit screens when no changes were made.
- Don’t open the icon pane on programmatic focus (Craft slideout `setFocusWithin` / focus restore). Open on click, Enter/Space/ArrowDown, or typing instead. ([#109](https://github.com/verbb/icon-picker/issues/109)).
- Clarify Web Font support: glyph indexing requires `.ttf` / `.woff` / `.otf` (not `.woff2` alone). Docs and icon-set UI updated; `.woff2` is rejected with a clear error. ([#107](https://github.com/verbb/icon-picker/issues/107)).
- Fix `Icon::count()` return type for `Countable` (`int`).

## 3.0.16 - 2026-09-14

### Fixed
- Fix the icon sets admin table after settings normalization.

## 3.0.15 - 2026-09-13

### Changed
- Normalize plugin settings.

## 3.0.14 - 2026-08-20

### Fixed
- Fix conflicting `phenx/php-font-lib` dependency (again).

## 3.0.13 - 2026-07-15

### Fixed
- Fix conflicting `phenx/php-font-lib` dependency when used alongside plugins that require dompdf v3 (e.g. Formie).

## 3.0.12 - 2026-05-30

### Fixed
- Fix Font Awesome “Brands” family.

## 3.0.11 - 2026-05-14

### Fixed
- Fix a z-index issue with the icon picker overlay.

## 3.0.10 - 2026-04-29

### Added
- Add GraphQL IconInterface.

## 3.0.9 - 2026-04-11

### Added
- Add `recursive` setting for SVG Icon Sets.

### Changed
- Update SVG folder instruction text regarding recursive folders.

## 3.0.8 - 2026-03-15

### Changed
- Refactor Icon Picker field bootstrapping to DOM auto-mount.

## 3.0.7 - 2026-01-13

### Fixed
- Fix Font Awesome Sharp and Sharp Duotone styles for kits.

## 3.0.6 - 2025-08-13

### Fixed
- Fix visual issue for some icons and fill color.

## 3.0.5 - 2025-07-18

### Added
- Add troubleshooting and diagnostics utility.
- Add support for custom Font Awesome icons.

### Changed
- Update English translations.
- Update Material Icons symbols.

### Fixed
- Fix lack of handling for database column type for field.

## 3.0.4 - 2025-05-01

### Fixed
- Fix z-index issue with field, in combination with CKEditor, and the element slide-out editor.

## 3.0.3 - 2025-02-02

### Added
- Add extra error handling for Font Awesome kit icons.

### Fixed
- Fix lack of required field validation.

## 3.0.2 - 2024-10-20

### Fixed
- Fix Font Awesome Brands style.

## 3.0.1 - 2024-09-07

### Added
- Add the ability to use Icon Picker’s icon in element thumnbails and cards.
- Add `iconSetHandle` to each chosen icon, to keep track of which Icon Set an icon belongs to.

### Changed
- Automatic icon cache invalidation now only happens when `devMode` is enabled. To invalidate the cache, use the “Caches” utility and/or console commands.
- Update English translations.

### Fixed
- Fix an error with Feed Me integration.

## 3.0.0 - 2024-05-18

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.

## 2.0.26 - 2026-08-20

### Fixed
- Fix conflicting `phenx/php-font-lib` dependency when used alongside plugins that require dompdf v3.

## 2.0.25 - 2026-05-30

### Fixed
- Fix Font Awesome “Brands” family.

## 2.0.24 - 2026-05-13

### Fixed
- Fix a z-index issue with the icon picker overlay.

## 2.0.23 - 2025-08-12

### Fixed
- Fix visual issue for some icons and fill color.

## 2.0.22 - 2025-07-18

### Changed
- Update English translations.

## 2.0.21 - 2025-05-30

### Added
- Add support for custom Font Awesome icons.

### Fixed
- Fix lack of handling for database column type for field.

## 2.0.20 - 2025-02-02

### Fixed
- Fix lack of required field validation.

## 2.0.19 - 2024-09-07

### Changed
- Automatic icon cache invalidation now only happens when `devMode` is enabled. To invalidate the cache, use the “Caches” utility and/or console commands.
- Update English translations.

## 2.0.18 - 2024-05-18

### Added
- Add the ability to restrict Font Awesome kits by style.

### Changed
- Update English translations.

## 2.0.17 - 2024-03-04

### Fixed
- Fix order of operations when uninstalling the plugin.

## 2.0.16 - 2023-12-08

### Added
- Add logging for Font Awesome kits.

### Fixed
- Fix a PHP 8.2 warning.

## 2.0.15 - 2023-10-25

### Fixed
- Fix an error when using Icon Picker with Redactor.

## 2.0.14 - 2023-09-25

### Changed
- Hidden folders are now excluded from searches to find svg icons. (thanks @sfsmfc).

## 2.0.13 - 2023-03-21

### Added
- Add warning to field settings when no icon sets are available.

### Changed
- Only admins are now allowed to access plugin settings.

### Fixed
- Fix multiple Redactor fields with Icon Picker enabled not working.
- Fix icon sets cache not working correctly for multiple Font Awesome API keys.
- Fix `Root` default icon set not being created on install.
- Fix Icon Picker fields not working correctly in Redactor fields.

## 2.0.12 - 2022-12-24

### Fixed
- Fix SVG folder icon sets being mis-ordered when scrolling the icon picker dropdown.

## 2.0.11 - 2022-12-16

### Fixed
- Add back support for subfolders for SVG icon sets.
- Fix an error being thrown when the path to an SVG cannot be determined.

## 2.0.10 - 2022-12-14

### Fixed
- Fix an issue where Redactor-based Icon Picker fields weren’t being initialized.
- Fix remote icon sets (Font Awesome) not migrating properly.
- Fix not migrating fields in Matrix and Super Table properly.

## 2.0.9 - 2022-12-14

### Fixed
- Fix when migrating field content, not to wipe old values if invalid.
- Fix SVG icons not rendering correctly in some instances.

## 2.0.8 - 2022-12-01

### Fixed
- Fix lack of support for migrating remote icon sets.
- Fix a potential error when saving a new icon set.
- Fix an error when switching icon set type.

## 2.0.7 - 2022-12-01

### Fixed
- Fix an error when installing Icon Picker as a fresh plugin.

## 2.0.6 - 2022-11-30

### Fixed
- Fix some icon sets not migrating from previous plugin versions correctly.

## 2.0.5 - 2022-11-25

### Fixed
- Fix an error when migrating Matrix-based icons.

## 2.0.4 - 2022-11-25

### Fixed
- Fix a potential migration error where icon models haven't been migrated properly.

## 2.0.3 - 2022-11-24

### Fixed
- Fix a migration error when migration icon sets for already-applied project config.

## 2.0.2 - 2022-11-24

### Fixed
- Fix an error with incorrect Formie references included.

## 2.0.1 - 2022-11-24

### Fixed
- Fix some migration issues from 1.x.

## 2.0.0 - 2022-11-23

### Added
- Added the concept of Icon Sets to better organise collections of icons. This allows for greater flexibility, consistency and control for icons.
- Added the ability to register your own Icon Sets (even extend existing ones) for advanced handling of icons.
- Added better handling for rendering lots of icons.
- Added `vue-virtual-scroller` to improve render performance for large icon sets.
- Added icon set preloading for more performance benefits.
- Added [Font Awesome 5/6 Free and Pro](https://fontawesome.com/).
- Added [Feather Icons](https://feathericons.com/).
- Added [Ionicons](https://ionic.io/ionicons).
- Added [CSS.gg](https://css.gg/).
- Added [Material Symbols](https://fonts.google.com/icons).
- Add Feed Me support.
- Add plugin settings to configure the size of icons in the dropdown icon-picker.
- Add `metadata.json` file support for icon sets, to provide extra keywords for searching.

### Changed
- Now requires PHP `^8.0.2`.
- Now requires Craft `^4.0.0-beta.1`.
- Now requires Icon Picker `1.1.12` in order to update from Craft 3.
- Migrate to Vue 3-based field input for more control and better client-side performance.
- Reorganise `Icon` and `IconSet` models, and improve server-side performance.
- Icon Picker will no longer automatically scan the nominated "Icons Path" for folders, sprites and fonts. Create an Icon Set instead.
- Revamp remote icon sets to be class-based, and treated like regular icon sets.
- Revamp Font Awesome remote set, add 5/6 Free and Pro CDN option, ability to select version/license/type/collections, and Kit option through API.
- Lazy-load non-SVG resources (fonts, spritesheets, scripts) for icon field values to save on-load performance hit.
- Change default path from `icons` to `icon-picker` to avoid some server setup conflicts.

### Removed
- Removed Icon Sources and the concept of Remote Icons Sets. These are all now Icon Sets.
- Removed `maxIconsShown` plugin setting, as no longer required.
- Removed `craft.iconPicker.getIcon()`.
- Removed `craft.iconPicker.getDimensions()`.
- Removed `craft.iconPicker.inline()`.
- Removed `Icon::icon`. Use `Icon::value` instead.
- Removed `Icon::sprite`. Use `Icon::value` instead.
- Removed `Icon::css`. Use `Icon::value` instead.
- Removed `Icon::glyphId`. Use `Icon::getGlyph()` instead.
- Removed `Icon::glyphName`. Use `Icon::getGlyphName()` instead.
- Removed `Icon::getIconName()`. Use `Icon::label` instead.
- Removed `Icon::width` and `Icon::height`.

## 1.1.13 - 2022-06-08

### Added
- Add `icon-picker-svg` and `icon-picker-sprite` classes to Redactor-chosen icons.
- Add support for multiple URLs for remote icon sets.

### Fixed
- Fix sprite sheets getting incorrect `id` attributes.
- Fix an error when a field contained an icon from a remote icon set that no longer exists.

## 1.1.12 - 2021-11-01

### Fixed
- Fix JS Redactor plugin not installing correctly in some instances.

## 1.1.11 - 2021-09-07

### Fixed
- Fix Icons Path plugin setting not working correctly when using aliases.

## 1.1.10 - 2020-12-07

### Changed
- Update Font Awesome remote source to 5.15.1.

### Fixed
- Ensure icons load in Super Table and other nesting fields.

## 1.1.9 - 2020-08-11

### Added
- Allow `iconSetsPath` settings to use environment variables or aliases.
- Allow `iconSetsUrl` settings to use environment variables or aliases.

## 1.1.8 - 2020-06-10

### Added
- Added `iconPickerField.length` and `iconPickerField.getLength()`.
- Added `iconPickerField.isEmpty` and `iconPickerField.getIsEmpty()`.

## 1.1.7 - 2020-06-09

### Fixed
- Fix error when only a single sprite existed in a sprite sheet.

## 1.1.6 - 2020-06-08

### Fixed
- Improve performance of remote icon sets. (thanks @bertoost).

## 1.1.5 - 2020-06-06

### Added
- Add `enableCache` setting.

### Fixed
- Fix `entry.iconField` direct output showing URL, even when an icon isn’t picked.

## 1.1.4 - 2020-04-16

### Fixed
- Fix logging error `Call to undefined method setFileLogging()`.

## 1.1.3 - 2020-04-15

### Changed
- File logging now checks if the overall Craft app uses file logging.
- Log files now only include `GET` and `POST` additional variables.

## 1.1.2 - 2020-02-11

### Fixed
- Fix windows path issues.
- Fix another potential error for field settings and icon sets.

## 1.1.1 - 2020-01-12

### Fixed
- Fix error with remote sets set to “All”.
- Fix error when installing for the first time.

## 1.1.0 - 2020-01-12

### Added
- Add GraphQL support for field. Now returns an IconModel.
- Add cache for each icon set. Icons for each set are now cached when the Icon Picker field is saved.
- Add controller action to lazy-load icon set content.
- Add utility to re-generate icon set caches.
- Improve performance for large icon sets.
- Add Redactor support. See [docs](https://verbb.io/craft-plugins/icon-picker/docs/feature-tour/redactor).
- Add support for [Google Material Design Icons](https://github.com/google/material-design-icons), which need some special-handling.

### Changed
- Major refactor, bringing performance improvements and caching.
- Update the icon selection field to lazy-load icons, rather than loading on page load. This brings significant performance benefits

### Fixed
- Fix `craft.iconPicker.spritesheet` not always returning content.

## 1.0.10 - 2019-09-04

### Fixed
- Fix numerous errors when fetching remote icon sets via URL.
- Change Font Awesome icon source to use file-system fetching, rather than via HTTP.

## 1.0.9 - 2019-09-03

### Fixed
- Fix icons not propagating to other sites.

## 1.0.8 - 2019-08-17

### Added
- Add `getPath()` function to icon model.
- Add supported translation methods for field.

### Changed
- Changing to Local file read from External URL.

### Fixed
- Fix error when resolving font awesome json file path.
- Fix error when trying to access remote icons sets.
- Fix error with font-name for icon font files.

## 1.0.7 - 2019-04-27

### Fixed
- Fix Live Preview not showing icon selection.
- Fix Neo fields clipping icon selection.
- Icon selection pane now attaches itself to the field, instead of the body.

## 1.0.6 - 2019-04-24

### Added
- Add `maxIconsShown` to control how many icons should be shown in the selection pane.

### Changed
- Update default `iconSetsPath` to be relative to the web folder - `CRAFT_BASE_PATH . '/web/icons/'`.

### Fixed
- Fix compatibility with some sprite definitions.
- Fix handling when no sub-folders in icon path, only single icons.

## 1.0.5 - 2019-04-07

### Added
- Add `model.hasIcon()`.

### Fixed
- Fix normalise-url function causing issues in some cases.

## 1.0.4 - 2019-03-17

### Added
- Add settings override notices for plugin settings screen.

### Fixed
- Fix SSL errors with spritesheets and icon sources when devMode is on.

## 1.0.3 - 2019-03-07

### Fixed
- Fix overflow issue for some fields.

## 1.0.2 - 2019-03-06

### Fixed
- Fix JS error causing issues across the control panel.

## 1.0.1 - 2019-03-05

- Initial (full) release.

## 1.0.0 - 2019-01-28

- Initial (beta) release.
