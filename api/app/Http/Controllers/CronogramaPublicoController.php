<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Slot;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Cronograma para parceiros, em HTML. Sem login: quem tem o link vê, e a
 * organização liga, troca ou desliga o link no painel. Só sai o que o parceiro
 * precisa para se organizar: horário, local, trilha, quem ocupa e o título.
 * Nunca e-mail, cachê, etapa do funil nem observação interna. Palestrante que
 * ainda não confirmou aparece como "A confirmar", sem nome.
 */
class CronogramaPublicoController extends Controller
{
    private const TRILHAS = ['principal' => 'Principal', 'robotica' => 'Robótica', 'negocios' => 'Negócios', 'senior' => 'Sênior+'];

    public function show(string $token): Response
    {
        $edicao = Edicao::query()->where('token_cronograma', $token)->firstOr(fn () => abort(404));

        $slots = $edicao->slots()->with('palestrante.pessoa')->orderBy('dia')->orderBy('inicio')->orderBy('local')->get();

        $dias = $slots->groupBy(fn (Slot $slot): string => $slot->dia->format('Y-m-d'))->map(
            fn ($doDia) => $doDia->groupBy('local')->map(fn ($doLocal) => $doLocal->map($this->linha(...))->all())->sortKeys()->all(),
        )->all();

        return response()
            ->view('cronograma', [
                'ano'          => $edicao->ano,
                'dias'         => $dias,
                'atualizadoEm' => Carbon::parse($slots->isEmpty() ? now() : $slots->sortByDesc('updated_at')->firstOrFail()->updated_at)->timezone(Edicao::FUSO)->format('d/m/Y H:i'),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-cache, private');
    }

    /** @return array{hora: string, trilha: string|null, titulo: string|null, detalhe: string|null, estado: string} */
    private function linha(Slot $slot): array
    {
        $base = [
            'hora'   => substr($slot->inicio, 0, 5).'–'.substr($slot->fim, 0, 5),
            'trilha' => self::TRILHAS[$slot->trilha ?? ''] ?? null,
        ];

        if ($slot->palestrante !== null) {
            $palestrante = $slot->palestrante;

            if (! in_array($palestrante->status, Palestrante::CONFIRMADAS, true)) {
                return [...$base, 'titulo' => 'A confirmar', 'detalhe' => null, 'estado' => 'incerto'];
            }

            $perfil = $palestrante->pessoa ?? $palestrante;

            return [...$base, 'titulo' => $perfil->nome, 'detalhe' => $palestrante->titulo_proposta ?: $perfil->empresa, 'estado' => 'ocupado'];
        }

        if ($slot->ocupante !== null && $slot->ocupante !== '') {
            return [...$base, 'titulo' => $slot->ocupante, 'detalhe' => null, 'estado' => 'ocupado'];
        }

        return [...$base, 'titulo' => null, 'detalhe' => null, 'estado' => 'livre'];
    }
}
