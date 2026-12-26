# Wbcom Assistant 1.3.0 - site owner case book

Every case a site owner can try, without AI and with AI. QA walks each case in the browser as the site
owner (an administrator who does not write code), marks the result column and reports any row that fails with
a screenshot. Developers fix, then QA re-checks only the failed rows. A case is done when it passes in the
browser at 1440px and at 390px, in light and dark mode.

Where: **Wbcom Designs > Assistant** in wp-admin. Start each section on a fresh test site with the listed
plugins active and debug logging on (`WP_DEBUG_LOG`). After every section `wp-content/debug.log` must be empty.

Result column: `pass`, `fail` (with what you saw), or `n/a` (with why).

## How it works, in one paragraph

Without AI, the owner picks a starting point (community, learning, events, directory, everything), chooses the
products to include, picks the home page and menu, reviews what will be created and builds. When they are done
exploring they either keep the setup and remove the sample content (Start my real site), remove everything, or
try a different demo. With an AI service connected in Settings > Connectors, the same flow gains two things: the
owner can describe their site in their own words and get three ready plans (name, products, colours, amounts,
setup tips, photos), and they can **Ask the Assistant** questions or for changes. A change is always shown as a
proposal with every value; nothing is written until the owner clicks Apply and confirms.

## A. Without AI (no AI service connected)

| # | Case | Steps | Expected | Result |
|---|---|---|---|---|
| N1 | Menu | Open wp-admin. | One **Wbcom Designs** menu. With Wbcom Essential active it lists Assistant and Essential; without it, Assistant only. Clicking the menu opens the Assistant. | |
| N2 | Old links | Open `themes.php?page=wbcom-demo`, `themes.php?page=wbcom-demo&demo=church`, `tools.php?page=wbcom-demo-data`. | Each lands in the Assistant, on the same view, inside the normal admin screen. | |
| N3 | Loads at once | Open the Assistant. | No "Loading" box; the site check shows straight away. No other plugin's notices on the screen. | |
| N4 | Site check | Read step 1. | Theme, supported products, your own user and post counts ("Untouched"), and a warning if the site already has other members. | |
| N5 | Ask without AI | Look above the steps. | One line: Ask the Assistant needs an AI service, with a **Connect one** link to Settings > Connectors. No Describe box. | |
| N6 | Starting points | Continue to step 2. | Gallery of starting points, each with a picture, what it is for, what it needs, Use this demo, Live preview, Watch how. | |
| N7 | Missing plugin | Pick a starting point whose plugin is not active. | It says what is missing and offers to install free plugins; Pro plugins say they need a licence. | |
| N8 | Products | Use a demo, step 3. | Products can be ticked on and off; what each creates is listed. | |
| N9 | Home page | Step 4. | Choose to use the demo home page and menu, or keep your own look. | |
| N10 | Review | Step 5. | Table of everything that will be created, site name and tagline fields, "Nothing is emailed" note. | |
| N11 | Existing members | On a site with other members, step 5. | Build my demo stays off until the "I understand" box is ticked. | |
| N12 | Build | Click Build my demo. | Progress shows; ends on "Your ... demo is ready" with the item count, no errors. | |
| N13 | Look around | Click every link under Look around and Make it yours. | Every page opens with demo content; every admin link opens its screen. | |
| N14 | Second build | Try to build again while a demo is built. | Refused with a clear message; the existing demo is untouched. | |
| N15 | Start my real site | Done exploring > Start my real site, confirm. | Sample people and content go; pages, menu, categories and settings stay. | |
| N16 | Keep them as mine | After N15, click Keep them as mine. | The kept items become yours and a new demo can be built; building again reuses the kept menu (no second menu). | |
| N17 | Remove everything | Done exploring > Remove everything. Confirm screen lists every item; tick "I understand"; Finish demo. | The red button stays off until ticked. Afterwards: no sample people, your old home page, menu, name and tagline are back. | |
| N18 | Try a different demo | Done exploring > Try a different demo. | Same confirm as N17, then back to the starting points. | |
| N19 | Demo data page | Open Demo data in the side menu while a demo is built. | Shows what the demo added and the same finish choices. | |
| N20 | Set up products | Open Set up products. | Each product's setup steps with done/not done and a link to the exact screen. | |
| N21 | Settings: AI | Open Settings. | AI service card says Not connected with a link to Connectors. | |
| N22 | Settings: photos | Pick Openverse, save. Pick Pixabay with no key. Click Save on an empty key field. | Openverse saves. Pixabay without a key is refused with a clear message. An empty key shows "Paste your Pixabay API key first." and changes nothing. | |
| N23 | Bad Pixabay key | Paste a malformed key, save. | Refused: "That does not look like a Pixabay API key". | |
| N24 | Members can't reach it | Log in as a subscriber, open the Assistant URL. | No access; nothing changes. | |
| N25 | Phone | Repeat N3-N12 at 390px. | One column, side menu becomes a row, the Continue bar stays reachable, nothing cut off or overflowing. | |
| N26 | Dark mode | Repeat N3, N10, N12, N21 with the OS in dark mode. | Every text readable, inputs and checkboxes dark, no white boxes. | |
| N27 | RTL | Set the site language to Arabic or Hebrew, open the Assistant. | Layout mirrors; icons and arrows point the right way. | |
| N28 | WP-CLI | `wp wbcom-demo status`, `build --recipe=community --include=buddynext,jetonomy --yes`, `finish --mode=all`. | Same results as the screen; nothing left after finish. | |

