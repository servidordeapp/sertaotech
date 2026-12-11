<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Passo "preencher" da migração: cria o tenant 1 (Sertão Tech) e dá dono a todo
 * dado que já existe. Idempotente e retomável: cada passo só mexe no que falta.
 */
class TenancyMigrarSertaoTech extends Command
{
    /** Tabelas que ganham `tenant_id` (data-model.md, seção 2). */
    public const TABELAS = [
        'edicoes', 'pessoas', 'waitlist_entries', 'participantes', 'palestrantes', 'slots',
        'ideias', 'ideia_votos', 'ideia_comentarios', 'orcamento_receitas', 'orcamento_despesas',
        'certificados', 'feedbacks_patrocinadores', 'avisos_certificado', 'auditorias',
        'emails_enviados', 'codigos_acesso', 'sessoes_participante', 'perfis', 'users',
    ];

    /** Hosts de antes da plataforma: tipo e se é o principal do tipo. */
    private const DOMINIOS = [
        'api.osertaotech.com.br'    => ['api', true],
        'painel.osertaotech.com.br' => ['painel', true],
        'osertaotech.com.br'        => ['site', true],
        'www.osertaotech.com.br'    => ['site', false],
    ];

    /** ano => [numero, inicio, fim, local, situacao]. Fonte: config/certificados.php e site. */
    private const EDICOES = [
        2025 => [1, '2025-08-22', '2025-08-22', 'Uninassau', 'encerrada'],
        2026 => [2, '2026-10-09', '2026-10-09', 'UFDPar', 'encerrada'],
        2027 => [3, '2027-10-15', '2027-10-16', 'UFDPar', 'aberta'],
    ];

    protected $signature = 'tenancy:migrar-sertaotech {--dry-run : Só relata o que faria} {--lote=1000 : Linhas por UPDATE}';

    protected $description = 'Cria o tenant Sertão Tech e dá dono (tenant_id) a todos os dados atuais';

    public function handle(): int
    {
        $seco = (bool) $this->option('dry-run');
        $lote = max(1, (int) $this->option('lote'));

        $this->line($seco ? 'DRY-RUN: nada será gravado.' : 'Migrando para o tenant Sertão Tech.');

        $tenantId = $seco ? (Tenant::query()->where('slug', 'sertaotech')->value('id') ?? 0) : $this->cadastro();
        $tenantId = is_numeric($tenantId) ? (int) $tenantId : 0;

        $linhas = [];
        foreach (self::TABELAS as $tabela) {
            $faltam = DB::table($tabela)->whereNull('tenant_id')->count();

            if (! $seco) {
                $faltam = $this->preencher($tabela, $tenantId, $lote);
            }

            $linhas[] = [$tabela, DB::table($tabela)->count(), $faltam];
        }

        $this->table(['tabela', 'linhas', $seco ? 'sem dono (a preencher)' : 'preenchidas agora'], $linhas);

        return self::SUCCESS;
    }

    /** Tenant, evento, edições, domínios e perfil admin. Devolve o id do tenant. */
    private function cadastro(): int
    {
        $emissor = config()->array('certificados.emissor');
        $cnpj    = preg_replace('/\D/', '', is_string($emissor['cnpj'] ?? null) ? $emissor['cnpj'] : '');

        // Pelo modelo, para o `documento` sair cifrado.
        $tenant = Tenant::query()->firstOrCreate(['slug' => config()->string('tenancy.tenant_legado')], [
            'nome'                => 'Sertão Tech',
            'tipo_pessoa'         => Tenant::PESSOA_JURIDICA,
            'razao_social'        => $emissor['razao_social'] ?? null,
            'documento'           => $cnpj === '' ? null : $cnpj,
            'responsavel_nome'    => $emissor['responsavel'] ?? null,
            'fuso'                => 'America/Fortaleza',
            'prefixo_certificado' => 'ST',
            'emails_aviso'        => array_values(config()->array('mail.admins')),
        ]);

        $agora = now();

        DB::table('eventos')->insertOrIgnore([
            'tenant_id'  => $tenant->id, 'slug' => 'sertao-tech', 'nome' => 'Sertão Tech',
            'created_at' => $agora, 'updated_at' => $agora,
        ]);
        $eventoId = DB::table('eventos')->where('tenant_id', $tenant->id)->where('slug', 'sertao-tech')->value('id');

        foreach (self::EDICOES as $ano => [$numero, $inicio, $fim, $local, $situacao]) {
            $dados = [
                'tenant_id' => $tenant->id, 'evento_id' => $eventoId, 'slug' => (string) $ano,
                'nome'      => 'Sertão Tech '.$ano, 'numero' => $numero, 'inicio' => $inicio, 'fim' => $fim,
                'local'     => $local, 'cidade' => 'Parnaíba', 'uf' => 'PI', 'fuso' => 'America/Fortaleza',
                'situacao'  => $situacao, 'updated_at' => $agora,
            ];

            if (DB::table('edicoes')->where('ano', $ano)->exists()) {
                DB::table('edicoes')->where('ano', $ano)->update($dados);
            } else {
                DB::table('edicoes')->insert($dados + ['ano' => $ano, 'created_at' => $agora]);
            }
        }

        foreach (self::DOMINIOS as $host => [$tipo, $principal]) {
            DB::table('dominios')->insertOrIgnore([
                'tenant_id'  => $tenant->id, 'host' => $host, 'tipo' => $tipo, 'principal' => $principal,
                'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }

        DB::table('perfis')->where('nome', 'admin')->update(['eh_admin' => true]);

        return $tenant->id;
    }

    /** `UPDATE … WHERE tenant_id IS NULL LIMIT n` até acabar; devolve quantas linhas preencheu. */
    private function preencher(string $tabela, int $tenantId, int $lote): int
    {
        $total = 0;

        do {
            $feitas = DB::table($tabela)->whereNull('tenant_id')->limit($lote)->update(['tenant_id' => $tenantId]);
            $total += $feitas;
        } while ($feitas > 0);

        return $total;
    }
}
