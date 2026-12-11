<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Dominio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Confere a migração para o tenant 1: contagens, linhas sem dono, coerência
 * entre filho, edição, evento e tenant, amostra de certificados e domínios.
 * Sai com erro se qualquer coisa falhar.
 */
class TenancyVerificar extends Command
{
    private const TABELAS_COM_EDICAO = [
        'participantes', 'palestrantes', 'slots', 'ideias', 'orcamento_receitas', 'orcamento_despesas',
        'certificados', 'feedbacks_patrocinadores', 'avisos_certificado', 'emails_enviados',
    ];

    private const HOSTS_LEGADOS = [
        'api.osertaotech.com.br', 'painel.osertaotech.com.br', 'osertaotech.com.br', 'www.osertaotech.com.br',
    ];

    protected $signature = 'tenancy:verificar {--gravar= : Grava contagens e amostra neste JSON (rodar ANTES de migrar)} {--antes= : Compara com o JSON gravado antes}';

    protected $description = 'Verifica a migração do tenant Sertão Tech';

    public function handle(): int
    {
        if (is_string($this->option('gravar')) && $this->option('gravar') !== '') {
            file_put_contents($this->option('gravar'), json_encode(
                ['contagens' => $this->contagens(), 'amostra' => $this->amostra()],
                JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR,
            ));
            $this->info('Estado gravado em '.$this->option('gravar').'.');

            return self::SUCCESS;
        }

        $erros = [];

        foreach (TenancyMigrarSertaoTech::TABELAS as $tabela) {
            $semDono = DB::table($tabela)->whereNull('tenant_id')->count();

            if ($semDono > 0) {
                $erros[] = "{$tabela}: {$semDono} linha(s) sem dono";
            }
        }

        foreach (self::TABELAS_COM_EDICAO as $tabela) {
            $divergentes = DB::table("{$tabela} as f")->join('edicoes as e', 'e.id', '=', 'f.edicao_id')
                ->whereRaw('f.tenant_id <> e.tenant_id')->count();

            if ($divergentes > 0) {
                $erros[] = "{$tabela}: {$divergentes} linha(s) com tenant diferente da edição";
            }
        }

        foreach (['ideia_votos', 'ideia_comentarios'] as $tabela) {
            $divergentes = $this->divergentesViaIdeia($tabela);

            if ($divergentes > 0) {
                $erros[] = "{$tabela}: {$divergentes} linha(s) com tenant diferente da ideia";
            }
        }

        $edicoesSoltas = DB::table('edicoes as e')->leftJoin('eventos as v', 'v.id', '=', 'e.evento_id')
            ->whereRaw('v.id IS NULL OR v.tenant_id <> e.tenant_id')->count();
        if ($edicoesSoltas > 0) {
            $erros[] = "edicoes: {$edicoesSoltas} sem evento ou com evento de outro tenant";
        }

        $faltamHosts = array_diff(self::HOSTS_LEGADOS, Dominio::query()->get()->map(fn (Dominio $d): string => $d->host)->all());
        if ($faltamHosts !== []) {
            $erros[] = 'dominios: faltam '.implode(', ', $faltamHosts);
        }

        if (is_string($this->option('antes')) && $this->option('antes') !== '') {
            $erros = [...$erros, ...$this->contraAntes($this->option('antes'))];
        }

        foreach ($erros as $erro) {
            $this->error($erro);
        }

        if ($erros === []) {
            $this->info('Tudo certo: sem linhas sem dono, invariantes e domínios conferem.');
        }

        return $erros === [] ? self::SUCCESS : self::FAILURE;
    }

    /** `ideia_votos` e `ideia_comentarios` herdam o tenant da ideia. */
    private function divergentesViaIdeia(string $tabela): int
    {
        return DB::table("{$tabela} as f")->join('ideias as i', 'i.id', '=', 'f.ideia_id')
            ->whereRaw('f.tenant_id <> i.tenant_id')->count();
    }

    /** @return array<string, int> */
    private function contagens(): array
    {
        $contagens = [];

        foreach (TenancyMigrarSertaoTech::TABELAS as $tabela) {
            $contagens[$tabela] = Schema::hasTable($tabela) ? DB::table($tabela)->count() : 0;
        }

        return $contagens;
    }

    /** @return array<string, string|null> código => sha256 do PDF, dos 20 primeiros certificados. */
    private function amostra(): array
    {
        /** @var array<string, string|null> $amostra */
        $amostra = DB::table('certificados')->whereNotNull('codigo')->orderBy('id')->limit(20)
            ->pluck('pdf_sha256', 'codigo')->all();

        return $amostra;
    }

    /** @return list<string> */
    private function contraAntes(string $arquivo): array
    {
        if (! is_file($arquivo)) {
            return ["--antes: arquivo {$arquivo} não existe"];
        }

        /** @var array{contagens: array<string, int>, amostra: array<string, string|null>} $antes */
        $antes = json_decode((string) file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR);
        $erros = [];

        foreach ($this->contagens() as $tabela => $depois) {
            $antesDela = $antes['contagens'][$tabela] ?? 0;

            // `edicoes` pode ganhar linha (2027, se faltava); as demais não podem mudar.
            if ($tabela === 'edicoes' ? $depois < $antesDela : $depois !== $antesDela) {
                $erros[] = "{$tabela}: tinha {$antesDela}, agora {$depois}";
            }
        }

        if ($this->amostra() !== $antes['amostra']) {
            $erros[] = 'certificados: amostra de código/sha256 diferente da gravada antes';
        }

        return $erros;
    }
}
