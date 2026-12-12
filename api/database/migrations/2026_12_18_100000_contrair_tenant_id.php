<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Passo "contrair" (T051), SÓ depois do backfill (`tenancy:migrar-sertaotech` e
 * `tenancy:verificar` limpos), do escopo ligado e do backup do dia: `tenant_id`
 * vira NOT NULL (menos `users` e `auditorias`, onde nulo é "plataforma") e os
 * únicos ganham o tenant. Linha sem dono em tabela de um banco com tenants aborta
 * a migration. Banco sem nenhum tenant (instalação nova, testes) não tem o que
 * proteger e só recebe os únicos compostos; o NOT NULL espera o primeiro tenant.
 * ponytail: a instalação nova fica com `tenant_id` nulável até um `tenancy:contrair`
 * próprio, se um dia houver instalação sem o Sertão Tech.
 */
return new class () extends Migration {
    /** @var list<string> */
    private const OBRIGATORIAS = [
        'edicoes', 'pessoas', 'waitlist_entries', 'participantes', 'palestrantes', 'slots',
        'ideias', 'ideia_votos', 'ideia_comentarios', 'orcamento_receitas', 'orcamento_despesas',
        'certificados', 'feedbacks_patrocinadores', 'avisos_certificado',
        'emails_enviados', 'codigos_acesso', 'sessoes_participante', 'perfis',
    ];

    public function up(): void
    {
        if (DB::table('tenants')->exists()) {
            foreach (self::OBRIGATORIAS as $tabela) {
                $semDono = DB::table($tabela)->whereNull('tenant_id')->count();

                if ($semDono > 0) {
                    throw new RuntimeException("{$tabela} tem {$semDono} linha(s) sem tenant_id: rode tenancy:migrar-sertaotech e tenancy:verificar antes de contrair.");
                }
            }

            foreach (self::OBRIGATORIAS as $tabela) {
                Schema::table($tabela, fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable(false)->change());
            }
        }

        Schema::table('waitlist_entries', function (Blueprint $table): void {
            $table->dropUnique('waitlist_entries_tipo_email_unique');
            $table->unique(['tenant_id', 'tipo', 'email']);
        });

        Schema::table('perfis', function (Blueprint $table): void {
            $table->dropUnique('perfis_nome_unique');
            $table->unique(['tenant_id', 'nome']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_email_unique');
            $table->unique(['tenant_id', 'email']);
        });

        // `ano` só deixa de ser único na fase de edições (US4); até lá, único por tenant.
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropUnique('edicoes_ano_unique');
            $table->unique(['tenant_id', 'ano']);
        });

        Schema::table('pessoas', fn (Blueprint $table) => $table->index(['tenant_id', 'email', 'nome_normalizado']));
    }

    public function down(): void
    {
        // O MySQL descarta o índice implícito da FK quando um composto com `tenant_id`
        // na frente o cobre; sem recriá-lo antes, o drop do composto falha (erro 1553).
        // Idempotente: depois de um ciclo down → up o índice simples continua lá.
        foreach (['pessoas', 'edicoes', 'users', 'perfis', 'waitlist_entries'] as $tabela) {
            if (! Schema::hasIndex($tabela, ['tenant_id'])) {
                Schema::table($tabela, fn (Blueprint $table) => $table->index('tenant_id'));
            }
        }

        Schema::table('pessoas', fn (Blueprint $table) => $table->dropIndex(['tenant_id', 'email', 'nome_normalizado']));

        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'ano']);
            $table->unique('ano');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'email']);
            $table->unique('email');
        });

        Schema::table('perfis', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'nome']);
            $table->unique('nome');
        });

        Schema::table('waitlist_entries', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'tipo', 'email']);
            $table->unique(['tipo', 'email']);
        });

        foreach (self::OBRIGATORIAS as $tabela) {
            Schema::table($tabela, fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable()->change());
        }
    }
};
