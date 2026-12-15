<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT IPD record-quality tables (form A3), created only where they are missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('audit_hait_ipd_head', function (Blueprint $t) {
            $t->increments('session_id');
            $t->string('an', 20)->unique();
            $t->string('hn', 20);
            $t->string('pt_name', 255);
            $t->date('admit_date')->nullable();
            $t->date('discharge_date')->index();
            $t->integer('dept_id')->nullable();
            $t->integer('ward_id')->nullable();
            $t->integer('doctor_id')->nullable();
            $t->integer('auditor_id')->nullable();
            $t->integer('recorder_id')->nullable();
            $t->integer('round_id')->nullable()->index();
            $t->date('audit_date')->nullable();
            $t->decimal('total_score', 6, 2)->default(0);
            $t->integer('total_full_score')->default(0);
            $t->decimal('total_percent', 5, 2)->default(0);
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->integer('updated_by')->nullable();
        });

        $this->create('audit_hait_ipd_detail', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('session_id')->index();
            $t->tinyInteger('topic_id');
            $t->tinyInteger('raw_score')->default(0);
            $t->boolean('is_na')->default(false);
            $t->text('remark')->nullable();
        });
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
