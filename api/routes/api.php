<?php

declare(strict_types=1);

use App\Http\Controllers\App\AcessoController;
use App\Http\Controllers\App\CertificadosController as AppCertificadosController;
use App\Http\Controllers\CertificadoPublicoController;
use App\Http\Controllers\FeedbackPatrocinadorController;
use App\Http\Controllers\Painel\AuditoriasController;
use App\Http\Controllers\Painel\CertificadosController;
use App\Http\Controllers\Painel\CronogramaController;
use App\Http\Controllers\Painel\DespesasController;
use App\Http\Controllers\Painel\EdicoesController;
use App\Http\Controllers\Painel\EmailsController;
use App\Http\Controllers\Painel\FeedbacksController;
use App\Http\Controllers\Painel\IdeiaComentariosController;
use App\Http\Controllers\Painel\IdeiasController;
use App\Http\Controllers\Painel\InscricoesController;
use App\Http\Controllers\Painel\LgpdController;
use App\Http\Controllers\Painel\MetricasController;
use App\Http\Controllers\Painel\PalestrantesController;
use App\Http\Controllers\Painel\ParticipantesController;
use App\Http\Controllers\Painel\PerfilController;
use App\Http\Controllers\Painel\PessoasController;
use App\Http\Controllers\Painel\ReceitasController;
use App\Http\Controllers\Painel\ResumoOrcamentoController;
use App\Http\Controllers\Painel\SessaoController;
use App\Http\Controllers\WaitlistController;
use App\Http\Middleware\AutenticaParticipante;
use Illuminate\Support\Facades\Route;

Route::post('lista-de-espera/{tipo}', [WaitlistController::class, 'store'])
    ->middleware('throttle:10,1');

Route::post('feedback-patrocinador/{edicao:ano}', [FeedbackPatrocinadorController::class, 'store'])
    ->middleware('throttle:10,1');

// O código tem 60 bits: o limite é contra varredura, não contra adivinhação.
Route::get('certificados/{codigo}', [CertificadoPublicoController::class, 'show'])
    ->where('codigo', '[A-Za-z0-9-]{1,30}')
    ->middleware('throttle:30,1');
Route::post('certificados/{codigo}/acesso', [CertificadoPublicoController::class, 'acesso'])
    ->where('codigo', '[A-Za-z0-9-]{1,30}')
    ->middleware('throttle:30,1');

/*
 * App do participante (Flutter). Sessão por token opaco no Bearer, sem cookie e
 * fora do Sanctum: o token daqui não abre o painel, e o cookie do painel não
 * abre isto. O acesso responde igual para e-mail conhecido e desconhecido.
 */
Route::prefix('app')->group(function (): void {
    Route::post('acesso', [AcessoController::class, 'acesso'])->middleware('throttle:app-acesso');
    Route::post('acesso/verificar', [AcessoController::class, 'verificar'])->middleware('throttle:app-verificar');

    Route::middleware(AutenticaParticipante::class)->group(function (): void {
        Route::delete('sessao', [AcessoController::class, 'sair']);
        Route::get('certificados', [AppCertificadosController::class, 'index']);
    });
});

/*
 * Painel (painel.osertaotech.com.br). Sessão por cookie, não token: quem
 * autentica é o navegador do time, e o JavaScript nunca vê credencial. O
 * `statefulApi()` em bootstrap/app.php é o que liga sessão e CSRF nestas rotas.
 */
