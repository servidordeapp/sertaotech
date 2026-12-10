<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Conversa em volta da ideia. Quem escreveu pode sair do time sem apagar o histórico.
        Schema::create('ideia_comentarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ideia_id')->constrained('ideias')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('corpo');
            $table->timestamps();

            $table->index(['ideia_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ideia_comentarios');
    }
};
