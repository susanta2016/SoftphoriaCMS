# AdSense remediation — Phase C: content quality report

**Branch:** `feature/adsense-low-value-content-fix` (on top of 391e49e)
**Date:** 16 December 2026
**Status:** built and tested locally; **not committed, not pushed, not deployed.** Advertising stays off.

This phase works on the three things Google's rejection names — authentic, useful
content; visible curation and maintenance; and trust — without adding filler,
fabricated authors, testimonials or references. Approval is not guaranteed.

---

## 1. What changed

### 1.1 About page — ownership, purpose and editorial responsibility

Migration `2026_12_17_120000_about_page_ownership_and_editorial_policy`
(reversible; backs up the sections it changes).

| Change | Content source (nothing invented) |
|---|---|
| Hero subheading now names both halves of the site: client work **and** free tools and guides | Existing services + the 8 live tools |
| New **Free tools** section after "Our story": lists the 8 tools, says which run in the browser and that the SEO checker fetches server-side and does not store the address | Verified against the code (Phase B privacy review) |
| New **Editorial standards** section: based on real use; checked before publishing; approved by a person (states that some drafts use AI writing tools and nothing is published until Susanta Bera approves it); reviewed and dated; "Report an error" → /contact | The workflow built in this phase |
| New **Who runs Softphoria** section: sole proprietorship founded and run by Susanta Bera, principal place of business Kolkata, West Bengal, India; who is responsible for content; how to request corrections; links to the policies | The live Terms of Service and Privacy Policy |

> **Please confirm** the AI-assistance sentence matches how you actually work. If you never use AI drafting, remove it in the admin.

### 1.2 Blog posts

**`/blog/aws-migration-guide`** — migration `2026_12_17_110000_correct_aws_migration_guide`
(tested against a copy of the live article body, `tests/Fixtures/blog/aws-migration-guide-body.html`):

| Issue on the live page | Fix |
|---|---|
| Visible placeholder text "INSERT PORTFOLIO URL" | Links to the real case study `/portfolio/enterprise-b2b-ecommerce-aws-platform` |
| A second `<h1>` inside the article body | Removed (the page title is the only H1); `BlogContent` now also demotes any body H1 to H2 for future posts |
| In-body "In this guide" list whose anchors didn't match the heading ids (broken links) | Removed — the page already builds a working table of contents |
| Recommended **AWS Application Discovery Service** and **Migration Hub** | AWS closed both to new customers on 7 November 2025; now points to **AWS Transform** and links AWS's availability notice |
| Recommended the **AWS Snow Family** for large offline transfers | Snow devices are no longer offered to new customers (same date); now points to **AWS Data Transfer Terminal** |
| Two FAQ answers repeating the above | Updated the same way |

The publication date is untouched; only the body and `updated_at` change. The
migration records which of the six fixes it applied, and `down()` restores the
original body unless it has been edited since.

