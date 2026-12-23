<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class ProdutoPedido extends Model
{
    protected string $table = 'produtos_pedidos';
    protected bool $timestamps = true;

    private const CAMPOS = 'pd.id AS idProdutoPedido, p.id AS idProduto, p.nome AS produto, pd.preco, p.imagem,
        pd.quantidade, p.unidade, pd.quantidade * pd.preco AS total, pd.id_pedido';

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function produtosPorIdPedido(int $idPedido): array
    {
        return $this->prepare(
            'SELECT ' . self::CAMPOS . '
            FROM produtos_pedidos AS pd
            INNER JOIN produtos AS p ON pd.id_produto = p.id
            WHERE pd.id_pedido = :pedido
            ORDER BY pd.id',
            ['pedido' => $idPedido]
        );
    }

    /** Item do pedido, se o pedido for da empresa. */
    public function itemDaEmpresa(int $idProdutoPedido, int $idEmpresa): ?object
    {
        return $this->prepareGetOne(
            'SELECT pd.* FROM produtos_pedidos AS pd
            INNER JOIN pedidos ON pedidos.id = pd.id_pedido
            WHERE pd.id = :item AND pedidos.id_empresa = :empresa AND pedidos.deleted_at IS NULL',
            ['item' => $idProdutoPedido, 'empresa' => $idEmpresa]
        );
    }

    public function itemDoProduto(int $idPedido, int $idProduto): ?object
    {
        return $this->prepareGetOne(
            'SELECT * FROM produtos_pedidos WHERE id_pedido = :pedido AND id_produto = :produto',
            ['pedido' => $idPedido, 'produto' => $idProduto]
        );
    }

    public function quantidadeDeItens(int $idPedido): int
    {
        $linha = $this->prepareGetOne('SELECT COUNT(*) AS qtd FROM produtos_pedidos WHERE id_pedido = :pedido', ['pedido' => $idPedido]);
        return (int) ($linha->qtd ?? 0);
    }

    /** Produtos + frete - desconto. */
    public function valorTotalDoPedido(int $idPedido): float
    {
        $linha = $this->prepareGetOne(
            'SELECT COALESCE((SELECT SUM(quantidade * preco) FROM produtos_pedidos WHERE id_pedido = :pedido), 0)
                + valor_frete - valor_desconto AS total
            FROM pedidos WHERE id = :pedido2',
            ['pedido' => $idPedido, 'pedido2' => $idPedido]
        );
        return (float) ($linha->total ?? 0);
    }
}
