<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Um aparelho autenticado no app. Só o hash do token fica guardado.
        // `aceite_*` registra o texto de privacidade do tenant aceito no login.
        Schema::create('sessoes_participante', function (Blueprint $table): void {
            $table->id();
            $table->string('email', 254)->index();
            $table->char('token_hash', 64)->unique();
            $table->string('aceite_versao', 30);
            $table->dateTime('aceite_em');
            $table->string('aparelho', 80)->nullable();
            $table->dateTime('ultimo_uso_em');
            $table->dateTime('revogada_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes_participante');
    }
};
