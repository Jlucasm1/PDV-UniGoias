<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Pagamento recebido de uma parcela do crediário (um registro por parcela afetada).
 */
class CrediarioRecebimento extends Model
{
    protected string $table      = 'crediario_recebimentos';
    protected bool   $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function doCliente(int $idEmpresa, int $idCliente, int $limite = 50): array
    {
        return $this->prepare(
            "SELECT r.codigo_recebimento, MIN(r.created_at) AS data,
                    SUM(r.valor_principal) AS principal, SUM(r.valor_juros) AS juros,
                    SUM(r.valor_multa) AS multa, SUM(r.valor_total) AS total,
                    m.legenda AS meio_pagamento, u.nome AS usuario
             FROM crediario_recebimentos r
             LEFT JOIN meios_pagamentos m ON m.id = r.id_meio_pagamento
             LEFT JOIN usuarios u ON u.id = r.id_usuario
             WHERE r.id_empresa = ? AND r.id_cliente = ?
             GROUP BY r.codigo_recebimento, m.legenda, u.nome
             ORDER BY data DESC
             LIMIT " . (int) $limite,
            [$idEmpresa, $idCliente]
        );
    }

    public function existeParaVenda(int $idEmpresa, string $codigoVenda): bool
    {
        return (bool) $this->prepareGetOne(
            "SELECT r.id FROM crediario_recebimentos r
             INNER JOIN crediario_titulos t ON t.id = r.id_titulo
             WHERE r.id_empresa = ? AND t.codigo_venda = ? LIMIT 1",
            [$idEmpresa, $codigoVenda]
        );
    }
}
