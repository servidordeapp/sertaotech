<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // E-mail deixou de ser obrigatório no cadastro de palestrantes. O índice único
        // (edicao_id, email) segue valendo: NULL não colide com NULL.
        Schema::table('palestrantes', function (Blueprint $table): void {
            $table->string('email', 254)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('palestrantes', function (Blueprint $table): void {
            $table->string('email', 254)->nullable(false)->change();
        });
    }
};
