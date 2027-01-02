=== Wbcom Assistant ===
Contributors: wbcomdesigns, vapvarun
Tags: demo content, sample data, community, setup wizard, buddynext
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See your Wbcom products working with believable sample content in a few minutes, then remove the samples and keep your setup.

== Description ==

Wbcom Assistant sets up a believable demo of every Wbcom product you have active, from one screen under Wbcom Designs > Assistant. It is made for a fresh site you use to show or try the products: a new install, a staging copy or a sandbox.

* One cast of 20 sample people is shared by every product, so the same person posts in the feed, teaches a course, runs an event and sells a service.
* Pick a starting point (Community, Learning community, Events community, Job board community, Directory, Services marketplace, or Everything I have), switch products on or off, choose whether to set your home page, menu and logo, and review exactly what will be created.
* Dates are spread over the last two months so feeds, forums and leaderboards read like a real community.
* Nothing is emailed. Sample people never receive mail, now or later.
* Each product's own setup is finished and its pages are shown without sidebars, so there are no setup wizards or reminders waiting after the build.
* Works with any mix of free products and Pro add-ons.
* Your own users and content are never changed. On a site that already has other members, blog posts or comments, the build waits for your explicit confirmation.

When you are ready, Start my real site removes the sample people and everything they made and keeps the settings, pages, menus, spaces, categories and plans as yours. You can also choose per product what stays, or remove everything and put back your previous home page, menu and logo. A short report shows what was removed and what is still on the site.

Supported products: BuddyNext, WPMediaVerse, Jetonomy, Learnomy, Eventonomy, WP Career Board, WB Listora, WP Sell Services, MediaShield, Product Roadmap, WB Gamification, WB Member Blog and Wbcom Essential (with their Pro add-ons active); BuddyPress, BuddyBoss Platform and PeepSo; WooCommerce, Dokan, WCFM Marketplace, WC Vendors, LearnDash, Tutor LMS, LifterLMS, Sensei LMS, GeoDirectory and WP Job Manager, with the Reign add-on for each. Themes: Reign, BuddyX, BuddyX Pro or any theme. Paid plugins (Reign add-ons, LearnDash, BuddyBoss Platform, PeepSo, Pro add-ons) are bought, installed and licensed by you; the installer sets up the free ones.

Requirements: WordPress 6.5 or later, PHP 8.1 or later, and a PHP memory limit of 256 MB (for example `define( 'WP_MEMORY_LIMIT', '256M' );` in wp-config.php). With every product and its Pro add-on active, WordPress itself needs most of that before a demo step starts.

= For developers =

Everything the wizard does is also available from WP-CLI:

* `wp wbcom-demo status`
* `wp wbcom-demo build --recipe=community [--include=buddynext,jetonomy] [--keep-look] [--dry-run] [--yes]`
* `wp wbcom-demo finish [--mode=keep|all] [--keep=learnomy:course] [--dry-run]`
* `wp wbcom-demo verify`

Products and add-ons can register or replace a provider on the `wbcom_demo_register` action, and replace sample content with the `wbcom_demo_content` filter.

== Frequently Asked Questions ==

= Can I run it on my live site? =

It is made for a fresh site. On a site people already use, the sample people would appear next to your real members until you finish the demo. If the site already has other members, blog posts or comments, the site check warns you and the build waits until you confirm.

= Will it change my existing users or posts? =

No. It only creates its own sample people and content, and removing the demo removes only what it created. A sample space, forum, event, page or menu that you or your members added to stays.

= Does it send email? =

No. All mail is held while it builds or finishes, and mail to sample people is never sent.

= What happens if I deactivate a product before finishing the demo? =

That product's sample content waits, and the sample people who made it stay, until you activate the product again and choose Continue removing.

= Can I delete the plugin after finishing the demo? =

Yes. Nothing you kept depends on it. If sample content is still on the site, uninstalling keeps the plugin's record of it so reinstalling can still finish the demo.

== Changelog ==

= 1.3.1 - January 2027 =

