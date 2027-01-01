---
title: "AI actions (Abilities API)"
description: "Run the Assistant from an AI client or your own code: list demos, preview, build, finish and check."
---

# AI actions (Abilities API)

On WordPress 6.9 and later the Assistant registers its actions on the WordPress Abilities API, in the category `wbcom-demo`. An AI client connected to your site, or your own code, can use them. Only administrators can run them.

| Action | What it does | REST method |
|---|---|---|
| `wbcom-demo/list-demos` | Lists the demos for the active theme and what each still needs | GET |
| `wbcom-demo/list-recipes` | Lists the starting points your active products can build | GET |
| `wbcom-demo/get-writing-guide` | Says what good content is for this site and for each active product | GET |
| `wbcom-demo/get-status` | Says whether a demo is on the site and how far a build is | GET |
| `wbcom-demo/preview-build` | Counts what a build would add. Creates nothing | GET |
| `wbcom-demo/preview-finish` | Lists what a finish would remove and keep. Removes nothing | GET |
| `wbcom-demo/verify-demo` | Reports the last finish | GET |
| `wbcom-demo/build-demo` | Starts a build. Needs `consent` | POST |
| `wbcom-demo/advance-build` | Runs the next step of a build or a finish | POST |
| `wbcom-demo/finish-demo` | Starts removing the demo. Needs `confirm: true` | POST |
| `wbcom-demo/install-product` | Installs and switches on one product a demo needs | POST |

Each address is `/wp-json/wp-abilities/v1/abilities/<action>/run`. GET takes its input as `input[name]=value`; POST takes `{"input": {...}}`.

## Write content that fits

Read `get-writing-guide` before you write or change courses, jobs, listings, events, services, posts or pages. It returns one guide for the whole `site` and one for each active product, in English. The Assistant's own AI builds follow the same guides.

## Build a demo

1. `preview-build` with a `demo` id, or a `recipe` id. Show the owner the counts and what the site already has (`live`).
2. `build-demo` with the same choice and `consent`. Send `true` only when the owner agreed to sample content on a site that already has members or content.
3. `advance-build`, again and again, until `status` is `built`. When `busy` is true, wait a few seconds.

## Finish it

1. `preview-finish` with `mode`: `keep` starts the real site, `all` removes everything.
2. `finish-demo` with the same `mode` and `confirm: true`. This cannot be undone.
3. `advance-build` until `status` is `idle` or `built`, then `verify-demo`.

## Good to know

- Some products count more in the preview than the demo lists later. For example, earned points are counted in the preview and removed with the demo, but are not listed one by one.
- AI site ideas are not an action, because they use the AI credits of the connected account.
- To hide an action from AI clients, return false from the filter `wbcom_demo_ability_public` (it gets the action's name, such as `build-demo`).
