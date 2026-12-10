<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Perfil;
use App\Models\Permissao;
use Illuminate\Database\Seeder;

/**
 * Sincroniza o banco com config/permissoes.php. Idempotente: roda em todo deploy
 * (e na migration que criou as tabelas). Permissões são sempre alinhadas ao
 * arquivo; perfis só nascem, nunca são sobrescritos.
 */
class PerfisPermissoesSeeder extends Seeder
{
    public function run(): void
    {
        $permissoes = config()->array('permissoes.permissoes');

        foreach ($permissoes as $chave => $descricao) {
            Permissao::updateOrCreate(
                ['chave' => (string) $chave],
                ['descricao' => (string) $descricao, 'modulo' => explode('.', (string) $chave)[0]],
            );
        }

        Permissao::query()->whereNotIn('chave', array_map('strval', array_keys($permissoes)))->delete();

        /** @var array<string, array{descricao: string, permissoes: list<string>}> $perfis */
        $perfis = config()->array('permissoes.perfis');

        foreach ($perfis as $nome => $dados) {
            $perfil = Perfil::firstOrCreate(['nome' => $nome], ['descricao' => $dados['descricao']]);

            if ($perfil->wasRecentlyCreated) {
                $perfil->permissoes()->sync(Permissao::query()->whereIn('chave', $dados['permissoes'])->pluck('id'));
            }
        }
    }
}
