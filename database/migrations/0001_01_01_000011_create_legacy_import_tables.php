<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy patient import batches (CSV files of patients waiting for an MRA audit), created only where missing,
 * so the real `mra` database is left as it is and the tests get the same shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('import_batches')) {
            Schema::create('import_batches', function (Blueprint $t) {
                $t->increments('id');
                $t->string('system', 20)->index();
                $t->string('filename', 255);
                $t->integer('total_rows')->default(0);
                $t->integer('imported')->default(0);
                $t->integer('duplicates')->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void {}
};
