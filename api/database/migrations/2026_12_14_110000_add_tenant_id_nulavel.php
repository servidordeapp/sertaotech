<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passo "expandir": `tenant_id` nulável e sem efeito até o preenchimento
 * (`tenancy:migrar-sertaotech`). Nulo em `users` e `auditorias` fica sendo "plataforma".
 */
return new class () extends Migration {
    /** @var list<string> */
    private const TABELAS = [
        'edicoes', 'pessoas', 'waitlist_entries', 'participantes', 'palestrantes', 'slots',
        'ideias', 'ideia_votos', 'ideia_comentarios', 'orcamento_receitas', 'orcamento_despesas',
        'certificados', 'feedbacks_patrocinadores', 'avisos_certificado', 'auditorias',
        'emails_enviados', 'codigos_acesso', 'sessoes_participante', 'perfis', 'users',
    ];

    public function up(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, function (Blueprint $table): void {
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABELAS) as $tabela) {
            Schema::table($tabela, function (Blueprint $table) use ($tabela): void {
                $table->dropForeign("{$tabela}_tenant_id_foreign");
                $table->dropColumn('tenant_id');
            });
        }
    }
};
