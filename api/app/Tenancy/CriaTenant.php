<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Mail\ConviteDeUsuario;
use App\Models\Convite;
use App\Models\Dominio;
use App\Models\Perfil;
use App\Models\Tenant;
use Database\Seeders\PerfisPermissoesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Cria um produtor sem deploy: o tenant, o endereço `{slug}.<base>`, os perfis padrão
 * (o mesmo modelo de `config/permissoes.php` que o Sertão Tech usa) e o convite do administrador.
 */
class CriaTenant
{
    public const CONVITE_DIAS = 7;

    /**
     * @param array{nome: string, slug: string, tipo_pessoa: string, razao_social?: string|null, documento?: string|null, admin_nome: string, admin_email: string} $dados
     */
    public function __invoke(array $dados): Tenant
    {
        $token = Str::random(48);

        $tenant = DB::transaction(function () use ($dados, $token): Tenant {
            $tenant = Tenant::query()->create([
                'slug'                => $dados['slug'],
                'nome'                => $dados['nome'],
                'tipo_pessoa'         => $dados['tipo_pessoa'],
                'razao_social'        => $dados['razao_social'] ?? null,
                'documento'           => isset($dados['documento']) ? preg_replace('/\D/', '', $dados['documento']) : null,
                'prefixo_certificado' => strtoupper(substr(str_replace('-', '', $dados['slug']), 0, 4)),
                'situacao'            => Tenant::ATIVO,
            ]);

            Dominio::query()->create([
                'tenant_id' => $tenant->id,
                'host'      => $dados['slug'].'.'.config()->string('tenancy.dominio_base'),
                'tipo'      => 'painel',
                'principal' => true,
            ]);

            app(TenantAtual::class)->executarComo($tenant, function () use ($dados, $token): void {
                (new PerfisPermissoesSeeder())->run();

                Convite::query()->create([
                    'email'      => $dados['admin_email'],
                    'nome'       => $dados['admin_nome'],
                    'perfil_id'  => Perfil::query()->where('eh_admin', true)->value('id'),
                    'token_hash' => hash('sha256', $token),
                    'expira_em'  => now()->addDays(self::CONVITE_DIAS),
                ]);
            });

            return $tenant;
        });

        // Na fila do próprio tenant: o job volta ao contexto dele e o e-mail sai no nome dele.
        app(TenantAtual::class)->executarComo($tenant, fn () => Mail::to($dados['admin_email'])->queue(new ConviteDeUsuario(
            $tenant->nome,
            $dados['admin_nome'],
            $tenant->urlDoPainel().'/convite/'.$token,
            self::CONVITE_DIAS,
        )));

        return $tenant;
    }
}
