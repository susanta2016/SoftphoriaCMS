<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editorial workflow (AdSense remediation, Phase C).
 *
 *  - pages, blog_posts and tools get `last_reviewed_at` / `last_reviewed_by`:
 *    the date someone last checked the content against the editorial
 *    checklist. Recording a review never touches `updated_at` or the
 *    publication date, so pages are not made to look fresher than they are.
 *  - `content_reviews` is the history: status changes (Draft → Editorial
 *    review → Approved → Published …) and completed reviews, with who,
 *    when, an optional note and the checklist that was confirmed.
 *  - The statuses themselves are plain strings, so the two new states
 *    (in_review, approved) need no column change.
 *
 * On a database that already has content, "Require approval before
 * publishing" is switched on; on a fresh one it is left at its default
 * (off) so nothing changes for an empty install.
 */
return new class extends Migration
{
    private const TABLES = ['pages', 'blog_posts', 'tools'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('last_reviewed_at')->nullable();
                $table->foreignId('last_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        Schema::create('content_reviews', function (Blueprint $table): void {
            $table->id();
            $table->morphs('reviewable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->json('checklist')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['reviewable_type', 'reviewable_id', 'created_at']);
        });

        if (DB::table('pages')->exists() && ! DB::table('settings')->where('group', 'editorial')->where('key', 'require_approval')->exists()) {
            DB::table('settings')->insert([
                'group' => 'editorial', 'key' => 'require_approval', 'value' => '1', 'type' => 'boolean',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Content left in a workflow state the old code doesn't know goes back to Draft.
        foreach (self::TABLES as $name) {
            DB::table($name)->whereIn('status', ['in_review', 'approved'])->update(['status' => 'draft']);
        }

        Schema::dropIfExists('content_reviews');

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('last_reviewed_by');
                $table->dropColumn('last_reviewed_at');
            });
        }

        DB::table('settings')->where('group', 'editorial')->delete();
    }
};