* New      - AI clients can run the Assistant through the WordPress Abilities API: list and preview demos, build one step by step, finish it and check the result. Administrators only; a build and a removal need the owner's agreement.
* New      - WB Member Blog 4.7.0 can be part of a demo: posts by the sample people with photos and comments, posts waiting for review, and a writer on Try the demo. Ask the Assistant can read and change its settings.
* New      - With a Pro add-on active, the demo shows what it adds: BuddyNext Pro membership plans, polls, reactions and badges in Jetonomy Pro forums, a photo challenge, a battle and shared documents (with their own menu link) in WPMediaVerse Pro, and cohorts, learning paths, team spaces, assignments and timed lessons in Learnomy Pro.
* New      - Describe your site and the Assistant works out what belongs on it. It asks up to three short questions when something is unclear, and everything you asked for is on the home page.
* New      - AI builds use one of our ready home page layouts, chosen for your kind of site, so different ideas look different.
* New      - A members-only demo: visitors see the home page and sign-in, and nothing else. It uses BuddyNext's private community setting.
* New      - Colour looks on BuddyX and BuddyX Pro, not only on Reign. The Night look uses the theme's own dark mode.
* Improve  - Each demo's home page opens with what its main product does: job search beside the newest roles, places on a map, a month of events, courses with prices, sellers to hire, or what members are posting. The photo and the row of numbers that every demo shared are gone.
* Improve  - The home page of an events site opens with who meets and what they do, and the next event as a card over its photo (the card needs Eventonomy 2.2.3). Visitors can join or browse from there.
* Improve  - A site without a logo gets a placeholder one in its main color, beside the name, in the footer and as the browser tab's icon. Your own logo takes its place in the header; the footer then shows the site's name.
* Improve  - Every page of a new demo is 1440px wide and starts and ends where the header does on BuddyX, BuddyX Pro and Reign: home, community, forum, courses, jobs and footer. Long texts stay narrow, and a width you chose yourself stays (the forum needs Jetonomy 2.2.3).
* Improve  - The footer comes in four designs, chosen for your kind of site: link columns, a light one, a single row, or one large sentence with a Join button. It says what the site is about, and you edit it under Appearance > Widgets (needs BuddyX or BuddyX Pro 5.3.3, or Reign 8.2.1). Footer widgets you already have stay.
* Improve  - When another product leads the home page, the community is one section: four members, the latest posts and the spaces. The last section invites visitors to join.
* Improve  - About and Join open with the words beside a photo and a join button, and the member who is quoted on About has a face.
* Improve  - A directory opens with its search and three places; the map comes after the categories.
* Improve  - BuddyX Pro: section headings are bolder.
* Improve  - Coloured bands on the home page take a soft tint of the site's main color.
* Improve  - Start my real site ends the demo: what stays is yours, and nothing can reset the site afterwards. The separate "Keep them as mine" step and the `wp wbcom-demo adopt` command are gone.
* Improve  - The finish screen links to Try the demo first. Ask names the page a change is for before you confirm it, and links to the page afterwards.
* Improve  - Removing demo content asks a second time and says how many items go. Each choice has one name on every screen.
* Improve  - Without AI, the community part of an events, courses, jobs, places or services home page is written for that kind of site and shows groups that fit any subject.
* Improve  - When the AI cannot write your texts, the finish screen says so once, at the top, with the reason, and the home page shows texts that fit any subject.
* Improve  - When the AI service is busy or does not take your key, the message says what to do next.
* Improve  - Without AI, About us describes your kind of site.
* Fix      - The build screen asks you to keep the page open. It said the build goes on without you.
* Fix      - On BuddyX, Remove everything no longer says you changed your home page, menu or logo when you did not.
* Fix      - A home page you chose yourself during the demo stays your home page after Remove everything.
* Fix      - On a photo, a black or dark blue main button is white with dark words, so it stands out.
* Fix      - Without AI, a courses home page no longer opens with a company-only course that visitors cannot join.
* Fix      - On an AI job board, companies and jobs no longer keep our samples' pay, industry, size and website, and the build no longer ends with "3 could not be created" for their logos.
* Fix      - On an AI site, the line about each sample member reads right in every language and names a town only when you gave one.
* Fix      - On an AI site, a renamed forum gets its web address from its new name, as groups do.
* Fix      - A demo built from an AI idea has its courses and events. The build ran out of memory on Learnomy and Eventonomy and left them empty.
* Fix      - Photos from Openverse fit your site: the build searches for what the site is about, at most 8 times, and skips files over 2 MB. Most photos could not be fetched, because Openverse answers only 10 searches a day.
* Fix      - A second demo makes its own spaces, forums, home page, menu, pages and blog. It used the ones you kept from the demo before, so a book club opened on a yoga home page and its Blog page was empty.
* Fix      - The site check and the finish screen say when your site uses Plain links, with one click to use Post name links. It checks that pages open, and puts the links back when they do not. Forum, member, space, event view and category pages showed "not found".
* Fix      - While you describe your site for the AI, that is the only box to type in, and a message about it shows in the same box.
* Fix      - On phones all four Assistant sections are in view, and every button is easy to tap.
* Fix      - Removing a demo keeps a space, forum or event that your members posted in, started a topic in or signed up for (events need Eventonomy 2.2.3), and names it in the report. Those posts were deleted with it.
* Fix      - Removing a demo keeps a menu you added links to, and a page or post you edited. They were deleted.
* Fix      - Removing a demo keeps a product, course, event or other sample photo that you use on your own page, post or product, in a product gallery and on a draft too. It was deleted.
* Fix      - Remove everything puts the theme settings back on the theme the demo was built on, also when you switched themes since. The old theme kept the demo's look.
* Fix      - Remove everything also takes the demo's Home page when you removed part of the demo before. It stayed.
* Fix      - Let me choose removes the sample people once nothing they made stays, and says so before a choice ends the demo.
* Fix      - WP Sell Services: the sample people's wallet rows go with them, and each service category has its own icon.
* Fix      - The demo names the points page Leaderboard, and sample course categories have clean web addresses.
* Fix      - 27 sample photos were replaced with public domain (CC0) photos whose creator and source are listed in media/CREDITS.json. A demo you already loaded keeps its photos until you remove it and load it again.
* Fix      - A demo built on one course or marketplace plugin says so when another is active, before you build. A LifterLMS demo beside an active Tutor LMS left the Courses page empty.
* Fix      - Store demos with BuddyNext: each WCFM and Dokan store shows its owner's photo; it was a placeholder icon.
* Fix      - Store demos: two sellers had reviewed their own products.
* Improve  - WCFM demo: each store has the reviews and stars of its products; it showed five grey stars.
* Fix      - Right-to-left sites: the words on photos and in page sections start at the page's edge.
* Fix      - Store demo: the footer has a line about the shop and links to every product category, and See all products has room above it.
* Fix      - A sample photo's post in the community feed has the photo's own date, so its comments are no longer older than the post.
* Improve  - Ask the Assistant changes a display setting (items per page, columns, layout, a color) at once and shows the old value, the new value and where it is. Every other change waits until you confirm it twice.
* Fix      - Store demos: the finish screen says when no payment method is switched on, and offers Cash on delivery or a link to choose your own; checkout ended in an error.
* Fix      - Dark mode: buttons and other filled parts of the Assistant are deep blue with white text; they were pale blue with dark text.
* Improve  - Demos built on BuddyPress, PeepSo, GeoDirectory, LearnDash, LifterLMS, Sensei, Tutor LMS, WP Job Manager and WooCommerce marketplaces have the same home page layout as ours: one link beside each heading, and topics as equal cards.
* Fix      - WP Job Manager demo: the home page lists jobs with their company, logo, place and salary; each salary shows its own currency and period; and the Post a Job and Job Dashboard pages are made when its setup was skipped.
* Improve  - With MediaShield and Learnomy in one demo, the film in the photography course plays as a protected video (needs Learnomy 2.5.1).
* Fix      - The Products step shows how many courses, events and listings the demo makes; it counted an older set.
* Improve  - The sample people teach and take the courses; Learnomy no longer adds nine people of its own (needs Learnomy 2.5.1).
* Fix      - AI builds: when the AI's answer is too long, the Assistant asks again in smaller parts. If some texts are still our samples, the finish screen names the product, and the home page leaves out member posts about another subject.
* Fix      - AI builds: a forum or space no longer gets the same name as an event or another product's item.
* Improve  - AI builds: the home page and the pages can show a photo from your active products when it fits your site better.
* Improve  - On BuddyX 5.3.3 a demo uses a slim header: a logo up to 40 pixels high, and Log in and Register as buttons. On BuddyX Pro a long site name shows in full on phones.
* Improve  - AI builds: courses, categories and teachers fit your business (needs Learnomy 2.5.1), and when a photo cannot be downloaded the next result is tried.
* Improve  - BuddyNext demos: sample profiles show an age on About, never the full birth date. Remove everything puts the Birth Date setting back.
* Improve  - Before a removal, the list names each space, forum, event, page and menu that stays because you or a member uses it, and the number of items is exact (events need Eventonomy 2.2.3).
* Fix      - After Start my real site every forum was locked and nobody could start a topic. Kept forums now belong to you and stay open.
* Fix      - The site check says when WordPress cannot save pictures on your site, and the build waits until it can. Every picture that could not be added is named in the report.
* Fix      - Each sample Space category has its own icon; all showed a house.
* Fix      - Building a demo gives you no points, so the sample people lead the leaderboard.
* Fix      - After Start my real site the home page keeps no "Learn from people who do the work" heading with nothing under it.
* Fix      - The Products and Review steps say "20 directory listings".
* Fix      - Ask the Assistant shows what an applied change did in plain words instead of code.
* Improve  - Ask the Assistant works with WP Sell Services 2.1.1, ConnectPress 1.4.1, Kanbanomy 1.3.1, Product Roadmap 1.8.3 and WB Ad Manager 3.2.2: their set-up, settings and totals; MediaShield needs 1.4.7.
* Improve  - Ask the Assistant: a page it makes is always a draft, with its headings written for your site and a picture from your Media Library when one fits.
* Fix      - Ask the Assistant: a link to a settings screen in an answer can be clicked; it was printed as code. Links to other sites stay plain text.
* Fix      - Store demos: after Start my real site the home page no longer lists the sample sellers' stores, whose links led nowhere.
* Fix      - Remove everything no longer announces your Hello world! post as new, so your feed and points stay as they were.
* Fix      - Your own mix without BuddyNext: jobs, places or courses open the home page, not the forum.
* Fix      - LifterLMS demo: no page numbers under the three courses on the home page.
* Improve  - AI builds: the AI gets a short writing guide for each product and one for the whole site, so jobs, courses, places and posts read like a real site of that kind.
* Fix      - AI builds: every item named under "Your site will have" is on the finished site under that name, and sample events about other subjects are replaced, with a photo that fits.
* Fix      - AI builds: an event named under "Your site will have" is on the day and at the time that line says, online or at a venue, and every event has a photo.
* Fix      - AI builds: no sample text talks about a part your site does not have, such as a roadmap.
* Fix      - The AI turning down a request is explained in plain words; it showed a technical error.
* Fix      - Eventonomy's emails no longer keep the demo's name as their sender after Remove everything.
* Fix      - AI builds: events carry the town, country and time zone of your site. They were in US cities on US time, and an evening event could show on the next day in the calendar.
* Fix      - AI sites: a directory has places of your own town, with their own reviews and fitting photos, on a map of your town and in your country's currency. It kept New York places, phone numbers and prices. Needs WB Listora 2.3.4.
* Improve  - AI sites: a place you were promised by name that fits no sample listing is named on the finish screen, so you can add it.
* Improve  - AI builds: when your site still has the default UTC time, its timezone is set to that of the place you described. Remove everything puts it back.
* Improve  - AI builds: the Review step says how long the build takes with the AI, and the button that installs or activates missing products sits beside your idea.
* Fix      - BuddyX demos: the name shows once in the header, the menu has room for its links, and the logo reads in dark mode.
* Fix      - Start my real site puts your own site name and tagline back after an AI build too. A name you typed yourself stays.
* Fix      - After Start my real site the pages no longer quote a sample member or say the demo's name, and About has no empty list of blog posts. A page you edited keeps your words.
* Fix      - Members-only demos: members who are signed in no longer see buttons to create an account or log in; the buttons open the community.
* Fix      - A demo on a site whose footer already has widgets: its text is readable. It could be dark on dark.
* Fix      - A second demo on a site that kept the first one has its links in the footer, and the site's name there once.
* Fix      - On BuddyX and BuddyX Pro the event pages show their title once.
* Improve  - AI sites: the AI reads what each picture shows, so events, groups and posts get photos that fit, and posts are about the group they are in.
* Improve  - AI sites: a description without a subject is asked what the site is about.
* Fix      - AI sites: the Join button opens the community's own sign-up when another product has one too.
* Fix      - AI sites: a group's web address follows its name, and a morning event starts in the morning.
* Fix      - AI sites: no town is made up when you named none.
* Fix      - AI builds: an event called First Saturday or Last Friday is on that day of the month.
* Fix      - AI builds: when the AI's answer arrives in a form that cannot be read, the Assistant asks again in smaller parts and explains it in plain words.
* Fix      - The finish screen no longer says that an earlier demo was removed when there was none.
* Improve  - Ask the Assistant can change the design of BuddyX and BuddyX Pro 5.3.3: colors, fonts, logo, menus and page layouts.
* Dev      - New ability `wbcom-demo/get-writing-guide` and filter `wbcom_demo_ai_guide`.
* Dev      - `wp wbcom-demo build` says when a product named in --include is left out.
* Dev      - The build stops when a shipped sample photo has no credit, or when a demo names a photo that is not shipped.

