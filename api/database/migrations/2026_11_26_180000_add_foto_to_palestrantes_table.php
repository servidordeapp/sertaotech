<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('palestrantes', function (Blueprint $table): void {
            // Caminho no bucket de arquivos: `artistas/{ano da edição}/{nome aleatório}.{ext}`.
            $table->string('foto_caminho')->nullable()->after('minibio');
        });
    }

    public function down(): void
    {
        Schema::table('palestrantes', function (Blueprint $table): void {
            $table->dropColumn('foto_caminho');
        });
    }
};
