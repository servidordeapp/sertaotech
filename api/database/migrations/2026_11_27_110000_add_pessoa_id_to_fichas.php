<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const TABELAS = ['waitlist_entries', 'participantes', 'palestrantes', 'certificados'];

    public function up(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, function (Blueprint $table): void {
                // Nulo: ficha sem pessoa é válida (decisão adiada na consolidação).
                $table->foreignId('pessoa_id')->nullable()->constrained('pessoas')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('pessoa_id');
            });
        }
    }
};
