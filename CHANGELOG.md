# Changelog

All notable changes to this plugin are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.27.0]

### Added
- Product pictures now come from three ePim types, always in this order:
  Lifestyle Image, Image, Technical Drawing. Products that only use Image look
  the same as before.

## [1.26.1]

### Fixed
- Product photos show again in the range section of forum pages, such as the
  Kinetic page.

## [1.26.0]

### Changed
- The two debug features, "Log user role" and "Log product pricing", are off
  unless somebody switches them on. Sites that had them on are switched off
  once, on the first page after the update; switching one back on is kept.
- The ePim image worker script is answered as soon as the plugin loads, before
  the plugins loaded after it, the theme and WordPress's start-up. It is still
  served from the same address, with the same off switch and site-wide scope,
  which a plain file cannot give without server settings.
- A product's fitting-instructions sheet is looked up at ePim once a day (a few
  minutes if ePim could not be reached) instead of on every product page view.
- The feature switches are read once per page and stored as an autoloaded
  setting, so they come with WordPress's single load of settings. Existing
  sites are moved over by the first page after the update.
- Trade and admin prices come from one short list of roles instead of a chain
  of checks, and no longer build the whole product record to read the regular
  price. Prices are unchanged.
## [1.25.1]

### Added
- A test that a search for a code made of letters, numbers and dashes, such as
  "Cul-45729" or "ZN-29179-BLK" typed in any case, finds its product through the
  indexed lookup (filtering on the start of the code, which the SKU index can
  serve) and does not read every product's code. No change to the
  search itself: the 320 s and 60 s searches in the 1-2 December server report
  match the slow search that 1.24.3 and 1.24.4 replaced.

## [1.25.0]

### Changed
- An ePim pull no longer keeps the server busy while it runs. Batches work for
  about 5 seconds (was 20), then the next batch waits 10 seconds before it is
  due, and pages from ePim hold 25 records (was 50). The pause, the batch
  length and the page size can still be changed with the epi_pull_batch_pause,
  epi_pull_batch_seconds and epi_pull_page_size filters.
- Each page's products are found with one database query (by ePim id and SKU)
  and their data is loaded together, instead of two lookups for every product.
  Two records for the same new product on one page still make one product.
- After the first batch, a pull no longer starts the next batch by sending a
  request to wp-cron.php at once. The next batch is due after the pause and is
  run by the next cron run: the server's own timer on a site set up for it.
  Pressing "pull now" still starts the first batch straight away.

### Added
- A Site Health check, "Scheduled jobs run from the server's own timer". It
  recommends setting DISABLE_WP_CRON in wp-config.php and calling wp-cron.php
  from the server's timer every minute when scheduled jobs are still started by
  visitors. With DISABLE_WP_CRON set it only says all is well once a cron run
  has been seen in the last 15 minutes; otherwise it says nothing has run the
  jobs lately. Without that timer a pull on a quiet site waits for the next visit.

### Fixed
- A pull whose next batch is queued and waiting out its pause (or for the next
  cron run) is no longer failed as "timed out" after 20 minutes, so starting
  another pull in that time says one is already running.
- Within one page, a product that is renamed, or that takes its ePim ID without
  other changes, is found by its new details and not its old ones, so a later
  record on the page makes a new product or updates the right one. SKUs are
  matched by the database itself, by its own rules for case and accents, and a
  product in the bin keeps answering to its SKU after a live product with the
  same SKU is renamed.
- A queued batch that is overdue is still waited for, however late, and Site
  Health does not count a cron run that WordPress started itself, such as the
  one from the Pull now button, as proof the server timer works.
- Uninstalling removes the saved timer check.
- If the database cannot run the one-query product lookup (an older character
  set, for instance), the pull finds each product with its own queries instead
  of treating them as missing. After a save that changes a SKU or brings a
  product out of the bin, the page is looked up again. A new product costs no
  extra lookup unless a later record on the page has the same letters in other
  case or accents; then the database is asked, so SKUs it counts as equal still
  match.
- Clearing records older than 90 days leaves a pull that is still running (with
  a batch queued) alone.

