<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Uma pessoa por identidade real, sem edição: o que é de uma edição
        // (cachê, etapa, ingresso) fica nas fichas. O e-mail não é único de
        // propósito: casal e mãe e filho dividem endereço, e quem decide a
        // exceção é um admin, na consolidação.
        Schema::create('pessoas', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 120);
            $table->string('nome_normalizado', 120);
            $table->string('email', 254);
            $table->string('whatsapp', 30)->nullable();
            $table->string('cidade', 120)->nullable();
            $table->char('uf', 2)->nullable();
            $table->string('genero', 20)->default('nao_informado');
            $table->string('linkedin', 300)->nullable();
            $table->text('minibio')->nullable();
            // Caminho no bucket: `pessoas/{nome aleatório}.{ext}`.
            $table->string('foto_caminho')->nullable();
            // Texto até a organização existir como entidade.
            $table->string('empresa', 160)->nullable();
            $table->string('cargo', 120)->nullable();
            $table->dateTime('anonimizado_em')->nullable();
            $table->timestamps();

            $table->index(['email', 'nome_normalizado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pessoas');
    }
};
