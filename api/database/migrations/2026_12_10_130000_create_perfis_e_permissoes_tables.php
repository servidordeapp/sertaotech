<?php

declare(strict_types=1);

use Database\Seeders\PerfisPermissoesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('perfis', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 40)->unique();
            $table->string('descricao', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('permissoes', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 60)->unique();
            $table->string('modulo', 40);
            $table->string('descricao', 200);
        });

        Schema::create('perfil_permissao', function (Blueprint $table): void {
            $table->foreignId('perfil_id')->constrained('perfis')->cascadeOnDelete();
            $table->foreignId('permissao_id')->constrained('permissoes')->cascadeOnDelete();
            $table->primary(['perfil_id', 'permissao_id']);
        });

        // Perfil com usuário não se apaga: o vínculo restringe em vez de cascatear.
        Schema::create('perfil_user', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('perfil_id')->constrained('perfis')->restrictOnDelete();
            $table->primary(['user_id', 'perfil_id']);
        });

        (new PerfisPermissoesSeeder())->run();

        // users.papel -> vínculo. Papel que não casa com perfil (inclusive '')
        // fica sem perfil e, portanto, sem acesso: erro fecha a porta.
        $perfis = DB::table('perfis')->pluck('id', 'nome');

        foreach (DB::table('users')->get(['id', 'papel']) as $usuario) {
            if ($perfis->has($usuario->papel)) {
                DB::table('perfil_user')->insert(['user_id' => $usuario->id, 'perfil_id' => $perfis[$usuario->papel]]);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('papel');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('papel', 20)->after('email')->default('');
        });

        DB::table('perfil_user')
            ->join('perfis', 'perfis.id', '=', 'perfil_user.perfil_id')
            ->orderByDesc('perfis.id')
            ->get(['perfil_user.user_id', 'perfis.nome'])
            ->each(fn (object $linha): int => DB::table('users')->where('id', $linha->user_id)->update(['papel' => $linha->nome]));

        Schema::dropIfExists('perfil_user');
        Schema::dropIfExists('perfil_permissao');
        Schema::dropIfExists('permissoes');
        Schema::dropIfExists('perfis');
    }
};
