<?php

namespace App\Repositories;

use App\Models\Venda;

class VendasDoDiaRepository
{
    protected $venda;

    public function __construct()
    {
        $venda = new Venda();
        $this->venda = $venda;
    }

    public function vendasGeralDoDia($idEmpresa, $quantidade = false)
    {
        $data = date('Y-m-d');
        $queryQuantidade = '';
        if ($quantidade) {
            // LIMIT não aceita placeholder no modo emulado: força inteiro.
            $queryQuantidade = 'LIMIT ' . (int) $quantidade;
        }

        return $this->venda->prepare(
            "SELECT
            vendas.id, vendas.valor, DATE_FORMAT(vendas.created_at, '%H:%i') AS data,
            meios_pagamentos.legenda, usuarios.id, usuarios.nome, usuarios.imagem
            FROM vendas INNER JOIN usuarios
            ON vendas.id_usuario =  usuarios.id
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            WHERE vendas.id_empresa = ? AND DATE(vendas.created_at) = ?
            AND vendas.deleted_at IS NULL
            ORDER BY vendas.created_at DESC {$queryQuantidade}",
            [(int) $idEmpresa, $data]
        );
    }

    public function totalVendasNoDia($idEmpresa, $data = false)
    {
        if (!$data) {
            $data = date('Y-m-d');
        }

        $query = $this->venda->prepare(
            "SELECT SUM(valor) AS totalVendas FROM vendas WHERE id_empresa = ?
            AND DATE(created_at) = ? AND vendas.deleted_at IS NULL",
            [(int) $idEmpresa, $data]
        );

        return $query[0]->totalVendas;
    }

    public function totalValorVendaPorMeioDePagamentoNoDia($idEmpresa, $idMeioPagamento = false, $data = false)
    {
        if (!$data) {
            $data = date('Y-m-d');
        }

        if ($idMeioPagamento) {
            $query = $this->venda->prepare(
                "SELECT meios_pagamentos.legenda, SUM(vendas.valor) AS totalVendas FROM vendas
                INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
                WHERE vendas.id_empresa = ? AND vendas.id_meio_pagamento = ?
                AND DATE(vendas.created_at) = ? AND vendas.deleted_at IS NULL",
                [(int) $idEmpresa, (int) $idMeioPagamento, $data]
            );

            return $query[0];
        }

        $query = $this->venda->prepare(
            "SELECT meios_pagamentos.id AS idMeioPagamento,
            meios_pagamentos.legenda, SUM(vendas.valor) AS totalVendas FROM vendas
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            WHERE vendas.id_empresa = ?
            AND DATE(vendas.created_at) = ? AND vendas.deleted_at IS NULL
            GROUP BY vendas.id_meio_pagamento",
            [(int) $idEmpresa, $data]
        );

        return $query;
    }
}
