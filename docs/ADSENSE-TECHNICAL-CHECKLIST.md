# Softphoria AdSense remediation: technical checklist (Phase B)

**Branch:** `feature/adsense-low-value-content-fix`, created from `develop` at c2400b6. It is **not committed, pushed or deployed**.

**Last checked locally:** 2026-12-16.

---

## 1. What changed

| Area | Change |
|---|---|
| AdSense | The hard-coded `adsbygoogle.js` in `<head>` (sent on every page without consent) is removed. AdSense is now an integration in `AnalyticsIntegrations` under **Targeting and advertising**. Its script loads only when **Serve ads** is on (Website Setup → Analytics & Tracking) **and** the visitor accepts that category. Serving is off by default. |
| Verification | `<meta name="google-adsense-account" content="ca-pub-…">` is output while a publisher ID is saved. It loads no Google code and sets no cookies. |
| ads.txt | `/ads.txt` is served by the app, generated from the saved publisher ID: `google.com, pub-2063854153286945, DIRECT, f08c47fec0942fa0`. It returns 404 when no ID is saved. Because the app serves it (like `robots.txt`), it also works with Namecheap's separate `public_html`. |
| Policies | The automatic "Analytics and marketing tools" section of the Privacy and Cookie policies now describes the real state. While serving is off: no ads and no advertising code, and the ID appears only for ownership verification. Once serving is on: Google's required disclosure, plus links to Ads Settings, aboutads.info and Google's partner-sites page. It updates by itself, including on the live pages edited in the admin. |
| Homepage | Tools-first hero (with quick links to the live tools in place of the agency artwork), then the new **Free Tools** block (search plus a data-handling note), the new **Tool Guides** block, articles, then Services, Portfolio, Testimonials and the contact CTA. "Why Softphoria", "Technologies", "Our Process" and the logo strip are **hidden on the homepage only** (new "Hide on the homepage" switch), so `/services` still shows them. The "AI, cloud and growth" spotlight is switched off; each of those services has its own page. |
| /services | Now also shows "Technologies We Work With", so the home link `/services#technologies` resolves. |
| Navigation | Header: Free Tools · Guides · Blog · Services ▾ (Web Development, Cloud Services, Portfolio) · About · Contact. The dropdown opens on hover, on keyboard focus and when the chevron is clicked; Escape and an outside click close it. On mobile, the sub-links are indented. `aria-current` is set on the current page. Footer: a new **Free Tools** column comes first. |
| /guides | A new directory of all published tool guides in 3 topics, each linked to its tool. Guide URLs are unchanged (`/tools/{slug}`). It has CollectionPage and BreadcrumbList structured data, a self canonical, and is in the sitemap. It follows the Tools on/off switch. |
| KB guides | `/tools/compress-image-to-30kb`, `-200kb` and `-500kb` are `noindex, follow` and therefore removed from the sitemap. They still return 200, keep a self canonical, stay listed on `/guides` and are **not** blocked in `robots.txt`. |
| SEO checker | Error logs no longer include the exception message, which could contain the address being checked. This keeps the "address isn't stored" statement on the tool page accurate. |

## 2. Migrations (all reversible)

| Migration | up() | down() |
|---|---|---|
| `2026_12_16_120000_move_adsense_publisher_id_to_settings` | Saves `ca-pub-2063854153286945` with serving **off**. Never overwrites an ID that's already saved. | Removes only the values it wrote. |
| `2026_12_16_130000_make_homepage_tools_first` | Backs up the home sections, summary and SEO to `settings` (`migration_backups`), then reorders and edits them and adds 2 sections. Does nothing if there's no home page or a backup already exists. | Restores the backup exactly and deletes the 2 sections it added. |
| `2026_12_16_140000_tools_first_navigation` | Backs up the menu items, then rebuilds the primary menu (reusing items by URL) and adds the footer Free Tools column. | Restores the items and deletes the ones it added. |
| `2026_12_16_150000_noindex_weakest_kb_target_guides` | Sets `robots = noindex, follow` on those 3 guides' SEO rows. | Restores the previous values. |

