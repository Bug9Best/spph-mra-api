<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy MRA IPD tables (install/schema.sql), created only where they are missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_ipd_head')) {
            Schema::create('audit_ipd_head', function (Blueprint $t) {
                $t->increments('session_id');
                $t->string('an', 15)->index();
                $t->string('hn', 15)->nullable();
                $t->string('pt_name', 150)->nullable();
                $t->integer('dept_id')->nullable();
                $t->integer('ward_id')->nullable();
                $t->integer('doctor_id')->nullable();
                $t->integer('auditor_id')->nullable();
                $t->integer('recorder_id')->nullable();
                $t->integer('batch_id')->nullable();
                $t->integer('updated_by')->nullable();
                $t->date('admit_date')->nullable();
                $t->date('discharge_date')->nullable();
                $t->date('audit_date')->nullable();
                $t->decimal('total_score', 10, 2)->nullable()->default(0);
                $t->integer('total_full_score')->nullable()->default(0);
                $t->decimal('total_percent', 5, 2)->nullable()->default(0);
                $t->longText('overall_findings')->nullable();
                $t->text('overall_other_text')->nullable();
                $t->text('overall_remark')->nullable();
                $t->integer('created_by')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('audit_ipd_detail')) {
            Schema::create('audit_ipd_detail', function (Blueprint $t) {
                $t->increments('detail_id');
                $t->unsignedInteger('session_id')->index();
                $t->string('an', 15);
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
                $t->foreign('session_id')->references('session_id')->on('audit_ipd_head')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('session_id')->index();
                $t->string('module', 20)->default('IPD');
                $t->integer('user_id');
                $t->string('action', 50);
                $t->decimal('score_before', 10, 2)->nullable();
                $t->decimal('score_after', 10, 2)->nullable();
                $t->timestamp('timestamp')->useCurrent();
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}
};
