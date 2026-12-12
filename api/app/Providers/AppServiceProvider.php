<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Tenancy\ContextoDeFila;
use App\Tenancy\TenantAtual;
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
        $this->app->singleton(TenantAtual::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ContextoDeFila::registrar();

        // Admin passa por tudo, inclusive permissão que ainda vai nascer.
        // `plataforma` fica de fora: administrador de tenant não administra a plataforma.
        Gate::before(fn (User $usuario, string $habilidade): ?bool => $habilidade !== 'plataforma' && $usuario->ehAdmin() ? true : null);

        // Só o superadmin, e só no host da plataforma (sem tenant no contexto).
        Gate::define('plataforma', fn (User $usuario): bool => $usuario->superadmin && app(TenantAtual::class)->obter() === null);

        // Perfis, usuários e permissões: só o perfil admin, e não é delegável.
        Gate::define('painel-admin', fn (User $usuario): bool => $usuario->ehAdmin());

        // Uma habilidade por permissão do config/permissoes.php (`can:modulo.acao`).
        // Resolvem em memória: o User carrega as permissões em uma query só.
        foreach (array_keys(config()->array('permissoes.permissoes')) as $chave) {
            Gate::define((string) $chave, fn (User $usuario): bool => $usuario->temPermissao((string) $chave));
        }

        RateLimiter::for('smtp', fn () => Limit::perDay(config()->integer('mail.limite_diario')));

        // Login do painel: a chave é e-mail + IP. Só IP juntaria todo mundo
        // atrás de um NAT; só e-mail deixaria qualquer um trancar a conta
        // alheia tentando senha errada cinco vezes.
        RateLimiter::for('login-painel', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower($request->string('email')->toString()).'|'.$request->ip(),
        ));

        // Recuperação de senha e aceite de convite: por tenant e IP, contra varredura de token e spam de e-mail.
        RateLimiter::for('senha', fn (Request $request) => Limit::perMinute(5)->by(self::tenantDaChave().$request->ip()));

        // Pedir código: 5 por hora por e-mail e 20 por hora por IP. Só IP juntaria
        // todo mundo atrás de um NAT; só e-mail deixaria qualquer um esgotar a
        // cota da pessoa. O código em si já tem 5 tentativas.
        RateLimiter::for('app-acesso', fn (Request $request) => [
            Limit::perHour(5)->by(self::tenantDaChave().'email|'.Str::lower($request->string('email')->toString())),
            Limit::perHour(20)->by(self::tenantDaChave().'ip|'.$request->ip()),
        ]);

        // Verificar: contra varredura de código, por e-mail + IP e por IP.
        RateLimiter::for('app-verificar', fn (Request $request) => [
            Limit::perMinute(10)->by(self::tenantDaChave().'email|'.Str::lower($request->string('email')->toString()).'|'.$request->ip()),
            Limit::perMinute(30)->by(self::tenantDaChave().'ip|'.$request->ip()),
        ]);
    }

    /** Os limites do app são por tenant: o mesmo e-mail ou IP em dois produtores não divide cota. */
    private static function tenantDaChave(): string
    {
        return 't'.(app(TenantAtual::class)->obter()->id ?? 0).'|';
    }
}
