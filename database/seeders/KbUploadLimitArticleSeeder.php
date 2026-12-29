<?php

namespace Database\Seeders;

use App\Enums\BlogPostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Blog article "Why Your Image Still Fails a KB Upload Limit" (2026-12-29).
 *
 * Every byte count in the article was measured on 29 December 2026: one
 * 1440 × 1920 phone photo (already a JPEG, 290,678 bytes) re-encoded with
 * PHP GD (libjpeg, libwebp, zlib level 9) at the stated sizes and qualities.
 * The photo itself is not published. Seeds a Draft only, and never touches
 * an existing post with the same slug, so admin edits are never overwritten.
 */
class KbUploadLimitArticleSeeder extends Seeder
{
    public const string SLUG = 'why-images-fail-kb-upload-limits';

    public function run(): void
    {
        if (BlogPost::query()->where('slug', self::SLUG)->exists()) {
            $this->command?->info('/blog/'.self::SLUG.' already exists — left unchanged.');

            return;
        }

        $actor = User::query()->orderBy('id')->first();

        $category = BlogCategory::query()->firstOrCreate(
            ['slug' => 'image-media'],
            ['name' => 'Image & Media', 'description' => 'File sizes, formats and dimensions for images and video, tested rather than guessed.'],
        );

        $post = BlogPost::query()->create([
            'title' => self::title(),
            'slug' => self::SLUG,
            'excerpt' => self::excerpt(),
            'body' => self::body(),
            'blog_category_id' => $category->getKey(),
            'status' => BlogPostStatus::Draft,
            'author_id' => $actor?->getKey(),
            'created_by' => $actor?->getKey(),
            'updated_by' => $actor?->getKey(),
        ]);

        $post->seo()->create([
            'meta_title' => self::metaTitle(),
            'meta_description' => self::metaDescription(),
        ]);

        $this->command?->info('Created /blog/'.self::SLUG.' as a draft.');
    }

    public static function title(): string
    {
        return 'Why Your Image Still Fails a KB Upload Limit (and How to Fix It)';
    }

    public static function metaTitle(): string
    {
        return 'Why Your Image Fails a KB Upload Limit: Tested Fixes';
    }

    public static function metaDescription(): string
    {
        return 'We re-encoded one photo dozens of ways to see what really moves file size: KB vs KiB, pixel size, JPEG quality, PNG and WebP. Exact byte counts inside.';
    }

    public static function excerpt(): string
    {
        return 'A form says "under 30 KB", your file says 30 KB, and the upload still fails. We re-encoded one photo dozens of ways to find out what actually moves file size, with exact byte counts.';
    }

