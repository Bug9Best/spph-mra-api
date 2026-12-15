<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT second-review tables (the cases drawn for a blind ICD review and the reviewer's answers),
 * created only where they are missing, so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hait_review_case')) {
            Schema::create('hait_review_case', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('icd_head_id');
                $t->integer('round_id')->nullable();
                $t->integer('reviewer_id');
                $t->string('status', 8)->default('assigned');
                $t->integer('assigned_by')->nullable();
                $t->timestamp('assigned_at')->useCurrent();
                $t->dateTime('reviewed_at')->nullable();
                $t->unique(['icd_head_id', 'reviewer_id']);
                $t->index(['round_id', 'status']);
            });
        }
        if (! Schema::hasTable('hait_icd_review')) {
            Schema::create('hait_icd_review', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('review_case_id');
                $t->integer('detail_id');
                $t->char('assessment_code', 1);
                $t->string('audit_code', 20)->nullable();
                $t->string('note', 255)->nullable();
                $t->unique(['review_case_id', 'detail_id']);
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}
};
