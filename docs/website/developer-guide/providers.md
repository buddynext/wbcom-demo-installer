---
title: Providers, hooks and filters
---

Each product's sample content comes from a provider class. A provider can live in this plugin or in the product
itself, and a third-party plugin (WooCommerce, LearnDash, any other) is added the same way: one provider class and
one content file. Nothing in the engine, the wizard, Finish or the REST and WP-CLI commands changes.

## Register a provider

```php
add_action( 'wbcom_demo_register', function ( $registry ) {
	$registry->add( new My_Product_Demo_Provider() ); // extends WbcomDemo\Core\Provider
} );
```

Registering a provider with the id of a built-in one replaces it.

## What a provider declares

| Method | Required | Purpose |
|---|---|---|
| `id()` | yes | Short slug, also the name of its content file (`content/<id>.php`). |
| `label()`, `summary()`, `icon()` | yes / yes / no | Name, one-line summary and icon on the wizard card. |
| `available()` | yes | True when the product is active (check a class or constant). |
| `version()`, `min_version()` | no | The wizard marks the product "not supported" below the tested minimum. |
| `pro_label()` | no | "Pro add-on active" when the product's Pro is present. |
| `plan()` | yes | `object_type => [count, 'sample'\|'setup', label]`, shown on Review and in the Finish choices. Counts must equal what a build creates on this site: count terms with `missing_terms()`, the same rule `ensure_term()` builds with. |
| `steps()`, `run()` | yes | Small steps, each finishing well inside one request (chunk long lists). |
| `remove()` | yes | Delete one recorded object through the product's own delete function. |
| `settings()` | no | The product's best demo settings and its setup-complete flag (see below). |
| `reload_after_settings()` | no | Whether the content steps need a fresh request after `settings()` (see below). |
| `activation_redirects()` | no | The one-time "go to my setup wizard" redirects the product sets on activation; cleared when the owner opens this wizard and on build. |
| `menu_items()`, `front_page()` | no | Pages for the demo menu and the home page; menu pages get the theme's no-sidebar layout. |
| `home()` | no | The product's part of the demo home page: `hero`, `stats`, `sections`, `more`, and `lead` for when it is the site's main product. `lead` has `opening` (block markup shown first, in place of the photo and the numbers), `sections` (in place of the usual ones) and `skip` (ids of products to leave off the page). |
| `how_to_start()` | no | How a visitor gets going with the product, for a home page layout that shows steps: title, one line, then the steps. |
| `ai_promised( $content, $brief )` | no | Which of the product's own sample items take the names an AI idea promised, when it matters (Eventonomy: plain events, not online or sold out ones). |
| `ai_pictures()` | no | Full paths of pictures the product ships for its own demo. In an AI build the home page and the pages can use one that shows the site's subject. |
| `ai_fit( $content, $brief )` | no | Make the written content fit the site: its town, country and time zone, or nothing that only held for the sample (Eventonomy, Listora). `$brief` has `city`, `country`, `timezone`, `lat` and `lng`, empty or 0 when the owner named no place, and `renamed`, the texts the AI wrote. |
| `ai_skip_keys()` | no | Keys of the content the AI does not get, such as prices. A row can carry `filed_as` ("restaurant, Casual"): the AI is told it, and gives the row a name of that kind. |
| `guide()` | no | Steps for the "Try the demo" page: `member` and `owner` lists of `[ text, url ]` (empty url for a step without a link) and `accounts` as `[ user id, what this account shows ]` for the one-click switch cards. Step text lives in `content/<id>.php` under `guide`; use `People::user_id( $role )` for the accounts. |
| `handover()`, `late_types()`, `verify()` | no | Kept items handed to the owner, removal order, extra checks after Finish. |
| `order()` | no | Build order; a provider that needs another product's content runs after it. |

## Content

Sample content lives in `content/<id>.php`, which returns an array the provider reads with `$this->content()`. Keep
text, people and media references there, never in the class. Authors are indexes into the shared cast
(`content/people.php`), so the same 20 people appear across every product.

The `wbcom_demo_content` filter receives that array and the provider id. An add-on, a niche content pack or a
generated pack can replace or extend the content without touching the provider, as long as it keeps the same shape.

## Settings

`settings()` returns the options that present the product at its best, applied through the snapshot before its
content is built:

