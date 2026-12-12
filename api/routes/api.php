<?php

declare(strict_types=1);

use App\Http\Controllers\App\AcessoController;
use App\Http\Controllers\App\CertificadosController as AppCertificadosController;
use App\Http\Controllers\CertificadoPublicoController;
use App\Http\Controllers\CronogramaPublicoController;
use App\Http\Controllers\FeedbackPatrocinadorController;
use App\Http\Controllers\Painel\AuditoriasController;
use App\Http\Controllers\Painel\CertificadosController;
use App\Http\Controllers\Painel\ConvitesController;
use App\Http\Controllers\Painel\CronogramaController;
use App\Http\Controllers\Painel\DashboardAdminController;
use App\Http\Controllers\Painel\DashboardComercialController;
use App\Http\Controllers\Painel\DashboardCuradoriaController;
use App\Http\Controllers\Painel\DashboardFinanceiroController;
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
use App\Http\Controllers\Painel\PerfisController;
use App\Http\Controllers\Painel\PermissoesController;
use App\Http\Controllers\Painel\PessoasController;
use App\Http\Controllers\Painel\ReceitasController;
use App\Http\Controllers\Painel\ResumoOrcamentoController;
use App\Http\Controllers\Painel\SenhaController;
use App\Http\Controllers\Painel\SessaoController;
use App\Http\Controllers\Painel\UsuariosController;
use App\Http\Controllers\Plataforma\TenantsController;
use App\Http\Controllers\Publico\TenantPorHostController;
use App\Http\Controllers\WaitlistController;
use App\Http\Middleware\AutenticaParticipante;
use App\Tenancy\TenantDoUsuario;
use Illuminate\Support\Facades\Route;

Route::get('tenant-por-host', [TenantPorHostController::class, 'show'])->middleware('throttle:60,1');

Route::post('lista-de-espera/{tipo}', [WaitlistController::class, 'store'])
    ->middleware('throttle:10,1');

Route::post('feedback-patrocinador/{edicao:ano}', [FeedbackPatrocinadorController::class, 'store'])
    ->middleware('throttle:10,1');

/*
 * Público embutível (site do produtor): o tenant vem do prefixo `/api/p/{tenant}`.
 * As rotas sem prefixo valem para o host registrado (tenant 1 em api.osertaotech.com.br).
 */
