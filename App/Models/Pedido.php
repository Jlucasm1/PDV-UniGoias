<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class Pedido extends Model
{
    protected string $table = 'pedidos';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /** Pedido da empresa, ou null se não existir ou for de outra empresa. */
    public function daEmpresa(int $idPedido, int $idEmpresa): ?object
    {
        return $this->prepareGetOne(
            'SELECT * FROM pedidos WHERE id = :id AND id_empresa = :empresa AND deleted_at IS NULL',
            ['id' => $idPedido, 'empresa' => $idEmpresa]
        );
    }

    /**
     * Lista de pedidos da empresa.
     *
     * @param array{id_cliente?: int, id_situacao?: int, tipo_data?: string, de?: string, ate?: string} $filtros
     */
    public function pedidos(int $idEmpresa, array $filtros = []): array
    {
        $condicoes = ['pedidos.id_empresa = :empresa', 'pedidos.deleted_at IS NULL'];
        $parametros = ['empresa' => $idEmpresa];

        if (!empty($filtros['id_cliente'])) {
            $condicoes[] = 'pedidos.id_cliente = :cliente';
            $parametros['cliente'] = (int) $filtros['id_cliente'];
        }

        if (!empty($filtros['id_situacao'])) {
            $condicoes[] = 'pedidos.id_situacao = :situacao';
            $parametros['situacao'] = (int) $filtros['id_situacao'];
        }

        $tipoData = $filtros['tipo_data'] ?? '';
        $de = self::dataValida($filtros['de'] ?? '');
        $ate = self::dataValida($filtros['ate'] ?? '');
        if ($de && $ate) {
            if ($tipoData === 'pedido') {
                // created_at tem hora: inclui o dia final inteiro.
                $condicoes[] = 'pedidos.created_at >= :de AND pedidos.created_at < DATE_ADD(:ate, INTERVAL 1 DAY)';
                $parametros += ['de' => $de, 'ate' => $ate];
            } elseif ($tipoData === 'entrega') {
                $condicoes[] = 'pedidos.previsao_entrega BETWEEN :de AND :ate';
                $parametros += ['de' => $de, 'ate' => $ate];
            }
        }

        return $this->prepare(
            "SELECT pedidos.id AS idPedido, clientes.nome AS nomeCliente,
                CASE
                    WHEN pedidos.previsao_entrega IS NULL THEN 'Não informado'
                    ELSE DATE_FORMAT(pedidos.previsao_entrega, '%d/%m/%Y')
                END AS previsaoEntrega,
                pedidos.valor_frete AS valorFrete, pedidos.data_compensacao, pedidos.id_meio_pagamento,
                pedidos.id_situacao AS id_situacao_pedido, pedidos.valor_desconto AS valordesconto,
                situacao.descricao AS situacao,
                pagamento.legenda AS forma_pagamento,
                COALESCE((SELECT SUM(produtos_pedidos.quantidade * produtos_pedidos.preco)
                    FROM produtos_pedidos WHERE produtos_pedidos.id_pedido = pedidos.id), 0)
                    + pedidos.valor_frete - pedidos.valor_desconto AS totalGeral
            FROM pedidos
            INNER JOIN clientes ON pedidos.id_cliente = clientes.id
            LEFT JOIN situacoes_pedidos AS situacao ON pedidos.id_situacao = situacao.id
            LEFT JOIN meios_pagamentos AS pagamento ON pagamento.id = pedidos.id_meio_pagamento
            WHERE " . implode(' AND ', $condicoes) . '
            ORDER BY pedidos.id DESC',
            $parametros
        );
    }

    /** Id da situação "Incompleto" (criada pelo FrenteCaixaSchema). */
    public function idSituacaoIncompleto(): int
    {
        $situacao = $this->prepareGetOne("SELECT id FROM situacoes_pedidos WHERE descricao = 'Incompleto' ORDER BY id LIMIT 1");
        return $situacao ? (int) $situacao->id : 0;
    }

    private static function dataValida(string $data): ?string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $data);
        return $d && $d->format('Y-m-d') === $data ? $data : null;
    }
}
