---
title: Remove the demo content
---

# Remove the demo content

**Also called:** finish demo, start my real site, delete demo data, remove sample content, uninstall demo, reset demo, clean up demo, remove dummy content.

## What this does

When you are ready for real members, this removes the sample content the demo added. You choose what stays. The usual choice keeps everything you set up, such as pages, menus and settings. It removes only the sample people and what they made.

What you and your members made stays: posts, pages, accounts and uploads. So does a sample space, forum, event, page or menu that one of you added to; **Will keep** names each one before you confirm. Kept spaces and forums belong to you. Comments, replies, enrollments and orders on sample items go with them.

## Before you start

You need a demo built with **Wbcom Designs > Assistant**. See [Import a demo site](set-up-your-site.md).

## Steps

1. Go to **Wbcom Designs > Assistant > Demo data**. This screen is there whenever the demo has left anything on the site.

   You can also start from the wizard's last screen, under **Done exploring?** Each choice there goes straight to the confirm step with that choice made; **Back** brings you to these choices if you want **Let me choose** instead. **Start my real site** keeps your setup. **Remove everything** removes it all. **Try a different demo** removes it all and lets you pick another demo.

2. Choose what should stay:

   - **Start my real site** is the usual choice. It removes the sample people, everything they made and the Try the demo page (its menu links go with it). It keeps settings, pages, menus, spaces, categories and plans. The home page keeps its layout; its sections show your own courses, events or products as you add them. What stays becomes yours, and the demo is over: it can't be removed any more after this.
   - **Let me choose** lets you tick what to remove for each product. The sample people go once nothing they made stays. If you keep no sample content at all, this ends the demo too, and the screen says so first.
   - **Remove everything** also removes sample spaces, categories and plans. It puts back your previous home page, menu and logo.

   ![Choose what should stay](../images/11-finish-choose.webp)

3. Check the **Will remove** and **Will keep** lists, then choose **Continue**.

4. Tick the confirmation and choose **Remove items** (the button shows how many). A second box asks once more, because this can't be undone.

   ![Confirm before anything is removed](../images/12-finish-confirm.webp)

## You'll know it worked when

The report shows what was removed, what you kept and anything still waiting. It names each sample item that stayed because you or your members use it.

![The report after removing everything](../images/13-finish-report.webp)

If you chose **Try a different demo**, the main button is **Pick another demo**. It takes you back to the demo gallery.

## Good to know

### Will my own posts or members be deleted?

No. They stay, and so does the place they are in:

| Sample item | It stays when |
|---|---|
| BuddyNext space | A member who is not a sample person posted in it or made an album in it |
| Jetonomy forum | A member who is not a sample person started a topic in it |
| Eventonomy event (2.2.3 or later) | A real person signed up for it |
| Page or blog post | You edited it after the demo was built. Its photos stay too |
| Photo, such as a product or course photo | It is on your own page, post or product |
| Menu | You added your own link. Only the demo's links go |
| BuddyNext Pro membership plan | A real person is on it. Memberships stay switched on |
| WPMediaVerse Pro challenge or battle | A real person entered it. Compete stays switched on |

Each one becomes yours, and the report names it. What a member did on any other sample item goes with that item, such as a reply to a sample topic, an enrollment in a sample course or an order for a sample service.

Sometimes you credit one of the sample people with your own post. That post is never deleted. It is given to you when the sample people are removed.

### Why are some sample people still there?

If you keep some sample content, the sample people who made it stay too.

### A product was switched off. What happens to its content?

Its sample content waits. Activate the product again and choose **Continue removing**.

### Something could not be removed. What now?

The report says what could not be removed. Choose **Continue removing** to try it again. [Demo problems and fixes](../troubleshooting/troubleshooting.md) has more help.

### I changed my menu or logo after the build. Is my version kept?

Yes. If you changed your menu or logo after building the demo, your version is kept.

### How do I end the demo?

Choose **Start my real site**. The settings, pages, menus, spaces and categories the demo made become yours, and there is no demo left to remove. The same goes for WP-CLI. After that you can deactivate and delete the plugin.

With **Let me choose**, sample content you keep stays tracked. You can remove it later from the same screen.

### Why do some products keep a record after removal?

Some products keep their own log of what happened. The report names each one, and none of them show on the site.

- **WPMediaVerse** keeps its usage ledger, an accounting record, with the sample people removed from it. The sample photo files are deleted in the background over the next minutes.
- **Learnomy** keeps an audit log of the removal, a security record, with the sample people removed from it.
- **WP Sell Services** keeps its audit log of what the marketplace did. It holds no names.
- **WB Listora Pro** keeps its Audit Log, which still names the sample listings. You find it under **Listora > Tools > Audit Log**.
- **WP Career Board** keeps its privacy log of the removal. It holds no names.

## For developers

The same removal runs from WP-CLI with `wp wbcom-demo finish`. `wp wbcom-demo verify` shows the last report. See [WP-CLI commands](../developer-guide/wp-cli.md).
