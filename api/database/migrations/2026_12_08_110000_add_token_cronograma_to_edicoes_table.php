<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Link público do cronograma para parceiros. Nulo é link desligado.
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->string('token_cronograma', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropColumn('token_cronograma');
        });
    }
};
