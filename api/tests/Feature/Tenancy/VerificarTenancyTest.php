<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function migraComUmUsuario(): void
{
    config(['tenancy.escopo_ativo' => false]);
    DB::table('users')->insert(['name' => 'A', 'email' => 'a@x.com', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    test()->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
}

test('passa depois de migrar', function () {
    migraComUmUsuario();

    $this->artisan('tenancy:verificar')->assertExitCode(0);
});

test('falha com linha sem dono', function () {
    migraComUmUsuario();
    DB::table('users')->insert(['name' => 'B', 'email' => 'b@x.com', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('tenancy:verificar')->expectsOutputToContain('users: 1 linha(s) sem dono')->assertExitCode(1);
});

test('falha com contagem divergente da gravada antes', function () {
    config(['tenancy.escopo_ativo' => false]);
    DB::table('users')->insert(['name' => 'A', 'email' => 'a@x.com', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    $arquivo = tempnam(sys_get_temp_dir(), 'antes');

    $this->artisan('tenancy:verificar', ['--gravar' => $arquivo])->assertExitCode(0);
    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
    $this->artisan('tenancy:verificar', ['--antes' => $arquivo])->assertExitCode(0);

    DB::table('users')->delete();

    $this->artisan('tenancy:verificar', ['--antes' => $arquivo])->expectsOutputToContain('users: tinha 1, agora 0')->assertExitCode(1);
});

test('falha com filho de tenant diferente do da edição', function () {
    migraComUmUsuario();
    $outro  = DB::table('tenants')->insertGetId(['slug' => 'outro', 'nome' => 'Outro', 'created_at' => now(), 'updated_at' => now()]);
    $edicao = DB::table('edicoes')->where('ano', 2026)->value('id');
    DB::table('slots')->insert(['tenant_id' => $outro, 'edicao_id' => $edicao, 'dia' => '2026-10-09', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Sala', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('tenancy:verificar')->expectsOutputToContain('slots: 1 linha(s) com tenant diferente da edição')->assertExitCode(1);
});

test('falha sem os hosts legados', function () {
    migraComUmUsuario();
    DB::table('dominios')->where('host', 'www.osertaotech.com.br')->delete();

    $this->artisan('tenancy:verificar')->expectsOutputToContain('dominios: faltam www.osertaotech.com.br')->assertExitCode(1);
});
