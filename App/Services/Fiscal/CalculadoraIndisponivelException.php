<?php

namespace App\Services\Fiscal;

/**
 * A calculadora RTC não respondeu (fora do ar, timeout, erro interno ou não configurada).
 * A venda segue normalmente; a tributação fica pendente para reprocessamento.
 */
class CalculadoraIndisponivelException extends \RuntimeException
{
}