All four were tested both ways (`tests/Feature/Public/ToolsFirstSiteTest.php`, `AdSenseTest.php`).

## 3. Tests run (Docker, one folder at a time)

| Run | Result |
|---|---|
| `tests/Feature/Public` (includes the 2 new files) | **191 passed** |
| Tools, Services, guide, seeder and SEO-limit tests (9 files) | 74 run, 1 failure. Fixed by narrowing an over-broad assertion in `ToolsModuleTest` (see below), and the file then passed 29/29. |
| Website SEO checker tests | **36 passed** |
| `tests/Feature/Admin` | 360 run: **2 failures not related to this branch** (`EmailTemplateResourceTest`, known since 7c9e1ae; `MediaResourceTest` delete-action lookup; neither area is touched here) |

`ToolsModuleTest::test_only_this_tools_assets_load_on_its_page` asserted that the homepage HTML never contains the text `px-to-rem`. The homepage now links to the tools on purpose, so the test now checks what it was really guarding: no tool interface (`data-px-rem`, `data-utm`) and no tool script on the homepage.

## 4. Local verification

- **Crawl of 42 sitemap URLs + `/`, `/guides` and the 3 noindexed guides:**
  - all return 200, each has a self canonical and one H1;
  - no live ad script anywhere; the verification meta is on every page;
  - no noindexed URL is in the sitemap.
- **Consent, in the browser:**
  - no consent: no ad script;
  - analytics consent only: no ad script;
  - targeting consent: `adsbygoogle.js?client=ca-pub-2063854153286945` is injected.

  I switched serving on only for this test and switched it back off afterwards.
- **`/ads.txt`:** returns 200 as `text/plain; charset=UTF-8` with the exact line.
- **Mobile at 390 px:** no horizontal overflow on `/` or `/guides`. The mobile menu shows the Services sub-links.

## 5. Deploy to softphoria.com (Namecheap), after approval

1. Back up the production database.
2. `git pull` the approved commit, then `npm run build` (or upload `public/build`).
3. `php artisan migrate --force` (the 4 migrations above).
4. `php artisan view:clear && php artisan config:clear && php artisan route:clear`.
5. Check:
   - `https://softphoria.com/ads.txt` returns 200 with the line above;
   - the homepage source contains `google-adsense-account` but no `googlesyndication`;
   - `/guides` returns 200;
   - the 3 KB guides show `noindex, follow`;
   - `/sitemap.xml` contains `/guides` but not those 3.
6. In Admin → Website Setup → Analytics & Tracking, confirm the publisher ID and that **Serve ads** is off.
7. Check the Privacy and Cookie policy pages for the "Advertising" paragraph.

**To roll back:** `php artisan migrate:rollback --step=4`, then redeploy the previous code.

## 6. Open items (not done in Phase B)

- **ads.txt line:** check it against the snippet in your AdSense account (Sites → ads.txt). I can't see the account.
- **The 3 noindexed guides:** check their Search Console clicks and impressions and any backlinks before considering consolidation. Nothing has been consolidated.
- **Before switching Serve ads on** for visitors in the EEA, UK or Switzerland, Google requires a certified CMP.
- **Footer "Free Tools" column:** lists the tools that were live when the migration ran. Add new tools in Admin → Menus.
- **`HomePageSeeder`:** still seeds the old agency layout on a brand-new install. Production and dev are changed by the migration.
- **Header "Let's Talk" button:** kept (genuine business contact). Its label and link are in Website Setup → General.
- **Remaining audit items for later phases:**
  - About page "Free tools" section (H-4)
  - blog fixes (H-2)
  - visible maintainer and review dates (H-3)
  - `og:image` fallback (M-1)
  - tool screenshots (M-2)
  - PX→REM related tools (M-3)
  - editorial workflow (Phase F)
