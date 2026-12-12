<?php

declare(strict_types=1);

use App\Mail\RedefinirSenha;
use App\Models\Dominio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['tenancy.host_plataforma' => 'plataforma.test']);
    criaHostDaPlataforma();
    Mail::fake();
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
    $this->ana           = comTenant($this->a, fn () => User::factory()->create(['email' => 'ana@ex.com']));
    comTenant($this->b, fn () => User::factory()->create(['email' => 'ana@ex.com']));
    $this->root = criaSuperadmin();
    // O painel da plataforma é um SPA: a Origin registrada é o que liga a sessão.
    Dominio::query()->create(['tenant_id' => null, 'host' => 'painel.plataforma.test', 'tipo' => 'painel', 'principal' => true]);

    $this->pede     = fn (string $host, string $email) => $this->postJson("http://{$host}/api/painel/esqueci-senha", ['email' => $email]);
    $this->redefine = fn (string $host, string $token, array $corpo = []) => $this->postJson("http://{$host}/api/painel/redefinir-senha", [
        'token' => $token, 'senha' => 'senha-nova-comprida', 'senha_confirmation' => 'senha-nova-comprida', ...$corpo,
    ]);
    // Pede a recuperação e devolve o texto do e-mail enfileirado.
    $this->emailPara = function (string $host, string $email) {
        ($this->pede)($host, $email)->assertStatus(202);
        $mail = null;
        Mail::assertQueued(RedefinirSenha::class, function (RedefinirSenha $m) use (&$mail, $email): bool {
            $mail = $m;

            return $m->hasTo($email);
        });

        return $mail->render();
    };
    $this->tokenDe = function (string $html): string {
        preg_match('#redefinir-senha\?token=([A-Za-z0-9]+)#', $html, $m);

        return $m[1];
    };
});

test('a resposta é idêntica para e-mail com e sem conta', function () {
    $com = ($this->pede)('api.a.test', 'ana@ex.com');
    $sem = ($this->pede)('api.a.test', 'ninguem@ex.com');

    expect($com->status())->toBe(202)->and($sem->status())->toBe(202)->and($com->json())->toBe($sem->json());
    Mail::assertQueuedCount(1);
});

test('o e-mail leva a marca e o link no endereço do tenant', function () {
    $html = ($this->emailPara)('api.a.test', 'ana@ex.com');

    expect($html)->toContain($this->a->nome)->toContain('://painel.a.test/redefinir-senha?token=');
});

test('redefinir troca a senha, o token é de uso único e só o e-mail do tenant recebe', function () {
    $token = ($this->tokenDe)(($this->emailPara)('api.a.test', 'ana@ex.com'));

    ($this->redefine)('api.a.test', $token)->assertOk();
    ($this->redefine)('api.a.test', $token)->assertStatus(410);

    $this->withHeader('Origin', 'http://painel.a.test')->postJson('http://api.a.test/api/painel/login', ['email' => 'ana@ex.com', 'password' => 'senha-nova-comprida'])->assertOk();
    $this->withHeader('Origin', 'http://painel.b.test')->postJson('http://api.b.test/api/painel/login', ['email' => 'ana@ex.com', 'password' => 'senha-nova-comprida'])->assertUnprocessable();
});

test('o token expira em 60 minutos', function () {
    $token = ($this->tokenDe)(($this->emailPara)('api.a.test', 'ana@ex.com'));

    $this->travel(59)->minutes();
    ($this->redefine)('api.a.test', 'errado')->assertStatus(410);
    $this->travel(2)->minutes();
    ($this->redefine)('api.a.test', $token)->assertStatus(410);
});

test('redefinir encerra as sessões da conta', function () {
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->ana->id, 'payload' => 'x', 'last_activity' => time()]);
    DB::table('sessions')->insert(['id' => 'def', 'user_id' => $this->root->id, 'payload' => 'x', 'last_activity' => time()]);
    $token = ($this->tokenDe)(($this->emailPara)('api.a.test', 'ana@ex.com'));

    ($this->redefine)('api.a.test', $token)->assertOk();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['def']);
});

test('o token do tenant A não vale no B', function () {
    $token = ($this->tokenDe)(($this->emailPara)('api.a.test', 'ana@ex.com'));

    ($this->redefine)('api.b.test', $token)->assertStatus(410);
    $this->withHeader('Origin', 'http://painel.a.test')->postJson('http://api.a.test/api/painel/login', ['email' => 'ana@ex.com', 'password' => 'password'])->assertOk();
});

test('senha fraca ou sem confirmação não gasta o token', function () {
    $token = ($this->tokenDe)(($this->emailPara)('api.a.test', 'ana@ex.com'));

    ($this->redefine)('api.a.test', $token, ['senha' => 'curta', 'senha_confirmation' => 'curta'])->assertUnprocessable();
    ($this->redefine)('api.a.test', $token)->assertOk();
});

test('há limite de tentativas por tenant e IP', function () {
    foreach (range(1, 5) as $i) {
        ($this->pede)('api.a.test', "x{$i}@ex.com")->assertStatus(202);
    }

    ($this->pede)('api.a.test', 'x6@ex.com')->assertStatus(429);
    ($this->pede)('api.b.test', 'x6@ex.com')->assertStatus(202);
});

test('superadmin só recupera a senha no host da plataforma', function () {
    ($this->pede)('api.a.test', 'root@plataforma.test')->assertStatus(202);
    ($this->pede)('plataforma.test', 'ana@ex.com')->assertStatus(202);
    Mail::assertNothingQueued();

    $html = ($this->emailPara)('plataforma.test', 'root@plataforma.test');
    expect($html)->toContain('://plataforma.test/redefinir-senha?token=');
    $token = ($this->tokenDe)($html);

    ($this->redefine)('api.a.test', $token)->assertStatus(410);
    ($this->redefine)('plataforma.test', $token)->assertOk();
    $this->withHeader('Origin', 'http://painel.plataforma.test')->postJson('http://plataforma.test/api/painel/login', ['email' => 'root@plataforma.test', 'password' => 'senha-nova-comprida'])->assertOk();
});
