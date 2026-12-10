<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Meta de participantes inscritos na edição. Nulo é "sem meta".
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->unsignedInteger('meta_inscritos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropColumn('meta_inscritos');
        });
    }
};
