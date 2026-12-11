=== BlueWorx Lab | Forum Lighting ===
Contributors: blueworx
Tags: woocommerce, elementor, product gallery, product images, site functionality
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.27.0
License: GPLv2 or later

Site functionality plugin for Forum Lighting: one control centre to switch the WooCommerce gallery, metadata, pricing and more on or off.

== Description ==

Provides a new Elementor widget, "Forum: Product Image Gallery", that renders a
modern product gallery (main image, clickable thumbnails and looping arrows)
without relying on the native WooCommerce gallery output. The same gallery can
be placed anywhere with [forum_product_gallery].

* Auto-detects the current WooCommerce product.
* Pictures come from ePim (by image ID) or the WooCommerce gallery — pick the
  source on the widget, or with source="woocommerce" on the shortcode.
* The featured image opens the gallery and sits first in the thumbnails,
  followed by the gallery in its own order.
* Shows product and WooCommerce metadata in a searchable admin section.
* Copies metadata to the clipboard or downloads it as a JSON file.
* Keeps a full product change log for users, imports, and external APIs.
* Shows when each product was last updated and who edited it.
* Products with no pictures show bundled placeholders, so a page never breaks.
* Loads CSS/JS only on pages where the widget is used.
* Fully responsive and accessible. Vanilla JS, no jQuery dependency.

== Setup ==

1. Install and activate WooCommerce and Elementor (Pro optional).
2. Install and activate this plugin.
3. Edit a single product template (Templates > Theme Builder > Single Product,
   or any Elementor-built single product page).
4. Delete the existing "Product Images" (woocommerce-product-images.default)
   widget.
5. Drag in the "Forum: Product Image Gallery" widget from the WooCommerce / General
   category. Save.

== Changelog ==

= 1.27.0 =
* Product pictures now come from three ePim types, always in this order: Lifestyle Image, Image, Technical Drawing. Products that only use Image look the same as before.

= 1.26.1 =
* Product photos show again in the range section of forum pages, such as the Kinetic page.

= 1.26.0 =
* Small speed fixes. The two debug features (Log user role, Log product pricing) are now off unless someone switches them on, and are switched off on sites that had them on. The ePim image-worker script is answered before the rest of WordPress starts. Each product's fitting-instructions sheet is looked up once a day instead of on every page view. The feature switches are read in one go and kept in the settings WordPress loads for every page. Trade and admin prices are looked up from one short list of roles.
= 1.25.1 =
* No change for visitors. Added a check that a search for a code like "Cul-45729" or "ZN-29179-BLK", typed in any case, uses the quick code lookup. The slow times in the 1-2 December server report (320 and 60 seconds) match the old search that 1.24.3 and 1.24.4 replaced.

= 1.25.0 =
* An ePim pull is gentler on the server. It now works in shorter batches (about 5 seconds), rests 10 seconds between them, reads smaller pages from ePim (25 records), and finds each page's products in one database lookup instead of two for every product. Later batches are no longer started by a request to the site: they wait for the server's own timer. Site Health now says whether scheduled jobs run from the server's timer, and how to set it up if not. A pull waiting for its next batch is no longer failed as timed out.

= 1.24.4 =
* A search that finds no product code now reads the products once instead of twice. A code the shop's code list is out of date for is still found, and a code that only contains what was typed no longer wins over one that starts with it. A search inside a category is no longer emptied by a product in another category whose code starts with what was typed.

= 1.24.3 =
* Searching for a product code is fast again. It used to read every product on each search (minutes on the live shop, with the server working flat out); it now looks the code up in the shop's indexed code list first, checks it against the product's current code, and falls back to the products' own codes if that list is out of date. Codes that start with what was typed come first, then codes that contain it.

= 1.24.2 =
* Returning visitors start the site less often: browsers now keep the picture-saving script for a day instead of 6 hours. Switching the picture cache off takes up to a day to reach them.

