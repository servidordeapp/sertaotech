<?php

declare(strict_types=1);

namespace App\Tenancy;

use LogicException;

/** Consulta ou gravação de dado de tenant sem tenant ativo, ou com outro tenant. */
class SemTenant extends LogicException
{
}
