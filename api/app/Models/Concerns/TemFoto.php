<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Foto guardada no bucket de arquivos (disco `s3`), em `pessoas/`, sem ano: a
 * foto é da pessoa, não da edição. Trocar apaga a anterior. O modelo precisa
 * da coluna `foto_caminho`.
 *
 * @property string|null $foto_caminho
 */
trait TemFoto
{
    public function guardaFoto(UploadedFile $arquivo): void
    {
        $caminho = $arquivo->store('pessoas', 's3');
        abort_if($caminho === false, 500, 'Não deu para guardar a foto.');

        $anterior = $this->foto_caminho;

        $this->update(['foto_caminho' => $caminho]);

        if ($anterior !== null) {
            Storage::disk('s3')->delete($anterior);
        }
    }

    public function apagaFoto(): void
    {
        if ($this->foto_caminho === null) {
            return;
        }

        Storage::disk('s3')->delete($this->foto_caminho);

        $this->update(['foto_caminho' => null]);
    }

    public function fotoUrl(): ?string
    {
        return $this->foto_caminho === null ? null : Storage::disk('s3')->url($this->foto_caminho);
    }
}
