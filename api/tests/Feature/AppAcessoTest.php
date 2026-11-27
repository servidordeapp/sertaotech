<?php

declare(strict_types=1);

use App\Jobs\EnviaCodigoDeAcesso;
use App\Mail\CodigoDeAcesso as CodigoMail;
use App\Models\Certificado;
use App\Models\CodigoDeAcesso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('pedir o código responde 202 igual para e-mail conhecido e desconhecido', function () {
    Queue::fake();
    Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);

    $conhecido    = $this->postJson('/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);
    $desconhecido = $this->postJson('/api/app/acesso', ['email' => 'ninguem@ex.com'])->assertStatus(202);

    expect($conhecido->getContent())->toBe($desconhecido->getContent())->toBe('')
        ->and($conhecido->headers->get('Content-Type'))->toBe($desconhecido->headers->get('Content-Type'));
    Queue::assertPushed(EnviaCodigoDeAcesso::class, 2);
});

test('o job só envia para e-mail com certificado emitido e não anonimizado', function (callable $cenario, bool $envia) {
    Mail::fake();
    $cenario();

    (new EnviaCodigoDeAcesso('ana@ex.com'))->handle();

    $envia ? Mail::assertSent(CodigoMail::class) : Mail::assertNothingSent();
    expect(CodigoDeAcesso::query()->count())->toBe($envia ? 1 : 0);
})->with([
    'emitido'     => [fn () => Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']), true],
    'rascunho'    => [fn () => Certificado::factory()->create(['email' => 'ana@ex.com']), false],
    'anonimizado' => [function () {
        $c = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
        Certificado::query()->whereKey($c->id)->update(['anonimizado_em' => now()]);
    }, false],
    'ninguém' => [fn () => null, false],
]);

test('o e-mail é normalizado e um novo pedido apaga os códigos abertos', function () {
    Queue::fake();
    $this->postJson('/api/app/acesso', ['email' => '  ANA@Ex.com '])->assertStatus(202);
    Queue::assertPushed(EnviaCodigoDeAcesso::class, fn (EnviaCodigoDeAcesso $job): bool => $job->email === 'ana@ex.com');

    CodigoDeAcesso::emite('ana@ex.com');
    CodigoDeAcesso::emite('ana@ex.com');

    expect(CodigoDeAcesso::query()->where('email', 'ana@ex.com')->count())->toBe(1);
});

test('e-mail inválido ou ausente não passa', function () {
    $this->postJson('/api/app/acesso', ['email' => 'isso-nao-e-email'])->assertJsonValidationErrors('email');
    $this->postJson('/api/app/acesso', [])->assertJsonValidationErrors('email');
});

test('o limite por e-mail dá 429 no sexto pedido', function () {
    Queue::fake();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);
    }

    $this->postJson('/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(429);
});

test('o e-mail do código renderiza em HTML e em texto, com o código e a validade', function () {
    $mail = new CodigoMail('483920');

    $mail->assertSeeInHtml('483920');
    $mail->assertSeeInHtml('10 minutos');
    $mail->assertSeeInText('483920');
    expect($mail->envelope()->subject)->toBe('Seu código de acesso: 483920');
});
