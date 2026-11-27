<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Código de entrada do app do participante. O e-mail não é único de
        // propósito: com tenants, o mesmo e-mail em outro produtor é outro pedido.
        Schema::create('codigos_acesso', function (Blueprint $table): void {
            $table->id();
            $table->string('email', 254)->index();
            $table->string('codigo_hash');
            $table->dateTime('expira_em');
            $table->unsignedTinyInteger('tentativas')->default(0);
            $table->dateTime('usado_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_acesso');
    }
};
