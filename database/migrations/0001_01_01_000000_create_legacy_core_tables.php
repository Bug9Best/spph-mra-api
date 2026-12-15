<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy MRA tables this API reads, as install/schema.sql of mra-v3.2.0 defines them.
 * Each one is created only when missing: on the hospital's existing `mra` database this migration changes nothing;
 * it gives tests and fresh installs the same tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username', 50)->unique();
            $t->string('password', 255);
            $t->string('fullname', 100);
            $t->enum('role', ['admin', 'staff'])->default('staff');
            $t->timestamp('created_at')->useCurrent();
            $t->integer('profession_id')->nullable()->index();
        });

        $this->create('login_attempts', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username', 100);
            $t->string('ip', 45);
            $t->boolean('success')->default(false);
            $t->dateTime('created_at')->useCurrent();
            $t->index(['username', 'created_at']);
            $t->index(['ip', 'created_at']);
        });

        $this->create('hospital_settings', function (Blueprint $t) {
            $t->integer('id')->default(1)->primary();
            $t->string('hospital_name', 255)->nullable()->default('โรงพยาบาลทั่วไป');
            $t->text('address')->nullable();
            $t->string('province', 100)->nullable();
            $t->string('affiliation', 100)->nullable();
            $t->string('hospital_size', 100)->nullable();
            $t->integer('bed_count')->nullable()->default(0);
            $t->string('phone', 50)->nullable();
            $t->string('logo_path', 255)->nullable();
            $t->timestamp('updated_at')->useCurrent();
        });

        $this->create('master_departments', function (Blueprint $t) {
            $t->increments('id');
            $t->string('code', 10);
            $t->string('name', 100);
        });

        $this->create('master_wards', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 100);
            $t->integer('dept_id')->nullable();
        });

        foreach (['master_doctors', 'master_nurses', 'master_coders'] as $table) {
            $this->create($table, function (Blueprint $t) use ($table) {
                $t->increments('id');
                $t->string('name', 150);
                if ($table === 'master_doctors') {
                    $t->string('code', 50)->nullable();
                }
                $t->boolean('is_active')->nullable()->default(true);
            });
        }

        $this->create('master_professions', function (Blueprint $t) {
            $t->increments('id');
            $t->string('code', 50);
            $t->string('name_th', 100);
            $t->boolean('is_active')->default(true);
            $t->timestamp('created_at')->useCurrent();
        });

        $this->create('master_auditors', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 150);
            $t->integer('profession_id');
            $t->boolean('is_active')->nullable()->default(true);
        });

        foreach (['audit_topic_master' => 9, 'audit_opd_topic_master' => 5] as $table => $maxCriteria) {
            $this->create($table, function (Blueprint $t) use ($table, $maxCriteria) {
                $t->integer('topic_id')->primary();
                $t->string('topic_name', 255);
                $t->integer('max_criteria')->nullable()->default($maxCriteria);
                $t->boolean('can_be_na')->nullable()->default(false);
                if ($table === 'audit_topic_master') {
                    $t->boolean('is_default')->nullable()->default(true);
                }
            });
        }

        foreach (['master_standard_remarks', 'master_standard_remarks_opd'] as $table) {
            $this->create($table, function (Blueprint $t) {
                $t->increments('id');
                $t->integer('topic_id');
                $t->string('remark_text', 255);
                $t->integer('display_order')->nullable()->default(0);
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
