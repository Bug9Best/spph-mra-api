<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT sampling tables (strata, and each round's quotas, population and sample; hait_rounds itself is in 000004),
 * created only where they are missing, so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hait_strata')) {
            Schema::create('hait_strata', function (Blueprint $t) {
                $t->string('scope', 3);
                $t->string('stratum_code', 20);
                $t->string('label', 80);
                $t->string('pattern', 200);
                $t->decimal('quota_pct', 5, 2);
                $t->tinyInteger('display_order')->default(0);
                $t->boolean('active')->default(true);
                $t->primary(['scope', 'stratum_code']);
            });
        }
        if (! Schema::hasTable('hait_round_quota')) {
            Schema::create('hait_round_quota', function (Blueprint $t) {
                $t->integer('round_id');
                $t->string('stratum_code', 20);
                $t->decimal('quota_pct', 5, 2);
                $t->integer('quota_n')->default(0);
                $t->primary(['round_id', 'stratum_code']);
            });
        }
        if (! Schema::hasTable('hait_round_population')) {
            Schema::create('hait_round_population', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('round_id');
                $t->string('hn', 20);
                $t->string('vn', 20)->nullable();
                $t->string('an', 20)->nullable();
                $t->date('visit_date')->nullable();
                $t->string('pdx_code', 10)->nullable();
                $t->string('stratum_code', 20)->nullable();
                $t->boolean('eligible')->default(true);
                $t->index(['round_id', 'stratum_code']);
            });
        }
        if (! Schema::hasTable('hait_round_sample')) {
            Schema::create('hait_round_sample', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('round_id');
                $t->integer('population_id')->nullable();
                $t->string('hn', 20);
                $t->string('vn', 20)->nullable();
                $t->string('an', 20)->nullable();
                $t->string('stratum_code', 20);
                $t->string('status', 8)->default('drawn');
                $t->string('skip_reason', 255)->nullable();
                $t->integer('audit_session_id')->nullable();
                $t->timestamp('drawn_at')->useCurrent();
                $t->index(['round_id', 'stratum_code', 'status']);
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}
};
