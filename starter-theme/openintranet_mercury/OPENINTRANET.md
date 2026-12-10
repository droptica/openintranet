# Open Intranet Mercury

New Open Intranet skin (Jira INTRNTST-190, POC): a copy of Mercury 1.0.5
(Tailwind CSS v4, single-directory components, Canvas compatible), branded
for Open Intranet. It replaces `openintranet_theme` (Bootstrap Barrio) page by
page; both themes stay installed during the port.

- Generated with `php web/core/scripts/drupal generate-theme --starterkit=mercury`
  (Mercury says "don't subtheme, copy": this is the copy, `base theme: false`).
- Source lives in `starter-theme/openintranet_mercury/`; the dev site symlinks
  it to `web/themes/custom/openintranet_mercury`. Edit the source only.
- No `drupal/cva` module: core 11.4 registers `html_cva` itself.
- Regions have the same machine names as `openintranet_theme`, so installing
  the theme copies every block placement (`openintranet_theme_x` becomes
  `openintranet_mercury_x`). `forum_*` regions are rendered by the
  openintranet_forum controllers, not by `page.html.twig`.

## Install, switch, Canvas

- **Install**: recipe `recipes/openintranet_mercury` (installs the theme, does
  not change the default theme). The installer applies it as a batch task
  after the demo content (`openintranet_apply_theme_recipe()` in the profile)
  and then copies openintranet_theme's block placements
  (`openintranet_initialize_theme_blocks()`). **Existing site:**
  `ddev drush theme:install openintranet_mercury` while openintranet_theme is
  still the default theme: it copies every block placement. Do not use
  `drush recipe ../recipes/openintranet_mercury` there: a recipe installs
  themes while config is syncing and the block module skips the copy, so the
  theme gets no blocks (no header, menu or page title).
- **Switch (manual setup, per environment)**: `/admin/appearance` -> "Set as
  default" on Open Intranet Mercury (or
  `ddev drush config:set system.theme default openintranet_mercury`), then
  `/admin/config/system/theme_switcher/edit/user_edit`: Theme and Admin theme
  = Open Intranet Mercury. The theme_switcher rule from the core recipe pins
  `/user/*/*` and `/users/*` to openintranet_theme and has no "default theme"
  option, so without this step profile and account pages keep the old theme.
- **Canvas is optional.** The theme does not depend on the canvas module: the
  image and video props use an inline copy of Canvas' image / video shape
  (no `json-schema-definitions://canvas.module/*` `$ref`, which only resolves
  with Canvas installed and breaks every render under `zend.assertions=1`).
  Canvas matches the inline shape structurally (`PropShape::standardize()`),
  so with Canvas installed the props still get the media library widget.
  Mercury components print images through `templates/includes/image.twig`
  (plain `<img>`, always with `alt`), not the `canvas:image` component that
  exists only with Canvas; trade-off: no Canvas srcset derivatives.
  Opt-in recipe: `recipes/openintranet_canvas` (read its README.txt: private
  file uploads and Page Manager conflict with Canvas 1.13).

## Build

`build/main.min.css` and `build/motion.js` are committed: sites get the theme
copied by `launch-intranet.sh` and have no build step. Rebuild and commit them
with every CSS or template change (Tailwind scans the Twig files for classes).

```bash
ddev theme mercury build     # npm ci (first run) + npm run build
ddev theme mercury watch     # npm run dev (Tailwind --watch=always + esbuild)
ddev theme mercury install   # npm ci only
ddev theme                   # unchanged: openintranet_theme (npm install [+ gulp])
```

Node 24 runs inside the DDEV web container; `node_modules/` is git-ignored.
The watcher sees edits made on the host (checked with the default DDEV bind
mount; the dev site symlinks the theme). If it does not on your setup (e.g.
Mutagen enabled and the sync lagging), run `ddev mutagen sync` or rebuild with
`ddev theme mercury build` after saving. Stop the watcher and run one
`build` before committing `build/`.

## Tokens (three tiers)

1. **Primitives** `--oi-*` in `src/theme.css` `:root` (brand palette from
   `openintranet_theme/scss/variables.scss`). Never used in markup.
2. **Semantic** tokens in `src/theme.css` (shadcn slot names Mercury expects:
   `--background`, `--card`, `--primary`, `--muted`, `--accent`, `--border`,
   `--input`, `--ring`, status `--destructive|success|warning|info` with
   `-foreground`, `-soft`, `-ink`). Mapped to utilities in `src/main.css`
   `@theme inline` (`bg-primary`, `text-success-ink`, `border-input`...).
3. **Component-local** tokens in `components/<name>/<name>.tailwind.css`,
   imported into `src/main.css`.

