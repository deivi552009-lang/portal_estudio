<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('docentes', 'area')) {
            Schema::table('docentes', function (Blueprint $table): void {
                $table->string('area', 120)->nullable()->after('telefono');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('docentes', 'area')) {
            Schema::table('docentes', function (Blueprint $table): void {
                $table->dropColumn('area');
            });
        }
    }
};
