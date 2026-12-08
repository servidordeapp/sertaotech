<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\SlotResource;
use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CronogramaController extends Controller
{
    public function index(Edicao $edicao): AnonymousResourceCollection
    {
        $slots = $edicao->slots()->with('palestrante.pessoa')->orderBy('dia')->orderBy('inicio')->orderBy('local')->get();

        return SlotResource::collection($slots);
    }

    public function store(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);

        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'dia'    => ['required', 'date_format:Y-m-d'],
            'inicio' => ['required', 'date_format:H:i'],
            'fim'    => ['required', 'date_format:H:i', 'after:inicio'],
            'local'  => ['required', 'string', 'max:60'],
            ...$this->regras($edicao),
        ]);

        $this->garanteSemConflito($edicao, $dados);

        $slot = $edicao->slots()->create($this->exclusivo($dados));

        Auditoria::registra($request, 'cronograma.criou', '#'.$slot->id);

        return (new SlotResource($slot->load('palestrante.pessoa')))->response()->setStatusCode(201);
    }

    /** Cria vários slots livres de uma vez: do início ao fim, de `duracao` em `duracao` minutos. */
    public function gerar(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);

        /** @var array{dia: string, local: string, inicio: string, fim: string, duracao: int, trilha?: string|null} $dados */
        $dados = $request->validate([
            'dia'     => ['required', 'date_format:Y-m-d'],
            'local'   => ['required', 'string', 'max:60'],
            'inicio'  => ['required', 'date_format:H:i'],
            'fim'     => ['required', 'date_format:H:i', 'after:inicio'],
            'duracao' => ['required', 'integer', 'min:5', 'max:480'],
            'trilha'  => ['sometimes', 'nullable', Rule::in(Palestrante::TRILHAS)],
        ]);

        $janelas = [];
        $fim     = $this->minutos($dados['fim']);

        for ($atual = $this->minutos($dados['inicio']); $atual + $dados['duracao'] <= $fim; $atual += $dados['duracao']) {
            $janelas[] = [$this->hora($atual), $this->hora($atual + $dados['duracao'])];
        }

        if ($janelas === []) {
            throw ValidationException::withMessages(['duracao' => 'A duração não cabe entre o início e o fim.']);
        }

        // Tudo ou nada: um conflito no meio não deixa metade do bloco criado.
        $slots = DB::transaction(function () use ($edicao, $dados, $janelas) {
            $criados = [];

            foreach ($janelas as [$inicio, $fimJanela]) {
                $this->garanteSemConflito($edicao, [...$dados, 'inicio' => $inicio, 'fim' => $fimJanela]);

                $criados[] = $edicao->slots()->create([
                    'dia'    => $dados['dia'],
                    'local'  => $dados['local'],
                    'trilha' => $dados['trilha'] ?? null,
                    'inicio' => $inicio,
                    'fim'    => $fimJanela,
                ]);
            }

            return $criados;
        });

        Auditoria::registra($request, 'cronograma.gerou', $edicao->ano.' '.$dados['dia'].' '.$dados['local'].' ('.count($slots).')');

        return response()->json(['data' => SlotResource::collection(collect($slots))->resolve()], 201);
    }

    public function link(Edicao $edicao): JsonResponse
    {
        return $this->resposta($edicao);
    }

    /** Liga o link ou troca por outro: o endereço anterior para de funcionar na hora. */
    public function novoLink(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);

        $edicao->update(['token_cronograma' => Str::random(32)]);

        Auditoria::registra($request, 'cronograma.link-novo', (string) $edicao->ano);

        return $this->resposta($edicao);
    }

    public function desligarLink(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);

        $edicao->update(['token_cronograma' => null]);

        Auditoria::registra($request, 'cronograma.link-desligado', (string) $edicao->ano);

        return $this->resposta($edicao);
    }

    private function resposta(Edicao $edicao): JsonResponse
    {
        $token = $edicao->token_cronograma;

        return response()->json(['data' => ['url' => $token === null ? null : route('cronograma.publico', $token)]]);
    }

    /** Parcial: vincular um palestrante manda só `palestrante_id`. */
    public function update(Request $request, Slot $slot): SlotResource
    {
        $this->garanteEditavel($request, $slot->edicao);

        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'dia'    => ['sometimes', 'date_format:Y-m-d'],
            'inicio' => ['sometimes', 'date_format:H:i'],
            'fim'    => ['sometimes', 'date_format:H:i'],
            'local'  => ['sometimes', 'string', 'max:60'],
            ...$this->regras($slot->edicao),
        ]);

        $final = [
            'dia'            => $dados['dia'] ?? $slot->dia->format('Y-m-d'),
            'local'          => $dados['local'] ?? $slot->local,
            'inicio'         => $dados['inicio'] ?? substr($slot->inicio, 0, 5),
            'fim'            => $dados['fim'] ?? substr($slot->fim, 0, 5),
            'palestrante_id' => array_key_exists('palestrante_id', $dados) ? $dados['palestrante_id'] : $slot->palestrante_id,
        ];

        if ($final['fim'] <= $final['inicio']) {
            throw ValidationException::withMessages(['fim' => 'O fim deve ser depois do início.']);
        }

        $this->garanteSemConflito($slot->edicao, $final, $slot);

        $slot->update($this->exclusivo($dados));

        Auditoria::registra($request, 'cronograma.alterou', '#'.$slot->id);

        return new SlotResource($slot->load('palestrante.pessoa'));
    }

    public function destroy(Request $request, Slot $slot): JsonResponse
    {
        $this->garanteEditavel($request, $slot->edicao);

        $slot->delete();

        Auditoria::registra($request, 'cronograma.apagou', '#'.$slot->id);

        return response()->json(['ok' => true]);
    }

    /** @return array<string, list<mixed>> */
    private function regras(Edicao $edicao): array
    {
        return [
            'trilha'         => ['sometimes', 'nullable', Rule::in(Palestrante::TRILHAS)],
            'palestrante_id' => ['sometimes', 'nullable', 'integer', Rule::exists('palestrantes', 'id')->where('edicao_id', $edicao->id)],
            'ocupante'       => ['sometimes', 'nullable', 'string', 'max:160'],
            'observacao'     => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }

    /**
     * Um slot tem palestrante OU ocupante em texto. Quem chega por último vence
     * e limpa o outro, para o editor poder trocar sem apagar antes.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function exclusivo(array $dados): array
    {
        if (! empty($dados['palestrante_id'])) {
            $dados['ocupante'] = null;
        } elseif (! empty($dados['ocupante'])) {
            $dados['palestrante_id'] = null;
        }

        return $dados;
    }

    /**
     * Mesmo local não tem dois slots ao mesmo tempo, e a mesma pessoa não está
     * em dois lugares ao mesmo tempo.
     *
     * @param  array<string, mixed>  $d  dia, inicio, fim e, se houver, local e palestrante_id
     */
    private function garanteSemConflito(Edicao $edicao, array $d, ?Slot $atual = null): void
    {
        /** @var string $dia */
        $dia = $d['dia'];
        /** @var string $inicio */
        $inicio = $d['inicio'];
        /** @var string $fim */
        $fim = $d['fim'];

        $outros = fn () => $edicao->slots()->sobrepostos($dia, $inicio, $fim)->when($atual, fn ($q) => $q->whereKeyNot($atual?->id));

        $local = $d['local'] ?? $atual?->local;

        if ($local !== null && $outros()->where('local', $local)->exists()) {
            throw ValidationException::withMessages(['inicio' => 'Já existe um slot neste local nesse horário.']);
        }

        if (! empty($d['palestrante_id']) && $outros()->where('palestrante_id', $d['palestrante_id'])->exists()) {
            throw ValidationException::withMessages(['palestrante_id' => 'Esta pessoa já está em outro slot nesse horário.']);
        }
    }

    private function minutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', $hora));

        return $h * 60 + $m;
    }

    private function hora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    private function garanteEditavel(Request $request, Edicao $edicao): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');
    }
}
