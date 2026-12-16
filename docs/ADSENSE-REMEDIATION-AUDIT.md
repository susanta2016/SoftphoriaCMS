# Softphoria: AdSense "Low value content" audit (Phase A)

**Site:** https://softphoria.com (develop branch, commit c2400b6)
**Audit date:** 2026-12-16
**Scope:** every URL in the live sitemap (54), the internal links found on them (77 unique), common probe URLs, and the repository code that the live site cannot show.
**Changes made during this audit:** none. No code, database record, public content or setting was changed.

AdSense approval can't be guaranteed. Google doesn't publish the exact cause of a "Low value content" decision, so this report lists the evidence that most plausibly contributed. It also lists what is already good and should be kept.

---

## 1. Summary

### What a reviewer sees today

| Area | Evidence |
|---|---|
| Homepage | Reads as an agency brochure: H1 "Technology that moves your business forward." All 9 H2 sections are services, process, portfolio, tech stack, testimonials and blog. **No link to `/tools` or to any tool in the page content.** |
| Navigation | Home / About / Portfolio / Services / Tools / Blog / Contact / "Let's Talk". 5 of the 8 items are business items. |
| Sitemap mix (54 URLs) | 8 tool pages, 19 guide pages under `/tools/*`, 1 tools hub, 9 service pages, 7 portfolio pages, 2 blog posts, 2 blog listings, 6 home/about/contact/legal pages. |
| Publisher content that's genuinely useful | 8 working tools (1,000–2,100 words of support each), 8 image-size guides, 3 safe-zone guides with measured data, and 1 strong original blog article. |
| Content that looks templated | 8 "Compress an image to N KB" pages share one H2 outline, and some pairs are about 50% textually identical. |
| Blog | 2 posts in total. One category page is empty but indexable. One post has two H1s and no visible author. |
| Advertising disclosure | The AdSense script loads on every page without consent. Neither the Privacy Policy nor the Cookie Policy mentions Google AdSense or advertising cookies, and the cookie banner doesn't list it. |

### Most likely contributors to the rejection, in order

1. **Unclear primary purpose:** the homepage and navigation present a web agency, and the useful publisher content (tools and guides) is hard to find from them.
2. **Templated keyword-variation pages:** the 8 compress-to-N-KB pages match the pattern the AdSense policy calls "repetitive keyword variations."
3. **Thin editorial layer:** 2 blog posts, an empty category page, little visible authorship, and no review dates on tools.
4. **Policy gap:** Google requires a privacy disclosure for advertising cookies, and it's missing.

### Already in good shape (keep)

- **HTTPS and redirects:** HTTPS everywhere; the www→apex 301 was verified earlier (Cloudflare).
- **Crawling:** `robots.txt` allows everything and points to the sitemap. All 54 sitemap URLs return 200 with a self-referencing canonical.
- **Titles, descriptions and headings:** every page has a unique title and a meta description of 160 characters or fewer. Every page has a single H1 except one (C-H2 below).
- **Breadcrumbs:** present on tools, guides, services, portfolio and blog, as visible links and as BreadcrumbList.
- **Broken links:** none found among 77 unique internal links. The only 404s were the deliberate probe URLs.
- **Console errors:** none while loading all 8 tool pages.
- **Mobile:** no page-level horizontal scroll at 375 px on 12 key pages. Wide tables scroll inside their own containers.
- **Tools work.** Smoke tests passed on the live site:
  - Fancy Text produced styled output.
  - PX→REM turned 24 px into 1.5 rem.
  - UTM Builder produced `?utm_source=newsletter&utm_medium=email&utm_campaign=dec_launch`.
  - Safe Zone Checker drew its overlay for a 1080×1920 frame.
  - The KB Optimizer accepted a 686 KB JPEG and showed the "≤ 50 KB (50,000 bytes)" target.
- **Privacy claims match the code for the tools tested:**
  - No network request was sent when a file was chosen in the KB Optimizer.
  - The Safe Zone Checker only loaded its own worker script (`/build/assets/detector.worker-*.js`).
  - The SEO checker, which is server-side, correctly does **not** claim to run in the browser. (The "Runs in your browser" text on its page belongs to the Image Requirements Checker related-tool card.)
- **The image-size guides are distinct pages, not templates:** text overlap between them is only 10–13% (5-word shingles).
- **The safe-zone content is original:** it uses measured margins and downloadable overlays.
- **Tool pages already have** an introduction, "How it works", FAQs, use cases and related tools, at 1,000–2,100 words each.

---

