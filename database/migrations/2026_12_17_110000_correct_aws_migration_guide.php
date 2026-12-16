<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrections to the live blog post /blog/aws-migration-guide (AdSense
 * remediation, Phase C). Only these targeted fixes; the rest of the
 * article is left exactly as written:
 *
 *  1. Remove a second <h1> and an in-body "In this guide" list that
 *     duplicated the automatic table of contents (and whose #anchors did
 *     not match the heading ids, so its links went nowhere). The intro
 *     paragraph after the <h1> is kept.
 *  2. Replace the visible placeholder "AWS migration case study — INSERT
 *     PORTFOLIO URL" with a link to the real case study.
 *  3. Correct outdated tool advice: AWS Application Discovery Service,
 *     AWS Migration Hub and AWS Snow Family devices stopped accepting new
 *     customers on 7 November 2025 (AWS documentation, checked
 *     16 December 2026). AWS points new customers to AWS Transform and,
 *     for physical transfers, AWS Data Transfer Terminal.
 *  4. "Softphoria's Cloud & DevOps team" becomes "Softphoria's Cloud &
 *     DevOps services" (the business is a sole proprietorship).
 *
 * Each fix applies only if its original text is still there. The body
 * before the change is backed up; down() restores it unless the post
 * has been edited since.
 */
return new class extends Migration
{
    private const SLUG = 'aws-migration-guide';

    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_17_correct_aws_migration_guide';

    /**
     * @return array<string, array{0: string, 1: string}> label => [pattern, replacement]
     */
    public static function fixes(): array
    {
        return [
            'duplicate_h1_and_toc' => [
                '~<h1[^>]*>\s*AWS Migration Guide:[^<]*</h1>\s*(<p[^>]*>\s*A practical, decision-focused guide.*?</p>)\s*<p[^>]*>\s*In this guide\s*</p>\s*<ol[^>]*>.*?</ol>~su',
                '$1',
            ],
            'portfolio_placeholder' => [
                '~<a\s+href="[^"]*/portfolio/?"\s*>\s*<strong>\s*AWS migration case study\s*(?:—|&mdash;|&#8212;|-)\s*INSERT PORTFOLIO URL\s*</strong>\s*</a>~u',
                '<a href="/portfolio/enterprise-b2b-ecommerce-aws-platform"><strong>AWS migration case study</strong></a>',
            ],
            'discovery_tools' => [
                '~Tools can help:\s*<a [^>]*>AWS Application Discovery Service</a>\s*collects server configuration and utilization data, and\s*<a [^>]*>AWS Migration Hub</a>\s*can track progress across tools\.~u',
                'Tools can help: for new AWS customers, <a href="https://aws.amazon.com/transform/">AWS Transform</a> now covers discovery, assessment and migration planning. AWS Application Discovery Service and AWS Migration Hub, which this guide previously recommended, stopped accepting new customers on 7 November 2025 (existing customers can keep using them; see the <a href="https://docs.aws.amazon.com/migrationhub/latest/ug/migrationhub-availability-change.html">Migration Hub availability notice</a>).',
            ],
            'offline_transfer' => [
                '~For very large datasets or limited bandwidth, offline transfer options such as the AWS Snow Family may be faster than the network\.~u',
                'For very large datasets or limited bandwidth, moving data physically may be faster than the network. AWS stopped offering Snow Family devices to new customers on 7 November 2025 (see the <a href="https://docs.aws.amazon.com/snowball/latest/developer-guide/snowball-edge-availability-change.html">Snowball Edge availability notice</a>) and now points to <a href="https://aws.amazon.com/data-transfer-terminal/">AWS Data Transfer Terminal</a> or partner solutions.',
            ],
            'faq_discovery_tools' => [
                '~Commonly used ones include Application Discovery Service and Migration Hub for discovery and tracking,~u',
                'Commonly used ones include AWS Transform for discovery, assessment and planning (it replaced Application Discovery Service and Migration Hub for new customers in November 2025),',
            ],
            'faq_bulk_data' => [
                '~and DataSync or the Snow Family for file and bulk data\.~u',
                'and DataSync for file data, or AWS Data Transfer Terminal when data has to be moved physically.',
            ],
            'services_wording' => [
                '~(Cloud (?:&amp;|&) DevOps) team(</a>)~u',
                '$1 services$2',
            ],
        ];
    }

    /**
     * @return array{body: string, applied: list<string>}
     */
    public static function apply(string $body): array
    {
        $applied = [];

        foreach (self::fixes() as $label => [$pattern, $replacement]) {
            $new = preg_replace($pattern, $replacement, $body, 1, $count);

            if ($new !== null && $count > 0) {
                $body = $new;
                $applied[] = $label;
            }
        }

        return ['body' => $body, 'applied' => $applied];
    }

    public function up(): void
    {
        if (DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $post = DB::table('blog_posts')->where('slug', self::SLUG)->first(['id', 'body']);

        if (! $post || ! is_string($post->body)) {
            return;
        }

        $result = self::apply($post->body);

        if ($result['applied'] === []) {
            return;
        }

        DB::table('settings')->insert([
            'group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY, 'type' => 'string',
            'value' => json_encode(['id' => $post->id, 'body' => $post->body, 'after' => $result['body'], 'applied' => $result['applied']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // A real content change, so updated_at moves; published_at does not.
        DB::table('blog_posts')->where('id', $post->id)->update(['body' => $result['body'], 'updated_at' => now()]);
    }

    public function down(): void
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        if (! $value) {
            return;
        }

        $backup = json_decode($value, true);

        DB::table('blog_posts')->where('id', $backup['id'])->where('body', $backup['after'])->update(['body' => $backup['body']]);
        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }
};