Sources:
[Migration Hub availability change](https://docs.aws.amazon.com/migrationhub/latest/ug/migrationhub-availability-change.html) ·
[Application Discovery Service availability change](https://docs.aws.amazon.com/application-discovery/latest/userguide/application-discovery-service-availability-change.html) ·
[Snowball Edge availability change](https://docs.aws.amazon.com/snowball/latest/developer-guide/snowball-edge-availability-change.html)

> **Still for you to decide:** the article says "Softphoria's Cloud & DevOps team". For a sole proprietorship that may overstate things; consider "I" / "we at Softphoria" or naming who does the work. I did not change it.

**`/blog/social-video-safe-zone-guide`** (safe-zone article) — original, built on
our own measurements, links to the tool and the guides. No content change was
needed. It had no author set, so it now shows "By Softphoria" (linked to /about)
instead of nothing. Set its author in the admin if you want your name shown.

### 1.3 The 19 guides

Every guide was checked for length, sources, dates, tool links and SEO metadata:

| Guide group | Words | Sources | Verdict |
|---|---|---|---|
| Safe-zone guides (3) | 687–800 | platform help pages + our dated measurements | Original; keep |
| Platform image-size guides (7) + hub | 601–1,270 | official help pages, each value labelled limit / official / third-party / practical | Original structure; keep |
| Compress-to-size guides (8) | 478–551 | none needed (they explain the tool's own method) | Useful but similar to each other; 3 already `noindex,follow` from Phase B |

**Corrected:** the Pinterest guide and the hub claimed Pinterest publishes no
official Pin specification. Pinterest's Help Center
[product specs](https://help.pinterest.com/en/business/article/pinterest-product-specs)
recommends 2:3 / 1000 × 1500 px and warns taller Pins may be cut off. Migration
`2026_12_17_140000_cite_pinterest_official_specs` cites it and relabels that row
"Official recommendation". The 20 MB file-size figure stays labelled as widely
published, because I could not confirm it on that page. The seeder and the
Image Requirements Checker's data (`profiles.js`) were updated to match.

**Checked, no change:** Instagram. The guide gives 4:5 (1080 × 1350) as the
tallest feed shape. Instagram announced 3:4 support in 2025, but its help page
still lists 4:5, and the checker already explains this. Re-check at the next
review.

**Remaining:** the compress-to-size guides share a template. Before
re-indexing the 30/200/500 KB pages, give each one size-specific examples
(e.g. which forms actually ask for that size, measured results from the
optimizer).

### 1.4 Visible author and dates

A shared byline (`resources/views/components/content/byline.blade.php`) now
appears on guides and tool pages, and the blog byline was extended:

- **By** the author's name (or "Softphoria" when none is set), linked to `/about` with `rel="author"`
- **Published** — the real publication date
- **Updated** — only when the content changed more than a day after publishing
- **Last reviewed** — only when someone has actually recorded a review

No dates were changed to make content look fresh. "Last reviewed" stays empty until you review a page.

> On production the byline shows your admin user's **name**. Check that it is "Susanta Bera", not a username.

### 1.5 Screenshots and share images

Nine real 1200 × 630 captures of the tools in use (`database/seeders/assets/share/`),
taken from the working tools on this branch, not mock-ups:

| Image | Shows |
|---|---|
| exact-image-kb-optimizer | A 493.4 KB JPEG compressed to 48.6 KB (target 50 KB) |
| image-requirements-checker | A 1080 × 1080 image checked against placements |
| social-video-safe-zone-checker | Overlay with detected text boxes and the caption warning |
| subtitle-validator | The built-in error sample: 55/100, 3 errors, 5 warnings |
| utm-builder, px-to-rem-converter, fancy-text-generator | Each tool with real input and output |
| website-seo-pre-launch-checker | A real check of softphoria.com (99/100) |
| site-default | The homepage hero |

Migration `2026_12_17_130000_add_tool_share_images` imports them into the Media
Library with alt text. It **only fills empty slots**: a tool's own share image,
and the site-wide default share image, are never replaced. Guides with no image
of their own fall back to their tool's image. Reversible: `down()` removes
exactly the media it added.

### 1.6 Editorial workflow (Draft → Editorial review → Approved → Published)

Built into the existing Page, Blog post and Tool screens (no new package):

- Two new statuses, **Editorial review** and **Approved**, on pages, posts and tools. Neither is public.
- Edit-screen actions: **Submit for review** · **Approve** (requires all 8 checklist items: original, useful, accurate, authorship, links, images, references, readable) · **Return to draft** (requires a note) · **Mark as reviewed** (for live content: records a review without changing the status).
- Every status change and review is logged (who, when, from → to, note, checklist) and shown as **Editorial history** on the edit screen.
- **Website Setup → Content Review**: the approval switch, the review interval (default 12 months) and three queues — waiting for review, approved but unpublished, and live content never reviewed or overdue.
- **Approval gate** (switch "Require approval before publishing"): content that has never been public can only be published or scheduled once it is Approved. Already-public content is not affected. The deploy migration switches it **on** for existing sites; fresh installs start with it off.
- "Mark as reviewed" sets `last_reviewed_at` without touching `updated_at` or the publication date.

Migration: `2026_12_17_100000_add_editorial_review_tracking` (new `content_reviews`
table + two columns on pages, blog_posts and tools; `down()` returns any
in-review/approved content to draft first).

---

## 2. Additional checks

### 2.1 AdSense publisher ID — verified

Signed in to the AdSense account (read only): the account ID is
**pub-2063854153286945**, the same ID as in `public/ads.txt` and the
verification meta tag. AdSense lists softphoria.com as *Needs attention — Low
value content* and the ads.txt status as **Not found**, because the file is on
this branch and not deployed yet. After deploying, AdSense may take a few days
to re-check it.

### 2.2 Consent vs Google's certified-CMP requirement

Google requires a **Google-certified CMP integrated with the IAB TCF** to serve
ads to users in the EEA, the UK (since 16 January 2024) and Switzerland (since
31 July 2024). The site's own cookie banner is not a certified CMP. Phase B is
still correct for now: no ad script loads at all while serving is off, and it
loads only after "Targeting and advertising" consent once you switch it on.

**Before you switch ads on**, choose one:
1. **Recommended:** turn on AdSense *Privacy & messaging → European regulations* (Google's own certified CMP, free), and let it handle EEA/UK/CH visitors; or
2. Use another Google-certified CMP.

Without one, EEA/UK/CH visitors may get limited or no ads. Sources:
[AdSense Help: CMP requirements](https://support.google.com/adsense/answer/13554116) ·
[Google blog announcement](https://blog.google/products/adsense/new-consent-management-platform-requirements-for-serving-ads-in-the-eea-and-uk/)

---

## 3. Tests

New:
- `tests/Feature/EditorialWorkflowTest.php` — 9 tests: history log, mark-reviewed keeps dates, full review/approve/return cycle in the admin, the approval gate (pages, schedule, tools), new states never public, bylines, body-H1 demotion, Content Review screen.
- `tests/Feature/Public/ContentQualityMigrationsTest.php` — 5 tests: the AWS fix against the real article body (up and down), the About page (up and down), share images (up/down and never replacing an admin's choice), the Pinterest correction (up and down).

Run on 16 December 2026, one folder or file at a time in Docker:

| Run | Result |
|---|---|
| Every top-level `tests/Feature/*.php` (tools, guides, services, editorial) | all pass, except `ExampleTest` (baseline) |
| `tests/Feature/Public` | 196 pass |
| Account, Auth, Contact, Newsletter, Spam | 15, 47, 46, 27, 26 pass |
| `tests/Unit` | 102 pass |
| `tests/Feature/Admin` | 358 of 360 pass; the 2 failures are the baseline below |

Two regressions found and fixed during this run: the tool *create* screen crashed because the workflow actions expected a saved record; and the byline's `rel="author"` collided with a guide test that checks the structured data names no person (the attribute was dropped; it adds nothing).

`ExampleTest` fails before this branch too: it has no database and the homepage needs the `menus` table.

Baseline failures on `develop` (c2400b6), unrelated to this branch:
- `Admin/EmailTemplateResourceTest::test_seeder_creates_one_row_per_configured_recipient` (expects 6 templates, there are 7 since the newsletter commit)
- `Admin/MediaResourceTest::test_deleting_a_media_row_is_a_soft_delete` (Action [delete] not found on table)

---

## 4. Deploy steps (when approved)

1. Back up the database.
2. `git pull`, `npm run build`.
3. `php artisan migrate --force`. Runs the 5 Phase C migrations plus Phase B's 4 if they are not yet deployed.
4. `php artisan optimize:clear`.
5. Check:
   - `/blog/aws-migration-guide` no longer shows "INSERT PORTFOLIO URL" or a second heading. The migration's backup row (settings group `migration_backups`) lists which fixes applied. If the live text has been edited since 16 December, some may not apply.
   - `/about` shows the three new sections.
   - Pages show the byline with your real name.
   - `og:image` on a tool page points to `share-*.jpg`.
   - Admin → Website Setup → Content Review loads and "Require approval" is on.
6. Mark the pages you have actually reviewed with **Mark as reviewed**. Don't do it in bulk without reading them.

Rollback: `php artisan migrate:rollback --step=5` (Phase C only).

---

## 5. Remaining issues and recommendations

| # | Item | Priority |
|---|---|---|
| 1 | Server response on softphoria.com measured at **3.7 s** (SEO checker on the live site). Look at hosting/cache (LiteSpeed cache, OPcache) | High |
| 2 | Give the compress-to-size guides size-specific content before re-indexing 30/200/500 KB | Medium |
| 3 | AWS article "team" wording (see 1.2) | Medium |
| 4 | Confirm the AI-assistance sentence on /about | Medium |
| 5 | Set the safe-zone article's author if you want your name shown | Low |
| 6 | Choose a certified CMP before switching ads on (2.2) | Before ads |
| 7 | After deploy, review each page with the checklist and record it, so "Last reviewed" is real | Ongoing |
| 8 | Phase D–G: final public review, then request the AdSense review — not before the deploy has been live and re-crawled for a while | Next |
