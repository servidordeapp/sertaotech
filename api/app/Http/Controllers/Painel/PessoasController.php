<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\PessoaResource;
use App\Http\Resources\PessoaResumoResource;
use App\Models\Auditoria;
use App\Models\Certificado;
use App\Models\Palestrante;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cadastro único de pessoas. Toda consulta passa por `Pessoa::escopoDoPainel`:
 * quem não alcança a pessoa recebe 404, como se ela não existisse.
 */
class PessoasController extends Controller
{
    /** Busca por nome, e-mail ou empresa, só entre as pessoas que o papel alcança. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'busca'      => ['sometimes', 'nullable', 'string', 'max:120'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $tipos   = $usuario->tiposVisiveis();
        $busca   = trim($request->string('busca')->toString());

        $consulta = Pessoa::escopoDoPainel($usuario)->with('inscricoes:id,pessoa_id,tipo')->withExists(['palestrantes', 'participantes']);

        if ($busca !== '') {
            // % e _ do que o usuário digitou são texto, não curinga.
            $termo = '%'.addcslashes($busca, '\\%_').'%';
            $nome  = '%'.addcslashes(Pessoa::normalizaNome($busca), '\\%_').'%';

            $consulta->where(fn ($q) => $q
                ->where('nome_normalizado', 'like', $nome)
                ->orWhere('email', 'like', $termo)
                ->orWhere('empresa', 'like', $termo));
        }

        $pagina = $consulta->orderBy('nome')->orderBy('id')->paginate($request->integer('por_pagina') ?: 25)->withQueryString();

        $pagina->getCollection()->each(function (Pessoa $pessoa) use ($tipos): void {
            $papeis = $pessoa->inscricoes->map(fn (WaitlistEntry $i): string => $i->tipo)->all();

            if ($pessoa->getAttribute('palestrantes_exists')) {
                $papeis[] = 'palestrante';
            }
            if ($pessoa->getAttribute('participantes_exists')) {
                $papeis[] = 'participante';
            }

            $pessoa->setAttribute('papeis', array_values(array_intersect(array_unique($papeis), $tipos)));
        });

        return PessoaResumoResource::collection($pagina);
    }

    /**
     * A ficha consolidada. Cada bloco só entra se o papel já vê aquele tipo nos
     * módulos de origem: juntar os dados não pode ensinar nada que o módulo não ensina.
     */
    public function show(Request $request, Pessoa $pessoa): JsonResponse
    {
        $this->alcanca($request, $pessoa);

        /** @var User $usuario */
        $usuario = $request->user();
        $admin   = $usuario->ehAdmin();
        $ve      = fn (string $tipo): bool => in_array($tipo, $usuario->tiposVisiveis(), true);

        /** @var array<int, array{edicao_id: int, ano: int, papeis: array<string, array<string, mixed>>}> $edicoes */
        $edicoes = [];
        $linha   = [];
        $nomes   = [$pessoa->nome];

        $poe = function (int $edicaoId, int $ano, string $papel, ?string $situacao, ?string $certificado = null) use (&$edicoes): void {
            $edicoes[$edicaoId]['edicao_id'] = $edicaoId;
            $edicoes[$edicaoId]['ano']       = $ano;

            $atual = $edicoes[$edicaoId]['papeis'][$papel] ?? ['tipo' => $papel, 'situacao' => null, 'certificado' => null];

            $edicoes[$edicaoId]['papeis'][$papel] = [
                'tipo'        => $papel,
                'situacao'    => $situacao ?? $atual['situacao'],
                'certificado' => $certificado ?? $atual['certificado'],
            ];
        };

        $evento = function (?CarbonInterface $quando, string $tipo, string $descricao) use (&$linha): void {
            if ($quando !== null) {
                $linha[] = ['quando' => $quando->toIso8601String(), 'tipo' => $tipo, 'descricao' => $descricao];
            }
        };

        foreach ($pessoa->inscricoes()->whereIn('tipo', $usuario->tiposVisiveis())->get() as $inscricao) {
            $nomes[] = $inscricao->nome;
            $evento($inscricao->created_at, 'inscricao', 'Entrou na lista de espera como '.$inscricao->tipo);
        }

        if ($ve('palestrante')) {
            $palestrantes = $pessoa->palestrantes()->with('edicao')->get();

            foreach ($palestrantes as $palestrante) {
                $poe($palestrante->edicao_id, $palestrante->edicao->ano, 'palestrante', $palestrante->status);
                $evento($palestrante->created_at, 'funil', 'Entrou no funil de palestrantes de '.$palestrante->edicao->ano);
            }

            // Só `palestrante.etapa` tem a etapa no registro; o que veio antes dela não tem como aparecer.
            $ids = $palestrantes->map(fn (Palestrante $p): int => $p->id);
            if ($ids->isNotEmpty()) {
                Auditoria::query()->where('acao', 'palestrante.etapa')
                    ->where(fn ($q) => $ids->each(fn (int $id) => $q->orWhere('alvo', 'like', '#'.$id.' %')))
                    ->get()
                    ->each(fn (Auditoria $a) => $evento($a->created_at, 'etapa', 'Etapa de palestrante: '.trim((string) strstr((string) $a->alvo, ' '))));
            }
        }

        if ($ve('participante')) {
            foreach ($pessoa->participantes()->with('edicao')->get() as $ingresso) {
                $nomes[] = $ingresso->nome;
                $poe($ingresso->edicao_id, $ingresso->edicao->ano, 'participante', $ingresso->compareceu ? 'compareceu' : 'faltou');
                $evento($ingresso->comprado_em, 'ingresso', 'Comprou ingresso para '.$ingresso->edicao->ano);
                $evento($ingresso->check_in_em, 'presenca', 'Fez check-in em '.$ingresso->edicao->ano);
            }
        }

        foreach ($pessoa->certificados()->with('edicao')->get() as $certificado) {
            $papel = $this->papelDoCertificado($certificado);

            if ($papel === null ? ! $admin : ! $ve($papel)) {
                continue;
            }

            $poe($certificado->edicao_id, $certificado->edicao->ano, $papel ?? 'organizacao', null, $certificado->situacao());
            $evento($certificado->emitido_em, 'certificado', 'Certificado de '.$certificado->tipo.' emitido ('.$certificado->edicao->ano.')');
        }

        if ($admin) {
            // O log guarda o destinatário como texto e não diz de que módulo veio: só o admin o lê.
            foreach (DB::table('emails_enviados')->where('para', 'like', '%'.addcslashes($pessoa->email, '\\%_').'%')->get(['assunto', 'enviado_em']) as $email) {
                /** @var object{assunto: string, enviado_em: string} $email */
                $evento(\Illuminate\Support\Carbon::parse((string) $email->enviado_em), 'email', 'E-mail enviado: '.$email->assunto);
            }
        }

        usort($linha, fn (array $a, array $b): int => strcmp($b['quando'], $a['quando']));

        $participacoes = collect($edicoes)
            ->map(fn (array $e): array => [...$e, 'papeis' => array_values($e['papeis'])])
            ->sortBy([['ano', 'desc'], ['edicao_id', 'desc']])
            ->values()
            ->all();

        return response()->json([
            'perfil'         => new PessoaResource($pessoa),
            'nomes_usados'   => array_values(array_unique(array_filter($nomes))),
            'participacoes'  => $participacoes,
            'linha_do_tempo' => $linha,
            'sem_pessoa'     => $admin ? Pessoa::fichasSemPessoa() : null,
        ]);
    }