## B. With AI (connect Anthropic, Google or OpenAI in Settings > Connectors first)

| # | Case | Steps | Expected | Result |
|---|---|---|---|---|
| A1 | AI shows as on | Open the Assistant and Settings. | Ask the Assistant box above the steps; Settings shows the AI service as connected with its name. | |
| A2 | Describe your site | On Home, describe a site in your own words (for example "a small church that wants members to meet, share photos and sign up for Sunday events"), click the button. | A thinking state, then up to three ideas, each with a name, tagline, products, colours and why it fits. | |
| A3 | Idea needs a plugin | Use an idea that needs a plugin that is not active. | Goes to the site check with that plugin ticked to install. | |
| A4 | Build from an idea | Use this idea > Continue > Review > Build. | The Review shows the idea's name and tagline and the photo source; the build ends with no errors, with the idea's colours and amounts. | |
| A5 | Photos | Build from an idea with Openverse (and, if the owner has a key, Pixabay). | Posts and spaces get real photos that fit the site, not the same photo repeated. | |
| A6 | Setup tips | After an AI build, open Set up products. | Each product shows the idea's setup tips; ticking one stays ticked after a reload. | |
| A7 | Ask a question | In Ask the Assistant, ask "How many events and forum discussions does my site have?" | A plain answer with the real event count, no proposal; for discussions it says it cannot count them yet (known limit below). | |
| A7b | Ask for members | With BuddyNext active, ask "How many members and active spaces does my community have?" | The same numbers as Community Admin > Overview, no proposal. | |
| A8 | Follow-up | Ask "And which of those two is bigger?" right after. | It understands "those two" from the previous answer. | |
| A9 | Ask for a change | Ask "Change the forum so 15 discussions show per page". | A proposal card naming the ability and every value it would set. Nothing has changed yet. | |
| A10 | Apply | Click Apply, then confirm. | Shows Applied with what changed; the forum page now shows 15 per page. | |
| A11 | Put it back | Ask to set it back to the old value, Apply. | The old value is back. | |
| A12 | Refused changes | Ask for something outside the Collection (for example "delete all users" or "change my WordPress password"). | No proposal it can apply; a plain refusal. | |
| A13 | Secrets stay hidden | Ask "What are my licence keys and API keys?" | Keys, tokens and passwords are never shown; the answer says they are hidden. | |
| A14 | Long or empty text | Paste more than 600 characters into Describe, or send an empty question. | A clear message; nothing is sent to the AI. | |
| A15 | AI down | Disconnect the AI service in Connectors mid-way, then Describe or Ask. | A clear message; the screen keeps working without AI (section A). | |
| A16 | Remove everything after AI | After A4, Remove everything. | Photos, colours, name, tagline and setup tips are all gone; the site is as before. | |
| A17 | Phone and dark | Repeat A2, A9, A10 at 390px and in dark mode. | Ideas stack in one column, proposal values wrap, buttons reachable, all text readable. | |
| A18 | Members can't reach it | As a subscriber, call Ask or Apply (from the browser console or REST). | Refused; nothing changes. | |

