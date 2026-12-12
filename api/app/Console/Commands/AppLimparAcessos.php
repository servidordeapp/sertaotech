<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CodigoDeAcesso;
use App\Models\SessaoParticipante;
use Illuminate\Console\Command;

/** Apaga códigos com mais de 1 dia e sessões sem uso há mais de 90 dias. */
class AppLimparAcessos extends Command
{
    protected $signature = 'app:limpar-acessos';

    protected $description = 'Apaga códigos de acesso vencidos e sessões inativas do app do participante';

    public function handle(): int
    {
        // Rotina da plataforma: limpa os vencidos de todos os tenants.
        /** @var int $codigos */
        $codigos = CodigoDeAcesso::semTenant(fn () => CodigoDeAcesso::query()->where('created_at', '<', now()->subDay())->delete());
        /** @var int $sessoes */
        $sessoes = SessaoParticipante::semTenant(fn () => SessaoParticipante::query()
            ->where('ultimo_uso_em', '<=', now()->subDays(SessaoParticipante::INATIVIDADE_EM_DIAS))
            ->delete());

        $this->info(sprintf('Códigos apagados: %d. Sessões apagadas: %d.', $codigos, $sessoes));

        return self::SUCCESS;
    }
}
