<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\PessoaResource;
use App\Models\Auditoria;
use App\Models\AvisoCertificado;
use App\Models\Certificado;
use App\Models\CodigoDeAcesso;
use App\Models\EmailEnviado;
use App\Models\Palestrante;
use App\Models\Participante;
use App\Models\Pessoa;
use App\Models\SessaoParticipante;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Atendimento dos direitos do titular (LGPD art. 18): ver tudo que temos de
 * uma pessoa e apagar. Toda passagem por aqui vira linha em `auditorias` —
 * dado pessoal que alguém olha sem deixar rastro não tem como ser auditado.
 */
class LgpdController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        [$email, $pessoaId] = $this->alvo($request);

        Auditoria::registra($request, 'lgpd.consulta', $email.($pessoaId !== null ? ' pessoa #'.$pessoaId : ''));

        $pessoas = $this->pessoasDoEmail($email);

        return response()->json([
            'email' => $email,
            // Quando o e-mail é dividido, a tela mostra as pessoas e pede qual excluir.
            'pessoas' => PessoaResource::collection($pessoas)->resolve(),
            'pessoa'  => $pessoaId !== null ? new PessoaResource($pessoas->firstWhere('id', $pessoaId)) : ($pessoas->count() === 1 ? new PessoaResource($pessoas->first()) : null),
            // Fichas do e-mail que ficaram sem pessoa: com pessoa escolhida, não são tocadas.
            'sem_pessoa'    => $pessoaId !== null ? $this->semPessoa($email) : 0,
            'inscricoes'    => $this->daPessoa(WaitlistEntry::query(), $email, $pessoaId)->get(),
            'participantes' => $this->daPessoa(Participante::query(), $email, $pessoaId)->get(),
            'palestrantes'  => $this->daPessoa(Palestrante::query(), $email, $pessoaId)->get(),
            // A tela avisa antes de excluir: o certificado emitido sai da página
            // de validação, e a pessoa precisa guardar o PDF.
            'certificados' => $this->daPessoa(Certificado::query()->with('edicao'), $email, $pessoaId)->orderBy('id')->get()
                ->map(fn (Certificado $certificado): array => [
                    'id'       => $certificado->id,
                    'ano'      => $certificado->edicao->ano,
                    'tipo'     => $certificado->tipo,
                    'codigo'   => $certificado->codigo,
                    'situacao' => $certificado->situacao(),
                ]),
            // O registro de envio guarda o destinatário como texto, então a
            // busca é por conteúdo: um envio pode ter ido para mais de um.
            // Entradas no app do participante: apagadas junto com a exclusão.
            'app' => [
                'sessoes' => SessaoParticipante::query()->where('email', $email)->count(),
                'codigos' => CodigoDeAcesso::query()->where('email', $email)->count(),
            ],
            'emails' => EmailEnviado::query()->toBase()
                ->where('para', 'like', '%'.$email.'%')
                ->orderByDesc('enviado_em')
                ->get(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        [$email, $pessoaId] = $this->alvo($request);

        $pessoas = $this->pessoasDoEmail($email);

        // E-mail dividido (casal, mãe e filho): apagar pelo e-mail levaria as duas. Pede a escolha.
        if ($pessoaId === null && $pessoas->count() > 1) {
            return response()->json([
                'message' => 'Este e-mail pertence a mais de uma pessoa. Escolha qual excluir.',
                'pessoas' => PessoaResource::collection($pessoas)->resolve(),
            ], 422);
        }

        $pdfs  = [];
        $fotos = [];

        $resultado = DB::transaction(function () use ($email, $pessoaId, $pessoas, &$pdfs, &$fotos): array {
            $inscricoes = $this->daPessoa(WaitlistEntry::query(), $email, $pessoaId)->get();

            foreach ($inscricoes as $inscricao) {
                $inscricao->update([
                    'nome' => WaitlistEntry::ANONIMO,
                    // O índice único é (tipo, email): sem o id no meio, a
                    // segunda inscrição da mesma pessoa colidiria com a primeira.
                    'email'    => sprintf('%s+%d@anonimizado.invalid', WaitlistEntry::ANONIMO, $inscricao->id),
                    'whatsapp' => '',
                    // cidade, tema, empresa — tudo que descreve a pessoa sai.
                    'dados'          => [],
                    'anonimizado_em' => now(),
                    // lgpd_versao e lgpd_aceito_em ficam: são a prova de que o
                    // consentimento existiu, e é a nós que cabe prová-lo.
                ]);
            }

            $participantes = $this->daPessoa(Participante::query(), $email, $pessoaId)->get();

            foreach ($participantes as $participante) {
                $marca = sprintf('%s+%d', WaitlistEntry::ANONIMO, $participante->id);

                $participante->update([
                    'nome'     => WaitlistEntry::ANONIMO,
                    'email'    => $marca.'@anonimizado.invalid',
                    'telefone' => null,
                    // Ingresso e pedido levam à pessoa na plataforma de venda.
                    'ingresso' => $marca,
                    'pedido'   => WaitlistEntry::ANONIMO,
                    // Edição, cupom e presença ficam: sem identificar ninguém,
                    // mantêm os totais do evento de pé.
                    'anonimizado_em' => now(),
                ]);
            }

            $palestrantes = $this->daPessoa(Palestrante::query(), $email, $pessoaId)->get();

            foreach ($palestrantes as $palestrante) {
                if ($palestrante->foto_caminho !== null) {
                    $fotos[] = $palestrante->foto_caminho;
                }

                $palestrante->update([
                    'foto_caminho'        => null,
                    'nome'                => WaitlistEntry::ANONIMO,
                    'email'               => sprintf('%s+p%d@anonimizado.invalid', WaitlistEntry::ANONIMO, $palestrante->id),
                    'whatsapp'            => null,
                    'linkedin'            => null,
                    'empresa'             => null,
                    'cargo'               => null,
                    'cidade'              => null,
                    'minibio'             => null,
                    'restricao_alimentar' => null,
                    'acessibilidade'      => null,
                    'anotacoes'           => null,
                    // Etapa, trilha, formato, gênero, UF e valores ficam: sem
                    // identificar ninguém, mantêm o custo e o recorte da edição.
                    'anonimizado_em' => now(),
                ]);
            }

            // Rascunho ainda não é documento: sai inteiro. Emitido é cancelado:
            // nome, e-mail e PDF saem; código e hash ficam, sem dado pessoal, e o
            // validador responde "cancelado a pedido do titular".
            $certificados = $this->daPessoa(Certificado::query(), $email, $pessoaId)->get();

            foreach ($certificados as $certificado) {
                if ($certificado->emitido_em === null) {
                    $certificado->delete();

                    continue;
                }

                if ($certificado->anonimizado_em !== null) {
                    continue;
                }

                if ($certificado->pdf_caminho !== null) {
                    $pdfs[] = $certificado->pdf_caminho;
                }

                $certificado->update([
                    'nome'           => WaitlistEntry::ANONIMO,
                    'email'          => sprintf('%s+c%d@anonimizado.invalid', WaitlistEntry::ANONIMO, $certificado->id),
                    'pdf_caminho'    => null,
                    'anonimizado_em' => now(),
                ]);
            }

            // A pessoa do cadastro único: perfil e foto saem, o registro fica anonimizado.
            $apagadas = $pessoaId !== null ? $pessoas->where('id', $pessoaId) : $pessoas;

            foreach ($apagadas as $pessoa) {
                if ($pessoa->foto_caminho !== null) {
                    $fotos[] = $pessoa->foto_caminho;
                }

                $pessoa->update([
                    'nome'             => WaitlistEntry::ANONIMO,
                    'nome_normalizado' => WaitlistEntry::ANONIMO,
                    'email'            => sprintf('%s+%d@anonimizado.invalid', WaitlistEntry::ANONIMO, $pessoa->id),
                    'whatsapp'         => null,
                    'cidade'           => null,
                    'uf'               => null,
                    'genero'           => 'nao_informado',
                    'linkedin'         => null,
                    'minibio'          => null,
                    'foto_caminho'     => null,
                    'empresa'          => null,
                    'cargo'            => null,
                    'anonimizado_em'   => now(),
                ]);
            }

            // Os registros de envio guardam só o endereço, sem dizer de quem é. Se outra
            // pessoa ainda usa o e-mail, eles ficam: apagar levaria o histórico dela.
            $dividido = $pessoaId !== null && $pessoas->where('id', '!=', $pessoaId)->isNotEmpty();

            $emails = 0;

            if (! $dividido) {
                // O aviso por e-mail fica, para o disparo não voltar a esta pessoa:
                // o endereço vira hash, como no log de envio.
                AvisoCertificado::query()->where('email', $email)->update(['email' => 'sha256:'.hash('sha256', $email)]);

                // O log de envio não some — ele é a prova do que foi enviado e
                // quando. O endereço vira hash: dá para confirmar um envio quando
                // a pessoa apresenta o próprio e-mail, mas o endereço não fica
                // mais legível aqui.
                $emails = EmailEnviado::query()
                    ->where('para', 'like', '%'.$email.'%')
                    ->update(['para' => 'sha256:'.hash('sha256', $email)]);
            }

            // O app do participante: a sessão é do e-mail e passa a dar 401. Apagar as
            // duas tabelas mesmo que o e-mail seja dividido: quem fica entra de novo.
            SessaoParticipante::query()->where('email', $email)->delete();
            CodigoDeAcesso::query()->where('email', $email)->delete();

            return [
                'inscricoes'    => $inscricoes->count(),
                'participantes' => $participantes->count(),
                'palestrantes'  => $palestrantes->count(),
                'certificados'  => $certificados->count(),
                'emails'        => $emails,
            ];
        });

        // Depois do commit: se o banco desfizesse, o PDF apagado não voltaria.
        Storage::disk('s3')->delete([...$pdfs, ...array_values(array_unique($fotos))]);

        Auditoria::registra($request, 'lgpd.anonimizacao', $email.($pessoaId !== null ? ' pessoa #'.$pessoaId : ''));

        return response()->json($resultado);
    }

    /**
     * E-mail e, se vier, a pessoa escolhida (que tem de ser deste e-mail).
     *
     * @return array{0: string, 1: int|null}
     */
    private function alvo(Request $request): array
    {
        $email = Pessoa::normalizaEmail($request->string('email')->toString());

        $request->validate([
            'email'     => ['required', 'email:rfc', 'max:254'],
            'pessoa_id' => ['sometimes', 'nullable', 'integer', Rule::exists('pessoas', 'id')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)->where('email', $email)->whereNull('anonimizado_em')],
        ]);

        return [$email, $request->filled('pessoa_id') ? $request->integer('pessoa_id') : null];
    }

    /** @return Collection<int, Pessoa> */
    private function pessoasDoEmail(string $email): Collection
    {
        return Pessoa::query()->where('email', $email)->whereNull('anonimizado_em')->orderBy('id')->get();
    }

    /**
     * Com pessoa escolhida, só as fichas dela; sem, todas as do e-mail (um e-mail
     * de uma pessoa só, ou sem pessoa ainda, como sempre foi).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @return Builder<TModel>
     */
    private function daPessoa(Builder $consulta, string $email, ?int $pessoaId): Builder
    {
        return $pessoaId !== null ? $consulta->where('pessoa_id', $pessoaId) : $consulta->where('email', $email);
    }

    private function semPessoa(string $email): int
    {
        return WaitlistEntry::query()->where('email', $email)->whereNull('pessoa_id')->count()
            + Participante::query()->where('email', $email)->whereNull('pessoa_id')->count()
            + Palestrante::query()->where('email', $email)->whereNull('pessoa_id')->count()
            + Certificado::query()->where('email', $email)->whereNull('pessoa_id')->count();
    }
}
