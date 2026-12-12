<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\Certificado;
use App\Models\Palestrante;
use App\Models\Participante;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Tenancy\ExigeTenant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Liga as fichas que já existem (lista de espera, palestrantes, participantes,
 * certificados) a uma pessoa. O vínculo é pelo e-mail; só quando o mesmo e-mail
 * aparece com nomes diferentes um humano decide, nunca uma heurística calada.
 *
 * Idempotente: e-mail que já tem pessoa não é perguntado de novo, e a decisão
 * fica nas próprias pessoas criadas e na auditoria.
 */
class PessoasConsolidar extends Command
{
    use ExigeTenant;

    private const UMA    = 'Uma pessoa só';
    private const VARIAS = 'Pessoas diferentes (uma por nome)';
    private const ADIAR  = 'Decidir depois';
    private const OUTRO  = 'Digitar outro nome';

    /** Fontes em que o próprio titular ou o time digitou o nome. */
    private const CONFIAVEIS = [WaitlistEntry::class, Palestrante::class];

    private const ROTULO = [
        WaitlistEntry::class => 'lista de espera',
        Palestrante::class   => 'palestrante',
        Participante::class  => 'ingresso',
    ];

    protected $signature = 'pessoas:consolidar
                            {--tenant= : Slug do produtor}
                            {--por= : E-mail do admin que responde pelas decisões}
                            {--dry-run : Pergunta e mostra o resumo, mas não grava nada}
                            {--sem-perguntar : Sem terminal: assume "uma pessoa" só quando um nome contém o outro e adia o resto}';

    protected $description = 'Vincula as fichas existentes a uma pessoa por e-mail, perguntando nos casos de nomes diferentes';

    /** @var array<string, int> */
    private array $totais = ['pessoas' => 0, 'fichas' => 0, 'uma' => 0, 'varias' => 0, 'adiadas' => 0];

    private ?User $operador = null;

    public function handle(): int
    {
        if (! $this->entraNoTenant()) {
            return self::FAILURE;
        }

        $simula = (bool) $this->option('dry-run');

        if (! $this->input->isInteractive() && ! $this->option('sem-perguntar')) {
            $this->error('Sem terminal para perguntar. Rode com --sem-perguntar ou em um terminal.');

            return self::FAILURE;
        }

        $email = $this->option('por');
        if ($email === null && ! $simula && $this->input->isInteractive()) {
            $email = $this->ask('E-mail do admin que responde por esta consolidação');
        }

        $this->operador = User::query()->where('email', $email)->first();

        // Quem decide dado pessoal precisa constar na auditoria, e user_id é obrigatório lá.
        if (! $simula && ($this->operador === null || ! $this->operador->ehAdmin())) {
            $this->error('--por precisa ser o e-mail de um admin do painel.');

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            foreach ($this->fichasPorEmail() as $email => $fichas) {
                $this->trata((string) $email, $fichas);
            }

            $this->vinculaCertificados();
        } catch (\Throwable $erro) {
            DB::rollBack();

            throw $erro;
        }

        $simula ? DB::rollBack() : DB::commit();

        $this->relatorio($simula);

        return self::SUCCESS;
    }

    /**
     * Fichas de lista de espera, palestrante e participante ainda sem pessoa,
     * agrupadas pelo e-mail.
     *
     * @return Collection<string, Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}>>
     */
    private function fichasPorEmail(): Collection
    {
        $fichas = collect();

        foreach ([WaitlistEntry::class, Palestrante::class, Participante::class] as $modelo) {
            $modelo::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->orderBy('id')->get(['id', 'nome', 'email'])
                ->each(function ($ficha) use ($modelo, $fichas): void {
                    $fichas->push(['modelo' => $modelo, 'id' => (int) $ficha->id, 'nome' => (string) $ficha->nome, 'email' => Pessoa::normalizaEmail((string) $ficha->email)]);
                });
        }

        /** @var Collection<string, Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}>> $porEmail */
        $porEmail = $fichas->groupBy('email');

        return $porEmail;
    }