Rules: every text/background pair is WCAG 2.2 AA and its ratio is written next
to it. Text on a soft status surface uses the `-ink` token; `--warning` and
`--border` are fills/decoration only. No hard-coded colours, no `[Npx]`
arbitrary values, breakpoints via `md:` / `@variant md`, never a raw
`@media (min-width)`. Light colour schemes only (no `.dark`), see
"Colour schemes".

Fonts: Figtree variable (300-900), self-hosted in `fonts/Figtree/`, latin +
latin-ext (+ italic) split by `unicode-range`; only `figtree-latin.woff2` is
preloaded (`templates/includes/preload.twig`).

Headings use an app scale (h1 2rem / 2.5rem from `md`, h2 1.5rem, h3 1.25rem).

## Colour schemes

**Pick (site builder, per environment):** Appearance > Settings > Open
Intranet Mercury (`/admin/appearance/settings/openintranet_mercury`), "Colours":
Open Intranet (default blue), Teal, Violet, Graphite or Custom colour. Site-wide,
for every visitor, on the next page load; no rebuild, no `drush cr` (saving any
`THEME.settings` invalidates the `rendered` cache tag in core, and the html
render array carries the config cache tag). For testing:
`ddev drush cset openintranet_mercury.settings color_scheme teal -y`
(`custom_color '#e4572e'` with `color_scheme custom`). Config:
`openintranet_mercury.settings` (`color_scheme`, `custom_color`), default in
`config/install`, schema with `Choice` / `Regex` constraints.

**How it works:** `ThemeHooks::colorScheme()` resolves the scheme (setting,
then alter hook, then validation) and `preprocessHtml()` prints
`data-color-scheme="<id>"` on `<html>`. A scheme overrides tier-1 primitives
only, in `src/theme.css` under `:root[data-color-scheme="<id>"]` (0,2,0 beats
`:root` in any file order): `--oi-brand-50` (soft surface), `-100` (accent),
`-500` (primary fill), `-600` (hover, footer bottom), `--oi-page`, and
optionally `--oi-brand-ink` (text and links on light surfaces, default 600),
`--oi-brand-ring` (focus ring and selected-state borders, default 500),
`--oi-on-brand` (text on brand fills, default white). Tier-2 tokens and every
component follow; no template or component knows the scheme. Rules that keep
any brand colour safe: text in the brand colour uses `text-primary-ink`, never
`text-primary`; selected-state borders and markers use `border-ring` /
`bg-ring`; text and focus rings on dark `--foreground` surfaces (banner image
overlay) use `--on-dark` (white).

**Custom colour:** radio "Custom colour" + native colour picker + hex field
(`#rrggbb`, validated; JS keeps them in sync, without JS the field that was
changed wins). `src/ColorScheme/ColorTokens.php` (plain PHP, unit test
`tests/src/Unit/ColorTokensTest.php`) derives the same primitives in OKLCH and
checks WCAG ratios on the final hex values: text on the brand is white or
navy-900, whichever reaches 4.5:1, else primary moves to the nearest lightness
that does; ink >= 4.5:1 on card, background, secondary and accent; ring
>= 3:1 on card, background and secondary (else the ink). Saving reports the
ratios and every correction (messenger). Front end: one inline `<style>` in
`<head>` (built from the computed `#rrggbb` values only, never from input).
Only "Custom colour" validates the hex field; with a built-in scheme an
invalid hex is ignored and the saved custom colour kept.

**Live preview (settings form):** the region under the fields
(`aria-live="polite"`, `ColorPreview::WRAPPER_ID`) shows the colour being
picked, not the saved one: heading "Preview: #rrggbb" (or the preset name),
swatches with their role and hex, the contrast ratios as text with the
minimum, the corrections ColorTokens made ("Link and text colour darkened
from ... to #716500") and a sample card (button, hover, focus ring, link on
white and on the soft background, highlight) painted with the computed
tokens as `--p-*` properties scoped to the card; the saved scheme is a note
below. The server computes it: `lib/color-scheme-form.js` fires the
`oi-color-preview` event (debounced typing in the hex field, the picker,
the scheme radios, Enter in the hex field) on the hidden "Preview colours"
button, whose `#ajax` callback (`ThemeHooks::colorPreviewAjax()`) returns
`ColorPreview::build()` from the raw input (`method: html`, so the live
region stays and is announced). The callback is a `#type button` with
`#limit_validation_errors: []`: it never saves and never sets a form error;
an invalid hex is explained inside the preview. Without JavaScript the
button is visible and rebuilds the form with the preview of the submitted
values. Presets read `ColorTokens::PRESETS` (copy of theme.css, checked by
the unit test).

