<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Meta da edição, cadastrada no dashboard: quantas pessoas no palco. Nulo é "sem meta".
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->unsignedSmallInteger('meta_palestrantes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropColumn('meta_palestrantes');
        });
    }
};