    /** @param Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}> $fichas */
    private function trata(string $email, Collection $fichas): void
    {
        if (Pessoa::query()->where('email', $email)->whereNull('anonimizado_em')->exists()) {
            // Já decidido antes: só aplica a regra de vínculo, sem perguntar.
            foreach ($fichas as $ficha) {
                $pessoa = Pessoa::vincula($email, $ficha['nome']);
                if ($pessoa !== null) {
                    $this->liga($ficha['modelo'], [$ficha['id']], $pessoa);
                }
            }

            return;
        }

        $nomes = $fichas->groupBy(fn (array $f): string => Pessoa::normalizaNome($f['nome']));

        if ($nomes->count() === 1) {
            $this->criaEVincula($email, $fichas->firstOrFail()['nome'], $fichas);

            return;
        }

        match ($this->decide($email, $fichas)) {
            self::UMA    => $this->umaPessoa($email, $fichas),
            self::VARIAS => $this->variasPessoas($email, $fichas, $nomes),
            default      => $this->totais['adiadas']++,
        };
    }

    /** @param Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}> $fichas */
    private function decide(string $email, Collection $fichas): string
    {
        $maisCompleto = $this->maisCompleto($fichas);

        if ($this->option('sem-perguntar')) {
            // Só decide quando um nome contém todas as palavras dos outros.
            return $maisCompleto['contem'] ? self::UMA : self::ADIAR;
        }

        $this->newLine();
        $this->line(sprintf('%s  (%d registros)', $email, $fichas->count()));
        foreach ($fichas as $ficha) {
            $this->line(sprintf('  - %s  [%s]', $ficha['nome'], self::ROTULO[$ficha['modelo']]));
        }

        $resposta = $this->escolha('Como tratar este e-mail?', [self::UMA, self::VARIAS, self::ADIAR], self::ADIAR);

        $this->auditaDecisao($email, $resposta);

        return $resposta;
    }

    /**
     * O nome que contém todas as palavras dos demais, se houver; senão o de uma
     * fonte confiável, senão o primeiro.
     *
     * @param  Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}>  $fichas
     * @return array{nome: string, contem: bool}
     */
    private function maisCompleto(Collection $fichas): array
    {
        $palavras = fn (string $nome): array => explode(' ', Pessoa::normalizaNome($nome));

        foreach ($fichas->sortByDesc(fn (array $f): int => strlen($f['nome'])) as $candidata) {
            $contemTodos = $fichas->every(fn (array $outra): bool => array_diff($palavras($outra['nome']), $palavras($candidata['nome'])) === []);

            if ($contemTodos) {
                return ['nome' => $candidata['nome'], 'contem' => true];
            }
        }

        $confiavel = $fichas->first(fn (array $f): bool => in_array($f['modelo'], self::CONFIAVEIS, true));

        return ['nome' => ($confiavel ?? $fichas->firstOrFail())['nome'], 'contem' => false];
    }

    /** @param Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}> $fichas */
    private function umaPessoa(string $email, Collection $fichas): void
    {
        $this->totais['uma']++;
        $padrao = $this->maisCompleto($fichas)['nome'];

        if ($this->option('sem-perguntar')) {
            $this->auditaDecisao($email, self::UMA.' (automático)');
            $nome = $padrao;
        } else {
            $opcoes = $fichas->map(fn (array $f): string => $f['nome'])->unique()->values()->all();
            $nome   = $this->escolha('Qual nome usar?', [...$opcoes, self::OUTRO], $padrao);

            if ($nome === self::OUTRO) {
                $digitado = $this->ask('Nome');
                $nome     = is_string($digitado) ? trim($digitado) : '';
            }
        }

        $this->criaEVincula($email, $nome !== '' ? $nome : $padrao, $fichas);
    }

    /**
     * @param Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}> $fichas
     * @param Collection<string, Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}>> $nomes
     */
    private function variasPessoas(string $email, Collection $fichas, Collection $nomes): void
    {
        $this->totais['varias']++;

        foreach ($nomes as $grupo) {
            $this->criaEVincula($email, $grupo->firstOrFail()['nome'], $grupo);
        }
    }

    /** @param Collection<int, array{modelo: class-string<Model>, id: int, nome: string, email: string}> $fichas */
    private function criaEVincula(string $email, string $nome, Collection $fichas): void
    {
        $pessoa = Pessoa::create([...$this->perfil($email), 'nome' => $nome, 'nome_normalizado' => Pessoa::normalizaNome($nome), 'email' => $email]);
        $this->totais['pessoas']++;

        foreach ($fichas->groupBy('modelo') as $modelo => $grupo) {
            /** @var class-string<Model> $modelo */
            $this->liga($modelo, $grupo->map(fn (array $f): int => $f['id'])->values()->all(), $pessoa);
        }
    }

