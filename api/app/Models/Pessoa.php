<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TemFoto;
use App\Tenancy\PertenceAoTenant;
use Database\Factories\PessoaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Uma pessoa real, global ao sistema. Os módulos continuam donos dos seus
 * dados: a pessoa guarda o perfil e as fichas (inscrição, palestrante,
 * participante, certificado) apontam para ela.
 */
class Pessoa extends Model
{
    use PertenceAoTenant;
    /** @use HasFactory<PessoaFactory> */
    use HasFactory;
    use TemFoto;

    protected $table = 'pessoas';

    protected $guarded = [];

    protected $attributes = ['genero' => 'nao_informado'];

    protected function casts(): array
    {
        return ['anonimizado_em' => 'datetime'];
    }

    public static function normalizaEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** Minúsculo, sem acento e com espaços colapsados: "Ana  Lúcia" e "ana lucia" são o mesmo nome. */
    public static function normalizaNome(string $nome): string
    {
        return (string) preg_replace('/\s+/', ' ', trim(mb_strtolower(Str::ascii($nome))));
    }

    /**
     * Ponto único da regra de vínculo: e-mail sem pessoa cria; com uma, usa
     * essa (seja qual for o nome); com várias, usa a de mesmo nome
     * normalizado; sem correspondência, devolve null e a ficha fica sem pessoa.
     * E-mail anonimizado nunca vincula nem cria.
     *
     * @param array<string, mixed> $perfil campos do perfil usados só ao criar
     * @param bool                 $criar  false: só procura, nunca cria pessoa nova
     */
    public static function vincula(string $email, string $nome, array $perfil = [], bool $criar = true): ?self
    {
        $email = self::normalizaEmail($email);

        if ($email === '' || str_ends_with($email, '@anonimizado.invalid')) {
            return null;
        }

        $candidatas = self::query()->where('email', $email)->whereNull('anonimizado_em')->orderBy('id')->get();

        if ($candidatas->isEmpty()) {
            if (! $criar) {
                return null;
            }

            return self::create([...$perfil, 'nome' => $nome, 'nome_normalizado' => self::normalizaNome($nome), 'email' => $email]);
        }

        if ($candidatas->count() === 1) {
            return $candidatas->first();
        }

        return $candidatas->firstWhere('nome_normalizado', self::normalizaNome($nome));
    }

    /**
     * Grava campos do perfil; mexer no nome refaz o nome normalizado, que é o
     * que a regra de vínculo compara.
     *
     * @param array<string, mixed> $perfil
     */
    public function atualizaPerfil(array $perfil): void
    {
        if (isset($perfil['nome']) && is_string($perfil['nome'])) {
            $perfil['nome_normalizado'] = self::normalizaNome($perfil['nome']);
        }

        $this->update($perfil);
    }

    /**
     * Único ponto de consulta de pessoa no painel: filtro de papel e de
     * anonimizadas aqui, para o filtro de tenant entrar depois num lugar só.
     * Quem não é admin só alcança pessoa com ficha de um tipo que já vê.
     *
     * @return Builder<self>
     */
    public static function escopoDoPainel(User $usuario): Builder
    {
        $tipos = $usuario->tiposVisiveis();

        return self::query()
            ->whereNull('anonimizado_em')
            ->when(! $usuario->ehAdmin(), fn (Builder $consulta): Builder => $consulta->where(
                fn (Builder $q): Builder => $q
                    ->whereHas('inscricoes', fn (Builder $f): Builder => $f->whereIn('tipo', $tipos))
                    ->when(in_array('palestrante', $tipos, true), fn (Builder $q): Builder => $q->orHas('palestrantes')->orWhereHas('certificados', fn (Builder $c): Builder => $c->whereIn('tipo', ['palestrante', 'ministrante'])))
                    ->when(in_array('participante', $tipos, true), fn (Builder $q): Builder => $q->orHas('participantes')->orWhereHas('certificados', fn (Builder $c): Builder => $c->where('tipo', 'participante'))),
            ));
    }

    /** Quantas fichas (não anonimizadas) ainda estão sem pessoa, nas quatro origens. */
    public static function fichasSemPessoa(): int
    {
        return WaitlistEntry::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->count()
            + Participante::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->count()
            + Palestrante::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->count()
            + Certificado::query()->whereNull('pessoa_id')->whereNull('anonimizado_em')->count();
    }

    /** @return HasMany<WaitlistEntry, $this> */
    public function inscricoes(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** @return HasMany<Participante, $this> */
    public function participantes(): HasMany
    {
        return $this->hasMany(Participante::class);
    }

    /** @return HasMany<Palestrante, $this> */
    public function palestrantes(): HasMany
    {
        return $this->hasMany(Palestrante::class);
    }

    /** @return HasMany<Certificado, $this> */
    public function certificados(): HasMany
    {
        return $this->hasMany(Certificado::class);
    }
}
