---
title: Ask the Assistant
---

# Ask the Assistant

**Also called:** AI help, setup questions, AI chat, change settings with AI.

## What this does

Ask a question about your site in your own words. The Assistant looks up your products' real settings and answers in plain language. If you ask for a change, it changes a display setting at once and tells you what changed. Anything else waits until you confirm it.

It is for site administrators who manage the website. Members and visitors never see it.

![Ask the Assistant answering "Who can create events, and how do I change it?" with the current setting and where to change it](../images/14-ask-the-assistant.webp)

## Before you start

You need:

- WordPress 7.0 or later.
- An AI service connected under **Settings > Connectors**: Anthropic, Google or OpenAI, with your own key. The AI company bills your account for each question.

Until a service is connected, the Assistant shows one line with a **Connect one** link. Everything else in the Assistant works without AI.

## Ask a question

1. Go to **Wbcom Designs > Assistant**. The question box is at the top of **Home**.
2. Type your question, or click one of the examples.
3. Click **Ask**.

Below the answer, **Looked up** lists what the Assistant read to answer you. Ask a follow-up in the same box. It remembers your last three questions. **New conversation** starts again.

Questions that work well:

- What is left to set up on my site?
- Who can create events, and how do I change it?
- How many events do I have?
- Change the site colours to something calm.

Ask about one product or one setting at a time. A very wide question can take too many steps to answer.

## Change a setting

Ask for the change in your own words, for example "Show 12 listings per page".

**A display setting is changed at once:** items per page, columns, layout, width, a single color, a font, a date format. Below the answer, **Changed** lists each setting with its old value, its new value and a link to where it is. To undo it, ask for the old value or change it on its own screen.

**Every other setting waits for you.** Nothing changes until you confirm it twice:

1. Read the change. It shows the old value, the new value and the place, and is marked **Needs your confirmation**.
2. Click **Apply**. The Assistant says what the change means for your site.
3. Click **Yes, apply**. To leave things as they are, click **Cancel** or do nothing.

This covers, for example:

- payments, prices, credits, currency and tax
- keys and passwords
- who can join, see, post or approve, and what visitors see
- the emails your site sends
- anything that can remove content or history
- the home page, page choices, site addresses, code and outside services
- switching a feature or module on or off
- any text you would type, so you can read it first

Your site decides this, not the AI. A change it does not recognise, such as editing a page or switching the whole color palette, also waits for you.

If you only ask a question, nothing is changed.

## What it knows about

The Assistant reads the settings and setup steps of the products that are active on your site: BuddyNext, MediaVerse, Jetonomy, Eventonomy, Learnomy, Listora, WP Career Board, WB Gamification, MediaShield, WB Member Blog, WP Sell Services, ConnectPress, Kanbanomy, Product Roadmap, WB Ad Manager, Wbcom Essential and the Reign theme. Keep them up to date: older versions offer it less to read. It does not read the settings of other plugins.

## What is sent to the AI service

- Your question, and your last three questions with their answers.
- The settings, setup steps and totals the question needs.

Passwords, API keys, payment keys and license keys are replaced with "[hidden]" before anything is sent.

## Common questions

**Can the answer be wrong?** Yes. AI can make mistakes. Check the old and new values it shows you.

**It says the AI connector did not answer.** The AI service refused or timed out. Check your key and your credit under **Settings > Connectors**, then ask again.
