<?php

/**
 * @file OcmSchemaMigration.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class OcmSchemaMigration
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Tables of the proposal and chapter-collection pipeline.
 */

namespace APP\plugins\generic\ompCollectionManager;

use APP\core\Application;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OcmSchemaMigration extends Migration
{
    public const SCHEMA_VERSION = 7;

    public const PLUGIN_NAME = 'ompcollectionmanagerplugin';

    public function up(): void
    {
        if (!Schema::hasTable('ocm_proposals')) {
            Schema::create('ocm_proposals', function (Blueprint $table) {
                $table->bigInteger('proposal_id')->autoIncrement();
                $table->bigInteger('submission_id');
                $table->text('concept')->comment('Localized JSON: {locale: value}');
                $table->longText('outline')->nullable()->comment('Localized JSON: {locale: value}');
                $table->string('phase', 32)->default('proposal');
                $table->date('deadline_default')->nullable()->comment('Volume-level chapter deadline inherited by chapters unless overridden');
                $table->datetime('date_submitted')->nullable();
                $table->datetime('date_decided')->nullable();
                $table->bigInteger('decided_by')->nullable();
                $table->text('decision_note')->nullable();
                $table->datetime('date_created');
                $table->datetime('date_modified');
                $table->unique(['submission_id'], 'ocm_proposals_submission_id');
            });
        }

        if (!Schema::hasTable('ocm_proposed_chapters')) {
            Schema::create('ocm_proposed_chapters', function (Blueprint $table) {
                $table->bigInteger('proposed_chapter_id')->autoIncrement();
                $table->bigInteger('proposal_id');
                $table->integer('seq')->default(0);
                $table->text('title')->comment('Localized JSON: {locale: value}');
                $table->longText('abstract')->nullable()->comment('Localized JSON: {locale: value}');
                $table->string('author_name', 255)->default('');
                $table->string('author_email', 255)->default('');
                $table->bigInteger('sample_file_id')->nullable();
                $table->bigInteger('chapter_id')->nullable();
                $table->datetime('date_created');
                $table->datetime('date_modified');
                $table->index(['proposal_id'], 'ocm_proposed_chapters_proposal');
                $table->unique(['proposal_id', 'seq'], 'ocm_proposed_chapters_seq');
            });
        }

        if (!Schema::hasTable('ocm_chapter_users')) {
            Schema::create('ocm_chapter_users', function (Blueprint $table) {
                $table->bigInteger('chapter_user_id')->autoIncrement();
                $table->bigInteger('chapter_id');
                $table->bigInteger('author_id');
                $table->bigInteger('user_id')->nullable()->comment('Null until the invitation is accepted');
                $table->bigInteger('invitation_id')->nullable();
                $table->string('link_key', 64);
                $table->datetime('date_invited')->nullable();
                $table->datetime('date_first_opened')->nullable();
                $table->datetime('date_registered')->nullable();
                $table->index(['chapter_id'], 'ocm_chapter_users_chapter');
                $table->index(['author_id'], 'ocm_chapter_users_author');
                $table->index(['user_id'], 'ocm_chapter_users_user');
                $table->unique(['link_key'], 'ocm_chapter_users_link_key');
            });
        }

        if (!Schema::hasTable('ocm_chapter_state')) {
            Schema::create('ocm_chapter_state', function (Blueprint $table) {
                $table->bigInteger('chapter_id');
                $table->string('contribution', 32)->default('invited')
                    ->comment('invited | opened | committed | writing | delivered | declined | withdrawn');
                $table->date('deadline')->nullable();
                $table->datetime('reminder_sent')->nullable();
                $table->integer('overdue_count')->default(0);
                $table->datetime('last_overdue')->nullable();
                $table->boolean('reminders_paused')->default(false);
                $table->datetime('declined_at')->nullable();
                $table->datetime('cancelled_at')->nullable();
                $table->datetime('date_created');
                $table->datetime('date_modified');
                $table->primary(['chapter_id'], 'ocm_chapter_state_pkey');
                $table->index(['contribution'], 'ocm_chapter_state_contribution');
            });
        }

        if (!Schema::hasTable('ocm_email_log')) {
            Schema::create('ocm_email_log', function (Blueprint $table) {
                $table->bigInteger('log_id')->autoIncrement();
                $table->string('event', 64);
                $table->string('mailable', 255)->nullable();
                $table->string('recipient', 255)->default('');
                $table->bigInteger('sent_by')->nullable();
                $table->datetime('date_sent')->nullable();
                $table->boolean('suppressed')->default(false);
                $table->bigInteger('submission_id')->nullable();
                $table->bigInteger('chapter_id')->nullable();
                $table->index(['submission_id'], 'ocm_email_log_submission');
                $table->index(['chapter_id'], 'ocm_email_log_chapter');
                $table->index(['event'], 'ocm_email_log_event');
            });
        }

        if (!Schema::hasTable('ocm_chapter_submissions')) {
            Schema::create('ocm_chapter_submissions', function (Blueprint $table) {
                $table->bigInteger('chapter_id')->comment('Chapter of the book (submission_chapters)');
                $table->bigInteger('submission_id')->comment('Hidden submission that carries the chapter review');
                $table->bigInteger('book_submission_id');
                $table->datetime('date_spawned');
                $table->datetime('date_rolled_up')->nullable();
                $table->bigInteger('rolled_up_file_id')->nullable()->comment('Submission file copied into the book');
                $table->primary(['chapter_id'], 'ocm_chapter_submissions_pkey');
                $table->unique(['submission_id'], 'ocm_chapter_submissions_submission');
                $table->index(['book_submission_id'], 'ocm_chapter_submissions_book');
            });
        }

        $this->upgradeToVersion2();
        $this->createVolumeTables();
        $this->createRecordTable();
        $this->createCitationStyleTable();

        DB::table('plugin_settings')->updateOrInsert(
            ['plugin_name' => self::PLUGIN_NAME, 'context_id' => Application::SITE_CONTEXT_ID, 'setting_name' => 'schemaVersion'],
            ['setting_value' => (string) self::SCHEMA_VERSION, 'setting_type' => 'int']
        );
    }

    /**
     * Version 2 (issue #3): chapters are reviewed in hidden chapter submissions.
     * The single chapter status becomes the contribution track; chapter review
     * columns on core tables and the plugin's own review rounds are dropped.
     * Every step checks the current schema, so it is safe to run repeatedly.
     */
    protected function upgradeToVersion2(): void
    {
        if (Schema::hasColumn('ocm_chapter_state', 'status')) {
            if (!Schema::hasColumn('ocm_chapter_state', 'contribution')) {
                Schema::table('ocm_chapter_state', function (Blueprint $table) {
                    $table->string('contribution', 32)->default('invited')->after('chapter_id');
                });
            }
            $map = [
                'accepted' => 'committed',
                'in_progress' => 'writing',
                'submitted' => 'delivered',
                'reviewed' => 'delivered',
                'cancelled' => 'withdrawn',
                'declined' => 'declined',
            ];
            foreach ($map as $old => $new) {
                DB::table('ocm_chapter_state')->where('status', $old)->update(['contribution' => $new]);
            }
            Schema::table('ocm_chapter_state', function (Blueprint $table) {
                $table->dropIndex('ocm_chapter_state_status');
                $table->dropColumn('status');
                $table->index(['contribution'], 'ocm_chapter_state_contribution');
            });
        }
        if (Schema::hasColumn('ocm_chapter_state', 'v1_file_id')) {
            Schema::table('ocm_chapter_state', function (Blueprint $table) {
                $table->dropColumn('v1_file_id');
            });
        }
        Schema::dropIfExists('ocm_chapter_review_rounds');
        if (Schema::hasTable('review_assignments') && Schema::hasColumn('review_assignments', 'chapter_id')) {
            Schema::table('review_assignments', function (Blueprint $table) {
                $table->dropIndex('review_assignments_chapter_id');
                $table->dropColumn('chapter_id');
            });
        }
        DB::table('ocm_proposals')->where('phase', 'chapterReview')->update(['phase' => 'collection']);
    }

    /**
     * Version 3: the volume page. Settings, timeline, downloads and
     * announcements that volume editors keep for their chapter authors.
     */
    protected function createVolumeTables(): void
    {
        if (!Schema::hasTable('ocm_volume_settings')) {
            Schema::create('ocm_volume_settings', function (Blueprint $table) {
                $table->bigInteger('submission_id')->comment('Book submission');
                $table->string('setting_name', 255);
                $table->mediumText('setting_value')->nullable();
                $table->primary(['submission_id', 'setting_name'], 'ocm_volume_settings_pkey');
            });
        }

        if (!Schema::hasTable('ocm_volume_milestones')) {
            Schema::create('ocm_volume_milestones', function (Blueprint $table) {
                $table->bigInteger('milestone_id')->autoIncrement();
                $table->bigInteger('submission_id');
                $table->integer('seq')->default(0);
                $table->string('label', 255);
                $table->date('date')->nullable();
                $table->string('date_text', 64)->nullable()->comment('Shown when there is no real date, e.g. "Autumn 2027"');
                $table->boolean('is_chapter_deadline')->default(false);
                $table->index(['submission_id', 'seq'], 'ocm_volume_milestones_submission');
            });
        }

        if (!Schema::hasTable('ocm_volume_files')) {
            Schema::create('ocm_volume_files', function (Blueprint $table) {
                $table->bigInteger('volume_file_id')->autoIncrement();
                $table->bigInteger('submission_id');
                $table->bigInteger('file_id')->comment('Core files table');
                $table->string('label', 255);
                $table->string('original_name', 255);
                $table->integer('seq')->default(0);
                $table->datetime('date_uploaded');
                $table->bigInteger('uploaded_by')->nullable();
                $table->index(['submission_id'], 'ocm_volume_files_submission');
            });
        }

        if (!Schema::hasTable('ocm_volume_announcements')) {
            Schema::create('ocm_volume_announcements', function (Blueprint $table) {
                $table->bigInteger('announcement_id')->autoIncrement();
                $table->bigInteger('submission_id');
                $table->text('body');
                $table->datetime('date_posted');
                $table->bigInteger('posted_by')->nullable();
                $table->boolean('emailed')->default(false);
                $table->index(['submission_id', 'date_posted'], 'ocm_volume_announcements_submission');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'ocm_citation_styles',
            'ocm_chapter_records',
            'ocm_volume_announcements',
            'ocm_volume_files',
            'ocm_volume_milestones',
            'ocm_volume_settings',
            'ocm_chapter_submissions',
            'ocm_email_log',
            'ocm_chapter_state',
            'ocm_chapter_users',
            'ocm_proposed_chapters',
            'ocm_proposals',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * Version 4: the chapter record. What passed between the volume editors
     * and a chapter's author: emails sent from the chapter page and emails or
     * notes the editors paste in. Entries are never changed or deleted.
     */
    protected function createRecordTable(): void
    {
        if (Schema::hasTable('ocm_chapter_records')) {
            return;
        }
        Schema::create('ocm_chapter_records', function (Blueprint $table) {
            $table->bigInteger('record_id')->autoIncrement();
            $table->bigInteger('chapter_id');
            $table->bigInteger('chapter_user_id')->nullable()->comment('The author the entry concerns, if any');
            $table->string('source', 16)->comment('invitation, message (sent from the page) or manual');
            $table->string('title', 255);
            $table->datetime('date_event');
            $table->mediumText('body');
            $table->bigInteger('log_id')->nullable()->comment('ocm_email_log row of an email sent from the page');
            $table->string('delivery', 16)->nullable()->comment('sent or suppressed, for sent emails');
            $table->bigInteger('created_by');
            $table->datetime('date_created');
            $table->index(['chapter_id'], 'ocm_chapter_records_chapter');
        });
    }

    /**
     * Version 7: citation styles (CSL) uploaded to a press, offered in the
     * guidelines of all its volumes.
     */
    protected function createCitationStyleTable(): void
    {
        if (Schema::hasTable('ocm_citation_styles')) {
            return;
        }
        Schema::create('ocm_citation_styles', function (Blueprint $table) {
            $table->bigInteger('citation_style_id')->autoIncrement();
            $table->bigInteger('context_id');
            $table->string('style_id', 255)->default('')->comment('The id in the CSL file; an upload with the same id replaces the style');
            $table->string('title', 255);
            $table->string('file_name', 255);
            $table->mediumText('csl');
            $table->datetime('date_uploaded');
            $table->bigInteger('uploaded_by')->nullable();
            $table->index(['context_id'], 'ocm_citation_styles_context');
        });
    }
}
