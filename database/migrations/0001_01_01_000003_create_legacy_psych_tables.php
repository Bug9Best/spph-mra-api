<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy Psych audit tables (IPD and OPD), created only where they are missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('audit_psych_head', function (Blueprint $t) {
            $t->increments('session_id');
            $t->string('an', 20)->index();
            $t->string('hn', 20)->nullable();
            $t->string('pt_name', 150)->nullable();
            $t->integer('dept_id')->nullable();
            $t->integer('ward_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('doc_auditor_id')->nullable();
            $t->integer('profession_id');
            $t->integer('auditor_id')->nullable();
            $t->date('audit_date')->nullable();
            $t->date('admit_date')->nullable();
            $t->date('discharge_date')->nullable();
            $t->decimal('total_score', 10, 2)->nullable()->default(0);
            $t->integer('total_full_score')->nullable()->default(0);
            $t->decimal('total_percent', 5, 2)->nullable()->default(0);
            $t->longText('overall_findings')->nullable();
            $t->text('overall_other_text')->nullable();
            $t->text('overall_remark')->nullable();
            $t->integer('recorder_id')->nullable();
            $t->integer('updated_by')->nullable();
            $t->integer('created_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->dateTime('updated_at')->nullable();
        });

        $this->create('audit_psych_detail', function (Blueprint $t) {
            $t->increments('detail_id');
            $t->unsignedInteger('session_id')->index();
            $t->string('an', 20)->nullable();
            $t->integer('topic_id');
            $this->scoreColumns($t);
            $t->integer('raw_score')->nullable()->default(0);
            $t->integer('max_score')->nullable()->default(0);
            $t->text('remark')->nullable();
        });

        $this->create('audit_psych_rehab', function (Blueprint $t) {
            $t->increments('rehab_id');
            $t->unsignedInteger('session_id')->index();
            $t->string('an', 20)->nullable();
            $t->integer('rehab_profession_id');
            $t->integer('auditor_id')->nullable();
            $t->integer('round_no')->default(1);
            $this->scoreColumns($t);
            $t->integer('raw_score')->nullable()->default(0);
            $t->integer('max_score')->nullable()->default(9);
            $t->text('remark')->nullable();
            $t->integer('created_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->dateTime('updated_at')->nullable();
            $t->unique(['session_id', 'rehab_profession_id', 'auditor_id', 'round_no'], 'uk_session_prof_aud_round');
        });

        $this->create('audit_psych_opd_head', function (Blueprint $t) {
            $t->increments('session_id');
            $t->string('vn', 20)->index();
            $t->string('hn', 20)->nullable();
            $t->string('pt_name', 150)->nullable();
            $t->date('visit_date')->nullable();
            $t->string('visit_time', 10)->nullable();
            $t->integer('dept_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('auditor_id')->nullable();
            $t->integer('recorder_id')->nullable();
            $t->date('audit_date')->nullable();
            $t->decimal('total_score', 10, 2)->nullable()->default(0);
            $t->integer('total_full_score')->nullable()->default(0);
            $t->decimal('total_percent', 5, 2)->nullable()->default(0);
            $t->longText('overall_findings')->nullable();
            $t->text('overall_remark')->nullable();
            $t->integer('created_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->integer('updated_by')->nullable();
            $t->dateTime('updated_at')->nullable();
        });

        $this->create('audit_psych_opd_detail', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('session_id')->index();
            $t->integer('topic_id');
            $this->scoreColumns($t);
            $t->integer('raw_score')->nullable()->default(0);
            $t->integer('max_score')->nullable()->default(7);
            $t->text('remark')->nullable();
        });

        $this->create('audit_psych_opd_rehab', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('session_id')->index();
            $t->integer('rehab_profession_id')->index();
            $t->integer('auditor_id')->nullable();
            $t->integer('round_no')->default(1);
            $this->scoreColumns($t);
            $t->integer('score')->nullable()->default(0);
            $t->integer('max_score')->nullable()->default(7);
            $t->text('remark')->nullable();
        });

        $this->create('audit_psych_opd_topic_master', function (Blueprint $t) {
            $t->integer('topic_id')->primary();
            $t->string('topic_name', 255);
            $t->integer('max_criteria')->default(7);
            $t->boolean('can_be_na')->default(false);
            $t->boolean('is_active')->default(true);
        });
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}

    private function scoreColumns(Blueprint $t): void
    {
        $t->boolean('is_na')->nullable()->default(false);
        $t->boolean('is_missing')->nullable()->default(false);
        $t->boolean('is_no_record')->nullable()->default(false);
        foreach (range(1, 9) as $c) {
            $t->boolean("c$c")->nullable()->default(false);
        }
    }

    private function create(string $table, Closure $definition): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $definition);
        }
    }
};
