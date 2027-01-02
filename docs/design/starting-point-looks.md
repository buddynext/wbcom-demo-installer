# Starting point looks: colour and type sets

> Since 1.3.1 the table in code is `content/looks.php`, checked by `bin/check-looks.php`. It covers Reign, BuddyX and
> BuddyX Pro; the sets below are the first plan, for Reign. Where they differ, the code is right.

Every starting point offers three ready looks, so an owner can pick a site that fits their business without
touching the Customizer. A look is one Reign palette plus one heading font and one body font. Nothing else
changes: layout, spacing, blocks and content stay the same, so every look is as tested as the default.

## Rules

1. **Reign palettes only.** A look names one of Reign's own palettes (`reign_color_scheme_set()`), applied through
   `reign/apply-color-scheme`. Reign's `bin/check-palettes.php` proves every text pair in every palette reads at
   4.5:1 or better (486 pairs, 2026-12-25), so no look needs its own contrast check. New colours go into Reign as a
   palette first, never into the installer.
2. **Two font families, Google Fonts by name,** applied through `reign/set-typography` (`heading`, `body`; `accent`
   stays empty, the theme default). Body fonts are chosen for reading at 15-16px: Inter, DM Sans, Work Sans,
   IBM Plex Sans, Nunito, Plus Jakarta Sans. A serif appears only as a heading, and only on content-heavy sets.
3. **Look 1 is the default** (light, calm, safest). Look 2 is light with more personality. Look 3 is dark, for
   sites that are used in the evening (events, community, creative services).
4. **Undo is free.** Both abilities write through the installer's snapshot, so Remove everything restores the
   owner's palette and fonts. Keep them as mine keeps the look.
5. **Our three themes.** Reign gets colours and fonts, BuddyX and BuddyX Pro get colours. On any other theme the look
   picker is hidden and the demo keeps the theme's own look.
   Night is a light palette plus the theme's own dark mode, so plugin text stays readable in both modes.
6. **Privacy.** The Review step notes that the fonts load from Google, and offers Reign's "Load Google Fonts from
   this site" switch (Customize > General > Smart Performance) so visitors never contact Google.
7. **With AI,** the plan picks one of these looks (or the palette closest to the owner's words) and says why; it
   never invents colours.

## The sets

| Starting point | Look | Palette | Headings | Body | Why |
|---|---|---|---|---|---|
| Community | 1 Friendly | `reign_clean` | Plus Jakarta Sans | Plus Jakarta Sans | open, modern, one family |
| | 2 Calm | `reign_emerald` | Nunito | Inter | soft rounded headings, support groups and clubs |
| | 3 Night | `reign_dark` | Space Grotesk | Inter | gaming, tech and late-evening communities |
| Learning | 1 Academy | `reign_indigo` | Source Serif 4 | Inter | trusted, course-catalogue feel |
| | 2 Bright | `reign_clean` | Poppins | DM Sans | friendly, for coaches and hobby courses |
| | 3 Focus | `reign_minimal` | Merriweather | Work Sans | reading-first, for long lessons |
| Events | 1 Festival | `reign_dating` | Outfit | DM Sans | lively magenta, meetups and festivals |
| | 2 Warm | `reign_ectoplasm` | Fraunces | Work Sans | food, culture and workshops |
| | 3 Evening | `reign_dark` | Space Grotesk | Inter | music nights and conferences |
| Jobs | 1 Professional | `reign_clean` | IBM Plex Sans | IBM Plex Sans | neutral, recruiter trust |
| | 2 Modern | `reign_indigo` | Manrope | Inter | tech hiring |
| | 3 Classic | `reign_minimal` | Lora | Inter | agencies and local boards |
| Directory | 1 Local | `reign_emerald` | Plus Jakarta Sans | Inter | neighbourhood guides |
| | 2 Warm | `reign_ectoplasm` | Fraunces | DM Sans | food and travel directories |
| | 3 City night | `reign_dark` | Outfit | Inter | nightlife and venues |
| Services | 1 Studio | `reign_indigo` | Space Grotesk | Inter | design and dev freelancers |
| | 2 Clean | `reign_clean` | DM Sans | DM Sans | any marketplace |
| | 3 Craft | `reign_coffee` | Playfair Display | Work Sans | makers, writers, photographers |
| Shop | 1 Boutique | `reign_minimal` | Playfair Display | Inter | fashion and gifts |
| | 2 Fresh | `reign_emerald` | Nunito | Nunito | food, home and wellness |
| | 3 Bold | `reign_default` | Outfit | Inter | streetwear and gadgets |
| Everything | 1-3 | the community looks | | | a mixed site leads with its community |

Not used: `reign_sunrise` (a yellow brand colour reads weak on buttons at small sizes, though it passes the
text check).

## Where it lives in code

One table in the installer next to the starting points (`Core/Demos.php`), keyed by starting point id: `looks` =>
`[ [ label, palette, heading, body ] ]`. The Review step shows the three looks as swatch cards (brand colour,
background, the two font names set in their own face), the first selected. Build applies the chosen look with the
two abilities, in the theme step, through the snapshot. WP-CLI: `wp wbcom-demo build --demo=<id> --look=<1-3>`.

## Verification, per look

- Home page at 1440 and 390, light and dark toggle: headings, buttons and cards read, no layout shift from the
  fonts (both families load with `font-display: swap`).
- `reign/get-design` after build returns the look's palette and fonts.
- Remove everything restores the palette and fonts the site had before.