    /**
     * Perfil inicial: palestrante mais recente, depois a lista de espera, depois
     * o ingresso. Só preenche o que está vazio.
     *
     * @return array<string, mixed>
     */
    private function perfil(string $email): array
    {
        $perfil = [];
        $poe    = function (string $campo, mixed $valor) use (&$perfil): void {
            if (($perfil[$campo] ?? null) === null && $valor !== null && $valor !== '') {
                $perfil[$campo] = $valor;
            }
        };

        foreach (Palestrante::query()->where('email', $email)->whereNull('anonimizado_em')->orderByDesc('updated_at')->orderByDesc('id')->get() as $p) {
            foreach (['whatsapp', 'empresa', 'cargo', 'linkedin', 'cidade', 'uf', 'minibio', 'foto_caminho'] as $campo) {
                $poe($campo, $p->{$campo});
            }
            if ($p->genero !== 'nao_informado') {
                $poe('genero', $p->genero);
            }
        }

        foreach (WaitlistEntry::query()->where('email', $email)->whereNull('anonimizado_em')->latest('id')->get() as $w) {
            /** @var array<string, mixed> $dados */
            $dados = $w->dados;
            $poe('whatsapp', $w->whatsapp);
            $poe('cidade', $dados['cidade'] ?? null);
            $poe('empresa', $dados['empresa'] ?? null);
        }

        foreach (Participante::query()->where('email', $email)->whereNull('anonimizado_em')->latest('id')->get() as $i) {
            $poe('whatsapp', $i->telefone);
        }

        return $perfil;
    }

    /** @param list<string> $opcoes */
    private function escolha(string $pergunta, array $opcoes, string $padrao): string
    {
        $resposta = $this->choice($pergunta, $opcoes, $padrao);

        return is_string($resposta) ? $resposta : '';
    }

    /**
     * @param class-string<Model> $modelo
     * @param array<int, int>     $ids
     */
    private function liga(string $modelo, array $ids, Pessoa $pessoa): void
    {
        // Pelo construtor de consulta: o vínculo não altera o que foi impresso nem enviado.
        $this->totais['fichas'] += $modelo::query()->whereKey($ids)->update(['pessoa_id' => $pessoa->id]);
    }

    /** Certificado herda a pessoa do ingresso ou do palestrante de origem; o resto, pelo e-mail, sem criar pessoa. */
    private function vinculaCertificados(): void
    {
        $sem = Certificado::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->get(['id', 'nome', 'email', 'participante_id']);

        foreach ($sem as $certificado) {
            $pessoaId = $certificado->participante_id !== null
                ? Participante::query()->whereKey($certificado->participante_id)->value('pessoa_id')
                : null;

            $pessoaId ??= Pessoa::vincula($certificado->email, $certificado->nome, criar: false)?->id;

            if ($pessoaId !== null) {
                $this->totais['fichas'] += Certificado::query()->whereKey($certificado->id)->update(['pessoa_id' => $pessoaId]);
            }
        }
    }

    private function auditaDecisao(string $email, string $resposta): void
    {
        if ($this->operador === null) {
            return;
        }

        Auditoria::create(['user_id' => $this->operador->id, 'acao' => 'pessoas.consolidacao', 'alvo' => $email.' '.$resposta]);
    }

    private function relatorio(bool $simulacao): void
    {
        $this->newLine();
        $this->table(['Item', 'Total'], [
            ['Pessoas criadas', $this->totais['pessoas']],
            ['Fichas vinculadas', $this->totais['fichas']],
            ['E-mails decididos como uma pessoa', $this->totais['uma']],
            ['E-mails decididos como várias', $this->totais['varias']],
            ['E-mails adiados', $this->totais['adiadas']],
            ['Fichas ainda sem pessoa', $simulacao ? '—' : Pessoa::fichasSemPessoa()],
        ]);

        $this->info($simulacao ? 'Simulação: nada foi gravado.' : 'Consolidação concluída.');
    }
}