    public static function body(): string
    {
        return <<<'HTML'
<p>An application form says the photo must be <strong>under 30 KB</strong>. Your computer says the file is 30 KB. The upload still fails. Or you shrink the picture, re-save it at "high quality", and it somehow gets <em>bigger</em>.</p>
<p>Instead of repeating general advice, we took one ordinary photo and re-encoded it dozens of ways, recording the exact size of every result in bytes. The numbers below show what actually moves file size, and in what order to change things so the image passes without looking worse than it needs to.</p>

<h2>Key takeaways</h2>
<ul>
<li><strong>"KB" means two different numbers.</strong> 30 KB can mean 30,000 bytes or 30,720 bytes. Aim below 30,000 and the file passes either way.</li>
<li><strong>Pixel dimensions matter most.</strong> Halving the width and height cut our JPEG by about 74%.</li>
<li><strong>Quality 70 is the sweet spot to try first.</strong> Going from 90 to 70 cut the file by 55%; going from 70 to 40 saved only another 31%.</li>
<li><strong>Re-saving at very high quality can make a file larger.</strong> Our 291 KB photo became 400 KB at quality 95.</li>
<li><strong>Photos do not belong in PNG.</strong> The same 480 px image was 8.6 times larger as PNG than as JPEG.</li>
</ul>

<h2>How we tested</h2>
<p>We used a single 1440 × 1920 photo taken on a phone indoors, already saved as a JPEG of 290,678 bytes. Each version was re-encoded with PHP's GD library (libjpeg for JPEG, libwebp for WebP, maximum zlib compression for PNG) and measured as the exact number of bytes written. The test was run on 29 December 2026.</p>
<p>Different photos and different encoders give different numbers: a busy outdoor scene compresses less than a plain wall, and the encoder in your phone or browser is not identical to libjpeg. The <em>pattern</em> is what carries over, and it held throughout the test.</p>

<h2>1. "KB" is not one number</h2>
<p>A kilobyte is officially 1,000 bytes. Many programs, however, count in units of 1,024 bytes (properly called kibibytes, KiB) and still label them "KB". Upload forms are written by many different developers, so you cannot know which one a form uses.</p>
<table>
<thead><tr><th>Limit as written</th><th>If 1 KB = 1,000 bytes</th><th>If 1 KB = 1,024 bytes</th></tr></thead>
<tbody>
<tr><td>20 KB</td><td>20,000 bytes</td><td>20,480 bytes</td></tr>
<tr><td>30 KB</td><td>30,000 bytes</td><td>30,720 bytes</td></tr>
<tr><td>50 KB</td><td>50,000 bytes</td><td>51,200 bytes</td></tr>
<tr><td>100 KB</td><td>100,000 bytes</td><td>102,400 bytes</td></tr>
<tr><td>1 MB</td><td>1,000,000 bytes</td><td>1,048,576 bytes</td></tr>
</tbody>
</table>
<p>Your own computer adds to the confusion. Windows File Explorer counts in units of 1,024 and rounds <em>up</em>, so any file from 29,697 to 30,720 bytes is shown as "30 KB". A file in the upper part of that range is over the limit for a form that counts 30,000 bytes, even though Explorer says 30 KB. macOS Finder counts in units of 1,000.</p>
<p><strong>The fix:</strong> check the exact size in bytes (Windows: right-click → Properties; Mac: Get Info) and keep it below the 1,000-byte figure. Our <a href="/tools/exact-image-kb-optimizer">Exact Image KB Optimizer</a> uses 1 KB = 1,000 bytes for this reason, so its results pass however the site counts.</p>

<h2>2. Pixel dimensions matter more than anything else</h2>
<p>File size follows the number of pixels. Halve the width and the height and you keep only a quarter of the pixels. Here is the same photo at different widths, saved as JPEG at quality 80 and quality 60:</p>
<table>
<thead><tr><th>Dimensions</th><th>JPEG quality 80</th><th>JPEG quality 60</th></tr></thead>
<tbody>
<tr><td>1440 × 1920</td><td>208,499 bytes</td><td>112,365 bytes</td></tr>
<tr><td>1080 × 1440</td><td>101,442 bytes</td><td>68,716 bytes</td></tr>
<tr><td>900 × 1200</td><td>76,337 bytes</td><td>52,353 bytes</td></tr>
<tr><td>720 × 960</td><td>54,994 bytes</td><td>37,535 bytes</td></tr>
<tr><td>600 × 800</td><td>41,303 bytes</td><td>28,398 bytes</td></tr>
<tr><td>480 × 640</td><td>29,838 bytes</td><td>20,563 bytes</td></tr>
<tr><td>360 × 480</td><td>19,607 bytes</td><td>13,641 bytes</td></tr>
</tbody>
</table>
<p>Going from 1440 to 720 pixels wide cut the quality-80 file from 208,499 to 54,994 bytes, a 74% reduction. A camera photo is often 3,000 to 4,000 pixels wide, far more than a form preview or an ID card photo needs. Check the form for a required size in pixels first and resize to that; it is the single biggest saving.</p>
<p>Be careful in the other direction too. Many forms also set a <em>minimum</em> width, height or file size. If a form asks for, say, 10 KB to 30 KB, an over-compressed 6 KB thumbnail is rejected as well. The <a href="/tools/image-requirements-checker">Image Requirements Checker</a> shows dimensions, aspect ratio, format and file size together, so you can see every rule at once.</p>

<h2>3. JPEG quality: big savings early, small savings later</h2>
<p>JPEG quality is a scale from 0 to 100 that controls how much detail the encoder throws away. The savings are not even across the scale. At full size:</p>
<table>
<thead><tr><th>JPEG quality</th><th>Size</th><th>Change from quality 90</th></tr></thead>
<tbody>
<tr><td>95</td><td>400,267 bytes</td><td>+37%</td></tr>
<tr><td>90</td><td>291,239 bytes</td><td>—</td></tr>
<tr><td>85</td><td>263,074 bytes</td><td>−10%</td></tr>
<tr><td>80</td><td>208,499 bytes</td><td>−28%</td></tr>
<tr><td>70</td><td>130,289 bytes</td><td>−55%</td></tr>
<tr><td>60</td><td>112,365 bytes</td><td>−61%</td></tr>
<tr><td>50</td><td>99,132 bytes</td><td>−66%</td></tr>
<tr><td>40</td><td>89,514 bytes</td><td>−69%</td></tr>
</tbody>
</table>
<p>Most of the saving happened between 90 and 70. Below 60, each step saved little while the picture visibly degraded: faces get blotchy and edges grow halos.</p>
<p>Notice the first row. Our photo was already a JPEG of 290,678 bytes. Saving it again at quality 95 produced <strong>400,267 bytes</strong>, 38% larger than the file we started with, and with no extra detail, because the detail lost the first time does not come back. If an editing app's "Save" made your file bigger, this is why: it re-encoded at a higher quality than the original.</p>

<h2>4. Lower quality before you shrink, within reason</h2>
<p>Putting the two together: what is the largest picture that fits under 30,000 bytes at each quality? We searched in 20-pixel steps.</p>
<table>
<thead><tr><th>JPEG quality</th><th>Largest width under 30,000 bytes</th></tr></thead>
<tbody>
<tr><td>90</td><td>360 px</td></tr>
<tr><td>80</td><td>480 px</td></tr>
<tr><td>70</td><td>540 px</td></tr>
<tr><td>60</td><td>620 px</td></tr>
</tbody>
</table>
<p>At quality 60, the image can be 620 pixels wide instead of 360: almost three times as many pixels within the same limit. For a small upload limit, a slightly softer but larger photo usually looks better, and is more useful to whoever checks it, than a tiny, crisp one. The useful floor is around quality 55 to 60; below that, shrinking the dimensions a little further is the better trade.</p>
<p>This is the order the <a href="/tools/exact-image-kb-optimizer">Exact Image KB Optimizer</a> follows: it keeps your dimensions, lowers quality step by step down to a floor, and reduces the dimensions only if the image still does not fit, then measures the real result before you download it. It runs in your browser, so the photo is never uploaded to us.</p>

<h2>5. The wrong format can cost you 8 times the size</h2>
<p>PNG is lossless: it keeps every pixel exactly. That is right for screenshots, logos and text, and wrong for photos.</p>
<table>
<thead><tr><th>Dimensions</th><th>PNG</th><th>JPEG quality 80</th><th>WebP quality 80</th></tr></thead>
<tbody>
<tr><td>720 × 960</td><td>510,264 bytes</td><td>54,994 bytes</td><td>26,958 bytes</td></tr>
<tr><td>480 × 640</td><td>256,984 bytes</td><td>29,838 bytes</td><td>16,056 bytes</td></tr>
</tbody>
</table>
<p>At 480 × 640 the PNG was 8.6 times larger than the JPEG. If your photo came from a screenshot or an editing app that saves PNG by default, convert it to JPEG rather than squeezing the PNG. Renaming <code>photo.png</code> to <code>photo.jpg</code> does not convert anything: the bytes stay the same, and many upload forms check the file's actual contents, not just its name.</p>
<p>WebP was about half the size of the equivalent JPEG in our test. It is a good choice when a form accepts it, but many government, exam and job portals accept only JPG or PNG, so check the allowed formats before you use it.</p>

<h2>6. Hidden data you cannot see</h2>
<p>A photo straight from a phone carries extra data besides the picture: EXIF metadata (camera model, date, settings and often the GPS location), sometimes a small embedded preview image, and a colour profile. It adds bytes and can reveal more than you intend, such as where the photo was taken.</p>
<p>Re-encoding the image drops most of it. Tools that redraw the picture in the browser, including ours, write only the image itself. If you share photos publicly, that privacy benefit matters as much as the bytes. (We did not measure metadata here: our test photo had none left to measure.)</p>

<h2>A checklist that works for most upload limits</h2>
<ol>
<li><strong>Read every rule:</strong> maximum and minimum file size, required dimensions or aspect ratio, and allowed formats.</li>
<li><strong>Use the right format:</strong> JPEG for photos, unless the form says otherwise.</li>
<li><strong>Resize to the required dimensions</strong>, or to about 600 to 1,000 pixels on the long side if none are given.</li>
<li><strong>Lower the JPEG quality</strong>, starting around 80 and going no lower than about 55 to 60.</li>
<li><strong>If it still does not fit, reduce the dimensions</strong> in small steps.</li>
<li><strong>Check the size in bytes</strong> and keep it under the limit multiplied by 1,000.</li>
<li><strong>Never re-save a JPEG at a higher quality</strong> than it already has.</li>
</ol>
<p>If you would rather not do it by hand, the <a href="/tools/exact-image-kb-optimizer">Exact Image KB Optimizer</a> does steps 4 to 6 automatically for any target. There are also step-by-step guides for common limits: <a href="/tools/compress-image-to-20kb">20 KB</a>, <a href="/tools/compress-image-to-30kb">30 KB</a>, <a href="/tools/compress-image-to-50kb">50 KB</a> and <a href="/tools/compress-image-to-100kb">100 KB</a>.</p>
HTML;
    }
}