## 2. Findings

Fields for each finding: URL · issue · evidence · why it matters · recommendation · priority · effort (S = under half a day, M = 1–3 days, L = more than 3 days) · whether it needs a migration.

### CRITICAL

#### C-1. The homepage doesn't communicate a tools/resources purpose
- **URL:** `/`
- **Issue:** the homepage is entirely agency marketing, and the free tools never appear in its content.
- **Evidence:**
  - Title "Softphoria — Technology that moves your business forward"; H1 "Technology that moves your business forward."
  - H2 sections, in order: services, "More than a website. A technology partner.", "AI, cloud and growth", "Selected projects", "Modern tools for modern solutions" (a tech stack, not the free tools), "From idea to launch", "Trusted by businesses worldwide", "Ideas, tutorials and technology", "Let's build something great together."
  - The page content has **0 links** to `/tools*`. Its calls to action are all business ones: Start a Project, Our Services, View All Services, Start a Conversation.
- **Why it matters:** reviewers judge a site's main purpose from the homepage. An agency brochure offers little that's useful to a general visitor, which is the typical "low value" profile. The tools that do have value can't be found from here.
- **Recommendation (Phase B):** make the homepage tools-first:
  1. a hero that states the free-tools purpose, with tool search;
  2. featured tools;
  3. categories;
  4. guides;
  5. a short "how our tools handle your data" panel;
  6. About;
  7. a clearly labelled Services band that links to `/services`;
  8. the footer.

  Keep the business content, but move it to second place.
- **Priority:** Critical · **Effort:** M · **Migration:** no schema change. This is homepage content and settings (CMS/seeder data), plus possibly one new section type if the existing blocks can't show a tool grid.

#### C-2. The AdSense script runs without consent, and advertising cookies aren't disclosed
- **URL:** every page.
- **Issue:** the policy pages and the cookie banner don't match what the site actually loads.
- **Evidence:**
  - `resources/views/components/seo/head-tags.blade.php:65` loads `pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2063854153286945` on every page, unconditionally. It was added in commit 4c3df86, "ad sense added".
  - The cookie-banner templates only contain GA (`template[data-consent-scripts=tracking]`). `app/Shared/Support/Analytics/AnalyticsIntegrations.php` has no AdSense entry, so the automatic "Analytics and marketing tools" disclosure doesn't list it.
  - `resources/legal/privacy-policy.html` and `resources/legal/cookie-policy.html` don't mention Google AdSense, Google's use of advertising cookies, or how to opt out of personalised ads. The privacy policy says advertising tools run "only with your consent", which the code doesn't do.
- **Why it matters:**
  - AdSense program policies require a privacy policy that discloses that Google and other vendors use cookies to serve ads, and how users can opt out.
  - The current policies also make a consent claim that isn't true.
  - Both are trust problems a reviewer can see.
- **Recommendation (Phase E, but can be done first):**
  - **(a)** While under review, verify the site with the `<meta name="google-adsense-account" content="ca-pub-2063854153286945">` tag instead of loading the ad script. If the account is already verified, this changes nothing on Google's side. *Needs your decision.*
  - **(b)** After approval, register AdSense as an integration under "Targeting and advertising" in `AnalyticsIntegrations` so it loads only with consent and appears in the automatic disclosure.
  - **(c)** Add AdSense wording to the Privacy and Cookie policies: Google's cookies for serving ads, a link to Google's "How Google uses information from sites that use our services" page, and a link to Google Ads Settings for opting out. Change the source HTML **and** the live pages in the admin, because the seeder never overwrites edited pages.
  - **(d)** Before ads serve to visitors in the EEA, UK or Switzerland, a **Google-certified CMP** (IAB TCF v2.2) is needed. The site's own banner isn't certified. Google offers a free certified CMP ("Privacy & messaging" in AdSense).
- **Priority:** Critical · **Effort:** S for (a) and (c); M for (b) and (d) · **Migration:** no.

### HIGH

#### H-1. Eight near-duplicate "compress image to N KB" pages
- **URLs:** `/tools/compress-image-to-10kb`, `-20kb`, `-30kb`, `-50kb`, `-100kb`, `-200kb`, `-500kb`, `-1mb`
- **Issue:** the pages follow one template with the size swapped in.
- **Evidence:**
  - All 8 pages have the same H2 outline: How to compress… / What fits in N KB / Is N KB counted as… / Getting a good result… / If the target cannot be reached / FAQ / Related / CTA.
  - Each page is about 600–660 words.
  - Text overlap, measured with 5-word shingles after normalising the numbers:
    - 10 KB vs 20 KB: **0.54**
    - 50 KB vs 100 KB: **0.49**
    - 20 KB vs 50 KB: 0.30
    - 100 KB vs 1 MB: 0.23
  - For comparison, the image-size guides overlap by only 0.10–0.13.
  - All 8 pages are in the sitemap, carry Article schema, and are dated "By Softphoria · Updated 8 October 2026."
