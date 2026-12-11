<?php

declare(strict_types=1);

namespace App\Tenancy;

/** Marca o modelo que aceita `tenant_id` nulo: superadmin (`User`) e ação da plataforma (`Auditoria`). */
interface AceitaContextoDePlataforma
{
}
