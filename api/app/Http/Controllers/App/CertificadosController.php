<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticaParticipante;
use App\Models\Certificado;
use App\Models\SessaoParticipante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Os certificados emitidos do e-mail da sessão, de todas as edições. */
class CertificadosController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var SessaoParticipante $sessao */
        $sessao = $request->attributes->get(AutenticaParticipante::ATRIBUTO);

        $certificados = Certificado::query()
            ->with('edicao')
            ->where('email', $sessao->email)
            ->whereNotNull('emitido_em')
            ->whereNull('revogado_em')
            ->whereNull('anonimizado_em')
            ->orderByDesc('emitido_em')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $certificados->map(function (Certificado $certificado): array {
            $ano = $certificado->edicao->ano;
            /** @var array{edicao: string, data: string} $edicao */
            $edicao = config('certificados.edicoes.'.$ano);

            return [
                'codigo'        => $certificado->codigo,
                'tipo'          => $certificado->tipo,
                'titulo'        => $certificado->titulo,
                'carga_horaria' => $certificado->carga_horaria,
                'edicao'        => ['ano' => $ano, 'numero' => $edicao['edicao'], 'data' => $edicao['data']],
                'emitido_em'    => $certificado->emitido_em?->toIso8601String(),
                'pdf_url'       => $certificado->pdfUrl(),
                'url_validacao' => $certificado->urlDeValidacao(),
            ];
        })->values()]);
    }
}
