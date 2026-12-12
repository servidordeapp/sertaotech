<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Perfil;
use App\Models\User;
use App\Tenancy\ExigeTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password as perguntaSenha;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Cria ou atualiza quem entra no painel. É também o jeito de criar o primeiro
 * admin: depois dele, os demais usuários saem da tela de usuários.
 */
class PainelUsuario extends Command
{
    use ExigeTenant;

    protected $signature = 'painel:usuario
                            {--tenant= : Slug do produtor}
                            {--superadmin : Conta da plataforma, sem tenant e sem perfil}
                            {--email= : E-mail de quem entra}
                            {--nome= : Nome exibido}
                            {--perfil= : Nome de um perfil existente (admin, comercial…)}';

    protected $description = 'Cria (ou atualiza) um usuário do painel';

    public function handle(): int
    {
        if ($this->option('superadmin')) {
            return $this->criaSuperadmin();
        }

        if (! $this->entraNoTenant()) {
            return self::FAILURE;
        }

        /** @var list<string> $perfis */
        $perfis = Perfil::query()->orderBy('id')->pluck('nome')->all();

        $email  = $this->option('email') ?? text('E-mail', required: true);
        $nome   = $this->option('nome') ?? text('Nome', required: true);
        $perfil = $this->option('perfil') ?? select('Perfil', $perfis);
        $senha  = perguntaSenha('Senha', required: true);

        $dados = ['email' => $email, 'name' => $nome, 'perfil' => $perfil, 'password' => $senha];

        $validacao = Validator::make($dados, [
            'email'    => ['required', 'email'],
            'name'     => ['required', 'string', 'max:120'],
            'perfil'   => ['required', Rule::in($perfis)],
            'password' => ['required', Password::min(12)],
        ]);

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        // updateOrCreate: rodar de novo com o mesmo e-mail troca a senha ou o
        // perfil, em vez de estourar no índice único. O perfil informado passa a
        // ser o único do usuário.
        $usuario = User::updateOrCreate(['email' => $email], [
            'name'     => $nome,
            'password' => $senha,
        ]);
        $usuario->sincronizaPerfis([Perfil::query()->where('nome', $perfil)->firstOrFail()->id]);

        $this->info(sprintf(
            '%s %s (%s) como %s.',
            $usuario->wasRecentlyCreated ? 'Criado' : 'Atualizado',
            $nome,
            $email,
            $perfil,
        ));

        return self::SUCCESS;
    }

    /** O primeiro superadmin nasce aqui; ele cria os produtores pela API da plataforma. */
    private function criaSuperadmin(): int
    {
        $email = $this->option('email') ?? text('E-mail', required: true);
        $nome  = $this->option('nome') ?? text('Nome', required: true);
        $senha = perguntaSenha('Senha', required: true);

        $validacao = Validator::make(['email' => $email, 'name' => $nome, 'password' => $senha], [
            'email'    => ['required', 'email'],
            'name'     => ['required', 'string', 'max:120'],
            'password' => ['required', Password::min(12)],
        ]);

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        // Sem tenant no contexto, o escopo de `User` só enxerga contas da plataforma: o e-mail é único entre elas.
        $usuario = User::query()->firstOrNew(['email' => $email]);
        $usuario->forceFill(['name' => $nome, 'password' => $senha, 'superadmin' => true, 'tenant_id' => null])->save();

        $this->info(sprintf('%s superadmin %s (%s).', $usuario->wasRecentlyCreated ? 'Criado' : 'Atualizado', $nome, $email));

        return self::SUCCESS;
    }
}
