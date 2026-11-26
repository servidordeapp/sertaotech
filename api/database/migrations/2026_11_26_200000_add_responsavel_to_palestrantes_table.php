<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('palestrantes', function (Blueprint $table): void {
            // Quem da organização cuida desta pessoa. Sai o usuário, fica a ficha.
            $table->foreignId('responsavel_id')->nullable()->after('origem')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('palestrantes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('responsavel_id');
        });
    }
};
