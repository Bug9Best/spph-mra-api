<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT data-center rule tables (rules, imported code batches, runs and their results) and the RW reference table,
 * created only where they are missing, so the real `mra` database is left as it is and the tests get the same shape.
 * The rules themselves are not seeded: the real database already holds them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('hait_rules', function (Blueprint $t) {
            $t->increments('id');
            $t->string('code', 10)->unique();
            $t->string('scope', 4)->default('BOTH');
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->string('rule_type', 30);
            $t->text('params_json');
            $t->string('source_ref', 100)->nullable();
            $t->string('severity', 4)->default('med');
            $t->string('mode', 6)->default('active');
            $t->smallInteger('display_order')->default(0);
        });
        $this->create('hait_dx_batches', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 120);
            $t->string('scope', 3)->default('OPD');
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->integer('visit_count')->default(0);
            $t->integer('code_count')->default(0);
            $t->string('note', 255)->nullable();
            $t->integer('created_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->create('hait_dx_visit', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('batch_id')->index();
            $t->string('hn', 20);
            $t->string('vn', 20)->nullable();
            $t->string('an', 20)->nullable();
            $t->date('visit_date')->nullable();
            $t->tinyInteger('sex')->nullable();
            $t->smallInteger('age_y')->nullable();
            $t->string('dept', 60)->nullable();
        });
        $this->create('hait_dx_code', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('batch_id');
            $t->integer('visit_id')->index();
            $t->string('kind', 4)->default('dx');
            $t->string('code', 12);
            $t->char('dx_type', 1)->nullable();
            $t->smallInteger('seq')->nullable();
            $t->index(['batch_id', 'kind']);
        });
        $this->create('hait_rule_runs', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('batch_id')->index();
            $t->timestamp('run_at')->useCurrent();
            $t->integer('run_by')->nullable();
            $t->integer('cases_total')->default(0);
            $t->string('note', 255)->nullable();
        });
        $this->create('hait_rule_results', function (Blueprint $t) {
            $t->integer('run_id');
            $t->integer('rule_id');
            $t->integer('cases_found')->default(0);
            $t->integer('cases_total')->default(0);
            $t->string('mode_at_run', 10)->default('active');
            $t->primary(['run_id', 'rule_id']);
        });
        $this->create('hait_rule_dept_results', function (Blueprint $t) {
            $t->integer('run_id');
            $t->integer('rule_id');
            $t->string('dept', 60);
            $t->integer('cases_found')->default(0);
            $t->integer('cases_total')->default(0);
            $t->primary(['run_id', 'rule_id', 'dept']);
        });
        $this->create('hait_rule_violations', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('run_id');
            $t->integer('rule_id');
            $t->integer('visit_id');
            $t->string('detail', 255)->nullable();
            $t->index(['run_id', 'rule_id']);
        });
        $this->create('hait_rw_ref', function (Blueprint $t) {
            $t->string('icd10', 10)->primary();
            $t->decimal('avg_rw', 8, 4);
            $t->string('note', 120)->nullable();
            $t->timestamp('updated_at')->useCurrent();
        });
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}

    private function create(string $table, Closure $columns): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $columns);
        }
    }
};