- **Why it matters:** this is the "repetitive keyword or location variations" pattern that AdSense reviewers and Google's scaled-content policy treat as low value, even though each page links to a working tool.
- **Recommendation (needs your decision):**
  - **Option A (preferred):** keep the URLs and give each page content that only fits that size: who actually imposes the limit (named form types, with sources), real before/after results from test images (dimensions and quality reached), size-specific problems, and a worked example. Where a size has nothing distinct to say, take option B for that page.
  - **Option B:** keep the URLs live but set the 3–4 weakest pages (30 KB, 200 KB and 500 KB are candidates) to `noindex, follow` and remove them from the sitemap. Nothing breaks and no redirect is needed.
  - **Option C:** consolidate the pages into one guide with 301 redirects. This conflicts with the "preserve URLs" rule, so it isn't recommended.
- **Priority:** High · **Effort:** M (option A), S (option B) · **Migration:** content changes only. They can be delivered as a reversible data migration or admin edits, with no schema change.

#### H-2. The blog is thin, and has an empty indexable category and markup problems
- **URLs:** `/blog`, `/blog/category/cloud-devops`, `/blog/category/web-development`, `/blog/aws-migration-guide`, `/blog/why-social-media-safe-zone-numbers-differ`
- **Evidence:**
  - `/blog` has 143 words and 2 posts.
  - `/blog/category/cloud-devops` has 92 words and 1 post.
  - `/blog/category/web-development` says "No articles here yet" but is `index, follow`. It isn't in the sitemap, but it is linked from the blog.
  - `/blog/aws-migration-guide`:
    - **two H1s** ("A Practical Guide to Migrating Applications to AWS" and "AWS Migration Guide: Steps, Costs & Checklist");
    - **no visible byline**: the author appears only in JSON-LD, as "Susanta Bera";
    - title is 63 characters; no images.
  - `/blog/why-social-media-safe-zone-numbers-differ` is strong: original measurements and the byline "By Softphoria."
- **Why it matters:** the blog says "Insights & Articles" but holds only two posts. Empty category pages and duplicate H1s look neglected, which works against the "ongoing curation" requirement in Google's message.
- **Recommendation:**
  1. `noindex` any blog category or tag with 0 published posts (code: the category view, about S). Tags are already `noindex`.
  2. Fix the duplicate H1 (the second one probably comes from body content: change it to H2 in the admin).
  3. Show a visible author and date on blog posts.
  4. In Phase D, plan a **small** number of genuinely useful articles tied to the tools, each with an original example. No bulk publishing, and no unreviewed AI drafts.
- **Priority:** High · **Effort:** S (fixes) + ongoing editorial work · **Migration:** no.

#### H-3. Little visible authorship or review information on tools and guides
- **URLs:** all 8 tool pages, the 19 guides, and the blog.
- **Evidence:**
  - The tool pages have no author and no "last reviewed" date. The only exception is in-text wording on `/tools/image-requirements-checker` ("last reviewed in October 2026").
  - The guides show "By Softphoria · Updated 8 October 2026" with no person behind them. The founder, Susanta Bera, is named only on `/about`.
- **Why it matters:** reviewers and users judge whether content is maintained and who stands behind it. "Ongoing content curation" can only be shown by visible, honest review dates.
- **Recommendation:**
  - Add a small "Built and maintained by Susanta Bera · Last reviewed DD Month YYYY" line, linking to `/about`, to every tool, guide and blog post.
  - The date comes from a new `last_reviewed_at` field that changes only when someone actually reviews the page (Phase F). It is never automatic, and the publication date is never touched.
- **Priority:** High · **Effort:** M · **Migration:** **yes**. Add `last_reviewed_at` and `reviewed_by` to `tools`, `pages` and `blog_posts`. The migration is reversible.

#### H-4. The About page only covers the agency
- **URL:** `/about`
- **Evidence:**
  - 416 words. H1 "Building powerful web experiences for over 20 years."
  - The word "tools" appears, but there are **0 links to `/tools`**.
  - It doesn't say where the business is based. The legal pages describe a sole proprietorship in Kolkata, India.
