<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Perfil;
use App\Models\Permissao;
use App\Models\Tenant;
use App\Tenancy\TenantAtual;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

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

        $atual = app(TenantAtual::class);

        // Com tenant ativo (criação de produtor) ou antes da tenancy existir (migration
        // antiga em banco novo), sincroniza o que está à vista. Sem tenant e com o escopo
        // ligado (o `db:seed` do deploy), cada tenant recebe os perfis que lhe faltam.
        if ($atual->obter() !== null || ! $atual->escopoAtivo()) {
            $this->sincronizaPerfis();

            return;
        }

        foreach (Tenant::query()->orderBy('id')->get() as $tenant) {
            $atual->executarComo($tenant, $this->sincronizaPerfis(...));
        }
    }

    /** Perfis só nascem, nunca são sobrescritos; vale para o tenant ativo. */
    private function sincronizaPerfis(): void
    {
        /** @var array<string, array{descricao: string, permissoes: list<string>}> $perfis */
        $perfis = config()->array('permissoes.perfis');

        foreach ($perfis as $nome => $dados) {
            $perfil = Perfil::firstOrCreate(['nome' => $nome], ['descricao' => $dados['descricao']]);

            if ($perfil->wasRecentlyCreated) {
                // A migration que criou as tabelas roda este seeder antes de a coluna existir.
                if (Schema::hasColumn('perfis', 'eh_admin')) {
                    $perfil->forceFill(['eh_admin' => $nome === Perfil::ADMIN])->save();
                }
                $perfil->permissoes()->sync(Permissao::query()->whereIn('chave', $dados['permissoes'])->pluck('id'));
            }
        }
    }
}