## [1.24.4]

### Fixed
- A product-code search that finds nothing no longer reads the products twice.
  The code search now looks only for codes that start with what was typed in the
  indexed lookup table; if that finds nothing (or the table is missing or out of
  date) the products' own current codes are searched in one query, which ranks
  codes that start with the search first and keeps codes that merely contain it
  only when none start with it. Before, a "contains" scan of the lookup table
  ran first, so a miss scanned twice, and its partial matches were taken from a
  table that could be out of date.
- The code search finds WooCommerce's hidden-product term ids with
  WooCommerce's own wc_get_product_visibility_term_ids() instead of by name.
- A code search inside a category (or other filter) only counts products that
  are in that category when deciding whether to look for partial matches, so a
  product elsewhere that starts with the code no longer empties the results.
- The category filter is read as it stands when the search runs, so a category
  added by a theme or plugin while the query is being set up counts too.
- Test cleanup puts the out-of-stock term's slug back to what it was, and the
  missing-lookup-table test sets a real table aside and restores it instead of
  dropping it.

## [1.24.3]

### Fixed
- Searching for a product code no longer reads every product. The code search
  added in 1.21.3 compared every product's code inside the text search, so no
  index could be used and searches for codes like "47542" and "ZN-20944" took
  minutes and held the server's processor near full. It now finds the codes
  first in WooCommerce's indexed product lookup table: codes that start with
  what was typed (a leading space is ignored), and only if there are none,
  codes that contain it (spaces still ignored). Each hit is checked against the
  product's own current code, and if the lookup table is missing, out of date or
  finds nothing, the products' own codes are searched in one query, so a code is
  not missed. A variation's code still finds its parent product. Products a
  visitor cannot see (password-protected, private, draft, trashed, out of stock when the shop hides
  those, or hidden from
  search in the catalog) are left out before deciding whether to look for partial
  matches and before the 5000 limit; an author still finds their own private
  products, and a code with any number of leading spaces is found.
- Test cleanup for the code search now removes only the products it made.

## [1.24.2]

### Changed
- Returning visitors start the site less often: browsers now keep the
  picture-saving script for a day instead of 6 hours. Switching the picture
  cache off takes up to a day to reach them.

## [1.24.1]

### Changed
- No change for visitors. This brings the branch up to date with 1.24.0. The
  48-product limit fixes for product blocks, shortcode grids, attribute pages
  and smaller page sizes were already released in 1.23.1.

## [1.24.0]

### Added
- The plugin now installs its own new releases in the background, so nobody has
  to press Update. This applies to this plugin only; every other plugin's
  update setting is left as it was.

## [1.23.1]

### Fixed
- The limit of 48 products a page no longer hides products. A product block set
  to show more used to skip some between pages; now every page carries on where
  the last one ended. A product list with no page numbers of its own is left at
  the size it was set to, so nothing on it goes missing. The limit also covers
  shortcode product grids that have page numbers, and listings by colour or
  other attributes, and smaller page sizes are left as they were set.
- The check for updates no longer stops with an error: three files it needs were
  missing from released versions.

## [1.23.0]

### Added
- New feature under Shop behaviour, "Trim wasted shop requests", so bots and
  guests stop making the server rebuild pages for nothing:
  - a guest who follows an add-to-cart link goes straight back to the page,
    without the add;
  - logged-in (trade) users get WooCommerce's quick add-to-cart on shop pages;
  - guests are not given the cart-check script or the mini-cart;
  - robots.txt asks search engines to stay off add-to-cart links;
  - no shop page lists more than 48 products (it used to allow 100).
  The guest parts only apply while "Hide cart & purchasing for guests" is on.

## [1.22.1]

### Fixed
- Product pictures in order emails show as small thumbnails again, as they did
  in older order emails. They used to come through full size, so one order
  printed over many pages.
- Administrator logins see the 60% trade price, the same as Customer 1
  accounts, instead of the ECD special price. Shop managers still see the ECD
  special price.

## [1.22.0]

