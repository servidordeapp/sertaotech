<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\InscricaoRecebida;
use App\Mail\NovaInscricao;
use App\Models\Pessoa;
use App\Models\WaitlistEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class WaitlistController extends Controller
{
    private const WHATSAPP = ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'];

    public function store(Request $request, string $tipo): JsonResponse
    {
        abort_unless(in_array($tipo, WaitlistEntry::TIPOS, true), 404);

        $regras = [
            'email'       => ['required', 'email:rfc', 'max:254'],
            'whatsapp'    => self::WHATSAPP,
            'lgpd'        => ['accepted'],
            'lgpd_versao' => ['required', Rule::in([WaitlistEntry::LGPD_VERSAO])],
            ...$this->regras($tipo),
        ];
        $request->validate($regras);

        // Compartilhamento é opcional e só existe no participante. Desmarcado não pode barrar o envio.
        $compartilha = $tipo === 'participante'
            && $request->boolean('compartilhamento')
            && $request->input('compartilhamento_versao') === WaitlistEntry::COMPARTILHAMENTO_VERSAO;

        $nome  = $request->string('nome')->toString() ?: $request->string('contato')->toString();
        $dados = collect($request->only(array_keys($regras)))->except(['email', 'whatsapp', 'nome', 'lgpd', 'lgpd_versao'])->all();

        // Reenvio atualiza em vez de duplicar, e a resposta é a mesma: não revela se o e-mail já estava na lista.
        $entry = WaitlistEntry::updateOrCreate(
            ['tipo' => $tipo, 'email' => $request->string('email')->lower()->toString()],
            [
                'nome'                       => $nome,
                'whatsapp'                   => $request->string('whatsapp')->replaceMatches('/\D/', '')->toString(),
                'dados'                      => $dados,
                'lgpd_versao'                => WaitlistEntry::LGPD_VERSAO,
                'lgpd_aceito_em'             => now(),
                'compartilhamento_versao'    => $compartilha ? WaitlistEntry::COMPARTILHAMENTO_VERSAO : null,
                'compartilhamento_aceito_em' => $compartilha ? now() : null,
            ],
        );

        // A pessoa nasce da inscrição, com o que ela mesma digitou; reenvio só religa.
        $pessoa = Pessoa::vincula($entry->email, $nome, array_filter([
            'whatsapp' => $entry->whatsapp,
            'cidade'   => is_string($dados['cidade'] ?? null) ? $dados['cidade'] : null,
            'empresa'  => is_string($dados['empresa'] ?? null) ? $dados['empresa'] : null,
        ]));

        if ($pessoa !== null && $entry->pessoa_id !== $pessoa->id) {
            $entry->update(['pessoa_id' => $pessoa->id]);
        }

        // E-mails só na primeira inscrição: reenvio do mesmo e-mail não vira spam para o participante nem para os admins.
        if ($entry->wasRecentlyCreated) {
            Mail::to($entry->email)->queue(new InscricaoRecebida($entry));
            foreach ((array) config('mail.admins') as $admin) {
                Mail::to($admin)->queue(new NovaInscricao($entry));
            }
        }

        return response()->json(['ok' => true], 201);
    }

    /** @return array<string, list<mixed>> */
    private function regras(string $tipo): array
    {
        return match ($tipo) {
            'participante' => [
                'nome'                    => ['required', 'string', 'max:120'],
                'cidade'                  => ['required', 'string', 'max:120'],
                'perfil'                  => ['required', Rule::in(['Estudante', 'Profissional de tecnologia', 'Migrando de carreira', 'Curioso(a)'])],
                'compartilhamento'        => ['sometimes', 'boolean'],
                'compartilhamento_versao' => ['sometimes', 'string', 'max:40'],
            ],
            'palestrante' => [
                'nome'          => ['required', 'string', 'max:120'],
                'tema'          => ['required', 'string', 'max:2000'],
                'perfil_online' => ['nullable', 'url:http,https', 'max:300'],
                'experiencia'   => ['required', Rule::in(['Nunca palestrei', 'Já palestrei em eventos menores', 'Já palestrei em eventos grandes'])],
            ],
            default => [
                'empresa' => ['required', 'string', 'max:160'],
                'contato' => ['required', 'string', 'max:120'],
                'cota'    => ['required', Rule::in(['Ouro', 'Prata', 'Bronze', 'Apoio (espaço, coffee break, brindes)', 'Ainda não sei'])],
            ],
        };
    }
}
