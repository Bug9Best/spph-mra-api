<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT summary-report notes (problem / cause / solution), created only where missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hait_report_notes')) {
            Schema::create('hait_report_notes', function (Blueprint $t) {
                $t->increments('id');
                $t->string('scope', 3)->default('OPD');
                $t->integer('round_id')->nullable()->index();
                $t->date('period_start');
                $t->date('period_end');
                $t->text('problem')->nullable();
                $t->text('cause')->nullable();
                $t->text('solution')->nullable();
                $t->integer('created_by')->nullable();
                $t->integer('updated_by')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
                $t->index(['scope', 'period_start', 'period_end']);
            });
        }
    }

    public function down(): void {}
};
