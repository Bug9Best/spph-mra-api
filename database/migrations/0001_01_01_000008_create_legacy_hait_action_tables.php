<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy HAIT corrective-action tables (the plans and their templates), created only where they are missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hait_actions')) {
            Schema::create('hait_actions', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('round_id')->nullable()->index();
                $t->string('scope', 3)->default('OPD');
                $t->string('source', 5)->default('OTHER');
                $t->text('problem');
                $t->text('cause')->nullable();
                $t->text('action');
                $t->string('owner_name', 120)->nullable();
                $t->date('due_date')->nullable();
                $t->string('status', 8)->default('open');
                $t->integer('reaudit_round_id')->nullable();
                $t->text('result_note')->nullable();
                $t->integer('created_by')->nullable();
                $t->integer('updated_by')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
                $t->dateTime('closed_at')->nullable();
                $t->index(['status', 'due_date']);
            });
        }
        if (! Schema::hasTable('hait_action_templates')) {
            Schema::create('hait_action_templates', function (Blueprint $t) {
                $t->increments('id');
                $t->string('source', 5)->default('OTHER');
                $t->string('title', 160);
                $t->text('problem');
                $t->text('cause')->nullable();
                $t->text('action');
                $t->smallInteger('display_order')->default(0);
            });
        }
    }

    /** The tables hold the hospital's records: rolling back never drops them. */
    public function down(): void {}
};