- **Why it matters:** this is the trust page reviewers check for who runs the site and why. Right now it doesn't explain the free tools at all.
- **Recommendation:** add a short "Free tools" section with true facts only:
  - why the tools exist;
  - how they're tested;
  - that most of them run in the browser, and that the SEO checker fetches the page from our server;
  - how to report an error;
  - a link to `/tools`.

  Also state the operator and location as the legal pages already do. Don't invent staff, credentials or figures.
- **Priority:** High · **Effort:** S · **Migration:** no (CMS content).

#### H-5. The 19 guides aren't discoverable from the directory or the navigation
- **URLs:** `/tools`, plus the 19 `/tools/*` guide pages.
- **Evidence:**
  - `/tools` (350 words, with search and category filters) links only to the 8 tools.
  - The guides are reached only through in-text links inside individual tool pages.
  - There's no "Guides" hub, and `/guides` returns 404.
- **Why it matters:** the guides make up most of the original content, yet a visitor (or a reviewer) browsing from the menu never sees them.
- **Recommendation (Phase B):**
  - Add a Guides hub that lists all guides, grouped by topic (image sizes, image compression, video safe zones).
  - **Option 1:** a new `/guides` page that lists the existing `is_tool_guide` pages. Guide URLs stay where they are.
  - **Option 2:** a "Guides" section on `/tools`.
  - Either way, add it to the main navigation.
- **Priority:** High · **Effort:** S–M · **Migration:** no (it can reuse the `pages.is_tool_guide` flag).

#### H-6. `ads.txt` is missing
- **URL:** `/ads.txt`
- **Evidence:** it returns 404, served as the Laravel "Not Found" page.
- **Why it matters:** it isn't a reason for rejection, but AdSense shows an "ads.txt not found" warning, and once ads serve, a missing file can reduce demand.
- **Recommendation:** add `public/ads.txt` containing `google.com, pub-2063854153286945, DIRECT, f08c47fec0942fa0`. It needs to reach the Namecheap `public_html` (copy it, or symlink it the way `build/` is).
- **Priority:** High (low effort) · **Effort:** S · **Migration:** no.

#### H-7. Navigation puts business pages first
- **URLs:** every page (header and footer).
- **Evidence:**
  - Header: Home / About / Portfolio / Services / Tools / Blog / Contact / "Let's Talk" (the CTA).
  - Footer: 5 service links first, then About / Portfolio / Blog / Contact / legal links. **There's no Tools link in the footer.**
- **Recommendation (Phase B):**
  - Header: Free Tools · Guides · Blog · About · Contact, with Services (and Portfolio) under a "Services" item or in secondary navigation.
  - Footer: add a Tools column with all 8 tools and a Guides link. Keep the Services column.
  - Don't hide the business: it stays fully reachable.
- **Priority:** High · **Effort:** S (admin menu records) · **Migration:** no.

### MEDIUM

#### M-1. `og:image` is missing on 47 of 54 pages
- **Evidence:** only `/`, `/about` and 3 portfolio pages have `og:image`. All tools, guides, services, legal pages and blog posts have none.
- **Recommendation:** use a site-wide default share image as a fallback, and a per-tool image where one exists. This affects sharing and organic reach, not the AdSense review itself.
- **Effort:** S · **Migration:** no.

#### M-2. No screenshots or example visuals on tool pages
- **Evidence:** all 8 tool pages have 0 `<img>` in `<main>`. The guides have almost none (`/tools/instagram-reels-safe-zone` has 1).
- **Recommendation:** add 1–2 real, annotated screenshots or example outputs per tool, but only where they help. For example: KB Optimizer before/after file details, a Safe Zone overlay result, a Subtitle Validator report, an SEO checker report. Use real captures, not stock images, and give each one alt text.
- **Effort:** M · **Migration:** no (media library).

#### M-3. The PX to REM page has no related tools and no data statement
- **URL:** `/tools/px-to-rem-converter`
- **Evidence:** it's the only tool page without a "Related tools" section and without a data-handling sentence. Its CTA points to `/services/web-development`.
- **Recommendation:** add related tools (SEO checker, UTM Builder) and one sentence: "Calculations run in your browser; nothing is sent to Softphoria." Check the second part against the code first.
- **Effort:** S · **Migration:** no.

#### M-4. Thinner service pages and the agency/publisher balance
- **URLs:** `/services/ai-development` (453 words), `/services/digital-marketing` (416 words); the other 7 service pages have 600–906 words.
- **Recommendation:** keep the service pages, which are real business information. In Phase B, separate them clearly from the tools area. Expanding these two pages is optional and not AdSense-critical.
- **Effort:** S–M · **Migration:** no.