    /** Papel que enxerga o certificado; organização (equipe) não é de nenhum papel além do admin. */
    private function papelDoCertificado(Certificado $certificado): ?string
    {
        return match ($certificado->tipo) {
            'participante'               => 'participante',
            'palestrante', 'ministrante' => 'palestrante',
            default                      => null,
        };
    }

    /** Perfil editável. O e-mail não muda aqui: ele é a identidade que vincula as fichas. */
    public function update(Request $request, Pessoa $pessoa): PessoaResource
    {
        $this->alcanca($request, $pessoa);

        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'nome'     => ['sometimes', 'string', 'max:120'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'empresa'  => ['sometimes', 'nullable', 'string', 'max:160'],
            'cargo'    => ['sometimes', 'nullable', 'string', 'max:120'],
            'linkedin' => ['sometimes', 'nullable', 'url:http,https', 'max:300'],
            'cidade'   => ['sometimes', 'nullable', 'string', 'max:120'],
            'uf'       => ['sometimes', 'nullable', Rule::in(Palestrante::UFS)],
            'genero'   => ['sometimes', Rule::in(Palestrante::GENEROS)],
            'minibio'  => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $pessoa->atualizaPerfil($dados);

        Auditoria::registra($request, 'pessoa.alterou', '#'.$pessoa->id);

        return new PessoaResource($pessoa);
    }

    /** Sem SVG: é imagem que o navegador abre. */
    public function anexarFoto(Request $request, Pessoa $pessoa): PessoaResource
    {
        $this->alcanca($request, $pessoa);

        $request->validate(['arquivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        /** @var UploadedFile $arquivo */
        $arquivo = $request->file('arquivo');

        $pessoa->guardaFoto($arquivo);

        Auditoria::registra($request, 'pessoa.foto', '#'.$pessoa->id);

        return new PessoaResource($pessoa);
    }

    public function removerFoto(Request $request, Pessoa $pessoa): PessoaResource
    {
        $this->alcanca($request, $pessoa);

        $pessoa->apagaFoto();

        Auditoria::registra($request, 'pessoa.removeu-foto', '#'.$pessoa->id);

        return new PessoaResource($pessoa);
    }

    private function alcanca(Request $request, Pessoa $pessoa): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless(Pessoa::escopoDoPainel($usuario)->whereKey($pessoa->id)->exists(), 404);
    }
}