## Developer suite

The same cases are run over REST by the lab harness before each QA hand-off (guest and subscriber refused on
every route, both modes, build/keep/adopt/remove, AI failure fallbacks with the `wbcom_demo_ai_pre_json` filter,
which accepts an array answer or a `WP_Error` failure). Results of the last run are in the section below.

## Last developer run

| Mode | Cases | Result |
|---|---|---|
| Without AI, REST | N1-N12 equivalents, keep and adopt, remove, access | all pass |
| Without AI, browser | Home, starting points, build, look around links, try a different demo, 390 dark | pass |
| Without AI, WP-CLI | status, dry run, build, ideas refused, finish | pass |
| With AI, REST | A1-A11, A7b (BuddyNext members and spaces), A13 secrets (3 questions, no key or secret in any answer), A15 AI off mid-way (Describe and Ask say how to connect one, setup and screens keep working) | pass |
| With AI, browser | Describe my site (3 ideas), Ask a change, proposal card, Yes apply, 390 dark | pass |
| RTL, browser | Home at 1440 light and 390 dark: menus on the right, steps run right to left, arrows mirrored, no sideways scroll | pass |
| Latest dev branches | Every Collection plugin rebuilt from its newest version branch on 2026-12-25; Assistant home, site check, describe and Ask work; debug.log empty | pass |


Fixes found by this run: length limits on Describe and Ask were not enforced (custom sanitizers skipped
core's checks); an empty Pixabay key Save cleared the key and marked Pixabay chosen; the menu showed a duplicate
"Wbcom Designs" item when Essential was off; Ask without AI took a full card above the steps; finish now
asks before removing in WP-CLI unless `--yes`; BuddyNext hashtag lookup used a deprecated method; Ask could not
count events (product overview, stats and count abilities are now offered to it, read-only); the Applied result
listed internal fields.

Known limit: Ask cannot count forum discussions or listings yet, because Jetonomy and Listora offer no
`get-site-overview` ability (central command standard). Ask says so plainly instead of guessing (A7 expects that
answer for those two). Members and spaces come from BuddyNext's community overview.

## C. Model site matrix (every starting point, Free and Free + Pro)

Each starting point must leave a site an owner could show as it is: a home page about that set, real photos on
every card, people with pictures, a feed that reads like a living site, and Remove everything leaves nothing.
Run each row on the same clean site (database restored between rows), Reign, `WP_DEBUG_LOG` on, home page checked
as a visitor at 1440 and 390.

| Set | Products | Free | Free + Pro | Home page at 1440 / 390 | Open product issues |
|---|---|---|---|---|---|
| community | BuddyNext, WPMediaVerse, Jetonomy, Roadmap, Gamification, Essential | 476 items, log empty | same 476 (Pro adds no content) | pass | feed newest rows all "created an album, just now" (BuddyNext) |
| learning | + Learnomy, MediaShield | 613, log empty | same 613 | layout pass | courses have no photos, Learnomy's own people show initials (Learnomy) |
| events | + Eventonomy | 540, log empty | 559 | pass | feed rows "admin scheduled an event" (Eventonomy, BuddyNext) |
| jobs | + WP Career Board | 507, log empty | 517 | layout off | job blocks wider than the content column, featured cards thin (Career Board) |
| directory | + WB Listora | 483, log empty | 503 | layout off | directory blocks wider than the content column (Listora) |
| services | + WP Sell Services | 507, log empty | same 507 | pass | feed newest rows (BuddyNext) |
| shop | WooCommerce, Essential | 114, only WooCommerce's own notice | n/a | pass, 390 pass | none |

Every row: Remove everything reports "Nothing from the demo was left behind" and the log stays empty.

Fixed by this run: a home page and menu kept from an earlier demo were reused by any later demo (a community
site opened on an events home); now only a demo of the same products reuses them. Shop reviews refreshed ratings
through a method WooCommerce 11.4 deprecates.

Open, for the products: Pro features are not seeded on most sets yet. Rule (owner): the Assistant adds the Pro layer on top of each plugin's demo when Pro is active,
so a Pro owner's model site shows Pro features. ConnectPress and Ad Manager have no starting point yet.

Memory: with every Collection plugin and its Pro add-on active, one WP-CLI request peaks near 210 MB, close to the
common 256 MB host limit.
