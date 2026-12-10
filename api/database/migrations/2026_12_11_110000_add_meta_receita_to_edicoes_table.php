<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Meta de patrocínio da edição, em centavos como todo dinheiro daqui. Nulo é "sem meta".
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->unsignedBigInteger('meta_receita_centavos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropColumn('meta_receita_centavos');
        });
    }
};
