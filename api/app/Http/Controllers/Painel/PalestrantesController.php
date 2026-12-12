<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\PalestranteResource;
use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class PalestrantesController extends Controller
{
    /** O que é da pessoa e não da edição: o formulário grava aqui, na pessoa. */
    private const PERFIL = ['nome', 'whatsapp', 'empresa', 'cargo', 'linkedin', 'cidade', 'uf', 'genero', 'minibio'];

    public function index(Edicao $edicao): AnonymousResourceCollection
    {
        return PalestranteResource::collection($edicao->palestrantes()->with('pessoa')->orderBy('nome')->get());
    }

    /** Quem pode ser responsável por uma ficha: quem gerencia o funil. */
    public function responsaveis(): JsonResponse
    {
        $usuarios = User::query()
            ->comPermissao('palestrantes.gerir')
            ->orderBy('name')
            ->get(['id', 'name', 'foto_caminho'])
            ->map(fn (User $usuario): array => ['id' => $usuario->id, 'nome' => $usuario->name, 'foto_url' => $usuario->fotoUrl()]);

        return response()->json(['data' => $usuarios]);
    }

    public function store(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);
        $this->minusculas($request);

        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'waitlist_entry_id' => [
                'nullable',
                'integer',
                Rule::exists('waitlist_entries', 'id')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)->where('tipo', 'palestrante'),
                Rule::unique('palestrantes')->where('edicao_id', $edicao->id),
            ],
            'origem' => ['sometimes', Rule::in(Palestrante::ORIGENS)],
            ...$this->regras('required', $edicao),
        ]);

        // Sem responsável informado, quem cadastra cuida da ficha. Null explícito é "sem responsável".
        if (! array_key_exists('responsavel_id', $dados)) {
            /** @var User $usuario */
            $usuario                 = $request->user();
            $dados['responsavel_id'] = $usuario->id;
        }

        // A pessoa nasce (ou é reaproveitada) pelo e-mail e recebe o perfil digitado.
        $perfil = $this->perfilDe($dados);
        $pessoa = Pessoa::vincula($request->string('email')->toString(), $request->string('nome')->toString(), $perfil);
        $pessoa?->atualizaPerfil($perfil);

        $palestrante = $edicao->palestrantes()->create([...$this->normaliza($dados), 'pessoa_id' => $pessoa?->id]);

        Auditoria::registra($request, 'palestrante.criou', '#'.$palestrante->id);

        return (new PalestranteResource($palestrante))->response()->setStatusCode(201);
    }

    /** Parcial de propósito: mover de etapa no funil manda só o `status`. */
    public function update(Request $request, Palestrante $palestrante): PalestranteResource
    {
        $this->garanteEditavel($request, $palestrante->edicao);
        $this->minusculas($request);

        /** @var array<string, mixed> $dados */
        $dados = $request->validate($this->regras('sometimes', $palestrante->edicao, $palestrante));

        $perfil = $this->perfilDe($dados);
        /** @var array<string, mixed> $semPerfil */
        $semPerfil = Arr::except($dados, self::PERFIL);
        $resto     = $this->normaliza($semPerfil);

        $emailMudou = isset($dados['email']) && $dados['email'] !== $palestrante->email;

        if ($palestrante->pessoa_id === null || $emailMudou) {
            // Ficha antiga ou e-mail corrigido: acha a pessoa de novo. Ambíguo fica sem pessoa.
            $nome   = $request->string('nome')->toString() ?: ($palestrante->pessoa->nome ?? $palestrante->nome);
            $pessoa = Pessoa::vincula($request->string('email')->toString() ?: ($palestrante->email ?? ''), $nome);

            $resto['pessoa_id'] = $pessoa?->id;
        } else {
            $pessoa = $palestrante->pessoa;
        }

        if ($perfil !== [] && $pessoa !== null) {
            $pessoa->atualizaPerfil($perfil);
            Auditoria::registra($request, 'pessoa.alterou', '#'.$pessoa->id);
        } elseif ($perfil !== []) {
            // Sem pessoa (e-mail dividido sem nome correspondente): o perfil fica na ficha.
            $resto = [...$resto, ...$perfil];
        }

        $palestrante->update($resto);

        Auditoria::registra($request, 'palestrante.alterou', '#'.$palestrante->id);

        if ($palestrante->wasChanged('status')) {
            // A linha do tempo da ficha da pessoa precisa de qual etapa foi.
            Auditoria::registra($request, 'palestrante.etapa', '#'.$palestrante->id.' '.$palestrante->status);
        }

        return new PalestranteResource($palestrante);
    }

    public function destroy(Request $request, Palestrante $palestrante): JsonResponse
    {
        $this->garanteEditavel($request, $palestrante->edicao);

        // A foto copiada para a pessoa é dela e sobrevive à ficha.
        if ($palestrante->pessoa?->foto_caminho !== $palestrante->foto_caminho) {
            $palestrante->apagaFoto();
        }

        $palestrante->delete();

        Auditoria::registra($request, 'palestrante.apagou', '#'.$palestrante->id);

        return response()->json(['ok' => true]);
    }

    /** Foto do palestrante, em `pessoas/` no bucket de arquivos. Sem SVG: é imagem que o navegador abre. */
    public function anexarFoto(Request $request, Palestrante $palestrante): PalestranteResource
    {
        $this->garanteEditavel($request, $palestrante->edicao);

        $request->validate(['arquivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        /** @var UploadedFile $arquivo */
        $arquivo = $request->file('arquivo');

        ($palestrante->pessoa ?? $palestrante)->guardaFoto($arquivo);

        Auditoria::registra($request, 'palestrante.foto', '#'.$palestrante->id);

        return new PalestranteResource($palestrante);
    }

    public function removerFoto(Request $request, Palestrante $palestrante): PalestranteResource
    {
        $this->garanteEditavel($request, $palestrante->edicao);

        ($palestrante->pessoa ?? $palestrante)->apagaFoto();

        Auditoria::registra($request, 'palestrante.removeu-foto', '#'.$palestrante->id);

        return new PalestranteResource($palestrante);
    }

    /** Quem preencheu o formulário de palestrante no site, candidato a entrar no funil. */
    public function listaDeEspera(Request $request, Edicao $edicao): JsonResponse
    {
        // A lista de espera é a da edição em captação. Passada não tem candidato.
        if (! $edicao->ehAtual()) {
            return response()->json(['data' => []]);
        }

        $noFunil = $edicao->palestrantes()->whereNotNull('waitlist_entry_id')->pluck('status', 'waitlist_entry_id');

        $candidatos = WaitlistEntry::query()
            ->where('tipo', 'palestrante')
            ->whereNull('anonimizado_em')
            ->latest()
            ->get()
            ->map(function (WaitlistEntry $inscricao) use ($noFunil): array {
                /** @var array<string, mixed> $dados */
                $dados = $inscricao->dados;

                return [
                    'id'              => $inscricao->id,
                    'nome'            => $inscricao->nome,
                    'email'           => $inscricao->email,
                    'whatsapp'        => $inscricao->whatsapp,
                    'titulo_proposta' => $dados['tema'] ?? null,
                    'linkedin'        => $dados['perfil_online'] ?? null,
                    'etapa'           => $noFunil[$inscricao->id] ?? null,
                ];
            });

        Auditoria::registra($request, 'palestrante.lista-de-espera', $edicao->ano.' ('.$candidatos->count().')');

        return response()->json(['data' => $candidatos]);
    }

    /** @return array<string, list<mixed>> */
    private function regras(string $presenca, Edicao $edicao, ?Palestrante $atual = null): array
    {
        return [
            'nome' => [$presenca, 'string', 'max:120'],
            // e-mail opcional por ora; volta a 'required' no cadastro quando for exigido de novo.
            'email' => [
                'sometimes',
                'nullable',
                'email:rfc',
                'max:254',
                Rule::unique('palestrantes')->where('edicao_id', $edicao->id)->ignore($atual?->id),
            ],
            'whatsapp'              => ['sometimes', 'nullable', 'string', 'max:30'],
            'empresa'               => ['sometimes', 'nullable', 'string', 'max:160'],
            'cargo'                 => ['sometimes', 'nullable', 'string', 'max:120'],
            'linkedin'              => ['sometimes', 'nullable', 'url:http,https', 'max:300'],
            'cidade'                => ['sometimes', 'nullable', 'string', 'max:120'],
            'uf'                    => ['sometimes', 'nullable', Rule::in(Palestrante::UFS)],
            'genero'                => ['sometimes', Rule::in(Palestrante::GENEROS)],
            'minibio'               => ['sometimes', 'nullable', 'string', 'max:2000'],
            'trilha'                => ['sometimes', 'nullable', Rule::in(Palestrante::TRILHAS)],
            'formato'               => ['sometimes', 'nullable', Rule::in(Palestrante::FORMATOS)],
            'titulo_proposta'       => ['sometimes', 'nullable', 'string', 'max:200'],
            'resumo'                => ['sometimes', 'nullable', 'string', 'max:2000'],
            'responsavel_id'        => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $consulta) => $consulta->whereIn('id', User::query()->comPermissao('palestrantes.gerir')->select('users.id')->toBase()))],
            'status'                => ['sometimes', Rule::in([...Palestrante::ETAPAS, ...Palestrante::SAIDAS])],
            'motivo_saida'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'proximo_contato'       => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'cache_centavos'        => ['sometimes', 'integer', 'min:0', 'max:2000000000'],
            'deslocamento_centavos' => ['sometimes', 'integer', 'min:0', 'max:2000000000'],
            'hospedagem_centavos'   => ['sometimes', 'integer', 'min:0', 'max:2000000000'],
            'noites'                => ['sometimes', 'integer', 'min:0', 'max:30'],
            'precisa_passagem'      => ['sometimes', 'boolean'],
            'restricao_alimentar'   => ['sometimes', 'nullable', 'string', 'max:200'],
            'acessibilidade'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'termo_imagem_em'       => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'anotacoes'             => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function perfilDe(array $dados): array
    {
        /** @var array<string, mixed> $perfil */
        $perfil = Arr::only($dados, self::PERFIL);

        return $perfil;
    }

    /** Como na lista de espera: e-mail gravado em minúsculas, e validado assim, para o índice único valer em qualquer collation. */
    private function minusculas(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
    }

    /**
     * Motivo de saída só vale
     * para quem saiu, para não ficar "recusou: preço" numa ficha reativada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function normaliza(array $dados): array
    {
        if (isset($dados['status']) && ! in_array($dados['status'], Palestrante::SAIDAS, true)) {
            $dados['motivo_saida'] = null;
        }

        return $dados;
    }

    private function garanteEditavel(Request $request, Edicao $edicao): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');
    }
}