Route::prefix('painel')->group(function (): void {
    Route::post('login', [SessaoController::class, 'store'])->middleware('throttle:login-painel');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [SessaoController::class, 'destroy']);
        Route::get('me', [SessaoController::class, 'me']);

        Route::put('perfil', [PerfilController::class, 'update']);
        Route::put('perfil/senha', [PerfilController::class, 'senha']);
        Route::post('perfil/foto', [PerfilController::class, 'anexarFoto']);
        Route::delete('perfil/foto', [PerfilController::class, 'removerFoto']);

        Route::get('edicoes', [EdicoesController::class, 'index']);

        Route::middleware('can:painel-inscricoes')->group(function (): void {
            // Antes de `inscricoes/{id}`, que ainda virá: /export casaria com {id}.
            Route::get('inscricoes/export', [InscricoesController::class, 'export']);
            Route::get('inscricoes', [InscricoesController::class, 'index']);

            Route::get('metricas', [MetricasController::class, 'index']);
        });

        Route::get('feedbacks/{edicao:ano}', [FeedbacksController::class, 'index'])->middleware('can:painel-feedbacks');

        Route::middleware('can:painel-receitas')->prefix('orcamento')->group(function (): void {
            Route::get('{edicao:ano}/receitas', [ReceitasController::class, 'index']);
            Route::post('{edicao:ano}/receitas', [ReceitasController::class, 'store']);
            Route::get('{edicao:ano}/lista-de-espera', [ReceitasController::class, 'listaDeEspera']);

            Route::patch('receitas/{receita}', [ReceitasController::class, 'update']);
            Route::delete('receitas/{receita}', [ReceitasController::class, 'destroy']);
            Route::post('receitas/{receita}/anexo', [ReceitasController::class, 'anexar']);
            Route::get('receitas/{receita}/anexo', [ReceitasController::class, 'baixarAnexo']);
            Route::delete('receitas/{receita}/anexo', [ReceitasController::class, 'removerAnexo']);
        });

        Route::middleware('can:painel-orcamento')->prefix('orcamento')->group(function (): void {
            Route::get('{edicao:ano}/resumo', [ResumoOrcamentoController::class, 'show']);

            Route::get('{edicao:ano}/despesas', [DespesasController::class, 'index']);
            Route::post('{edicao:ano}/despesas', [DespesasController::class, 'store']);
            Route::post('{edicao:ano}/despesas/lote', [DespesasController::class, 'lote']);

            Route::patch('despesas/{despesa}', [DespesasController::class, 'update']);
            Route::delete('despesas/{despesa}', [DespesasController::class, 'destroy']);
            Route::post('despesas/{despesa}/anexo', [DespesasController::class, 'anexar']);
            Route::get('despesas/{despesa}/anexo', [DespesasController::class, 'baixarAnexo']);
            Route::delete('despesas/{despesa}/anexo', [DespesasController::class, 'removerAnexo']);
        });

        Route::middleware('can:painel-palestrantes')->group(function (): void {
            // Antes de `palestrantes/{edicao:ano}`, que casaria "responsaveis" como ano.
            Route::get('palestrantes/responsaveis', [PalestrantesController::class, 'responsaveis']);
            Route::get('palestrantes/{edicao:ano}', [PalestrantesController::class, 'index']);
            Route::post('palestrantes/{edicao:ano}', [PalestrantesController::class, 'store']);
            Route::get('palestrantes/{edicao:ano}/lista-de-espera', [PalestrantesController::class, 'listaDeEspera']);
            Route::patch('palestrantes/{palestrante}', [PalestrantesController::class, 'update']);
            Route::delete('palestrantes/{palestrante}', [PalestrantesController::class, 'destroy']);
            Route::post('palestrantes/{palestrante}/foto', [PalestrantesController::class, 'anexarFoto']);
            Route::delete('palestrantes/{palestrante}/foto', [PalestrantesController::class, 'removerFoto']);
        });

        // Backlog do evento: só admin e curadoria.
        Route::middleware('can:painel-palestrantes')->prefix('ideias')->group(function (): void {
            Route::get('detalhe/{ideia}', [IdeiasController::class, 'show']);
            Route::get('{edicao:ano}', [IdeiasController::class, 'index']);
            Route::post('{edicao:ano}', [IdeiasController::class, 'store']);
            Route::patch('{ideia}', [IdeiasController::class, 'update']);
            Route::delete('{ideia}', [IdeiasController::class, 'destroy']);
            Route::post('{ideia}/voto', [IdeiasController::class, 'votar']);

            Route::get('{ideia}/comentarios', [IdeiaComentariosController::class, 'index']);
            Route::post('{ideia}/comentarios', [IdeiaComentariosController::class, 'store']);
            Route::patch('comentarios/{comentario}', [IdeiaComentariosController::class, 'update']);
            Route::delete('comentarios/{comentario}', [IdeiaComentariosController::class, 'destroy']);
        });

        Route::middleware('can:painel-palestrantes')->prefix('cronograma')->group(function (): void {
            Route::get('{edicao:ano}', [CronogramaController::class, 'index']);
            Route::post('{edicao:ano}', [CronogramaController::class, 'store']);
            Route::post('{edicao:ano}/gerar', [CronogramaController::class, 'gerar']);
            Route::get('{edicao:ano}/link', [CronogramaController::class, 'link']);
            Route::post('{edicao:ano}/link', [CronogramaController::class, 'novoLink']);
            Route::delete('{edicao:ano}/link', [CronogramaController::class, 'desligarLink']);
            Route::patch('slots/{slot}', [CronogramaController::class, 'update']);
            Route::delete('slots/{slot}', [CronogramaController::class, 'destroy']);
        });

        Route::middleware('can:painel-pessoas')->group(function (): void {
            Route::get('pessoas', [PessoasController::class, 'index']);
            Route::get('pessoas/{pessoa}', [PessoasController::class, 'show']);
            Route::patch('pessoas/{pessoa}', [PessoasController::class, 'update']);
            Route::post('pessoas/{pessoa}/foto', [PessoasController::class, 'anexarFoto']);
            Route::delete('pessoas/{pessoa}/foto', [PessoasController::class, 'removerFoto']);
        });

        Route::middleware('can:painel-admin')->group(function (): void {
            Route::get('emails', [EmailsController::class, 'index']);

            Route::get('lgpd', [LgpdController::class, 'show']);
            Route::delete('lgpd', [LgpdController::class, 'destroy']);

            Route::get('auditorias', [AuditoriasController::class, 'index']);

            Route::get('participantes/{edicao:ano}', [ParticipantesController::class, 'index']);

            Route::get('certificados/{edicao:ano}', [CertificadosController::class, 'index']);
            Route::post('certificados/{edicao:ano}', [CertificadosController::class, 'store']);
            Route::post('certificados/{edicao:ano}/preparar', [CertificadosController::class, 'preparar']);
            Route::get('certificados/{edicao:ano}/previa', [CertificadosController::class, 'previa']);
            Route::post('certificados/{edicao:ano}/emitir', [CertificadosController::class, 'emitir']);
            Route::post('certificados/{edicao:ano}/emitir/{certificado}', [CertificadosController::class, 'emitirUm'])->scopeBindings();
            Route::post('certificados/{edicao:ano}/avisar', [CertificadosController::class, 'avisar']);
            Route::post('certificados/{edicao:ano}/reenviar', [CertificadosController::class, 'reenviar']);
            Route::post('certificados/{certificado}/revogar', [CertificadosController::class, 'revogar']);
            Route::patch('certificados/{certificado}', [CertificadosController::class, 'update']);
            Route::delete('certificados/{certificado}', [CertificadosController::class, 'destroy']);
        });
    });
});
