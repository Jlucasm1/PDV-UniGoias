<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Separação de estoque: toda venda faturada no caixa gera uma tarefa para o estoque
 * separar/entregar os itens. Os itens não são copiados — são lidos de `vendas` pelo
 * codigo_venda. Ciclo: pendente -> concluido.
 */
class Separacao extends Model
{
    public const PENDENTE  = 'pendente';
    public const CONCLUIDO = 'concluido';

    protected string $table = 'separacoes';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /**
     * Cria a separação da venda, se ainda não existir. Idempotente (UNIQUE em
     * id_empresa+codigo_venda): chamar dentro da transação da venda não a desfaz
     * caso a tarefa já exista.
     */
    public function criarParaVenda(int $idEmpresa, string $codigoVenda, ?int $idVendedor, ?int $idCliente): void
    {
        $agora = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            "INSERT INTO separacoes (id_empresa, codigo_venda, id_vendedor, id_cliente, status, created_at, updated_at)
             SELECT ?, ?, ?, ?, 'pendente', ?, ?
             FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM separacoes WHERE id_empresa = ? AND codigo_venda = ?)"
        );
        $stmt->execute([
            $idEmpresa, $codigoVenda, $idVendedor ?: null, $idCliente ?: null, $agora, $agora,
            $idEmpresa, $codigoVenda,
        ]);
    }

    public function daEmpresa(int $idEmpresa, int $idSeparacao): ?object
    {
        return $this->prepareGetOne(
            self::SELECT . ' WHERE s.id = ? AND s.id_empresa = ?',
            [$idSeparacao, $idEmpresa]
        );
    }

    /**
     * Lista da tela do estoque.
     *
     * @param array{status?: string, de?: string, ate?: string} $filtros
     * @return array<int, object>
     */
    public function listar(int $idEmpresa, array $filtros = [], int $limite = 300): array
    {
        $condicoes  = ['s.id_empresa = ?'];
        $parametros = [$idEmpresa];

        if (in_array($filtros['status'] ?? '', [self::PENDENTE, self::CONCLUIDO], true)) {
            $condicoes[]  = 's.status = ?';
            $parametros[] = $filtros['status'];
        }

        $de  = self::dataValida($filtros['de'] ?? '');
        $ate = self::dataValida($filtros['ate'] ?? '');
        if ($de) {
            $condicoes[]  = 's.created_at >= ?';
            $parametros[] = $de;
        }
        if ($ate) {
            $condicoes[]  = 's.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
            $parametros[] = $ate;
        }

        $limite = max(1, min(500, $limite));

        return $this->prepare(
            self::SELECT . ' WHERE ' . implode(' AND ', $condicoes) . " ORDER BY s.status = 'concluido', s.id DESC LIMIT {$limite}",
            $parametros
        );
    }

    /** Itens da venda que precisam ser separados (lidos de `vendas`). @return array<int, object> */
    public function itens(int $idEmpresa, string $codigoVenda): array
    {
        return $this->prepare(
            "SELECT vendas.id_produto, vendas.quantidade, vendas.unidade, vendas.preco,
                    vendas.valor, produtos.nome AS produto, produtos.codigo AS codigo
             FROM vendas
             LEFT JOIN produtos ON produtos.id = vendas.id_produto
             WHERE vendas.id_empresa = ? AND vendas.codigo_venda = ? AND vendas.deleted_at IS NULL
             ORDER BY produtos.nome",
            [$idEmpresa, $codigoVenda]
        );
    }

    /**
     * Marca como concluída. Só muda de pendente -> concluido (não "desconclui").
     * @return int linhas alteradas
     */
    public function concluir(int $idEmpresa, int $idSeparacao, int $idUsuario): int
    {
        $agora = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            "UPDATE separacoes SET status = 'concluido', concluido_em = ?, id_usuario_conclusao = ?, updated_at = ?
             WHERE id = ? AND id_empresa = ? AND status = 'pendente'"
        );
        $stmt->execute([$agora, $idUsuario, $agora, $idSeparacao, $idEmpresa]);
        return $stmt->rowCount();
    }

    public function totalPendentes(int $idEmpresa): int
    {
        $linha = $this->prepareGetOne(
            "SELECT COUNT(*) AS total FROM separacoes WHERE id_empresa = ? AND status = 'pendente'",
            [$idEmpresa]
        );
        return (int) ($linha->total ?? 0);
    }

    public static function rotuloStatus(string $status): array
    {
        return [
            self::PENDENTE  => ['Pendente', 'warning'],
            self::CONCLUIDO => ['Concluído', 'success'],
        ][$status] ?? [$status, 'light'];
    }

    private const SELECT = "SELECT s.*, u.nome AS vendedor, c.nome AS cliente,
            (SELECT COUNT(*) FROM vendas v WHERE v.id_empresa = s.id_empresa
                AND v.codigo_venda = s.codigo_venda AND v.deleted_at IS NULL) AS itens,
            (SELECT COALESCE(SUM(v.valor), 0) FROM vendas v WHERE v.id_empresa = s.id_empresa
                AND v.codigo_venda = s.codigo_venda AND v.deleted_at IS NULL) AS total,
            DATE_FORMAT(s.created_at, '%d/%m/%Y %H:%i') AS criado_em_fmt,
            DATE_FORMAT(s.concluido_em, '%d/%m/%Y %H:%i') AS concluido_em_fmt
        FROM separacoes s
        LEFT JOIN usuarios u ON u.id = s.id_vendedor
        LEFT JOIN clientes c ON c.id = s.id_cliente";

    private static function dataValida(string $data): ?string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $data);
        return $d && $d->format('Y-m-d') === $data ? $data : null;
    }
}