### Added
- Shop and category cards show "SKU: …" under the product name again. ePim's own
  helper plugin used to print it, and the line disappeared when that plugin was
  switched off. It can be turned off under Shop behaviour.

### Fixed
- Product pictures that are not square, such as some Ikonects switches, show
  whole and centred on the product page and in its thumbnails. The theme's image
  rule used to let them spill out of the square frame and get cut off.

## [1.21.3]

### Fixed
- Site search finds products by their code (SKU) as well as by name. Most
  product names don't include the code, so a code search used to find nothing.
  Spaces are ignored, so a code saved with a stray space is still found.
- Long product names with no spaces, such as "StriptoWiretoStripConnector",
  wrap inside their card on shop, category and search pages instead of running
  over the next card.
- A code search still hides password-protected products from visitors.

## [1.21.2]

### Fixed
- Elementor product cards, such as Featured Products on the home page, name
  each ePim picture after its product for screen readers and tooltips, instead
  of the picture number and the page name.

## [1.21.1]

### Fixed
- The image purge keeps images a setting holds by number alone, such as the
  shop's placeholder image or a theme logo. Before, it could have deleted them.
- It also keeps any image whose name says it is for the site's emails.

## [1.21.0]

### Added
- The image purge tool has a second scan, "Scan all unused images". It also
  checks every image attached to nothing, and deletes those not used anywhere
  on the site.

### Fixed
- The purge keeps any image whose number is also a product's ePim picture.
  Deleting it would have made WordPress clear that product's main picture.

## [1.20.3]

### Fixed
- The image purge scan works in short steps that carry on by themselves, so it
  finishes on a large shop instead of timing out, and the site stays responsive
  while it runs.
- The purge leaves products on ePim pictures alone, even when an ePim picture
  number matches a media library item.
- Deleting with no saved scan now asks for a scan instead of starting one.

## [1.20.2]

### Fixed
- Product cards built in Elementor, such as Featured Products on the home page,
  show ePim pictures again for products that have moved to them.

## [1.20.1]

### Fixed
- Clicking through a product's pictures shows each one straight away, then
  sharpens it once the larger picture arrives. Before, the first picture stayed
  on show for a few seconds on a first visit.

## [1.20.0]

### Changed
- Product pages now show sharper ePim pictures, up to 1200 pixels, on the main
  picture and when enlarged. Shop listings, the cart and checkout keep the
  smaller pictures so they stay fast. A picture whose original is smaller than
  that shows at its own size, and if ePim cannot send the larger picture the
  page shows the standard one instead.

## [1.19.3]

### Fixed
- Opening or saving a product in the admin no longer removes the pictures the
  ePim pull gave it. Once the pull has set a product's pictures, only the pull
  changes them.

## [1.19.2]

### Fixed
- Products whose pictures the ePim pull has set now show their picture on the
  cart and checkout pages too. Before, those pages showed no picture for them.

## [1.19.1]

### Fixed
- Products whose pictures the ePim pull has set now show those pictures on
  the product page, shop cards, cart and related products, while every other
  product keeps its media library pictures. The shop can move over to ePim
  pictures one category at a time instead of all at once.

## [1.19.0]

### Added
- Visitors' browsers now keep the ePim product images they have already seen,
  for up to 7 days, instead of downloading them again on every page. Nothing
  is stored on the site. It is on by default under BlueWorx Lab > Product
  display, "Keep ePim images in the browser"; switching it off also removes it
  from visitors' browsers.

## [1.18.1]

### Fixed
- Photos in the "Where they work" cards now fill their frame, with no gap
  underneath.

## [1.18.0]

### Added
- The Kinetic page compares the six receivers in a table under "Where they
  work". Each receiver is linked to its product by SKU, and takes its name,
  photo, link, max load and size from the shop. Connection, channels,
  function, app control and wired switch are typed in the page editor
  (Evidence tab), which also fills any gap the product leaves. The live page
  is filled in with the six to start.

### Changed
- "What they are" shows the new switch photo, with its parts labelled.
- "How they work" has the new step icons, and is switched back on for the
  Kinetic page.