```php
public function settings(): array {
	return array(
		'myproduct_setup_complete'                => true,              // the flag its own wizard's Skip or Finish sets
		'myproduct_settings'                      => array( 'layout' => 'grid' ), // merged into an array option
		'transient:myproduct_notice_pending'      => null,              // a one-time notice transient, cleared only
	);
}
```

Set a setup-complete flag only when the demo already does what the wizard would (pages, categories); never to hide a
step the product still needs. "Start my real site" keeps these values; "Remove everything" restores every value the owner
has not changed since.

An array value is merged into the current option only when that option is already an array; a never-saved option
starts from the value given.

When a setting turns on something the product loads only on the next request (BuddyPress components), return `true`
from `reload_after_settings()` and make `plan()` and `steps()` count the content that setting enables. The wizard
runs every step in its own request anyway; WP-CLI, which runs the build in one process, carries on in a fresh one
after that settings step. The BuddyPress provider turns on Groups and Friends this way, and its first step creates
their tables and directory pages through BuddyPress's own install functions.

## Context helpers

| Helper | Use |
|---|---|
| `$ctx->people( $role )`, `$ctx->person( $i, $role )` | Sample people; roles: moderator, instructor, organizer, vendor, candidate, employer, reviewer, student, listing_owner, attendee, buyer. |
| `$ctx->date( $i, $n, $days )`, `$ctx->after( $date, $seq )` | Dates spread over past weeks; wrap creates that another product bridges in `Clock::set()`. |
| `$ctx->record( $provider, $type, $id, $kind )` | Record every created object in the ledger. |
| `$ctx->attachment( $rel, $author, $provider )`, `$ctx->media( $rel )` | Media from `media/`. |
| `$ctx->set()`, `$ctx->get()` | Pass ids between steps. |
| `$this->ensure_term( $name, $taxonomy, $ctx )`, `self::remove_unused_term( $id, $taxonomy )` | Create and record a term only when the site lacks it; remove it on Finish only while nothing uses it. |
| `$ctx->warn( $provider, $what, $error )` | Report a non-fatal problem to the wizard. |

## Rules

- Product APIs only: services, models, REST routes as the right user, core WordPress functions. No raw SQL on
  product tables.
- Create as the sample person a product credits (switch the current user), never as the site owner.
- Never touch existing users or content; a taken login is skipped, never adopted.
- Mail is quiet while a step runs and mail to sample people is always dropped.
- A product bug found while writing a provider is filed on that product's board and worked around here, with a
  comment naming the card.

## Done means

A new provider ships with: its content file, a `plan()` whose counts match what is created, a lab matrix case for
the product alone and inside its starting point, build with no warnings, Finish with nothing left, Remove everything
matching the site from before the build, and a browser check of every page it adds to the menu at 1440 and 390.

## Hooks and filters

| Hook | Type | Use |
|---|---|---|
| `wbcom_demo_register` | action | Register or replace providers. |
| `wbcom_demo_content` | filter | Replace or extend one provider's sample content. |
| `wbcom_demo_ai_guide` | filter | Change the writing guide the AI gets with one provider's text. It receives the guide and the provider id, or `site` for the whole site. Return an empty string to send none. A provider of your own has no guide until you return one. |
| `wbcom_demo_recipes` | filter | Add or change starting points. |
| `wbcom_demo_page_layout` | filter | Page meta that removes the sidebar on a product page for another theme. |
| `wbcom_demo_menu_locations` | filter | Theme menu locations the demo menu is assigned to. |
| `wbcom_demo_quiet_filters` | filter | Product notification filters switched off while building. |
| `wbcom_demo_provider_supported` | filter | Allow or block a provider for the active product version. |
| `wbcom_demo_other_demos` | filter | Report other demo data that would mix with this one. |
| `wbcom_demo_built` | action | Fires after a build, with the build id. |
| `wbcom_demo_finished` | action | Fires after a finish, with the report. |
| `wbcom_demo_return` | filter | Where the done screens send the owner: `array( 'url' => URL on this site, 'label' => link text )`, default Go to dashboard. |

Themes: see [Theme onboarding](theme-onboarding.md) for `wbcom_demo_status()`, `wbcom_demo_list()` and `&demo=` links.
