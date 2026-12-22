<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class ClienteEndereco extends Model
{
    protected string $table = 'clientes_enderecos';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /** Endereço principal (o mais recente) do cliente, usado como destinatário da NF-e. */
    public function principalDoCliente(int $idEmpresa, int $idCliente): ?object
    {
        return $this->prepareGetOne(
            "SELECT * FROM clientes_enderecos WHERE id_empresa = ? AND id_cliente = ? ORDER BY id DESC LIMIT 1",
            [$idEmpresa, $idCliente]
        );
    }

    public function enderecos($idCliente)
    {
        if ((int) $idCliente <= 0) {
            return [];
        }

        return $this->query("SELECT * FROM clientes_enderecos WHERE id_cliente = {$idCliente}");
    }
}