= 1.24.1 =
* No change for visitors. Brings this branch up to date with 1.24.0; the 48-product limit fixes for blocks, shortcodes, attribute pages and small page sizes were already released in 1.23.1.

= 1.24.0 =
* The plugin installs its own new releases in the background, so nobody has to press Update. Other plugins' update settings are not touched.

= 1.23.1 =
* Every product can be reached again on pages cut down to 48 products: the pages follow on from each other, and lists with no page numbers keep the size they were set to.
* The 48 limit also covers shortcode product grids that have page numbers, and listings by colour or other attributes.

= 1.23.0 =
* Guests who follow an add-to-cart link go straight back to the page, and get no cart checks or mini-cart.
* Logged-in users get quick add-to-cart on shop pages; search engines are asked to stay off add-to-cart links.
* No shop page lists more than 48 products.

= 1.22.1 =
* Product pictures in order emails are small thumbnails again, so an order prints on one page.
* Administrator logins see the 60% trade price. Shop managers still see the ECD special price.

= 1.22.0 =
* Shop and category cards show the product SKU under its name again.
* Product pictures that are taller or wider than square now show whole and centred on the product page, instead of being cut off.

= 1.21.3 =
* Site search finds products by their code (SKU), even when the code on the site has a stray space in it.
* Long product names with no spaces wrap inside their card instead of running over the next one.

= 1.21.2 =
* Elementor product cards, such as Featured Products, name each ePim picture after its product for screen readers, instead of the picture number.

= 1.21.1 =
* The image purge keeps images a setting holds by number alone, such as the shop placeholder or a theme logo, and any image made for the site's emails.

= 1.21.0 =
* The image purge tool can also scan every image attached to nothing, and deletes those not used anywhere on the site.
* The purge keeps any image whose number is also a switched product's ePim picture, so deleting it cannot clear that product's main picture.

= 1.20.3 =
* The image purge scan runs in short steps, so it finishes on a large shop and the site stays responsive. It never deletes or unlinks a picture on a product using ePim pictures.

= 1.20.2 =
* Product cards built in Elementor, such as Featured Products on the home page, show ePim pictures again for products on ePim pictures.

= 1.20.1 =
* Clicking through a product's pictures shows each one straight away, then sharpens it once the larger picture arrives, instead of staying on the first picture.

= 1.20.0 =
* Product pages show sharper ePim pictures, up to 1200 pixels, on the main picture and when enlarged. Listings, cart and checkout keep the smaller pictures. If ePim cannot send the larger picture, the standard one shows instead.

= 1.19.3 =
* Opening or saving a product in the admin no longer removes the pictures the ePim pull gave it.

= 1.19.2 =
* Products whose pictures the ePim pull has set show their picture on the cart and checkout pages too.

= 1.19.1 =
* Products whose pictures the ePim pull has set show them on the product page, shop cards and cart, while other products keep their media library pictures. The shop can move over one category at a time.

= 1.19.0 =
* Visitors' browsers keep the ePim product images they have seen for up to 7 days, so pages stop downloading the same images again. Nothing is stored on the site. Switch it off under BlueWorx Lab > Product display.

= 1.18.1 =
* Photos in the "Where they work" cards fill their frame, with no gap underneath.

= 1.18.0 =
* The Kinetic page compares the six receivers in a table, filled from each
  product by SKU. New switch photo in "What they are"; "How they work" is
  back on with new step icons.

= 1.17.0 =
* The automatic pull runs weekly by default. Choose Daily, Weekly or Monthly
  in Product import's settings.

= 1.16.0 =
* The import brings the shop filters back: Colour, Lamp Type, IP Rating and
  Fitting Class are saved so the filter can use them, and show once on each
  product page.

= 1.15.3 =
* The "Last updated" column on the products list is readable again.
* Only the grid scrolls sideways on a pull's details, not the whole page.

= 1.15.2 =
* A pull's details show a column for every field pulled, with "No change" where
  nothing moves.
