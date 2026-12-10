<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Meta por tipo de ingresso: [{"tipo": "Meia-entrada", "meta": 100}]. O tipo é o
        // texto que a plataforma de venda grava em participantes.tipo_ingresso, e a lista
        // nasce antes da primeira venda: por isso JSON e não uma tabela amarrada aos participantes.
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->json('metas_ingressos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropColumn('metas_ingressos');
        });
    }
};