= 1.3.0 - December 2026 =

* New      - Automatic updates from Wbcom Designs, with no licence key to enter.
* New      - Listora, Eventonomy, WB Gamification and Learnomy set themselves up and add their own demo content, and Remove everything asks each one to take its content back.
* New      - On Reign, every demo comes with its own colours and fonts, and you can pick one of three looks before you build, with or without AI.
* New      - AI site ideas now include a look, how much sample content of each kind, and where to set each product up for that kind of site. You see all of it before you build.
* New      - Photos that match your site, from Openverse (no account) or Pixabay (your own free API key), with each photographer's credit in the caption. They go with Remove everything.
* New      - Set up products lists each product's own setup steps, with the AI plan's tips beside them to tick off.
* New      - Settings shows the connected AI service and saves your photo choice and Pixabay key.
* New      - Ask the Assistant on Home: ask in plain words what is left to set up or how something works; it reads each product's own settings to answer, and any change it suggests waits for you to apply it.
* Improve  - The Assistant opens inside the normal admin screen with your site already loaded, in the same layout and colours as the Wbcom Essential panel, light and dark.
* Improve  - Without an AI service, Ask the Assistant is one line with a Connect one link, so the demo steps come first.
* Improve  - Wbcom Assistant now sits first in the shared Wbcom Designs menu, beside Wbcom Essential, with Home, Set up products, Demo data and Settings inside. Old Appearance and Tools links still work.
* Improve  - The plugin is now called Wbcom Assistant. The folder, settings and WP-CLI commands are unchanged, so it updates in place.
* Improve  - Demo pages share one design: full-width sections with a heading, one sentence and one link each, the product's blocks at their best settings, and a footer with a short menu per area.
* Improve  - Demos of Wbcom products use the product's own logo, dark logo and site icon. Type your own site name to leave them out; Start my real site brings your name and logo back.
* Improve  - The demo menu reads like a live site: community and other pages in dropdowns, and Reign's side panel gets its own member and visitor menus.
* Improve  - The Try the demo page is for administrators. The wbcom_demo_guide_public filter opens it to visitors on a public demo site.
* Improve  - Demo Home, About and Join pages share one page header, and posts, author pages and the store account show without a sidebar while the demo is on.
* Improve  - Free Wbcom products install from our store. Wbcom Essential falls back to its GitHub release when the store cannot deliver it.
* Fix      - The AI service list names only the services that have a key, not every one WordPress knows about.
* Fix      - Describe my site and Ask the Assistant refuse text over their length limit before anything is sent to the AI service.
* Fix      - Ask the Assistant can answer how many events, courses, videos, media items, members and spaces the site has.
* Fix      - A home page and menu kept from an earlier demo are used again only by a demo of the same products, so a new demo always gets a home page about it.
* Fix      - Shop reviews update product ratings without a WooCommerce 11.4 deprecation notice.
* Fix      - Saving an empty Pixabay key asks for the key instead of removing the saved one.
* Fix      - With Wbcom Essential off, the Wbcom Designs menu no longer lists itself as a second item.
* Fix      - The Applied note after an Ask change lists only what changed.
* Fix      - BuddyNext 1.3.1 and later: demo hashtags are read without a deprecation notice.
* Fix      - Home page sections are as wide as the hero, so job, listing and other product blocks line up with the headings above them.
* Fix      - The chosen option on the Home page and Photos steps shows as chosen, and on phones the section row moves to the open section.
* Fix      - Set up products no longer writes notices to the debug log for a product version without its own setup steps.
* Fix      - The Try the demo page no longer fails on sites running Learnomy 2.4 or later with MediaShield.
* Fix      - WP Sell Services sample orders are marked as test orders, so the demo keeps its Test payment method on WP Sell Services 2.0 and later.
* Fix      - After Start my real site, the kept home page no longer shows sample product counts on its category tiles.
* Fix      - The "See your site with sample content" notice shows on the Dashboard only, and waits until a product's own setup is finished.
* Fix      - WP-CLI warns about a PHP memory limit under 256 MB even when the command lifts the limit while it runs.
* Fix      - Community demo photos import again with WPMediaVerse 2.8 and later.
* Fix      - The Review step no longer lists BuddyNext photos and albums when WPMediaVerse is off.
* Fix      - WB Gamification 1.7 and later: the demo opens rewards to members, and Remove everything restores your Live setting.
* Fix      - Learnomy's test payment method is only turned on when no live Stripe or PayPal gateway is taking payments.
* Fix      - Directory demo reviews are dated over the past weeks instead of all reading "minutes ago".
* Fix      - The report after Remove everything names the logs that WB Listora Pro and Career Board keep.
* Fix      - After Start my real site, the report says where to remove the rest later: Wbcom Designs > Assistant > Demo data.
* Fix      - Ask the Assistant also reads and changes WP Career Board's settings and setup steps.
* Fix      - The Listora setup guide shows the listing plans step only when WB Listora Pro provides plans.
* Dev      - wp wbcom-demo finish asks before removing anything; pass --yes to skip the question.
* Dev      - The wbcom_demo_ai_pre_json filter can return a WP_Error to test a failed AI call.
* Dev      - The release zip compresses every file, so store uploads are not blocked by the firewall.