* The SKU has its own column, and a Raw link opens what ePim sent in a new tab.

= 1.15.1 =
* Pack Size and Commodity Code are hidden from product pages.

= 1.15.0 =
* A pull's details are a grid: one row per product, one column per changed field,
  with the old value under the new one and "No change" where nothing moves.

= 1.14.2 =
* Pack, carton and waste details are hidden from product pages again.
* Customer 4 accounts are charged their ECD special price again.
* The ePim pull keeps the site's own names for details like the bullets.

= 1.14.1 =
* The Product import page uses the full width of the screen.

= 1.14.0 =
* Products are pulled from ePim daily and on demand, matched by SKU, with a
  Product import page that records every pull product by product.
* Test mode (on to begin with) and a pull of one category at a time.

= 1.13.0 =
* The product change log keeps each product's last two updates from ePim or
  from staff, field by field. Older history is cleared on update.

= 1.12.3 =
* The product change log no longer records SureRank's SEO checks, so it only
  shows real product changes. Old SureRank entries are cleared on update.

= 1.12.2 =
* The featured image is now the first thumbnail in the gallery, not the last,
  so the last gallery picture (the dimensional drawing) comes last.

= 1.12.1 =
* The gallery widget can take its pictures from the WooCommerce gallery as well
  as ePim. Pick the source on the widget.
* Arrows on the main image loop through every picture; the featured image opens
  the gallery and sits last in the thumbnails.
* [forum_product_gallery] places the gallery without Elementor.
* An enlarge button opens the pictures full size over the page, with arrows,
  swipe and keyboard to move through them.

= 1.11.1 =
* Product bullets now show exactly as typed on the product. "IP44 Rating" no
  longer becomes "Ip44 rating".

= 1.8.0 =
* Forum Pages: long-form support pages with every heading, paragraph, photo and
  button editable in one place, under Forum Pages in the menu.
* Each section of a Forum Page can be switched off, and the page numbers its
  sections and builds its "on this page" links from whichever ones are left.
* Drop [forum_page] into an Elementor template for Forum Pages and the site's own
  header and footer stay in charge of the page.

= 1.7.1 =
* The Save changes bar now sits along the bottom of the window on every admin
  screen, instead of coming to rest halfway up a short page.
* Every on/off toggle now sits on the right of the setting it switches, lined
  up down the right edge of the panel.
* A toggle you cannot use, because the plugin it needs is not active, now shows
  as unavailable rather than lighting up when you click it.

= 1.7.0 =
* The last three admin screens now match the rest of the plugin: the product
  metadata section on the product edit page, the product change log, and
  Tools > Purge Product Images. Same buttons, same tables, same notices as
  Settings > BlueWorx Lab.
* The metadata page and the purge tool now run the full width of the screen.
* The purge tool reads its figures as plain counts rather than a wall of bold
  text, and the long image lists scroll in place instead of pushing the page
  down.

= 1.6.0 =
* Settings > BlueWorx Lab has been rebuilt on the shared BlueWorx admin design.
  Feature groups are now sections you switch between rather than one long list,
  and the Save button stays in view. Everything still saves in one go, whichever
  section you are looking at.
* The plugin now updates itself on the site from a published release, so nobody
  uploads a zip any more.
* Uninstalling the plugin now removes the settings and the change-log table it
  created, and leaves everything else alone.
* Every change to the plugin is now checked automatically before it can go out.
* IMPORTANT: the imported Code Snippets scripts now use their own function
  names. If any of the matching entries are still switched on in the Code
  Snippets plugin, switch them off - with the names no longer clashing, both
  copies would run.

= 1.5.5 =
* "ECD special prices" no longer shows in the product attribute list on the
  website. The existing rule missed it because of how WooCommerce names the
  rows.

= 1.5.4 =
* Gallery widget is now called "Forum: Product Image Gallery" in the Elementor
  panel. Existing pages using it are unaffected.

