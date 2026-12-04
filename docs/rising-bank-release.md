# Rates release: moving Rising Bank to MBC Rate Management

Runbook for [#7](https://github.com/matchboxdesigngroup/mbc-rate-management/issues/7). It moves the rates from the theme's `accounts` post type and `kindling/*` rate blocks to the MBC Rate Management plugin, first on local, then staging, then production.

What changes for visitors: nothing in the content. The Rates page and the single account pages show the same products, values, order, footnotes and links, in the plugin's table and card markup. What changes for the bank: rates are edited on the **Rates** page (WP admin), by users with the **Rates Editor** role, and every published change sends one digest email.

## Before you start

- The plugin release tag includes the Product card block (`matchbox/product-card`, issue #4); the block swap uses it.
- The Rising Bank release branch adds this plugin as a submodule at `wp-content/plugins/mbc-rate-management`. The `wp rb-rates` commands ship with this plugin.

## Commands

All commands run from the WordPress root of the environment. They ship with this plugin ([`includes/cli/`](../includes/cli/), loaded only under WP-CLI), so they're available once the plugin is active. With the plugin inactive, load them with `--require`, for example `wp --require=wp-content/plugins/mbc-rate-management/includes/cli.php rb-rates snapshot`.

| Command | Does | Undo |
| --- | --- | --- |
| `wp rb-rates migrate-accounts` | Creates a `product` for each `accounts` post (title, menu order, category, values), the CDs, Checking and Savings product types and the attributes. Marks each with `_mbc_migrated_from`. Re-running leaves what it created as it is; `--update` overwrites it from the accounts. `--dry-run` reports and writes nothing. | `--undo` deletes what it created. Account posts are never touched. |
| `wp rb-rates swap-blocks` | Replaces `kindling/rates-table` with `matchbox/product-table` and `kindling/rate-accordion` with `matchbox/product-card` in every post, pattern and draft. Saves each post's original content in `_rb_rates_swap_original` and makes a revision. Writes nothing if any block can't be matched to exactly one migrated product or type. Trashed posts are not converted. `--dry-run` prints the planned changes. Needs the migration first. | `--undo` restores the original content. It skips a post edited since the swap unless you add `--force`. |
| `wp rb-rates snapshot` | Prints the visible text of every rates block on every page and pattern that has one: values in order, labels, footnotes, link text, targets. | Read only. |

The `kindling/*` blocks stay registered for this release, so `swap-blocks --undo` needs no code change.

## How to compare before and after

```bash
wp rb-rates snapshot > rates-before.txt
# ... migrate and swap ...
wp rb-rates snapshot > rates-after.txt
diff -u rates-before.txt rates-after.txt
```

Each page or pattern is a `==` section with its ID, title, status and URL, then a `blocks:` line, then one line per row or paragraph. Table rows print as `cell | cell | cell`; links as `text <url>`, with `[new tab]` when they open one.

Expected differences:

- The `blocks:` line of each section (`kindling/...` before, `matchbox/...` after).
- Footnote markers in the after table header and the footnote list wording, if the migrated footnote text was reworded from the category description.
- The empty last header cell (the plugin's button column).

A row or card that is missing after the swap usually means the migrated product is incomplete: the plugin leaves incomplete products out of the front end. Check the product in the admin.

Anything else (a value, a row's position, a missing footnote, a link URL or its new-tab behaviour) is a blocker. On local or staging, fix the migration and run it again, then run `swap-blocks` and the snapshot again: both are safe to re-run. On production, roll back straight away (below) and fix it on staging first.

## 1. Local

Uses the Local site (`prdrisingbank`), with a fresh copy of the production database. Run `wp` from Local's **Open site shell**, which points WP-CLI at the site's PHP and database.

1. Back up: `wp db export rates-local-before.sql`.
2. Update the code: check out the release branch, then `git submodule update --init` so `wp-content/plugins/mbc-rate-management` is at the plugin release tag.
3. Activate: `wp plugin activate mbc-rate-management`, then `wp plugin list --name=mbc-rate-management --field=status` prints `active`.
4. Snapshot: `wp rb-rates snapshot > rates-before.txt`.
5. Migrate: `wp rb-rates migrate-accounts --dry-run`, read the report, then `wp rb-rates migrate-accounts`.
6. Swap: `wp rb-rates swap-blocks --dry-run`, check every page and pattern it lists (Rates page 60; single account pages 43, 44, 45, 46, 47 and draft 1057; patterns 405 and 412), then `wp rb-rates swap-blocks`.
7. Compare: `wp rb-rates snapshot > rates-after.txt` and `diff -u rates-before.txt rates-after.txt`. Only the expected differences above.
8. Look at the pages in a browser, wide and narrow (the table becomes cards), and with the keyboard: Rates page, each single account page, a page using each pattern.
9. Rates Editor:
   - `wp user create rates-test rates-test@example.com --role=rates_editor --user_pass=<password>`
   - Log in as that user. Only the Rates page (and profile) is available.
   - Change one rate, publish, and check the front end shows it.
   - Open Mailpit (Local: **Tools → Mailpit**) and check the digest email: one email, the right product, old and new value, From and To as set in **Products → Settings**, time in the bank's timezone.
   - Put the rate back and delete the test user: `wp user delete rates-test --reassign=1`.
10. Practise the rollback (below), check the pages are back as in `rates-before.txt`, then migrate and swap again.

## 2. Staging

1. Merge the release PR to the branch staging deploys from and deploy. Check the deploy fetched the submodule: `wp-content/plugins/mbc-rate-management/mbc-rate-management.php` exists on the server.
2. Repeat local steps 1 and 3 to 9 on staging.
3. Send the client the Rates page and a single account page on staging for review. Also ask them for:
   - the notification recipients (`mbc_to_emails`) and the From address (`mbc_from_email`) for production,
   - who should get a Rates Editor login (name and email each),
   - a time for the production release, and agreement not to change rates on the old account screens from the migration until the release is done.
4. Client sign-off before production.

## 3. Production

Needs Andrew's go-ahead, at the agreed time. Expect about 30 minutes.

1. **Back up the database** with the host's backup tool, and also `wp db export rates-prod-before.sql`. Note the time.
2. **Deploy** the release (plugin submodule and theme). Nothing visible changes yet: the pages still use the `kindling/*` blocks. Check the submodule files are on the server.
3. **Activate:** `wp plugin activate mbc-rate-management` and confirm `active`.
4. **Snapshot:** `wp rb-rates snapshot > rates-prod-before.txt`.
5. **Migrate:** `wp rb-rates migrate-accounts --dry-run`, compare its report with staging's, then `wp rb-rates migrate-accounts`.
6. **Swap:** `wp rb-rates swap-blocks --dry-run`, then `wp rb-rates swap-blocks`.
7. **Purge caches** (host page cache and any CDN), then compare: `wp rb-rates snapshot > rates-prod-after.txt` and `diff -u rates-prod-before.txt rates-prod-after.txt`. Only the expected differences; anything else, roll back now. Look at the Rates page and one single account page, logged out.
8. **Email settings:**

   ```bash
   wp option update mbc_from_email '<from address>'
   wp option update mbc_to_emails '<recipient>, <recipient>'
   ```

   Or **Products → Settings**. Check the notification timezone there too (`mbc_timezone`, default `America/Chicago`).
9. **Rates Editor users**, one per person the client named:

   ```bash
   wp user create <login> <email> --role=rates_editor --send-email
   ```

10. Tell the client it is live and that rates are now edited on the Rates page. Keep the snapshot files and the SQL export until the next release.

## Rollback

Account posts are never changed by the migration, so the old blocks can show the old data again. But once the bank has changed rates on the Rates page, the products are the only copy of those rates: the account posts and the pre-release backup both have the old ones. So first carry any new rates back.

0. While the plugin is still active: `wp db export rates-prod-rollback.sql`. Then list every rate changed since the release (the Rates page, or the digest emails) and enter each one on the matching `accounts` post.
1. `wp rb-rates swap-blocks --undo`. If it skips a post because someone edited it since the swap, look at that post first; add `--force` only if the edit can be lost.
2. `wp plugin deactivate mbc-rate-management`.
3. Purge caches, and check with `wp --require=wp-content/plugins/mbc-rate-management/includes/cli.php rb-rates snapshot` (the plugin is inactive now) that the pages match the before snapshot, apart from the rates re-entered in step 0.
4. Optional, to clean up, and only after step 0: reactivate the plugin, run `wp rb-rates migrate-accounts --undo`, deactivate again. This permanently deletes the products and their rates.

Restoring the database backup is the last resort: it also throws away everything else saved since the backup, such as form entries, edits to other pages and rate changes.
