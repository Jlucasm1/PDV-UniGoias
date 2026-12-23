<?php

namespace App\Repositories;

use App\Models\Venda;

/**
 * Comissão por vendedor: agrupa as vendas do período por vendedor (vendas.id_usuario,
 * que na venda balcão é o vendedor da pré-venda) e aplica o percentual único da empresa.
 */
class ComissaoPorVendedorRepository
{
    private Venda $venda;

    public function __construct()
    {
        $this->venda = new Venda();
    }

    /** Percentual de comissão configurado para a empresa (0 se não houver). */
    public function percentualDaEmpresa(int $idEmpresa): float
    {
        $linha = $this->venda->prepareGetOne(
            'SELECT percentual_comissao FROM config_pdv WHERE id_empresa = ? LIMIT 1',
            [$idEmpresa]
        );
        return round((float) ($linha->percentual_comissao ?? 0), 2);
    }

    /**
     * Total vendido e comissão por vendedor no período.
     *
     * @return array<int, object{idVendedor:int, nomeUsuario:string, numVendas:int, totalVendido:float, comissao:float}>
     */
    public function porPeriodo(array $periodo, int $idEmpresa): array
    {
        $percentual = $this->percentualDaEmpresa($idEmpresa);

        $linhas = $this->venda->prepare(
            "SELECT usuarios.id AS idVendedor, usuarios.nome AS nomeUsuario,
                    COUNT(DISTINCT vendas.codigo_venda) AS numVendas,
                    COALESCE(SUM(vendas.valor), 0) AS totalVendido
             FROM vendas
             INNER JOIN usuarios ON usuarios.id = vendas.id_usuario
             WHERE vendas.id_empresa = ?
               AND DATE(vendas.created_at) BETWEEN ? AND ?
               AND vendas.deleted_at IS NULL
             GROUP BY usuarios.id, usuarios.nome
             ORDER BY totalVendido DESC",
            [$idEmpresa, $periodo['de'], $periodo['ate']]
        );

        foreach ($linhas as $linha) {
            $linha->idVendedor   = (int) $linha->idVendedor;
            $linha->numVendas    = (int) $linha->numVendas;
            $linha->totalVendido = round((float) $linha->totalVendido, 2);
            $linha->comissao     = round($linha->totalVendido * $percentual / 100, 2);
        }

        return $linhas;
    }
}