## [1.17.0]

### Changed
- The automatic pull from ePim now runs once a week by default, instead of
  every day. Product import's settings let you choose Daily, Weekly or Monthly;
  it still runs at 02:00, and Pull now works whatever you choose.

## [1.16.0]

### Added
- The import brings the shop filters back. Colour, Bulb Type (Lamp Type on the
  filter), IP Rating and Fittings Class are saved as shared attributes the
  filter can read, and the import creates them, and any new value, when the
  site doesn't have them yet.
- Each of those four shows once on the product page: the old text copy is
  removed when the shared one is set.
- Test mode shows these four in a pull's details like any other field, and a
  pull with nothing new for them says "No change".

## [1.15.3]

### Fixed
- The "Last updated" column on the products list is wide enough to read again,
  instead of being squeezed to one letter wide.
- A pull's details no longer make the whole page scroll sideways: only the grid
  scrolls, and its product column stays in place beside it.
- Admin screens use design system 1.3.0.

## [1.15.2]

### Changed
- A pull's details show a column for every field the pull brings over — status,
  name, description, price, categories and every detail ePim sent — with "No
  change" where a field stays as it is, not just the fields that changed.
- The SKU has a column of its own, and the last column is a Raw link that opens
  the record exactly as ePim sent it on a page of its own.

## [1.15.1]

### Fixed
- Pack Size and Commodity Code no longer show on product pages.

## [1.15.0]

### Changed
- A pull's details are now a grid you can read at a glance: one row per product,
  one column per field that changed, each cell showing the new value with the old
  one struck through underneath, and "No change" where a field stays as it is.
  The product and its result stay put while you scroll across, and the record
  ePim sent opens under its product.
- Admin screens use design system 1.2.0.

## [1.14.2]

### Fixed
- Product weight in grams, pack sizes, outer carton and waste packaging details
  no longer show on product pages. They were meant to be hidden, but the rule only
  recognised the old way ePim sent them.
- Customer 4 accounts (and administrators) are charged the product's ECD special
  price from ePim again, instead of 40% of the list price.
- The ePim pull keeps the name a product already uses for a detail ("Bullet-1"
  rather than "Bullet 1"), so it no longer reports those as new or renames them.

## [1.14.1]

### Changed
- The Product import page and each pull's details now use the full width of the
  screen instead of a narrow column.

## [1.14.0]

### Added
- Products now come from ePim by the site pulling them, once a day at 02:00 and
  whenever you press Pull now, alongside ePim's push for now. Products are
  matched by SKU, archived or deleted ones are hidden, and nothing from ePim is
  saved to the media library.
- A Product import page under Products, for administrators, lists every pull and
  shows each product it added, updated or hid, with every changed field before
  and after and the record exactly as ePim sent it. Records are kept for 90 days.
- A "Set product pictures from ePim" switch, off until ePim's push is switched off,
  so the two do not fight over pictures during the changeover.
- Test mode, on to begin with: pulls record what they would add, update or hide and
  change nothing, so the feature can be checked before it touches live products.
- Pull one category: refresh the category list from ePim, pick a category, and pull
  just the products in it and under it.

## [1.13.0]

### Changed
- The product change log now keeps each product's last two updates from ePim or
  from staff, showing every changed field before and after. ePim shows as
  "ePim External API". Orders, other plugins and scheduled tasks are no longer
  recorded, and older history is cleared when the update installs.

## [1.12.3]

### Fixed
- The product change log and meta viewer no longer include SureRank's SEO checks,
  so the log only shows real product changes. Old SureRank entries are cleared
  when the update installs.

## [1.12.2]

### Fixed
- The featured image is now the first thumbnail in the gallery, not the last, so
  the last gallery picture (the dimensional drawing) comes last.

## [1.12.1]

### Added
- The product gallery widget can now take its pictures from the WooCommerce gallery
  (the media library) as well as ePim. Pick the source on the widget.
- Arrows on the main image that loop through every picture, and the
  [forum_product_gallery] shortcode for placing the gallery without Elementor.