**Add a scheme:** pick 500 / 600 / 50 / 100 / page, compute every pair below
(4.5:1 text, 3:1 UI and focus), write the ratios in the comment above the new
block in `src/theme.css`, add the id + swatches to
`ThemeHooks::COLOR_SCHEMES` (and a label in `colorSchemeLabels()`, a
description in `themeSettingsFormAlter()`), its eight tokens to
`ColorTokens::PRESETS` (ColorTokensTest fails when they differ from
theme.css or miss a ratio), add the id to the `Choice` list in
`config/schema/openintranet_mercury.schema.yml`, rebuild, run axe on `/`,
`/node/5`, `/events`, `/employee-directory`, `/organization-chart`,
`/user/login`. Pairs: on-brand on
500 and 600; ink on white, background, 50, 100; ring on white, background,
50; navy-900 on 100; muted-foreground (`#4b5466`) and input (`#737c8f`) on
the page tint; status inks on the page tint.

**No dark scheme (yet):** tokens alone do not make one AA. Mercury components
and areas assume a light page (`bg-black/*` overlays, `text-white`,
`text-background` on `bg-foreground`), the logo SVG is brand blue `#0039ff` (2.52:1 on
navy), and contrib / admin CSS on the front end (webform, calendar_view,
frontend_editing toggle, core Navigation, Gin top bar) is light only. A dark
scheme needs its own audit of every page.

**Logo:** unchanged in every scheme. `logo.svg` is printed as `<img>` (no
`currentColor` from CSS) and it is the product's logotype; a site with its own
palette uploads its own logo (Appearance > Settings > Logo).

### Per-user colours later

