<?php

namespace App\Services\Fiscal;

/**
 * Falta um dado fiscal obrigatório (empresa, produto ou alíquota nominal) para calcular CBS/IBS.
 */
class ConfiguracaoFiscalException extends \RuntimeException
{
}
