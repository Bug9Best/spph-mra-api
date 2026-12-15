<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT audit tables (the MOPH 2558 forms A1-A4), the ICD-10 / ICD-9 code tables and the HAIT masters,
 * created only where they are missing, so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('audit_hait_session', function (Blueprint $t) {
            $t->increments('session_uid');
            $t->string('hn', 20)->index();
            $t->string('vn', 20)->nullable()->index();
            $t->string('pt_name', 255);
            $t->date('visit_date')->index();
            $t->time('visit_time')->nullable();
            $t->integer('auditor_id')->nullable();
            $t->integer('created_by');
            $t->integer('updated_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->integer('dept_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('round_id')->nullable();
        });

        $this->create('audit_hait_opd_head', function (Blueprint $t) {
            $t->increments('session_id');
            $t->integer('session_uid')->nullable()->index();
            $t->string('hn', 20)->index();
            $t->string('vn', 20)->nullable();
            $t->string('pt_name', 255);
            $t->date('visit_date')->index();
            $t->time('visit_time')->nullable();
            $t->date('audit_date')->nullable();
            $t->time('audit_time')->nullable();
            $t->integer('auditor_id')->nullable();
            $t->integer('recorder_id')->nullable();
            $t->decimal('total_score', 5, 2)->nullable()->default(0);
            $t->integer('total_full_score')->nullable()->default(17);
            $t->decimal('total_percent', 5, 2)->nullable()->default(0);
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->integer('updated_by')->nullable();
            $t->integer('dept_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('round_id')->nullable();
        });

        $this->create('audit_hait_opd_detail', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('session_id')->index();
            $t->integer('topic_id');
            $t->integer('raw_score')->nullable();
            $t->boolean('is_na')->default(false);
            $t->text('remark')->nullable();
        });

        $this->create('audit_hait_icd_head', function (Blueprint $t) {
            $t->increments('session_id');
            $t->integer('session_uid')->nullable()->index();
            $t->string('hn', 20);
            $t->string('vn', 20)->nullable();
            $t->string('pt_name', 255);
            $t->date('visit_date');
            $t->integer('auditor_id');
            $t->integer('recorder_id');
            $t->integer('total_codes')->nullable()->default(0);
            $t->integer('correct_codes')->nullable()->default(0);
            $t->decimal('accuracy_percent', 5, 2)->nullable()->default(0);
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->integer('dept_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('coder_id')->nullable();
            $t->integer('round_id')->nullable();
            $t->string('scope', 3)->default('OPD');
            $t->string('an', 20)->nullable();
            $t->integer('ward_id')->nullable();
        });

        $this->create('audit_hait_icd_detail', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('session_id')->index();
            $t->string('code_type', 4);
            $t->string('doc_code', 20)->nullable();
            $t->string('audit_code', 20)->nullable();
            $t->char('assessment_code', 1);
            $t->string('remark', 255)->nullable();
            $t->tinyInteger('seq')->nullable();
            $t->char('icd_type', 1)->nullable();
            $t->string('diagnosis_text', 255)->nullable();
            $t->char('auto_hint', 1)->nullable();
            $t->string('reason_code', 30)->nullable();
        });

        $this->create('hait_topic_master', function (Blueprint $t) {
            $t->string('scope', 3);
            $t->tinyInteger('topic_id');
            $t->string('code', 12);
            $t->string('name', 120);
            $t->tinyInteger('min_score')->default(0);
            $t->tinyInteger('max_score');
            $t->boolean('can_na')->default(false);
            $t->text('rubric_json')->nullable();
            $t->tinyInteger('display_order')->default(0);
            $t->primary(['scope', 'topic_id']);
        });

        $this->create('hait_error_reasons', function (Blueprint $t) {
            $t->string('code', 30)->primary();
            $t->char('assessment_code', 1);
            $t->string('reason_text', 255);
            $t->smallInteger('display_order')->default(0);
        });

        $this->create('hait_settings', function (Blueprint $t) {
            $t->string('setting_key', 60)->primary();
            $t->string('setting_value', 255)->nullable();
            $t->integer('updated_by')->nullable();
            $t->timestamp('updated_at')->useCurrent();
        });

        $this->create('hait_rounds', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 120);
            $t->string('scope', 3);
            $t->date('period_start');
            $t->date('period_end');
            $t->integer('population_visits')->default(0);
            $t->decimal('sample_pct', 4, 1)->default(5.0);
            $t->integer('target_n')->default(0);
            $t->string('status', 6)->default('draft');
            $t->string('seed', 40)->nullable();
            $t->dateTime('drawn_at')->nullable();
            $t->integer('created_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->dateTime('closed_at')->nullable();
        });

        $this->create('master_hait_remarks', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('topic_id')->index();
            $t->string('remark_text', 255);
            $t->integer('display_order')->nullable()->default(0);
        });

        foreach (['icd10' => 7, 'icd9' => 6] as $table => $length) {
            $this->create($table, function (Blueprint $t) use ($length) {
                $t->string('Code', $length)->primary();
                $t->string('Description', 255)->nullable();
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}

    private function create(string $table, Closure $definition): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $definition);
        }
    }
};
