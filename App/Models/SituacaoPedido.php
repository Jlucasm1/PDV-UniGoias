<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class SituacaoPedido extends Model
{
    protected string $table = 'situacoes_pedidos';

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }
}