- An enlarge button on the main image that opens the pictures full size over the
  page, with arrows, swipe and keyboard to move through them. Works on phones.

### Changed
- The featured image opens the gallery and sits last in the thumbnail strip, so
  stepping on from it runs through the gallery and back round.

## [1.11.1]

### Fixed
- Product bullets now show exactly as typed on the product. "IP44 Rating" no longer
  becomes "Ip44 rating".

## [1.11.0]

### Added
- Banner slider: an Elementor widget ("Forum: Banner slider") with the three designed
  slides built in. Every word, button, photo and panel colour is editable; it moves on by
  itself at a time you choose, and the arrows and dots always work. `[forum_banner]`
  places the designed slides anywhere without Elementor.

## [1.10.0]

### Added
- "The range" section on a Forum Page: enter each product's SKU and a one-line
  description, and the name, photo and link come from the product itself.

## [1.9.1]

### Fixed
- Forum Pages now match the design: content sits in a centred column on wide screens,
  the switch diagram and step drawings are in, the steps show one at a time, and every
  section is laid out as drawn.
- Without an Elementor template a Forum Page now runs the full width of the window
  instead of sitting in the theme's narrow column.
- Changes to the page's styling reach visitors straight away instead of waiting on a
  browser cache.

## [1.9.0]

### Added
- The Kinetic wireless switches page comes with the plugin, filled in and ready to edit
  under Forum Pages. It is added once; edit or delete it as you like.
- Every Forum Page has its own shortcode, shown in the Forum Pages list, so a page can be
  dropped into any Elementor page with `[forum_page id="…"]`.

## [1.8.0]

### Added
- Forum Pages: long-form support pages with every heading, paragraph, photo and button
  editable in one place, under Forum Pages in the menu.
- Each section of a Forum Page can be switched off, and the page numbers its sections and
  builds its "on this page" links from whichever ones are left.
- Drop `[forum_page]` into an Elementor template for Forum Pages and the site's own header
  and footer stay in charge of the page. See `docs/elementor-template.md`.
- The Forum Pages menu lists just the pages and Add New. Each page is edited from the
  list, and the menu shows the list as where you are while you edit.

## [1.7.1]

### Fixed
- The Save changes bar now sits along the bottom of the window on every admin screen, instead of coming to rest halfway up a short page.
- Every on/off toggle now sits on the right of the setting it switches, lined up down the right edge of the panel.
- A toggle you cannot use — because the plugin it needs is not active — now shows as unavailable rather than lighting up when you click it.

## [1.7.0]

### Changed
- The last three admin screens are on the shared BlueWorx admin design system: the product metadata section on the product edit page, the product change log, and Tools > Purge Product Images. Every screen the plugin draws now looks like the same plugin.
- The standalone metadata page and the purge tool run the full width of the screen.
- The purge tool shows its figures as counts rather than a wall of bold text, and long image lists scroll in place instead of pushing the page down.
- The change log's pager is the design system's, not WordPress's.
- The copy of the shared BlueWorx admin design is up to date with the Foundation.

### Removed
- The catch-up flag on the admin design check in CI. A screen that is not built from the design system now fails a pull request.

## [1.6.0]

### Added
- The plugin now updates itself on the site from a published release, the same way any other plugin updates. Nobody uploads a zip any more.
- Every change to the plugin is now checked automatically before it can be merged: coding standards, the version and changelog, what would ship to the site, and browser tests against a real WordPress.
- A script that builds the installable zip and refuses to hand over one that would not install.
- Uninstalling the plugin now removes the settings and the change-log table it created. It leaves everything else alone.

### Changed
- The functions the imported Code Snippets scripts declare are now prefixed, so they cannot collide with anything else on the site. If any of the matching entries are still switched on in the Code Snippets plugin, switch them off: with the names no longer clashing, both copies would run.
- Settings > BlueWorx Lab is rebuilt on the shared BlueWorx admin design system: a proper page header, one section per feature group instead of one long list, and a save bar that stays in view. Every feature still saves in one go, whichever section you are looking at.

