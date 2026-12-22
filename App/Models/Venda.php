<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class Venda extends Model
{
    protected string $table      = 'vendas';
    protected bool   $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /**
     * Item de venda ativo da empresa, bloqueado para cancelamento.
     */
    public function itemAtivoDaEmpresa(int $idEmpresa, int $idVenda): ?object
    {
        return $this->prepareGetOne(
            "SELECT * FROM vendas WHERE id = ? AND id_empresa = ? AND deleted_at IS NULL FOR UPDATE",
            [$idVenda, $idEmpresa]
        );
    }

    public function seJaExisteCodigoDeVenda(string $codigo, int $idEmpresa): bool
    {
        $result = $this->prepare(
            "SELECT id FROM vendas WHERE codigo_venda = ? AND id_empresa = ? LIMIT 1",
            [$codigo, $idEmpresa]
        );
        return count($result) > 0;
    }
}
