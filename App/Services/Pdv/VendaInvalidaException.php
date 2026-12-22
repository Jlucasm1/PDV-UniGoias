<?php

namespace App\Services\Pdv;

/**
 * Regra de negócio violada ao fechar a venda; a mensagem é exibida ao operador.
 */
class VendaInvalidaException extends \RuntimeException
{
}
