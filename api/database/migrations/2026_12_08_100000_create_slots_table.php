<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Cronograma da edição. Slot sem palestrante e sem ocupante é slot livre:
        // a organização cria os horários primeiro e vincula quem ocupa depois.
        Schema::create('slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edicao_id')->constrained('edicoes')->restrictOnDelete();
            $table->date('dia');
            $table->time('inicio');
            $table->time('fim');
            $table->string('local', 60);
            $table->string('trilha', 20)->nullable();

            // Palestrante do funil ou, para patrocinador/parceiro/intervalo, texto livre.
            $table->foreignId('palestrante_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ocupante', 160)->nullable();
            $table->string('observacao', 300)->nullable();
            $table->timestamps();

            $table->index(['edicao_id', 'dia', 'inicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slots');
    }
};