Route::prefix('p/{tenant}')->group(function (): void {
    Route::post('lista-de-espera/{tipo}', [WaitlistController::class, 'store'])->middleware('throttle:10,1');
    Route::post('feedback-patrocinador/{edicao:ano}', [FeedbackPatrocinadorController::class, 'store'])->middleware('throttle:10,1');
    Route::get('cronograma/{token}', [CronogramaPublicoController::class, 'show'])->middleware('throttle:60,1');
});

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

    // Públicas: quem não tem sessão (ainda). Limite por tenant e IP.
    Route::middleware('throttle:senha')->group(function (): void {
        Route::post('esqueci-senha', [SenhaController::class, 'esqueci']);
        Route::post('redefinir-senha', [SenhaController::class, 'redefinir']);
        Route::post('convites/{token}/aceitar', [ConvitesController::class, 'aceitar'])->where('token', '[A-Za-z0-9]+');
    });

    Route::middleware(['auth:sanctum', TenantDoUsuario::class])->group(function (): void {
        Route::post('logout', [SessaoController::class, 'destroy']);
        Route::get('me', [SessaoController::class, 'me']);

        Route::put('perfil', [PerfilController::class, 'update']);
        Route::put('perfil/senha', [PerfilController::class, 'senha']);
        Route::post('perfil/foto', [PerfilController::class, 'anexarFoto']);
        Route::delete('perfil/foto', [PerfilController::class, 'removerFoto']);

        Route::get('edicoes', [EdicoesController::class, 'index']);
        Route::put('edicoes/{edicao:ano}/metas', [EdicoesController::class, 'metas']);

        Route::get('dashboard/admin/{edicao:ano}', [DashboardAdminController::class, 'show'])->middleware('can:painel-admin');
        Route::get('dashboard/comercial/{edicao:ano}', [DashboardComercialController::class, 'show'])->middleware('can:receitas.ver');
        Route::get('dashboard/financeiro/{edicao:ano}', [DashboardFinanceiroController::class, 'show'])->middleware('can:orcamento.ver');
        Route::get('dashboard/curadoria/{edicao:ano}', [DashboardCuradoriaController::class, 'show'])->middleware('can:palestrantes.ver');

        Route::middleware('can:inscricoes.ver')->group(function (): void {
            // Antes de `inscricoes/{id}`, que ainda virá: /export casaria com {id}.
            Route::get('inscricoes/export', [InscricoesController::class, 'export']);
            Route::get('inscricoes', [InscricoesController::class, 'index']);
        });

        Route::get('metricas', [MetricasController::class, 'index'])->middleware('can:metricas.ver');

        Route::get('feedbacks/{edicao:ano}', [FeedbacksController::class, 'index'])->middleware('can:feedbacks.ver');

        Route::prefix('orcamento')->group(function (): void {
            Route::middleware('can:receitas.ver')->group(function (): void {
                Route::get('{edicao:ano}/receitas', [ReceitasController::class, 'index']);
                Route::get('{edicao:ano}/lista-de-espera', [ReceitasController::class, 'listaDeEspera']);
                Route::get('receitas/{receita}/anexo', [ReceitasController::class, 'baixarAnexo']);
            });

            Route::middleware('can:receitas.gerir')->group(function (): void {
                Route::post('{edicao:ano}/receitas', [ReceitasController::class, 'store']);
                Route::patch('receitas/{receita}', [ReceitasController::class, 'update']);
                Route::delete('receitas/{receita}', [ReceitasController::class, 'destroy']);
                Route::post('receitas/{receita}/anexo', [ReceitasController::class, 'anexar']);
                Route::delete('receitas/{receita}/anexo', [ReceitasController::class, 'removerAnexo']);
            });

            Route::get('{edicao:ano}/resumo', [ResumoOrcamentoController::class, 'show'])->middleware('can:orcamento.ver');

            Route::middleware('can:despesas.ver')->group(function (): void {
                Route::get('{edicao:ano}/despesas', [DespesasController::class, 'index']);
                Route::get('despesas/{despesa}/anexo', [DespesasController::class, 'baixarAnexo']);
            });

            Route::middleware('can:despesas.gerir')->group(function (): void {
                Route::post('{edicao:ano}/despesas', [DespesasController::class, 'store']);
                Route::post('{edicao:ano}/despesas/lote', [DespesasController::class, 'lote']);
                Route::patch('despesas/{despesa}', [DespesasController::class, 'update']);
                Route::delete('despesas/{despesa}', [DespesasController::class, 'destroy']);
                Route::post('despesas/{despesa}/anexo', [DespesasController::class, 'anexar']);
                Route::delete('despesas/{despesa}/anexo', [DespesasController::class, 'removerAnexo']);
            });
        });

        Route::middleware('can:palestrantes.ver')->group(function (): void {
            // Antes de `palestrantes/{edicao:ano}`, que casaria "responsaveis" como ano.
            Route::get('palestrantes/responsaveis', [PalestrantesController::class, 'responsaveis']);
            Route::get('palestrantes/{edicao:ano}', [PalestrantesController::class, 'index']);
            Route::get('palestrantes/{edicao:ano}/lista-de-espera', [PalestrantesController::class, 'listaDeEspera']);
        });

        Route::middleware('can:palestrantes.gerir')->group(function (): void {
            Route::post('palestrantes/{edicao:ano}', [PalestrantesController::class, 'store']);
            Route::patch('palestrantes/{palestrante}', [PalestrantesController::class, 'update']);
            Route::delete('palestrantes/{palestrante}', [PalestrantesController::class, 'destroy']);
            Route::post('palestrantes/{palestrante}/foto', [PalestrantesController::class, 'anexarFoto']);
            Route::delete('palestrantes/{palestrante}/foto', [PalestrantesController::class, 'removerFoto']);
        });

        Route::prefix('ideias')->group(function (): void {
            Route::middleware('can:ideias.ver')->group(function (): void {
                Route::get('detalhe/{ideia}', [IdeiasController::class, 'show']);
                Route::get('{edicao:ano}', [IdeiasController::class, 'index']);
                Route::get('{ideia}/comentarios', [IdeiaComentariosController::class, 'index']);
            });

            Route::middleware('can:ideias.gerir')->group(function (): void {
                Route::post('{edicao:ano}', [IdeiasController::class, 'store']);
                Route::patch('{ideia}', [IdeiasController::class, 'update']);
                Route::delete('{ideia}', [IdeiasController::class, 'destroy']);
                Route::post('{ideia}/voto', [IdeiasController::class, 'votar']);

                Route::post('{ideia}/comentarios', [IdeiaComentariosController::class, 'store']);
                Route::patch('comentarios/{comentario}', [IdeiaComentariosController::class, 'update']);
                Route::delete('comentarios/{comentario}', [IdeiaComentariosController::class, 'destroy']);
            });
        });

        Route::prefix('cronograma')->group(function (): void {
            Route::middleware('can:cronograma.ver')->group(function (): void {
                Route::get('{edicao:ano}', [CronogramaController::class, 'index']);
                Route::get('{edicao:ano}/link', [CronogramaController::class, 'link']);
            });

            Route::middleware('can:cronograma.gerir')->group(function (): void {
                Route::post('{edicao:ano}', [CronogramaController::class, 'store']);
                Route::post('{edicao:ano}/gerar', [CronogramaController::class, 'gerar']);
                Route::post('{edicao:ano}/link', [CronogramaController::class, 'novoLink']);
                Route::delete('{edicao:ano}/link', [CronogramaController::class, 'desligarLink']);
                Route::patch('slots/{slot}', [CronogramaController::class, 'update']);
                Route::delete('slots/{slot}', [CronogramaController::class, 'destroy']);
            });
        });

        Route::middleware('can:pessoas.ver')->group(function (): void {
            Route::get('pessoas', [PessoasController::class, 'index']);
            Route::get('pessoas/{pessoa}', [PessoasController::class, 'show']);
        });

        Route::middleware('can:pessoas.gerir')->group(function (): void {
            Route::patch('pessoas/{pessoa}', [PessoasController::class, 'update']);
            Route::post('pessoas/{pessoa}/foto', [PessoasController::class, 'anexarFoto']);
            Route::delete('pessoas/{pessoa}/foto', [PessoasController::class, 'removerFoto']);
        });

        Route::get('emails', [EmailsController::class, 'index'])->middleware('can:emails.ver');

        Route::get('lgpd', [LgpdController::class, 'show'])->middleware('can:lgpd.ver');
        Route::delete('lgpd', [LgpdController::class, 'destroy'])->middleware('can:lgpd.gerir');
        Route::get('auditorias', [AuditoriasController::class, 'index'])->middleware('can:lgpd.ver');

        Route::get('participantes/{edicao:ano}', [ParticipantesController::class, 'index'])->middleware('can:participantes.ver');

        Route::get('certificados/{edicao:ano}', [CertificadosController::class, 'index'])->middleware('can:certificados.ver');

        Route::middleware('can:certificados.gerir')->group(function (): void {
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

        // Perfis, permissões e usuários: só o perfil admin, sem permissão delegável.
        Route::middleware('can:painel-admin')->group(function (): void {
            Route::get('permissoes', [PermissoesController::class, 'index']);

            Route::get('perfis', [PerfisController::class, 'index']);
            Route::post('perfis', [PerfisController::class, 'store']);
            Route::put('perfis/{perfil}', [PerfisController::class, 'update']);
            Route::delete('perfis/{perfil}', [PerfisController::class, 'destroy']);

            Route::get('usuarios', [UsuariosController::class, 'index']);
            Route::post('usuarios', [UsuariosController::class, 'store']);
            Route::put('usuarios/{usuario}', [UsuariosController::class, 'update']);
            Route::delete('usuarios/{usuario}', [UsuariosController::class, 'destroy']);
        });
    });
});

/*
 * Plataforma (superadmin, só no host da plataforma): cria e acompanha produtores.
 * O Gate `plataforma` nega administrador de tenant, mesmo com sessão válida.
 */
Route::prefix('plataforma')->middleware(['auth:sanctum', TenantDoUsuario::class, 'can:plataforma'])->group(function (): void {
    Route::get('tenants', [TenantsController::class, 'index']);
    Route::post('tenants', [TenantsController::class, 'store']);
    Route::patch('tenants/{tenant}', [TenantsController::class, 'update']);
});
