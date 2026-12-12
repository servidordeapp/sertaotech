<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `users.superadmin` e `convites` já nasceram na expansão (T012). Aqui só os ajustes:
 * o convite guarda o nome de quem vai entrar e o administrador passa a ser decidido
 * por `perfis.eh_admin` (o backfill de produção já fez isso; repetir é inofensivo).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('convites', function (Blueprint $table): void {
            $table->string('nome', 120)->nullable()->after('email');
        });

        DB::table('perfis')->where('nome', 'admin')->update(['eh_admin' => true]);
    }

    public function down(): void
    {
        Schema::table('convites', fn (Blueprint $table) => $table->dropColumn('nome'));
    }
};