Prepared, not implemented. A module (not the theme: a theme's alter hook would
not run for this) implements
`hook_openintranet_mercury_color_scheme_alter(array &$scheme, AccountInterface $account, CacheableMetadata $cacheability)`
and sets `$scheme['id']` / `$scheme['custom_color']` from a user field, e.g.
`field_color_scheme` (list: the scheme ids + custom) and `field_custom_color`
(`#rrggbb`) on the user entity, edited on `/user/{uid}/edit`. The theme
validates the result (unknown id or bad colour = site default). Because the
output then varies by user, the implementation must add the `user` cache
context (and the user's cache tag) to `$cacheability`: the html render array
gets them, so every page is cached per user by Dynamic Page Cache (Page Cache
serves anonymous visitors, who keep the site scheme). Cost: one variation per
user of every page in the render cache, and no shared HTML in a reverse proxy
for signed-in users. Cheaper alternative if that matters: keep the html shared
and switch the scheme client-side from a cookie (no per-user render cache, but
a flash of the site colours before JS runs).

## Looks

**Pick (site builder, per environment):** the same settings form, "Look":
Classic (default, the two-row header), Sidebar, Floating bar or Compact bar.
The three new looks are proposals under review ("Work in progress" in the
form); Classic is what ships. Site-wide, for every visitor. For testing:
`ddev drush cset openintranet_mercury.settings layout_style floating -y`.
Config: `openintranet_mercury.settings` (`layout_style`, schema `Choice`).

**Preview without saving:** add `?look=classic`, `?look=sidebar`,
`?look=floating` or `?look=compact` to any address. For a signed-in user
`lib/site-header.js` keeps the choice in the `oi_look` cookie while they
browse; `?look=reset` removes it. Anonymous pages are cached by URL alone,
so only the query argument applies to them.

**How it works:** `ThemeHooks::layoutStyle()` resolves the look (query
argument, cookie, setting) with its cache contexts, and `preprocessHtml()`
prints `data-layout-style="<id>"` on `<html>`. All per-look CSS is in
`src/areas/header.css` (header and main menu, front page banner, footer,
events pages), keyed by that attribute; shared rules for the new looks sit
under `html:where(...)` so a look's own rule wins. Markup that only some
looks show (menu icons, the mega menu intro, events page parts) is printed
for all and hidden by default there.

**Main menu in the new looks** (`ThemeHooks::preprocessMenu()`): a parent
item is one button that only opens its panel, the panel's "Go to" link leads
to the parent's page, and a child with its parent's address is not printed.
Classic keeps the link plus caret button.

**Events pages in the new looks:** `ContentHooks::eventListGroups()` adds
month and day groups, `lib/events-listing.js` fills countdowns and the month
overview. Sidebar: an agenda in one panel; Floating: a page hero, the month
overview beside a timeline; Compact: a page hero and a card grid.

**Temporary:** `images/look-preview/` holds a banner photo per look so the
looks can be told apart while they are compared (see its README). Remove
the folder and its rules in `src/areas/header.css` once a look is chosen.

## Conventions for the port

- **Shell**: `templates/layout/page.html.twig` (header, main, sidebars,
  featured bottom, footer), `page--user.html.twig`, `page--user--login.html.twig`,
  `includes/account-page-shell.html.twig`. One `<main id="main-content">` per
  page (skip link target), sidebars are labelled `<aside>`s.
- **Regions** lay out their own blocks: per-region classes in
  `templates/layout/region.html.twig` (`html_cva`).
- **Blocks** get `block block-<provider> block-<plugin-id>` classes
  (`templates/block/block.html.twig`); menu blocks are the `<nav>` landmark
  (`block--system-menu-block.html.twig`), so menu templates print no `<nav>`.
- **Tailwind vs Drupal class names**: Drupal prints `class="block"`, which
  Tailwind compiles to the `block` utility (`display: block`). Utilities beat
  the components layer, so any rule that sets `display` on a Drupal block, or
  overrides utilities printed by Mercury templates, goes in `@layer utilities`
  (see the shell section at the top of it in `src/main.css`).
- **Preprocess** lives in OOP hooks: `src/Hook/ThemeHooks.php` (html, page,
  page title, libraries), `ContentHooks.php` (block, node, field, views, form
  alter; ported from `openintranet_theme.theme`, same variable names),
  `PeopleHooks.php` (user, username, directory, org chart), `ShellHooks.php`
  (block suggestions), `KnowledgeHooks.php` (documents). One implementation
  per hook per theme. `declare(strict_types=1)`.
- **Block ids changed**: templates or `|without()` calls that name a block
  (`openintranet_theme_page_title`) must use `openintranet_mercury_*`.
- **Twig**: conditional classes via `html_cva` (`yes`/`no` keys, see
  `AGENTS.md`); `include(..., with_context: false)`; never `|raw` on user data.
- **JS**: `lib/component.js` (`ComponentType` / `ComponentInstance`, ES module,
  `preprocess: false`) or a behavior with `once`. No jQuery. Strings via
  `Drupal.t()`.
- **Core `.hidden` beats `md:block`**: core's unlayered `system` CSS defines
  `.hidden { display: none }`, and unlayered CSS wins over every Tailwind layer.
  Write `max-md:hidden` instead of `hidden md:block`. Same for contrib CSS
  (webform, calendar_view): override it with an unlayered rule, commented.
- **SDC (Canvas-compatible)**: every prop has a `title`; required props have
  `examples`; enums have `meta:enum` labels; slots have `title` (and
  `description`); no `additionalProperties`; images use an inline copy of the
  Canvas image shape (`type: object`, `required: [src]`, `src` string
  `uri-reference` + `contentMediaType: image/*`, `alt`, `width`, `height`),
  never the `$ref` (see "Install, switch, Canvas"). Do not pass empty optional
  props: `null` fails an object/integer schema and `''` fails `format: email`
  (filter them out, `|filter(value => value is not empty)`).

## Accessibility and SEO rules

- Skip link first; visible `:focus-visible` ring (`--ring`, `--ring-inverse`
  on primary surfaces) on everything; links in running text underlined.
- Controls are at least 44px tall (`--control-min-height`).
- One `<h1>` per page, no skipped levels: the page title block, the account
  shell, or the node template on full view.
- Disclosure widgets: `<button aria-expanded aria-controls>`, Escape closes and
  returns focus. Global `prefers-reduced-motion` reset.
- Measure contrast after transitions settle; never select CSS by copy
  (`aria-label`, `title`), use a class or `data-*`.

## Privacy, access and security notes

- **Field and display access.** Theme code that reads field values directly
  (preprocess, not `content`) checks `$items->access('view', NULL, TRUE)`
  and bubbles the result's cacheability: person data (`PeopleHooks`), the
  name parts (`UserNameTrait`, also org chart and account menu), event online
  text and address (`ContentHooks::eventPrivacy()` / `eventCard()`). User
  props follow Manage display too: a field hidden in a view mode's display
  is not shown in that view mode (e.g. `field_phone` is hidden in
  `user_profile_teaser`, so the directory cards show no phone; the profile
  shows it). The e-mail address follows core's "view user email addresses"
  permission (granted to authenticated users by the distribution).
- **Contributors** (news / page full view): the revision authors are listed
  only to users with node revision access (`view all revisions` operation:
  "view all revisions", "view BUNDLE revisions" or "administer nodes"), and
  only revisions up to the shown one (forward drafts never). Cache: the
  access result (`user.permissions`, node tag).
- **"Hide location" on events** hides the address, the online event text /
  meeting link and the map (the map field is not rendered, so its
  coordinates never reach drupalSettings) on the full view, the teasers,
  the front page events block and the events calendar
  (`ContentHooks::preprocessViewsViewField()` keeps only the date of the
  calendar's rewritten field). The listing still says "Online event".
- **Org chart and "Hide in directory"** (not changed, config decision): the
  `organization_chart` view has no `field_hide_in_directory` filter, so a
  hidden person stays in `/organization-chart` (the contrib Highcharts data
  and the theme's text list). To hide them there too, add the same filter
  as `employee_directory_view` to `views.view.organization_chart` (config,
  not theme).
- **CSP (future):** `html.html.twig` prints an inline `<script>` (sets
  `html.js` early, against CLS) and `ThemeHooks::preprocessHtml()` an inline
  `<style>` (custom colour tokens). No CSP module is installed, so nothing
  breaks today. A strict CSP needs a nonce or hash for both (e.g. the csp
  module's nonce API) or moving them to attached files (the colour tokens
  could be a generated CSS file per colour).

## Port status

| Area | Status | Notes |
|---|---|---|
| Tokens, fonts, build, DDEV command | Done | |
| Colour schemes (INTRNTST-191) | Done | Setting `color_scheme`: openintranet (default), teal, violet, graphite, custom (`ColorTokens`, OKLCH + WCAG check). See "Colour schemes". axe clean (wcag2a/aa, 21aa, 22aa) on `/`, `/node/5`, `/events`, `/employee-directory` (emma), `/user/login` (anonymous) for every preset and for custom `#ffe600`, `#e4572e`, `#1b4332`; fix round 2: also `/organization-chart`, default + `#ffe600` + `#4dff00`, 1280 and 390. Pairs axe cannot see, measured with light custom colours: org chart labels use `--primary-hover-foreground` on `--primary-hover` (`#ffe600` 10.38:1, `#4dff00` 9.56:1, `#e4572e` 6.82:1), frontend_editing toggle off white on muted-foreground 7.61:1 / on primary-foreground on primary (13.80:1 / 4.75:1), checkbox `accent-color: --ring`, `primary-inverted` button hover keeps the on-brand pair + underline. Live preview in the settings form (see "Colour schemes"). Banner over an image now uses `--on-dark` text and focus ring (was `--primary-foreground`, white in the default scheme) |
| Page shell, regions, header, mobile nav, footer | Done | Navigation mode follows the header width (container query, `@custom-variant nav-desktop` / `nav-mobile` at 62rem in `src/main.css`, `.site-header` is the container): with the core Navigation sidebar expanded a 1280px window leaves ~1000px and the menu still fits one row; below 62rem (e.g. 1100px + sidebar, 1024px + sidebar) the header shows the Menu drawer. `lib/site-header.js` reads the mode from the toggle's display (no `matchMedia`), Escape that closes the drawer stops propagation (core Navigation collapsed its sidebar on the same key). Top-bar account / language copies stay on `lg`. Fallback `<h1>` (`ThemeHooks::fallbackHeading()`): the profile's `page_title` block visibility group hides the title on `/node/*`, `/user/*/edit`...: node sub-pages (`/node/5/votes`, revision view) print the route title, 403/404 on such paths print "Access denied" / "Page not found", a signed-in user gets a hint on a 403. Rebuilt local tasks only where core Navigation hides the placed block (`navigationHidesLocalTasks()`, content entity routes), so `/node/5/votes` no longer prints the tabs twice |
| Login page, account page shell, user pages | Done | Login: visible `<h1>`, support link; no password link (`noreqnewpass` disables `/user/password`). Shell: `<main>` starts above the `<h1>`, profile summary first in source. `theme_switcher.rule.user_edit` (recipe) still points `/user/*/*` and `/users/*` at openintranet_theme: manual setup step, see "Install, switch, Canvas" |
| Status messages, local tasks, forms, tables, details | Done (base) | |
| Main menu mega menu (children) | Done | `menu--main.html.twig`: parent with a link keeps the `<a>` + caret `<button aria-expanded aria-controls>`; parent without a link (`internal:#`, `<nolink>`) is the button itself; 2nd-level items with children are labelled groups (`<span>`/`<a>` + `ul[aria-labelledby]`). Desktop: 3-column panel under the menu block; mobile panel: nested accordion. `menu.html.twig` prints `<span>` for empty links (footer). Behaviour `lib/site-header.js` (one open at a time, Escape returns focus, outside click / focus leave closes on desktop) |
| Account menu dropdown, language dropdown, bell | Done | Region suggestion `block--system-menu-block--account--REGION` (`ShellHooks::blockSuggestions()`): top bar = user button (avatar SDC + name) opening `menu--account.html.twig`; mobile panel = user card + links. Avatar URL/initials from `ShellBlockTrait` via `ContentHooks::preprocessBlock()`. Language: `links--dropbutton--dropdown-language.html.twig` (disclosure, current language first; tested with a rendered 3-language list, the dev site has one language so the block is empty). Bell: theme override `navigation/notification-bell.html.twig` (name "Notifications, N unread", badge `aria-hidden`) |
| Header search (icon button) | Done | Only `top_header` is printed (old theme never printed `top_header_form`; it is a fallback when `top_header` is empty). `ShellBlockTrait::alterHeaderSearchForm()` (from `ContentHooks::formAlter()`): `role=search`, `type=search`, hidden label, submit rendered by `form/input--submit--header-search.html.twig` as an icon `<button>` named "Search" |
| Node templates (news, event, document, KB) | Done | News/page: `node.html.twig` (content). Event: `content/node--event--full.html.twig` (`<h1>`, `<dl>` date / place or "Join the meeting" link for online events, image, body, map), `node--event--teaser.html.twig` (card, title link stretched over the card, decorative date badge, image props `event_image` from `ContentHooks::eventCard()` via `NewsCardTrait::newsCardImage()`), `field--node--field-event-date--event.html.twig` (one-day events: date once + `<time>` start-end). KB: `node--knowledge-base-page--full.html.twig` (card, `<h1>`, last updated `<time>`). There is no `document` node type: `node--document` of the old theme is obsolete (documents are `oi_document` entities) |
| Banner block, quick action, front page | Done | SDC `banner` (heading, level, image + srcset, priority, CTA, `content` slot), `block--bundle--banner-block.html.twig`: image `alt=""` when the banner has text, eager + `fetchpriority=high`; white text measured over the image 9.0:1 (1280) / 7.7:1 (390). Front `<h1>` (visually hidden, site name, `front_heading` from `ThemeHooks::preprocessPage()`). Sidebar lists as `<ul>` (`views-view-unformatted--{recently-read-content,bookmarks,events-blocks}--block-1`, `field--block-content--field-block-link`), `content/node--event--block-teaser.html.twig` (date badge + time + h3 link + location). Core Navigation: an empty top bar (content editors) is hidden and its 54px offset reset (shell.css). The left-toolbar "overlap" was a full-page screenshot artefact (margin transition mid-resize); live geometry is correct, use `animations: 'disabled'` |
| Views (news, events, search, bookmarks, recently read) | Done | Events: `views-view--events-listing` + `includes/events-tabs.html.twig` (Upcoming / Archived / Calendar, `aria-current`), `views-view-unformatted--events-listing`. Calendar: `views-view--events-calendar`, `views-view-calendar--events-calendar` (module skin not attached), `calendar/calendar-view-pager--events-calendar--page-1` (prev/next links, month + year), `calendar/calendar-view-day--...` (valid `datetime`, full date for screen readers), `dataset/table--events-calendar--page-1` (caption, scroll region from md; below md an agenda list of the days with events). Search + term pages: `views-view--search-content--page-1` (filters card, count `role=status`, empty state), `views-view-unformatted--search-content--page-1` (`<ol>`), `views-view-fields--search-content` (card, type icon instead of the recipe's `openintranet_theme/images/placeholder_search.png` placeholder); taxonomy_term_search templates include them. `KnowledgeTrait::alterSearchPageForm()` (from `ContentHooks::formAlter()`): visible labels, `type=search`, `role=search`. Generic: `views-view-table` (scroll container, named region when captioned), pager `aria-current` + mini pager page number (`includes/pager.twig`) |
| People: profile, directory, org chart, notifications | Done | `src/Hook/PeopleHooks.php` (preprocess_user moved here from ContentHooks, username = full name, directory filter labels, org chart text list). SDCs `avatar`, `person-card`. Templates `user--user-profile`, `user--user-profile-teaser`, `user--first-last-name`, `user--compact`, `field--user--field-social-links`, `views-view(-unformatted)--employee-directory-view`, `views-style-views-organization-chart`, `misc/notifications-inbox`. CSS `src/areas/people.css` |
| Content: news card, news listing, article / basic page full view | Done | SDC `news-card` (props + `media`/`actions` slots, no canvas `$ref`: see below); `NewsCardTrait` (srcset from `all_news_teaser` 437w + `news_teaser` 680w, plain-text summary, bookmark via `flag.link_builder` lazy builder) called from `ContentHooks::preprocessNode()`; `node--{article,page}--{teaser,block-teaser}` include `includes/node-news-card.html.twig`; `views-view--news` (front column heading h2 instead of the config `<h3>`, pager heading h2, empty fallback), `views-view-grid-responsive--news` (`<ul>` grid). `node.html.twig` = generic full view: one `<h1>`, meta (author, `<time>` created/updated, comment count link), tags, classification, action bar, lead image, intro, `oi-prose` body, documents, reactions, comments. Fields: tags chips, classification badge, `field--field-oi-document-ref` (labelled list, was a collapsed accordion; `--full` suggestions of the old theme never matched). CSS `src/areas/content.css` |
| Comments, flags, reactions | Done | `comment.html.twig`, `field--comment.html.twig` (`#comments`, h2 + form h2), `misc/filter-guidelines.html.twig` (no `<h4>`). `flag.html.twig` (all flags; icon-only + title in teasers), `reaction/votingapi-reaction-item.html.twig` (theme icon instead of the openintranet_theme image). `lib/content-actions.js` restores focus after the AJAX swap and gives the checked reaction a keyboard way to un-react. `libraries-override` drops `votingapi_reaction.css` (radio `display:none`) and `flag-link.css` (`border:none`) |
| Bookmarks, editorial calendar | Done | `/bookmarks` table on cards (content.css). `/editorial-calendar` reuses the events calendar templates (`calendar-view-*--editorial-calendar--page-1`, `views-view-calendar--editorial-calendar`, own `table--editorial-calendar--page-1` wording) |
| Canvas compatibility (optional module) | Done | No SDC depends on Canvas: the 13 image props and the video prop use an inline copy of the Canvas image / video shape. Checked with Canvas 1.13 enabled: `/admin/appearance/component/status` listed only `hero-blog` (Mercury `status: obsolete`); it was unused and is removed (component, its CSS import and the date pre-render callback); every `canvas.component.sdc.openintranet_mercury.*` kept its version hash and its media library widget (the inline shape standardizes to the same `$ref`); a Canvas page with banner, person-card and card images from the media library renders. Checked without Canvas (`zend.assertions=1`): the example props of all SDCs validate (28 since hero-blog was removed), pages render. `badge`, `card-icon`, `icon`: `icon` uses `maxLength: 64` instead of `pattern` (Canvas 1.13 has no widget for a pattern string). Own SDCs (`avatar`, `banner`, `news-card`, `person-card`) have title + description on every prop and examples on every prop except banner `image_srcset` (no example on purpose: Canvas prefilled a 404ing srcset, see Gates); Mercury's own components still lack many descriptions and `meta:enum` (labels = values), left as upstream. Canvas 1.13 blockers (private file URIs, Page Manager `page_variant`): `recipes/openintranet_canvas/README.txt` |
| Knowledge base book navigation | Done | `block--openintranet-mercury-knowledge-base-book` (the `<nav>` landmark, named by its h2), `navigation/book-all-books-block` (one list for all books + filter field), `navigation/book-tree` (nested list, current page `aria-current`, sections = disclosure buttons, active trail open; without JS all open). `lib/book-navigation.js` (library `book-navigation`, vanilla + `once`): toggles, filter with live count, Escape clears |
| Documents (openintranet_documents) | Done | Theme overrides `documents/oi-documents-browser`, `oi-document-view`, `oi-documents-search` (no Bootstrap markup, Phosphor icons, file type + size, download links named "Download <title> (PDF, 18 KB)", edit links only with update access, h1 from the page title). Plain values from `KnowledgeHooks` (preprocess_oi_documents_browser / _search / oi_document_view). List view works without JS; grid switch uses the module's Alpine component. The module library (`oi-documents.css`, Bootstrap Icons) is still attached by its controllers (dialogs and forms use it) |
| Error pages, webforms, filter tips | Done | `layout/page--4xx.html.twig` (card, home + search links). Webforms: card, rating scale wraps with 40px targets (unlayered override of contrib CSS in knowledge.css), file input button. Webform `novalidate` is on (module setting): validation is server-side; not submitted. `content-edit/filter-tips.html.twig` (tips only on /filter/tips, as the old theme) |
| Mercury components audit | Done (colours) | Options that failed AA with the OI tokens now use the ink / hover tokens, ratios in the component templates: heading `accent` -> `text-primary-ink` (was 1.29:1), button primary hover `bg-primary-hover` 8.36:1 (was 4.27:1), primary-inverted hover `text-primary-ink` 8.36:1 (was 3.88:1), text `primary` link hover `text-primary-ink` (was 3.22:1), inverted link hover keeps the colour (was 3.24:1 on primary), card / card-icon / card-pricing / badge primary hover `bg-primary-hover`. Open: prop descriptions and `meta:enum` labels of Mercury SDCs |
| Polish pass (a11y, LCP, leaks) | Done | axe (wcag2a/aa, 21aa, 22aa) clean at 1280 and 390 on `/`, `/news`, `/node/5`, `/node/39`, `/events/calendar`, `/knowledge/strategy`, `/documents`, `/employee-directory`, `/users/*`, `/user/1/edit` (admin + 403 as emma), search, webform, `/user/login`. Fixed: search result media `inert` (linked image inside `aria-hidden`), frontend_editing Off/On toggle colours from theme tokens (unlayered override in shell.css; module default 1.6:1). News LCP: `NewsCardTrait::newsListEagerImages()` (from `ContentHooks::preprocessViewsViewGridResponsive()`) wraps the first row of the `news` view in a `#post_render` (`RenderCallbacks::eagerFirstImage()`): `/news` first 3 cards eager, first one `fetchpriority=high` (LCP at 390 and 1280); front column first card eager without fetchpriority (top 624px, inside the fold at 390x844 and 1280x800; banner stays the LCP). Bookmarks: content.css rules scoped to `.view-display-id-page_1`, shell.css override removed. Event URL locations wrap (`wrap-anywhere`, already in shell.css; measured no overflow 390-1440 on `/`, `/events`, `/node/45`, `/node/66`). Known, not theme: core Navigation top bar (admin) overflows at 390 on long node titles |
| Gates (Lighthouse, assets, SEO head, Canvas UI) | Done | Lighthouse median of 5 (aggregation on, warm caches, signed-in employee): Performance 99-100, Accessibility 99 (only `heading-order`: demo content `<h4>&nbsp;</h4>` in the footer block, recipe `block_content/ca6d1e3d-...yml`), Best Practices 100, SEO 92 (no meta description; no metatag module). Fixed: mobile CLS 0.864 on most pages (`html.js` came from core/drupal.js in the footer, so the mobile nav panel showed until then; now set inline in `<head>`, `html.html.twig`); Knowledge Base CLS 0.07 (book filter shown by CSS under `.js`, no `hidden` toggle); pager heading `<h4>` -> `<h2>` (`includes/pager.twig`); events tabs overflow at 320px (icon above label below `sm`); bell icon invisible in forced colours (`main.css`); theme logo `width`/`height`; `<title>` whitespace. `build/motion.js` is attached only by an animated `group` (none on the site). Canvas: the editor works only with `page_manager` uninstalled; banner `image_srcset` has no example any more (Canvas prefilled a 404ing relative srcset), `news-card` detects an empty Canvas slot by rendered output (blank grey box before), Canvas pages stack components with `gap-6` (content.css). CSS gzip ~34 KB vs ~65-73 KB in openintranet_theme |
| Review / audit fix round | Done | Skip link clears the core Navigation sidebar and top bar (`--drupal-displace-offset-*`). `/user/*/edit` reflows at 320px / 200% zoom / text spacing (multi-value table as a grid below md, hidden field_group tab list 1px). Profile "Latest comments": link to the commented content above each comment (`views-view-unformatted--latest-user-comments`, `ContentHooks::commentTargets()`; no per-view comment template, it would share the comment's render cache entry). `/events`: first card image eager (desktop LCP). person-card / banner get no empty optional props. Cache metadata (local tasks, term title as plain text, news card media access, documents timezone + parent folder), translatable file type labels and search count, dead code removed (`rendered_by_canvas`, redundant views suggestions, unused account menu vars). Event / KB full view print the inline links group in the footer. Tailwind skips `build/` and `*.md` when scanning |
| Fix round 2 (review 2 + security audit) | Done | Docs: existing sites install with `drush theme:install` (M1). Light custom colours: org chart, frontend_editing toggle, `primary-inverted` hover, checkbox accent (M2). Directory card prints display components it does not map (Masquerade link) in the `extra` slot (M3); KB "Author:" is the rendered username (M4). `preprocessHtml()` merges its cache metadata (L1); colour validation only for "Custom colour" (L2); decorative `<summary>` marker (L3); plurals / whole sentences in `{% trans %}` (L4); labelled search landmarks "Site search" / "Search content" / "Filter people" / "Search documents" (L5); fields rendered once into variables, no `--2` ids (L7); `/user/*/edit` multi-value label is a `<span>`, not `<h4>` (L8); README (L9); messages close keeps focus (L10); flag focus request expires (L11); animated `group` visible without JS / with reduced motion (L12); `button` SDC uses the base focus outline (L13); accordion / video / component.js teardown and `Drupal.t` (L14). Security: Contributors gated by revision access (D1), "Hide location" everywhere (D2), npm dev deps without advisories (L1, build byte-identical), directory follows Manage display (D3), field access with cacheability (T2), D4 / CSP documented above. Live colour preview (Ajax, `ColorPreview`). `hero-blog` removed (unused). Details: `openintranet-INTRNTST-190-notes.md` "Fix round 2" |
