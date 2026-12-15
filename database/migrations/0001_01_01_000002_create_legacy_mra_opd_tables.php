<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy MRA OPD tables (install/schema.sql), created only where they are missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_opd_head')) {
            Schema::create('audit_opd_head', function (Blueprint $t) {
                $t->increments('session_id');
                $t->string('vn', 20)->index();
                $t->string('hn', 20);
                $t->string('pt_name', 150);
                $t->date('visit_date')->index();
                $t->string('visit_time', 10)->nullable();
                $t->integer('dept_id')->nullable();
                $t->integer('doctor_id')->nullable();
                $t->integer('auditor_id')->nullable();
                $t->integer('recorder_id')->nullable();
                $t->integer('batch_id')->nullable();
                $t->date('audit_date')->nullable();
                $t->decimal('total_score', 10, 2)->nullable()->default(0);
                $t->integer('total_full_score')->nullable()->default(0);
                $t->decimal('total_percent', 5, 2)->nullable()->default(0);
                $t->longText('overall_findings')->nullable();
                $t->text('overall_remark')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->dateTime('updated_at')->nullable();
                $t->integer('updated_by')->nullable();
            });
        }

        if (! Schema::hasTable('audit_opd_detail')) {
            Schema::create('audit_opd_detail', function (Blueprint $t) {
                $t->increments('detail_id');
                $t->unsignedInteger('session_id');
                $t->integer('topic_id');
                $t->boolean('is_na')->nullable()->default(false);
                $t->boolean('is_missing')->nullable()->default(false);
                $t->boolean('is_no_record')->nullable()->default(false);
                foreach (range(1, 9) as $c) {
                    $t->boolean("c$c")->nullable()->default(false);
                }
                $t->integer('raw_score')->nullable()->default(0);
                $t->integer('max_score')->nullable()->default(0);
                $t->text('remark')->nullable();
                $t->index(['session_id', 'topic_id']);
                $t->foreign('session_id')->references('session_id')->on('audit_opd_head')->cascadeOnDelete();
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}
};
