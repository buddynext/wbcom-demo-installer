---
title: Ask the Assistant
---

# Ask the Assistant

**Also called:** AI help, setup questions, AI chat, change settings with AI.

## What this does

Ask a question about your site in your own words. The Assistant looks up your products' real settings and answers in plain language. If you ask for a change, it prepares the change and waits for you to apply it.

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

## Apply a change

Nothing changes until you say so.

1. Ask for the change, for example "Only editors should create events".
2. Read the proposal. It names the change and lists each value it would set. A change that takes something away is marked **Removes or replaces**.
3. Click **Apply**, then **Yes, apply**. To leave things as they are, click **Cancel** or do nothing.

The proposal then shows **Applied**. To undo it, change the setting back on its own screen, or ask for the old value.

## What it knows about

The Assistant reads the settings and setup steps of the products that are active on your site: BuddyNext, MediaVerse, Jetonomy, Eventonomy, Learnomy, Listora, WP Career Board, WB Gamification, MediaShield, Wbcom Essential and the Reign theme. Keep them up to date: older versions offer it less to read. It does not read the settings of other plugins.

## What is sent to the AI service

- Your question, and your last three questions with their answers.
- The settings, setup steps and totals the question needs.

Passwords, API keys, payment keys and license keys are replaced with "[hidden]" before anything is sent.

## Common questions

**Can the answer be wrong?** Yes. AI can make mistakes. Check the values in a proposal before you apply it.

**It says the AI connector did not answer.** The AI service refused or timed out. Check your key and your credit under **Settings > Connectors**, then ask again.