= 1.5.3 =
* Product gallery: the featured image stays in the thumbnail row and is
  marked more clearly as the one currently showing.

= 1.5.1 =
* Search result SKUs now read "SKU: 12345678" in the same red as the shop
  listing cards.

= 1.5.0 =
* Search results now show the product SKU instead of the short description.
  Products without a SKU show nothing in its place.
* Added a "Show SKU in search results" toggle under Settings > BlueWorx Lab.

= 1.4.0 =
* Product breadcrumbs now show the main category path again. Products also
  assigned to "Featured Products" were showing that path instead, because
  WooCommerce picks the category nested deepest rather than the one the
  connector sends first.
* Added a "Main category breadcrumbs" toggle under Settings > BlueWorx Lab.

= 1.3.0 =
* Added a "Log product pricing (debug)" feature. On single product pages it
  prints the current user role, the original vs live calculated price, and
  every role-based pricing tier to the browser console. Reminder: visible to
  every visitor while switched on, so turn it off after debugging.
* Added a "Debug logging" panel at the top of Settings > BlueWorx Lab that
  groups the console-logging switches (user role, product pricing) in one
  place for quick on/off toggling while troubleshooting.

= 1.2.1 =
* Aligned the plugin text domain with the plugin slug so all translatable
  strings resolve correctly.
* Hardened admin input handling (unslashing and sanitising query and form
  data) and documented the intentional direct database queries used by the
  change log and the image-purge tool.
* Switched the N/A attribute filter to wp_strip_all_tags() and added the
  missing translators comment.

= 1.2.0 =
* Product gallery and the WooCommerce featured image now load product imagery
  directly from the external ePim asset service, built from the product image
  IDs (_thumbnail_id and _product_image_gallery) — no media-library imports.
* Added a "ePim featured image" feature toggle under Settings > BlueWorx Lab.
* Products with no image IDs (or a missing ePim asset) fall back to the bundled
  placeholder images.

= 1.1.1 =
* Fixed the [product_bullets] shortcode so it renders custom (local) "Bullet"
  product attributes, not just the legacy global pa_bullet-* taxonomies.
* Bullets now display in numeric order (Bullet 1, 2, 3...) regardless of the
  attribute order on the edit screen.

= 1.1.0 =
* Renamed the plugin to "BlueWorx Lab | Forum Lighting" and turned it into the
  site's single custom-functionality plugin. The product image gallery is now
  one feature among many.
* Added a control page under Settings > BlueWorx Lab to switch every feature on
  or off, with a confirmation prompt before switching anything off.
* Moved the site's Code Snippets scripts into the plugin (verbatim) as
  toggleable features: role-based pricing, hide prices/cart from guests,
  product bullets, fitting/datasheet/video buttons, product filter, hide
  internal and N/A attributes, restrict search to products, ACF account
  details, clean email footer, catalogue drag-ordering, the product image
  purge tool, and a user-role debug logger.
* The product metadata viewer and product change log are now toggleable too.
* IMPORTANT: after updating, disable the matching entries in the Code Snippets
  plugin to avoid duplicate-function errors.

= 1.0.6 =
* Added a full product change log with old and new values.
* Identifies changes made by users, external APIs, imports, scheduled tasks,
  and command-line jobs.
* Includes changes to product details, WooCommerce metadata, variations,
  categories, tags, product types, and product attributes.
* Added Copy metadata and Download JSON actions.
* Metadata exports now exclude WordPress editor, SEO, and Elementor fields.

= 1.0.5 =
* Added the last update date, time, and editor to product screens and the
  WooCommerce product list.

= 1.0.4 =
* Added a searchable Product Meta Data section to WooCommerce product edit
  pages, with a readable full-page view that opens in a new tab.

= 1.0.3 =
* Replaced the demo gallery images with bundled lighting-product placeholders
  (self-contained SVGs themed for a wholesale lighting supplier). Removes the
  external image-service dependency so demo images can never fail to load.

= 1.0.0 =
* Initial release.
