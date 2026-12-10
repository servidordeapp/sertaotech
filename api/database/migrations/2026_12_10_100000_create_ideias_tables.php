<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Backlog de ideias e ações da edição. `referencias` e `checklist` são
        // listas curtas e sempre lidas junto com a ideia: JSON, sem tabela própria.
        Schema::create('ideias', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edicao_id')->constrained('edicoes')->restrictOnDelete();
            $table->string('titulo', 160);
            $table->text('descricao')->nullable();
            $table->string('tipo', 10)->default('ideia');
            $table->string('categoria', 20)->default('outro');
            $table->string('status', 20)->default('nova');
            $table->string('prioridade', 10)->default('media');
            $table->string('esforco', 10)->nullable();
            $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('criado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('prazo')->nullable();
            $table->unsignedBigInteger('custo_estimado_centavos')->nullable();
            $table->json('referencias')->nullable();
            $table->json('checklist')->nullable();
            $table->timestamps();

            $table->index(['edicao_id', 'status']);
        });

        // Um voto por pessoa por ideia: ajuda a priorizar sem reunião.
        Schema::create('ideia_votos', function (Blueprint $table): void {
            $table->foreignId('ideia_id')->constrained('ideias')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['ideia_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ideia_votos');
        Schema::dropIfExists('ideias');
    }
};
