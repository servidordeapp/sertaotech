<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Funil de palestrantes e ministrantes de uma edição. Dinheiro em
        // centavos inteiros, como nas receitas e despesas do orçamento.
        Schema::create('palestrantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edicao_id')->constrained('edicoes')->restrictOnDelete();
            // De onde veio, quando veio do formulário de palestrante do site.
            $table->foreignId('waitlist_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('origem', 20)->default('convite');

            $table->string('nome', 120);
            $table->string('email', 254);
            $table->string('whatsapp', 30)->nullable();
            $table->string('empresa', 160)->nullable();
            $table->string('cargo', 120)->nullable();
            $table->string('linkedin', 300)->nullable();
            $table->string('cidade', 120)->nullable();
            $table->char('uf', 2)->nullable();
            $table->string('genero', 20)->default('nao_informado');
            $table->text('minibio')->nullable();

            $table->string('trilha', 20)->nullable();
            $table->string('formato', 20)->nullable();
            $table->string('titulo_proposta', 200)->nullable();
            $table->text('resumo')->nullable();

            $table->string('status', 20)->default('prospeccao');
            $table->string('motivo_saida')->nullable();
            $table->date('proximo_contato')->nullable();

            $table->unsignedInteger('cache_centavos')->default(0);
            $table->unsignedInteger('deslocamento_centavos')->default(0);
            $table->unsignedInteger('hospedagem_centavos')->default(0);
            $table->unsignedSmallInteger('noites')->default(0);
            $table->boolean('precisa_passagem')->default(false);

            $table->string('restricao_alimentar', 200)->nullable();
            $table->string('acessibilidade', 200)->nullable();
            $table->date('termo_imagem_em')->nullable();
            $table->text('anotacoes')->nullable();

            $table->timestamp('anonimizado_em')->nullable();
            $table->timestamps();

            // Convite duplicado para a mesma pessoa na mesma edição.
            $table->unique(['edicao_id', 'email']);
            $table->unique(['edicao_id', 'waitlist_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('palestrantes');
    }
};