#### M-5. No editorial workflow or maintenance tracking
- **Evidence:**
  - `BlogPostStatus` has only Draft/Published.
  - `ToolStatus` has its own small enum.
  - `PageStatus` has Draft/Scheduled/Published/Archived.
  - There are no review, approval, link-check or functional-test fields anywhere.
- **Recommendation (Phase F):**
  - Add Editorial Review and Approved statuses for blog posts and pages, plus review and maintenance fields.
  - Add a "Content health" admin dashboard: content needing review, tools needing a functional test, missing metadata, broken internal links (a queued crawler that reuses `SafeFetcher` against our own site), and drafts.
- **Effort:** L · **Migration:** **yes** (reversible).

#### M-6. Core Web Vitals weren't measured
- **Evidence:** this audit couldn't take lab measurements that represent real users.
- **Recommendation:** in Phase E, check the field data in Search Console → Core Web Vitals and run PageSpeed Insights on `/`, `/tools` and two tool pages.
- **Effort:** S · **Migration:** no.

### LOW

| ID | URL | Finding | Recommendation | Effort |
|---|---|---|---|---|
| L-1 | `/blog/aws-migration-guide` | Title is 63 characters; description is 108 | Shorten the title to 60 or fewer | S |
| L-2 | `/about` | Structured data is typed `Article` | Use `AboutPage` | S |
| L-3 | `/` | 7 tap targets under 24×24 px at 375 px wide | Enlarge them in the Phase B redesign | S |
| L-4 | `/` | Testimonials ("Trusted by businesses worldwide") name real clients | Confirm each one is genuine and that you have permission to show it. Don't add any new ones without both | S |
| L-5 | various | `/cdn-cgi/l/email-protection` returns 404 without JavaScript (Cloudflare email obfuscation) | Expected; no action | — |
| L-6 | `/tools/website-seo-pre-launch-checker` | Says "the address and the report are not stored". `Auditor.php:72` logs the exception message when a check group fails, which can contain the URL | Leave the URL out of that log, or reword the claim | S |
| L-7 | `/tools/exact-image-kb-optimizer?target=*` | Query variants are indexable, but their canonical points to the clean URL | Correct; no action | — |

---

## 3. Tool-by-tool notes

| Tool | Words | Supporting content present | Gaps worth fixing |
|---|---|---|---|
| Exact Image KB Optimizer | 1,028 | How it works, use cases, size targets, formats, FAQ, related, links to 8 KB guides | Example visuals; the 8 KB guides (H-1); explain the compression method (quality search, resizing) and output limits in one place |
| Fancy Text Generator | 1,910 | Symbol library, how-to, where to use it, boxes and compatibility, accessibility, Unicode handling, FAQ, related | Platform examples (Instagram bio, captions) and a short list of where styles fail (screen readers, search) |
| Image Requirements Checker | 1,310 | How it works, use cases, checks, requirement sources, "last reviewed", 8 linked guides, FAQ, related | Example result screenshot; make the review date a structured field |
| PX to REM Converter | 1,287 | How it works, table, px vs rem, when to use each, FAQ | Related tools, data statement (M-3) |
| Social Video Safe Zone Checker | 1,042 | Measured zones, TikTok estimate, guides, PNG overlays, FAQ, related | Example overlay screenshot; "common mistakes"; method summary near the tool |
| Subtitle Validator | 1,815 | Detailed checks, common errors and fixes, SRT vs VTT, FAQ, related | Example report screenshot |
| UTM Builder | 1,464 | Parameters, naming conventions, 3 worked examples, FAQ, related | Fine as it is; an optional visual of where UTMs appear in GA4 |
| Website SEO Pre-launch Checker | 2,087 | Checks, how to read the report, mistakes, launch checklist, FAQ, related | Example report screenshot; L-6 wording |

No tool page needs extra words for their own sake. The gaps are visuals, authorship and review dates, and a few specific explanations.

---

## 4. Not checked in this audit

- Core Web Vitals field data (M-6).
- A full end-to-end run of the Image Requirements Checker, Subtitle Validator and SEO checker, and of the KB Optimizer's actual compression and download. Page load and file intake were checked; output was checked for 4 tools. These are Phase G items.
- Testimonial authenticity (L-4). Only you can confirm it.
- The AdSense account's own status page (site verification method, ads.txt status). That needs your AdSense login.