= 1.2.0 - November 2026 =

Demos that look finished, link straight to one demo, and show how each is set up.

* New      - Watch how on each demo card plays the film of that demo being set up on your theme, and the ready screen links the film on taking it live.
* New      - A link with &demo=<id> opens Set up your site on that one demo, ready to set up in one click, so a theme's Build this site button lands on the demo the owner chose.
* New      - On a site without BuddyX Pro or Reign, the BuddyX demos install the free BuddyX theme from WordPress.org and switch it on last. On any other theme a note says so and opens them.
* New      - Try the demo installs User Switching, so Explore as signs you in as the sample person.
* New      - Every Learnomy course has an end-of-course quiz, already taken and graded by sample students.
* Improve  - Home pages open with a full-width hero, About and Join are styled, and the demo has a footer with its own menu.
* Improve  - Community demos open on the community: hero, numbers and members lead the home page.
* Improve  - The demo menu groups pages under Community, Explore and About, with the demo's own product (Courses on a course site) top-level.
* Fix      - A course, events, jobs, directory, services or store demo no longer gets the BuddyNext logo; the header keeps the site name.
* Improve  - Events run over the next eight weeks with one recent past event, and they are approved so RSVPs land.
* Improve  - Services demo orders are paid with real dates, and two sellers reach the Rising level.
* Improve  - Course lesson URLs no longer end in the course id.
* Improve  - Marketplace demos (Dokan, WCFM, WC Vendors) get a community about the shops: store groups, a feed of restocks, styling and care tips, and customer photos.
* Improve  - Product photos are square so product cards fill without letterboxing, and the online class sits in a Digital downloads category.
* Improve  - WC Vendors shops get a banner on the demo home page (and in the shop header with WC Vendors Pro), and sample stores use real city-centre addresses that maps can find.
* Improve  - Course, directory and services reviews are approved, dated and removed with the demo.
* Improve  - WPMediaVerse albums hold their owner's photos, and photos carry real tags and categories.
* Improve  - The site check says Activate for installed plugins and no longer shows the Pro line on free plugins.
* Improve  - The site check has one install button, and Continue stays secondary until a product is active.
* Improve  - A demo that needs a paid add-on or plugin names each one with where to get it, an Upload plugin button and Check again, in the wizard and in WP-CLI.
* Improve  - wp wbcom-demo build --demo=<id> --install-missing installs the demo's free plugins, then builds.
* Improve  - A demo card being set up stays in sight and counts its plugins as they install.
* Improve  - The build screen ticks off each product as it goes, a reload keeps your place in the setup steps, and the film dialog has a title and returns focus to its link.
* Improve  - Every demo card is labelled (its purpose, Whole site or Reign add-on), pictures show a placeholder while they load, and the duplicate Reign Shop card is gone (WooCommerce store is the same demo).
* Fix      - Building again after Start my real site no longer creates a second home page, menu, listing or event.
* Fix      - A demo login already taken on the site no longer shifts sample content to the wrong people.
* Fix      - Remove everything restores a site name that contains &, ' or ".
* Fix      - A stopped Remove everything that is resumed finishes as Remove everything and puts every setting back.
* Fix      - Start my real site keeps the pictures on the pages and categories it keeps.
* Fix      - Product categories made by a store demo get their own picture, so the kept home page's category tiles and the shop's category lists keep their images after Start my real site.
* Fix      - The kept home page no longer shows the sample's numbers after Start my real site.
* Fix      - Start my real site removes the Try the demo page and its menu links, which only switched into sample people.
* Improve  - Start my real site, Remove everything and Try a different demo go straight to the confirm step, with the acknowledgement above the list of what is removed.
* Fix      - Jobs demo salaries use Career Board's own pay periods and each job's own currency (EUR in Berlin, INR in Kochi).
* Fix      - Every item of a large content pack is built, not only the first ones.
* Fix      - On phones the ready screen's footer no longer covers the finish buttons.
* Fix      - Try the demo tour text and badges pass WCAG AA contrast on every theme.
* Fix      - Try the demo buttons and the chosen tour tab use the theme's own button colours, so on Reign they are white on blue like every other button.
* Fix      - A WP-CLI build no longer carries one step's sample date into the next step.
* Fix      - WP-CLI resume waits for a step another request is still running instead of stopping with 'too many steps'.
* Fix      - Remove everything after Start my real site no longer reports a removed demo page's settings as changed by you.
* Fix      - The kept shop home page's Top rated section says new products are on the way instead of standing empty.
* Fix      - On BuddyX Pro the demo home page uses the theme's edge-to-edge template, so the hero runs full width.
* Fix      - Feed posts that BuddyNext makes for the sample blog posts take the blog post's date, so the home page's recent activity no longer opens on empty 'just now' rows.
* Fix      - Plugins installed from WP-CLI finish their first-run setup before the build, and Reign add-ons switch on after the plugins they need.
* Dev      - wbcom_demo_status() and wbcom_demo_list() (with each demo's needs: install, upload or ask) let a theme show the demo's progress and its own site tiles, and the wbcom_demo_return filter brings the owner back to the theme's screen.
* Dev      - New guide for Product Roadmap on Try the demo, a local CI script and a table lock.

= 1.1.1 - November 2026 =

Pick a demo by what your site is for, set it up in one click, and remove it again from the same screen.

* New      - Demo gallery: the Starting point step asks what your site is for and shows one demo each for community, learning, events, jobs, directory, services and shop.
* New      - A Reign add-on you uploaded puts its demo first, marked Your add-on, and a plugin you already run takes its purpose's card.
* New      - Set up and use this demo installs, updates or switches on the free plugins a demo needs and lists the paid ones to upload with a Get it link.
* New      - See every combination lists every theme demo for Reign, BuddyX and BuddyX Pro, every Reign add-on demo and the starting points.
* New      - The ready screen names your demo and offers Start my real site, Remove everything and Try a different demo, each confirmed before anything is removed.
* New      - Live preview on every demo card opens the same demo on our sandbox.
* Improve  - Each LMS and marketplace demo has its own home page hero.
* Improve  - Demo card images load from wbcomdesigns.com, which keeps the plugin small.
* Improve  - BuddyPress demos hide the toolbar from logged-out visitors.
* Fix      - Removing a demo now also removes the BuddyPress group photos.
* Fix      - BuddyBoss Platform sites are no longer treated as BuddyPress sites, so BuddyBoss demos are offered.
* Fix      - Demos built on BuddyNext now include WPMediaVerse, Jetonomy and WB Gamification content when BuddyNext is already active.
* Fix      - A site running an older BuddyPress, BuddyBoss or BuddyNext gets demos that update it, never a second community plugin.
* Dev      - WP-CLI: wp wbcom-demo demos lists the demos, wp wbcom-demo build --demo=<id> builds one, and wp wbcom-demo install accepts every product the demos use.

= 1.1.0 - November 2026 =

Set up a demo with Reign and its add-ons, describe your site to AI, and give visitors a guided tour of it.

* New      - Sample content for BuddyPress and BuddyBoss Platform: member photos, groups, friendships and a mixed, dated feed.
* New      - Sample content for PeepSo: a dated stream of member posts and link shares with comments and reactions.
* New      - Sample content for WooCommerce: a store with product photos, sale prices, stock and reviews.
* New      - Sample content for Dokan: sample vendors become stores that sell the sample products.
* New      - Sample content for LearnDash: courses with lessons, topics, photos and students part way through.
* New      - Sample content for WP Job Manager: job listings from sample companies with logos and salaries.
* New      - Sample content for GeoDirectory: places with photos, map pins, opening hours and reviews.
* New      - Sample content for TutorLMS and LifterLMS: courses with lessons, instructors and students making progress.
* New      - Sample content for Sensei LMS: courses with modules, lessons, teachers, students making progress and Reign course ratings.
* New      - Sample content for WCFM Marketplace and WC Vendors: sample vendors become stores that sell the sample products.
* New      - A designed home page for every combination: a hero, the site's numbers, each product's own sections (places and map, courses, jobs, stores, events, services, discussions) and the members with their activity, then a call to action.
* New      - The home page uses Wbcom Essential's hero, stats, call to action, members, activity and groups blocks, so every piece is edited like any block.
* New      - Reign add-ons are offered BuddyPress for their members, profiles, groups and activity when the site has no community plugin.
* New      - Try the demo page with role cards, a guided tour and one-click switching between sample accounts.
* New      - Describe your site in one sentence and get three ready ideas through the AI connector set up in Settings > Connectors.
* New      - About, Join, FAQ and Blog pages built with Wbcom Essential.
* New      - Install and activate the free Wbcom products from the site check.
* New      - The site check installs the free plugin each active Reign add-on is built for, and every starting point can install the product it needs.
* New      - Demo data entry under Tools, and your own site name and tagline on the Review step.
* Improve  - After Remove everything, Try a different demo goes straight back to the site check to build another starting point.
* Improve  - The demo is built on the latest releases: an older Wbcom product, Reign or Reign add-on is ticked on the site check and updated in place, settings kept (Reign through its licence, as Dashboard > Updates does).
* Improve  - Free Wbcom products with a public repository install from their latest GitHub release, with the store as the fallback.
* Improve  - Wbcom Essential is ticked on the site check, as its blocks build the home page and the regular pages.
* Improve  - The site check says when a Reign add-on still needs its plugin, even when other products are ready.
* Improve  - Sites without BuddyNext open on their community, shop or directory home page and show the site name in the header.
* Improve  - A site that already runs BuddyPress, BuddyBoss or PeepSo is no longer offered the BuddyNext set by default.
* Improve  - Keep my setup leaves the kept pages, menu and categories removable until you choose Keep them as mine.
* Improve  - The site check warns when PHP memory is below the 256 MB the full product set needs.
* Improve  - A failed build step can be retried from the wizard.
* Improve  - Back and Continue stay in view on long wizard steps.
* Fix      - A product too old for the installer is no longer listed on Review and then left out of the build without a word.
* Fix      - Every sample forum discussion has replies that answer it, and tags that fit it.
* Fix      - BuddyPress replies show real mentions instead of placeholder text.
* Fix      - Review counts spaces and sub-spaces together, as the spaces directory shows them.
* Fix      - Remove everything leaves a WooCommerce store exactly as it was: no Cart page revision, no store-is-live note, and a fresh site stays marked fresh.
* Fix      - Learnomy in-app notifications from the demo go to sample people only, never the site's admin.
* Fix      - Remove everything no longer leaves sample groups behind on a fresh BuddyPress site.
* Fix      - A plugin the wizard installs that finishes its own setup only on an admin page, such as GeoDirectory, now builds its demo without errors.
* Fix      - Remove everything puts back settings that other plugins also change, such as GeoDirectory's and the theme's menu locations, instead of reporting them as kept.
* Fix      - The Finish screen names every item in plain words, and member photos are removed with their sample people.
* Fix      - Removing sample product categories also clears them from the WooCommerce analytics lookup.
* Fix      - A Try the demo link opened after switching accounts returns to the tour instead of acting as the wrong person.
* Security - Learnomy sample settings never switch a site in live payment mode to the test gateway.
* Dev      - WP-CLI commands ideas, install and adopt, plus build --add, --describe, --idea, --name and --tagline.
* Dev      - REST routes POST /ideas and POST /add, and the provider methods full_width_archives(), settings(), home(), offers_home() and community().
* Compat   - Ships with Wbcom Essential 4.7.2 and Reign 8.1.0. Install both updates together.

= 1.0.0 - November 2026 =

First release.

* New      - Set up your site wizard under Appearance with site check, starting points, product choice, home page and menu, review and live progress.
* New      - Finish demo with keep setup, choose per product, and remove everything modes, a dry run and a verify report.
* New      - Sample content for BuddyNext, WPMediaVerse, Jetonomy, Learnomy, Eventonomy, WP Career Board, WB Listora, WP Sell Services, MediaShield, Product Roadmap and WB Gamification, free or with Pro.
* New      - Each product's setup is finished and its best display settings applied, and product pages are shown without sidebars on BuddyX, BuddyX Pro and Reign.
* New      - A site that already has members, blog posts or comments needs your confirmation before a build.
* New      - Building again after keeping your setup reuses the kept spaces and categories.
* Dev      - WP-CLI commands status, build, finish, resume and verify, the wbcom_demo_register action and the wbcom_demo_content and wbcom_demo_page_layout filters.
