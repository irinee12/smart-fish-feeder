<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_stoks', function (Blueprint $table) {
            if (!Schema::hasColumn('monitoring_stoks', 'status_fuzzy')) {
                $table->string('status_fuzzy', 10)->nullable()->after('persentase_stok');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitoring_stoks', function (Blueprint $table) {
            if (Schema::hasColumn('monitoring_stoks', 'status_fuzzy')) {
                $table->dropColumn('status_fuzzy');
            }
        });
    }
};