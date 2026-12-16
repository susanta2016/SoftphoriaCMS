# Softphoria: AdSense remediation plan (proposed, awaiting approval)

This plan is based on `docs/ADSENSE-REMEDIATION-AUDIT.md` (2026-12-16). The finding IDs (C-1, H-1, …) refer to that audit.

**Branch:** `feature/adsense-low-value-content-fix`, created from `develop`. It hasn't been created yet. Switch with `git -c core.hooksPath=/dev/null` so the post-checkout hook doesn't copy `.env.develop` over `.env`.

**Rules:**
- Commit locally only; never push.
- No route changes; no removed features.
- Reversible migrations only.
- Run tests one folder at a time in Docker.
- No deploy without approval.

## Decisions needed before Phase B

| # | Decision | Options | Recommendation |
|---|---|---|---|
| D1 | Homepage direction | (a) tools-first, with a Services band lower down · (b) keep the agency hero and add a large tools section | (a) |
| D2 | The 8 compress-to-N-KB pages (H-1) | (A) rewrite each with content specific to that size · (B) `noindex` + remove from the sitemap for the weakest (30 KB, 200 KB, 500 KB) and rewrite the rest · (C) 301 into one guide | (B) now, then (A) gradually |
| D3 | AdSense script during review (C-2a) | (a) replace with the `google-adsense-account` meta tag until approved · (b) keep the script, gated behind "Targeting and advertising" consent | (a) |
| D4 | Navigation (H-7) | Free Tools · Guides · Blog · About · Contact, with Services and Portfolio grouped under "Services" | As proposed |
| D5 | Guides hub (H-5) | (1) new `/guides` page · (2) a section on `/tools` | (1). It's a new URL; no existing URL changes |

## Phases

| Phase | Work | Findings | Effort | Migration |
|---|---|---|---|---|
| **E0 (do first)** | Disclose AdSense in the Privacy and Cookie policies (source HTML **and** the live pages via the admin); apply D3; add `public/ads.txt` and get it into Namecheap `public_html` | C-2, H-6 | S | No |
| **B** | Tools-first homepage; header and footer navigation; Guides hub; About page "Free tools" section | C-1, H-4, H-5, H-7, L-3 | M | No (content/settings; maybe 1 new section type) |
| **C** | Per-tool improvements from the audit's §3: real screenshots, PX→REM related tools and data statement, method/limitations notes, visible maintainer line; apply D2 to the KB guides | H-1, H-3 (display), M-2, M-3, L-6 | M | No (content; optional data migration for D2) |
| **D** | Blog: `noindex` empty categories, fix the AWS post's duplicate H1 and title length, add visible byline and dates; editorial calendar for a few original articles tied to the tools (drafted with your review, never auto-published) | H-2, L-1 | S + ongoing | No |
| **E** | Trust and technical: Core Web Vitals (Search Console + PSI), `og:image` fallback, `AboutPage` schema, confirm testimonials, mobile re-check, certified CMP plan before ads serve in the EEA/UK | C-2d, M-1, M-6, L-2, L-4 | S–M | No |
| **F** | Editorial workflow (Draft → Editorial Review → Approved → Published), plus `last_reviewed_at`/`reviewed_by` and a content-health dashboard (review due, functional tests due, missing metadata, broken internal links, drafts) | H-3, M-5 | L | **Yes** (reversible) |
| **G** | Final review: end-to-end run of every tool, full crawl, policy and code consistency, then write `docs/ADSENSE-FINAL-REVIEW.md` before you request reconsideration | all | S–M | No |

## Documents

| Document | Status |
|---|---|
| `docs/ADSENSE-REMEDIATION-AUDIT.md` | Done (Phase A) |
| `docs/ADSENSE-REMEDIATION-PLAN.md` | This file |
| `docs/ADSENSE-CONTENT-QUALITY.md` | Phase C/D (editorial checklist and per-tool content standard) |
| `docs/ADSENSE-TECHNICAL-CHECKLIST.md` | Phase E |
| `docs/ADSENSE-FINAL-REVIEW.md` | Phase G |

`docs/` is gitignored, so these files need `git add -f` when committed.

## Reconsideration timing

Request a new review only after Phases E0, B, C, D and G are live and have been crawled (Search Console → URL inspection on `/`, `/tools` and `/guides`). Approval is never guaranteed.
