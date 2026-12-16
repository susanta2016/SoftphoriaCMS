# softphoria.com performance report

**Date:** 16 December 2026
**Branch:** `feature/adsense-low-value-content-fix` (after fbe2e67)
**Trigger:** the Website SEO Pre-launch Checker reported a 3.7 s server response for https://softphoria.com.
**Scope:** measurements are read-only against production; the changes are made only on the branch. Nothing was deployed.

## 1. Summary

| Finding | Evidence | Action |
|---|---|---|
| The 3.7 s figure is not server time | One sample from the local dev machine. It includes DNS, TCP, TLS and the full download (`SafeFetcher` times the whole request, as the finding's evidence text says) | None needed. Explained below |
| Network and TLS cost about 0.4–0.5 s per new connection from here | curl split: TCP ≈ 0.20 s, TLS done ≈ 0.43 s, even for a Cloudflare-cached CSS file | Outside the app. Cloudflare already terminates TLS |
| Laravel response ≈ 0.4 s warm, 0.8–1.1 s on a fresh connection, one 6.1 s spike on `/blog` | TTFB minus TLS time, several samples per page | Recommendations for the host (§4) |
| **Homepage LCP is 6.7 s** (desktop, Chrome) | The LCP element is a 1.5 MB PNG (1606 × 979) served at its original size | **Fixed** (§3.1) |
| The media pipeline already made WebP/AVIF versions, but no page used them | Production has `…-responsive-1280.webp` at 66 KB and `.avif` at 39 KB for that image | **Fixed** (§3.1) |
| Each page ran the same `settings` queries 15+ times | Query log: 12 single-key and 5 whole-group lookups per page | **Fixed** (§3.2) |
| Ad scripts load on the live site before consent | `adsbygoogle.js` and DoubleClick requests on the live homepage | Already fixed in Phase B (not yet deployed) |
| HTML size | Homepage is 262 KB raw (108 KB of it inline brand-logo SVGs) but 38 KB over the wire with Brotli | Left as is. Small on the wire, and changing it risks the visuals |
| Static assets | `/build/assets/*` have `max-age=604800` and Cloudflare cache HIT | Left as is. See §4 for a possible longer cache |
| CLS | 0 on the homepage and a tool page | Nothing to do |

## 2. Measurements

### 2.1 Live network split (curl from the dev machine, 16 Dec 2026)

| URL | TCP | TLS done | TTFB | Total |
|---|---|---|---|---|
| `/build/assets/app-*.css` (Cloudflare HIT) | 0.20 | 0.41 | 0.62 | 0.87 |
| `/robots.txt` (Laravel) | 0.19 | 0.41 | 1.20 | 1.20 |
| `/` | 0.19 | 0.45 | 1.46 | 2.32 |
| `/tools` | 0.19 | 0.47 | 1.49 | 1.98 |
| `/about` | 0.21 | 0.43 | 1.38 | 1.70 |
| `/blog` (one spike) | 0.19 | 0.50 | 6.11 | 6.66 |

On a reused connection, `/tools` and `/about` respond in about 0.43 s, so the extra 0.4–0.6 s on a fresh connection comes from connection setup and a cold PHP worker. That pattern, plus the occasional multi-second spike, fits a shared LiteSpeed host where PHP workers start on demand.

### 2.2 Core Web Vitals (Chrome, desktop, live site)

| Page | FCP | LCP | CLS | LCP element |
|---|---|---|---|---|
| `/` | — | **6,728 ms** | 0 | hero PNG, 1.5 MB |
| `/tools/exact-image-kb-optimizer` | 1,328 ms | 1,328 ms | 0 | text |

PageSpeed Insights could not be run because the anonymous API quota was used up for the day. Re-run https://pagespeed.web.dev for mobile after deploying.

### 2.3 Database queries per page (local, same code and data shape)

| Page | Queries before | Queries after | Query time before → after |
|---|---|---|---|
| `/` | 48 | 35 | 26.6 → 19.1 ms |
| `/tools` | 35 | 22 | 14.5 → 11.8 ms |
| `/guides` | 34 | 21 | 15.9 → 10.7 ms |
| `/tools/utm-builder` | 39 | 26 | 16.9 → 13.5 ms |
| `/blog` | 39 | 22 | 19.2 → 12.4 ms |
| `/about` | 43 | 32 | 22.7 → 16.6 ms |
| `/services` | 42 | 25 | 20.3 → 13.4 ms |

"After" includes the few extra queries the picture component makes to load image variants. Database time is small either way: the bigger costs are PHP start-up and the images.

Local wall-clock timings are not used. Docker on Windows has a 0.55 s floor even for `robots.txt`, because of its file mount.

## 3. Changes on the branch

### 3.1 Serve existing responsive image variants

`resources/views/components/media/picture.blade.php` (new) renders a `<picture class="contents">` with AVIF and WebP `srcset`s built from the `responsive` variants that `GenerateImageVariantsJob` already creates (640 and 1280 px). The original upload stays as the `<img>` fallback.

- It renders a plain `<img>` when an image has no variants.
- It never uses variants for GIF or SVG originals, to keep animation and vector quality.
- `display: contents` means no extra layout box, so classes, aspect ratios and hover effects are unchanged.
- No new files are generated and no new packages are added.

Used for:
- **Above the fold:** home hero, hero band, blog cover, service cover, portfolio cover.
- **Large card images:** portfolio cards, project cards, gallery cards, image-text sections.

Expected effect for the homepage hero: about 1.5 MB → about 39 KB (AVIF) or 66 KB (WebP). That is the LCP element, so LCP should drop sharply. Measure it after deploying (§5).

Checked locally in Chrome: `/about` loads `about-softphoria-story-responsive-1280.avif`, and the portfolio cards load `…-responsive-640.avif`, with the same layout.

### 3.2 Read settings once per request

`SettingsRepository` now loads each settings group once and keeps it for the rest of the request or queued job. Values are still decoded one key at a time, so reading one key never decrypts its neighbours.

The cache is cleared:
- by `set()`;
- by any `Setting` model save or delete;
- at the start of every request (`rebinding('request')`) and every queued job;
- after migrations;
- when the app boots.

So a change is always visible on the next request.

## 4. Recommendations for the host (not changed: needs server access)

1. **Laravel caches on every deploy:** `php artisan optimize` (config, route, event and view caches). Check that it is in the Namecheap deploy routine; without it each request re-reads config and route files.
2. **OPcache:** confirm it is on for the site's PHP version in cPanel → *Select PHP Version → Options*.
3. **LiteSpeed worker spin-up:** the cold-connection penalty and the 6 s spike point to PHP workers starting on demand. Namecheap's plan limits decide how many stay warm. If spikes continue, ask support about the LSAPI `PHP_LSAPI_CHILDREN` and keep-alive limits for the account.
4. **Static asset cache:** `/build/assets/*` filenames contain a content hash, so a 1-year `immutable` cache is safe. Production serves `public_html`, so this goes in `public_html/.htaccess` or a Cloudflare Cache Rule rather than the repository.
5. **Re-measure:** run PageSpeed Insights (mobile and desktop) for `/`, `/tools` and one tool page after deploying.

## 5. Verify after deploy

```bash
for u in / /tools /about; do
  curl -s -o /dev/null -w "$u ttfb=%{time_starttransfer} total=%{time_total}\n" https://softphoria.com$u
done
curl -s https://softphoria.com/ | grep -o '<source type="image/avif"[^>]*>' | head -1
```

Then in Chrome DevTools → Network → Img, the hero should be the `.avif` variant at tens of KB, not the PNG.
