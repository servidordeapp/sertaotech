<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // E-mail, LGPD e auditoria são do evento inteiro, não do recorte de um
        // tipo de inscrição: só admin.
        Gate::define('painel-admin', fn (User $usuario): bool => $usuario->ehAdmin());

        // Financeiro mexe em valor e não vê dado pessoal de inscrito.
        Gate::define('painel-inscricoes', fn (User $usuario): bool => $usuario->tiposVisiveis() !== []);

        // Saldo, margem e despesa ficam com quem cuida do dinheiro.
        Gate::define('painel-orcamento', fn (User $usuario): bool => in_array($usuario->papel, ['admin', 'financeiro'], true));

        // O comercial toca o funil: o valor da cota já é público no kit de patrocínio.
        Gate::define('painel-receitas', fn (User $usuario): bool => in_array($usuario->papel, ['admin', 'financeiro', 'comercial'], true));

        // Feedback fica com quem cuida do patrocinador. Depoimento pode trazer nome e cargo.
        Gate::define('painel-feedbacks', fn (User $usuario): bool => in_array('patrocinador', $usuario->tiposVisiveis(), true));

        // Cachê e contato de palestrante ficam com a curadoria; o comercial não vê.
        Gate::define('painel-palestrantes', fn (User $usuario): bool => in_array($usuario->papel, ['admin', 'curadoria'], true));

        // Ficha e busca de pessoa: quem vê algum tipo de inscrição. O que cada papel
        // enxerga dentro da ficha é filtrado por `tiposVisiveis()`. Financeiro fica de fora.
        Gate::define('painel-pessoas', fn (User $usuario): bool => $usuario->tiposVisiveis() !== []);

        RateLimiter::for('smtp', fn () => Limit::perDay(config()->integer('mail.limite_diario')));

        // O aviso de certificado é um disparo grande de uma vez: fica com o teto
        // menos 30 por dia, e as confirmações da lista de espera não esperam dias.
        RateLimiter::for('certificados', fn () => Limit::perDay(max(1, config()->integer('mail.limite_diario') - 30)));

        // Login do painel: a chave é e-mail + IP. Só IP juntaria todo mundo
        // atrás de um NAT; só e-mail deixaria qualquer um trancar a conta
        // alheia tentando senha errada cinco vezes.
        RateLimiter::for('login-painel', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower($request->string('email')->toString()).'|'.$request->ip(),
        ));

        // Pedir código: 5 por hora por e-mail e 20 por hora por IP. Só IP juntaria
        // todo mundo atrás de um NAT; só e-mail deixaria qualquer um esgotar a
        // cota da pessoa. O código em si já tem 5 tentativas.
        RateLimiter::for('app-acesso', fn (Request $request) => [
            Limit::perHour(5)->by('email|'.Str::lower($request->string('email')->toString())),
            Limit::perHour(20)->by('ip|'.$request->ip()),
        ]);

        // Verificar: contra varredura de código, por e-mail + IP e por IP.
        RateLimiter::for('app-verificar', fn (Request $request) => [
            Limit::perMinute(10)->by('email|'.Str::lower($request->string('email')->toString()).'|'.$request->ip()),
            Limit::perMinute(30)->by('ip|'.$request->ip()),
        ]);
    }
}
