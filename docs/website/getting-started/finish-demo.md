---
title: Remove the demo content (Finish demo)
---

# Remove the demo content (Finish demo)

**Also called:** delete demo data, remove sample content, uninstall demo, reset demo, clean up demo, remove dummy content.

## What this does

When you are ready for real members, this removes the sample content the demo added. You choose what stays. The usual choice keeps everything you set up, such as pages, menus and settings. It removes only the sample people and what they made.

Your own users and content are never removed.

## Before you start

You need a demo built with **Wbcom Designs > Assistant**. See [Import a demo site](set-up-your-site.md).

## Steps

1. Go to **Wbcom Designs > Assistant > Demo data**. This screen is there whenever the demo has left anything on the site.

   You can also start from the wizard's last screen, under **Done exploring?** Each choice there goes straight to the confirm step with that choice made; **Back** brings you to these choices if you want **Let me choose** instead. **Start my real site** keeps your setup. **Remove everything** removes it all. **Try a different demo** removes it all and lets you pick another demo.

2. Choose what should stay:

   - **Keep my setup, remove sample content** is the usual choice. It removes the sample people, everything they made and the Try the demo page (its menu links go with it). It keeps settings, pages, menus, spaces, categories and plans. The home page keeps its layout; its sections show your own courses, events or products as you add them.
   - **Let me choose** lets you tick what to remove for each product.
   - **Remove everything the demo added** also removes sample spaces, categories and plans. It puts back your previous home page, menu and logo.

   ![Choose what should stay](../images/11-finish-choose.webp)

3. Check the **Will remove** and **Will keep** lists, then choose **Continue**.

4. Tick the confirmation and choose **Finish demo**.

   ![Confirm before anything is removed](../images/12-finish-confirm.webp)

## You'll know it worked when

The report shows what was removed, what you kept and anything still waiting. It says nothing was left behind only when the demo left nothing on the site.

![The report after removing everything](../images/13-finish-report.webp)

If you chose **Try a different demo**, the main button is **Pick another demo**. It takes you back to the demo gallery.

## Good to know

### Will my own posts or members be deleted?

No. Your own users and content are never removed.

Sometimes you credit one of the sample people with your own post. That post is never deleted. It is given to you when the sample people are removed.

### Why are some sample people still there?

If you keep some sample content, the sample people who made it stay too.

### A product was switched off. What happens to its content?

Its sample content waits. Activate the product again and choose **Continue removing**.

### Something could not be removed. What now?

The report says what could not be removed. Choose **Continue removing** to try it again. [Demo problems and fixes](../troubleshooting/troubleshooting.md) has more help.

### I changed my menu or logo after the build. Is my version kept?

Yes. If you changed your menu or logo after building the demo, your version is kept.

### How do I end the demo completely?

What you keep stays tracked, so you can remove it later from the same screen. When only settings, pages, menus and categories are left, choose **Keep them as mine**. That ends the demo. After that you can deactivate and delete the plugin.

### Why do some products keep a record after removal?

Some products keep their own log of what happened. The report names each one, and none of them show on the site.

- **WPMediaVerse** keeps its usage ledger, an accounting record, with the sample people removed from it.
- **Learnomy** keeps an audit log of the removal, a security record, with the sample people removed from it.
- **WB Listora Pro** keeps its Audit Log, which still names the sample listings. You find it under **Listora > Tools > Audit Log**.
- **WP Career Board** keeps its privacy log of the removal. It holds no names.

## For developers

The same removal runs from WP-CLI with `wp wbcom-demo finish`. `wp wbcom-demo verify` shows the last report. See [WP-CLI commands](../developer-guide/wp-cli.md).