## [1.5.5]

### Fixed
- "ECD special prices" no longer shows in the product attribute list on the website. The existing rule missed it because of how WooCommerce names the rows.

## [1.5.4]

### Changed
- The gallery widget is now called "Forum: Product Image Gallery" in the Elementor panel. Existing pages using it are unaffected.

## [1.5.3]

### Changed
- Product gallery: the featured image stays in the thumbnail row and is marked more clearly as the one currently showing.

## [1.5.1]

### Changed
- Search result SKUs now read "SKU: 12345678" in the same red as the shop listing cards.

## [1.5.0]

### Added
- Search results show the product SKU instead of the short description. Products without a SKU show nothing in its place.
- A "Show SKU in search results" toggle under Settings > BlueWorx Lab.

## [1.4.0]

### Added
- A "Main category breadcrumbs" toggle under Settings > BlueWorx Lab.

### Fixed
- Product breadcrumbs show the main category path again. Products also assigned to "Featured Products" were showing that path instead, because WooCommerce picks the category nested deepest rather than the one the connector sends first.

## [1.3.0]

### Added
- A "Log product pricing (debug)" feature. On single product pages it prints the current user role, the original vs live calculated price, and every role-based pricing tier to the browser console. It is visible to every visitor while switched on, so turn it off after debugging.
- A "Debug logging" panel at the top of Settings > BlueWorx Lab that groups the console-logging switches in one place.

## [1.2.1]

### Changed
- Aligned the plugin text domain with the plugin slug so all translatable strings resolve correctly.
- Hardened admin input handling (unslashing and sanitising query and form data) and documented the intentional direct database queries used by the change log and the image-purge tool.
- Switched the N/A attribute filter to `wp_strip_all_tags()` and added the missing translators comment.

## [1.2.0]

### Added
- A "ePim featured image" feature toggle under Settings > BlueWorx Lab.

### Changed
- The product gallery and the WooCommerce featured image load product imagery directly from the external ePim asset service, built from the product image IDs (`_thumbnail_id` and `_product_image_gallery`) — no media-library imports.
- Products with no image IDs, or a missing ePim asset, fall back to the bundled placeholder images.

## [1.1.1]

### Fixed
- The `[product_bullets]` shortcode renders custom (local) "Bullet" product attributes, not just the legacy global `pa_bullet-*` taxonomies.
- Bullets display in numeric order (Bullet 1, 2, 3…) regardless of the attribute order on the edit screen.

## [1.1.0]

### Added
- A control page under Settings > BlueWorx Lab to switch every feature on or off, with a confirmation prompt before switching anything off.
- The site's Code Snippets scripts, moved into the plugin verbatim as toggleable features: role-based pricing, hide prices/cart from guests, product bullets, fitting/datasheet/video buttons, product filter, hide internal and N/A attributes, restrict search to products, ACF account details, clean email footer, catalogue drag-ordering, the product image purge tool, and a user-role debug logger.
- Toggles for the product metadata viewer and the product change log.

### Changed
- Renamed the plugin to "BlueWorx Lab | Forum Lighting" and turned it into the site's single custom-functionality plugin. The product image gallery is now one feature among many.
- After updating, disable the matching entries in the Code Snippets plugin to avoid duplicate-function errors.

## [1.0.6]

### Added
- A full product change log with old and new values, identifying changes made by users, external APIs, imports, scheduled tasks and command-line jobs. It covers product details, WooCommerce metadata, variations, categories, tags, product types and product attributes.
- Copy metadata and Download JSON actions.

### Changed
- Metadata exports exclude WordPress editor, SEO and Elementor fields.

## [1.0.5]

### Added
- The last update date, time and editor on product screens and the WooCommerce product list.

## [1.0.4]

### Added
- A searchable Product Meta Data section on WooCommerce product edit pages, with a readable full-page view that opens in a new tab.

## [1.0.3]

### Changed
- Replaced the demo gallery images with bundled lighting-product placeholders, removing the external image-service dependency so demo images can never fail to load.

## [1.0.0]

### Added
- Initial release.
