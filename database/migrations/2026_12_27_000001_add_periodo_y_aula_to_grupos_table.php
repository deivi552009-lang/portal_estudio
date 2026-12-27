<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grupos')) {
            return;
        }

        Schema::table('grupos', function (Blueprint $table): void {
            if (! Schema::hasColumn('grupos', 'periodo_id')) {
                $table->foreignId('periodo_id')
                    ->nullable()
                    ->constrained('periodos')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('grupos', 'aula')) {
                $table->string('aula', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('grupos')) {
            return;
        }

        Schema::table('grupos', function (Blueprint $table): void {
            if (Schema::hasColumn('grupos', 'periodo_id')) {
                $table->dropConstrainedForeignId('periodo_id');
            }

            if (Schema::hasColumn('grupos', 'aula')) {
                $table->dropColumn('aula');
            }
        });
    }
};
