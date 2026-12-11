<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('nome', 120);
            // Pessoa física (CPF) ou jurídica (CNPJ), para o KYC do gateway de pagamento.
            // `razao_social` é o nome completo do titular quando for pessoa física.
            $table->string('tipo_pessoa', 2)->default('pj');
            $table->string('razao_social')->nullable();
            // Só dígitos, criptografado pelo modelo (por isso a coluna comporta o payload cifrado).
            $table->text('documento')->nullable();
            $table->string('responsavel_nome')->nullable();
            $table->string('encarregado_nome')->nullable();
            $table->string('encarregado_email')->nullable();
            $table->string('situacao', 12)->default('ativo');
            $table->string('fuso', 40)->default('America/Sao_Paulo');
            $table->string('prefixo_certificado', 6)->default('ST');
            $table->string('email_remetente_nome')->nullable();
            $table->string('email_remetente_endereco')->nullable();
            $table->json('emails_aviso')->nullable();
            $table->unsignedInteger('limite_email_diario')->nullable();
            $table->json('modulos')->nullable();
            $table->json('marca')->nullable();
            $table->dateTime('encerrado_em')->nullable();
            $table->timestamps();
        });

        // `tenant_id` nulo = endereço da plataforma (superadmin).
        Schema::create('dominios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('host')->unique();
            $table->string('tipo', 12);
            $table->boolean('principal')->default(false);
            $table->timestamps();
        });

        Schema::create('eventos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('slug', 60);
            $table->string('nome', 120);
            $table->text('descricao')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('convites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('email');
            $table->foreignId('perfil_id')->constrained('perfis')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expira_em');
            $table->dateTime('aceito_em')->nullable();
            $table->foreignId('convidado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('convites');
        Schema::dropIfExists('eventos');
        Schema::dropIfExists('dominios');
        Schema::dropIfExists('tenants');
    }
};
