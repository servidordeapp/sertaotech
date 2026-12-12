<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** `tenant_id` nulo = superadmin. `password_reset_tokens` (chave só por e-mail) fica sem uso. */
    public function up(): void
    {
        Schema::create('redefinicoes_senha', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expira_em');
            $table->dateTime('usada_em')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redefinicoes_senha');
    }
};
