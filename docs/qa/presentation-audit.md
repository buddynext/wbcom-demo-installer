# Presentation audit: everything the Assistant generates, section by section

The bar: a site owner can show the demo to a customer as it is. Every section is checked as a visitor, built
through the wizard in the browser (the path owners use; it swaps in the Wbcom Essential hero, numbers and call to
action), at 1440 and 390, light and dark, once without AI and once with AI (Describe my site, an idea, Build).

## What is checked in every section

- Purpose: the section says one thing a visitor of this kind of site cares about.
- Content: real-looking words, no placeholder, no internal or demo-tool wording; numbers are true.
- Pictures: every card has a photo or picture; nothing stretched, blurred or blank; no initials where a person
  should have a photo.
- Life: dates spread out, different people, no row repeated, nothing "just now" in a stack.
- Layout: lines up with the sections above and below; spacing matches; no orphan heading; no sideways scroll at 390.
- Action: a clear next step where one makes sense; links land on a real, filled page.
- Look: readable in light and dark; the palette and fonts of the chosen look.

## Sections

| # | Where | Section | Made by |
|---|---|---|---|
| H1 | Every page | Header: logo or site name, menu, search, dark toggle, login | Theme provider (logo, menu) |
| H2 | Every page | Footer: logo, widgets, copyright | Theme |
| P1 | Home | Hero: photo, title, line, two buttons | Lead product's `home()` hero, Essential hero block |
| P2 | Home | Numbers row | Each product's `stats`, Essential stats counter |
| P3 | Home | Lead product section (courses, events, jobs, listings, services, products) | Lead product's `sections` |
| P4 | Home | Forum: latest discussions | Jetonomy `sections` |
| P5 | Home | Meet the members | People / BuddyNext `people` |
| P6 | Home | What members are sharing | BuddyNext `crowd` |
| P7 | Home | Popular spaces | BuddyNext `crowd` |
| P8 | Home | Closing call to action | Lead product's hero `closing`, Essential CTA block |
| G1 | Try the demo | Who you can be, tour, what is included | Guide |
| S1 | About, Join, FAQ | Site pages | Pages provider (Essential) |
| S2 | Blog | Blog index and 6 posts | Pages provider (Essential) |
| X1 | Product screens | Each product's own archive and single pages, as linked from the menu | The products |

Results go in the table at the end, one row per starting point and mode.

## Results

### Community, without AI (Reign, 1440 and 390)

| Section | Before | Now |
|---|---|---|
| P3-P8 width | Middle sections at the theme's 840px column, hero and numbers at 1140px: two widths on one page | Every section at 1140px |
| P6 What members are sharing | Four "posted created an album, 10m ago" rows | Written posts, with the space named |
| P7 Popular spaces | Four cards, then a third copy of the hero buttons | Three cards in one row; the buttons stay in the hero and closing |
| Photos | 30 sample photos, none on the home page | "Photos from the members": a photo grid with a gallery link |
| Points | Leaderboard only in the menu | "Most helpful members": the top three, with a link to the leaderboard |
| H2 Footer | Empty in the lab (a kept earlier demo had filled the area) | Lab baseline cleaned; logo, about line and footer menu show |
| 390 | - | No sideways scroll; every section stacks |

Open, in the products: discussions all read "6 days ago" (Jetonomy sample dates); member names wrap in the
members block's four-across grid (BuddyNext block).

### Community, with AI ("a community for independent bakers and pastry chefs")

| Section | Before | Now |
|---|---|---|
| Order | Photos, discussions and points above the members, feed and spaces: an AI idea is no gallery demo, so the community did not lead | A build that is no gallery demo leads with its community when no other product brings a hero |
| P1 Hero, P6 feed | Default tech wording ("Your people, your spaces"; "#webperf"): one AI batch failed its output format and the sample text stayed | A failed batch is asked once more; hero, members text and feed read for bakers |
| Buttons | Hero and closing buttons in the palette's brand orange, every other button in its olive button colour | Hero and closing buttons use the theme's button colours |
| Idea card | "Sample content: WB Gamification: 10 members, 150 activity, ... 1 challenges" | Each amount named by what it counts: "150 earned points" |
| Photos | Installer photos (DJ desk, server rack) under "Photos from our bakers" | Open: Openverse finds matching photos with no account, but the default is the installer's photos (owner decision) |

### Learning, events, jobs, directory and services, without AI (Reign, 1440 and 390)

Each built from the wizard's "Use this demo", with the community, discussions, photos and points products active.

| Section | Before | Now |
|---|---|---|
| Meet the members | Learning: the newest members, so Learnomy's own students and instructors (no photos, initials only) | The demo's own people, picked by id, each with a photo |
| Sub-headings | "What members are sharing" and "Popular spaces" sat right under the card above them | Room above every sub-heading, like the gap between sections |
| Directory, services | A search bar with no heading, above "Browse by category" | "Find a place" / "Find a service": heading, then the search and the categories |
| Learning courses | Course cards show Learnomy's own covers (the course title on a colour) | Kept: Learnomy's chosen covers, made for its demo and bundled with it |
| 390 | - | No sideways scroll on learning and directory; the directory's type tabs scroll inside their own row |
| debug.log | - | Empty after every build |

Open:
- Shop: not checked yet; the lab has no WooCommerce.
- Discussions all read "6 days ago" (Jetonomy sample dates).
- The jobs "Featured opportunities" cards have no logos and the "View all jobs" link sits tight under them (Career Board block).
- One 404 on every page: the lab's older WPMediaVerse misses its icon file; the current release ships it.
- With AI: only the community starting point has been checked; the others follow.

### Shop, without AI, and jobs with AI ("a job board for restaurant and cafe staff in Lisbon")

| Section | Before | Now |
|---|---|---|
| Shop footer, About, Join, FAQ, blog | The community text on a store: "We are a community of designers...", "Join the community", "Ask in the forums" | A store version (content/niches/shop): "We are a small store for everyday things made to last", "Create your account", delivery and returns questions, care-guide posts |
| Shop products grid | Starts 22px right of its heading | Open: the theme indents every list with a margin (filed on the theme board) |
| AI: Suggest 3 site ideas | Failed: "Generation stopped due to token limit (3000)" | Room for three full ideas (6000); ideas come back |
| AI jobs home | - | Jobs lead, every section worded for Lisbon kitchens and cafes, one palette throughout, debug.log empty |
| AI jobs: venues, discussions | - | Open: products that build their own demo (Listora, Jetonomy) keep their own sample text (New York venues on a Lisbon site): the AI only rewrites what the installer can read before the build |

### Directory and events with AI ("a guide to Lisbon food markets and street-food stalls")

| Section | Before | Now |
|---|---|---|
| Places and events | Products that build their own demo kept their sample text: New York venues on a Lisbon site | Their text is rewritten as it is handed to the Assistant (wbcom_demo_content): Lisbon stalls, events at Mouraria and Alfama |
| Categories and places | The AI merged different values: nine neighbourhoods became one, Park/Beach/Garden all became "Market" | Two originals never become one text (prompt and check); 0 duplicates in 172 texts |
| Fallback | - | A part that fails the check keeps the sample text and the ready screen names the product |

Open: Listora's own photos are of New York; map pins keep the sample city; event times show the site's timezone (the lab is on EST); the ectoplasm palette mixes olive, orange and purple; the home feed shows written posts only, while the bar is a mixed feed (needs BuddyNext's activity wording fixed).
