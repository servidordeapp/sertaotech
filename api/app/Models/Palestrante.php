<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TemFoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Palestrante ou ministrante de uma edição, do convite ao palco.
 *
 * @property int|null $pessoa_id
 * @property string $status
 * @property string|null $foto_caminho
 * @property int $cache_centavos
 * @property int $deslocamento_centavos
 * @property int $hospedagem_centavos
 * @property Carbon|null $proximo_contato
 * @property Carbon|null $termo_imagem_em
 * @property-read Edicao $edicao
 */
class Palestrante extends Model
{
    use TemFoto;

    /** Etapas do funil, na ordem. */
    public const ETAPAS = ['prospeccao', 'convidado', 'conversando', 'confirmado', 'material', 'logistica', 'palestrou'];

    /** Saídas laterais: quem recusou ou cancelou sai do funil, mas não do histórico. */
    public const SAIDAS = ['recusou', 'cancelou'];

    /** A partir daqui a pessoa conta como no palco. */
    public const CONFIRMADAS = ['confirmado', 'material', 'logistica', 'palestrou'];

    public const GENEROS = ['feminino', 'masculino', 'nao_binario', 'outro', 'nao_informado'];

    /** As 4 trilhas da edição (site/src/data/trilhas-2027.ts). */
    public const TRILHAS = ['principal', 'robotica', 'negocios', 'senior'];

    public const FORMATOS = ['keynote', 'palestra', 'microtalk', 'minicurso', 'roda'];

    public const ORIGENS = ['convite', 'chamada', 'lista_de_espera'];

    public const UFS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    protected $table = 'palestrantes';

    protected $guarded = [];

    protected $attributes = ['status' => 'prospeccao', 'genero' => 'nao_informado', 'origem' => 'convite'];

    protected function casts(): array
    {
        return [
            'proximo_contato'  => 'date',
            'termo_imagem_em'  => 'date',
            'anonimizado_em'   => 'datetime',
            'precisa_passagem' => 'boolean',
        ];
    }

    public const PAPEIS_DO_FUNIL = ['admin', 'curadoria'];

    /** @return BelongsTo<Pessoa, $this> */
    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    /** @return BelongsTo<Edicao, $this> */
    public function edicao(): BelongsTo
    {
        return $this->belongsTo(Edicao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }
}
