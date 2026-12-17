# Constituent

A white-label, self-hosted customer feedback platform for small businesses — PHP + MySQL, no billing system, installed with a wizard.

You (the instance admin) add and remove small-business customers. Each business owner signs in to collect feedback with short micro-surveys, sees automatic sentiment and themes, gets alerted when a customer is unhappy, replies to close the loop, and exports everything.

## Highlights

- **Micro-surveys** — CSAT (emoji), stars, NPS, CES and thumbs, each paired with a conditional “why” that changes with the score. A built-in coach flags forms that are long or use leading questions.
- **One-tap capture** — put the first question in an email or SMS. One tap saves the score right away, even if the customer closes the page.
- **Sentiment built in** — every response is scored offline from the customer’s words and score, grouped into themes, and ranked by impact so you know what to fix first.
- **Ask your feedback** — plain-English questions (“Why are customers unhappy this month?”) answered with stats and real quotes.
- **Close the loop** — email, Slack and Discord alerts, a 24-hour response clock, replies from the inbox that resolve the item, and “You said, we did” updates.
- **Reviews & testimonials** — review prompts that follow Google’s rules, plus a public testimonial wall you can embed.
- **Everywhere customers are** — QR codes and printable counter signs tagged by location, kiosk mode, a website widget, inline embeds, and URL metadata (`?staff=alex&location=downtown`).
- **Data out** — CSV, Excel, JSON, TSV and XML exports, a printable report, and signed webhooks.
- **Admin control** — approve, suspend or delete businesses, set per-business limits, sign in as an owner for support, manage logins, change white-label branding, and review the audit log.

## Requirements

PHP 8.1+ with PDO MySQL and mbstring · MySQL 5.7+ / MariaDB 10.3+ · Apache (mod_rewrite optional) or nginx. GD, Zip and cURL are optional (PNG QR codes, Excel export, webhooks).

## Install

1. Upload the files to your web root (or a sub-folder).
2. Create an empty MySQL database and user.
3. Visit `https://your-domain/install.php` and follow the four steps. Tick **demo data** if you want to explore with a sample café.
4. Delete `install.php` when you’re done.

The demo business signs in with `owner@demo.test` / `demo1234`.

For nginx, the rewrite rules are in the comments at the top of `.htaccess`.
