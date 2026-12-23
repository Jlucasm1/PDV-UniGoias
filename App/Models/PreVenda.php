<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Pré-venda (venda balcão): montada pelo vendedor e faturada no caixa.
 *
 * Ciclo: aberta -> no_caixa (importada por um caixa) -> faturada.
 * aberta/no_caixa -> cancelada. Uma pré-venda aberta com a validade vencida
 * aparece como "expirada": não reserva estoque e não pode ser importada.
 */
class PreVenda extends Model
{
    public const ABERTA    = 'aberta';
    public const NO_CAIXA  = 'no_caixa';
    public const FATURADA  = 'faturada';
    public const CANCELADA = 'cancelada';
    public const EXPIRADA  = 'expirada'; // só para exibição: status aberta com validade vencida

    protected string $table = 'pre_vendas';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function daEmpresa(int $idEmpresa, int $idPreVenda, bool $bloquear = false): ?object
    {
        if ($idEmpresa <= 0 || $idPreVenda <= 0) {
            return null;
        }

        if ($bloquear) {
            // Sem JOIN: bloqueia só a linha da pré-venda.
            return $this->prepareGetOne(
                'SELECT * FROM pre_vendas WHERE id = ? AND id_empresa = ? FOR UPDATE',
                [$idPreVenda, $idEmpresa]
            );
        }

        return $this->prepareGetOne(self::SELECT . ' WHERE p.id = ? AND p.id_empresa = ?', [$idPreVenda, $idEmpresa]);
    }

    public function porNumero(int $idEmpresa, int $numero): ?object
    {
        if ($idEmpresa <= 0 || $numero <= 0) {
            return null;
        }

        return $this->prepareGetOne(self::SELECT . ' WHERE p.id_empresa = ? AND p.numero = ?', [$idEmpresa, $numero]);
    }

    /** @return array<int, object> */
    public function itens(int $idEmpresa, int $idPreVenda): array
    {
        return $this->prepare(
            'SELECT * FROM pre_vendas_itens WHERE id_pre_venda = ? AND id_empresa = ? ORDER BY id',
            [$idPreVenda, $idEmpresa]
        );
    }

    /**
     * Lista da tela de venda balcão.
     *
     * @param array{status?: string, numero?: int, id_vendedor?: int, de?: string, ate?: string} $filtros
     * @return array<int, object>
     */
    public function listar(int $idEmpresa, array $filtros = [], int $limite = 200): array
    {
        $condicoes  = ['p.id_empresa = ?'];
        $parametros = [$idEmpresa];

        if (!empty($filtros['numero'])) {
            $condicoes[]  = 'p.numero = ?';
            $parametros[] = (int) $filtros['numero'];
        }
        if (!empty($filtros['id_vendedor'])) {
            $condicoes[]  = 'p.id_vendedor = ?';
            $parametros[] = (int) $filtros['id_vendedor'];
        }

        switch ($filtros['status'] ?? '') {
            case self::ABERTA:
                $condicoes[]  = "p.status = 'aberta' AND p.validade >= ?";
                $parametros[] = self::agora();
                break;
            case self::EXPIRADA:
                $condicoes[]  = "p.status = 'aberta' AND p.validade < ?";
                $parametros[] = self::agora();
                break;
            case self::NO_CAIXA:
            case self::FATURADA:
            case self::CANCELADA:
                $condicoes[]  = 'p.status = ?';
                $parametros[] = $filtros['status'];
                break;
        }

        $de  = self::dataValida($filtros['de'] ?? '');
        $ate = self::dataValida($filtros['ate'] ?? '');
        if ($de) {
            $condicoes[]  = 'p.created_at >= ?';
            $parametros[] = $de;
        }
        if ($ate) {
            $condicoes[]  = 'p.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
            $parametros[] = $ate;
        }

        $limite = max(1, min(500, $limite));

        return $this->prepare(
            self::SELECT . ' WHERE ' . implode(' AND ', $condicoes) . " ORDER BY p.numero DESC LIMIT {$limite}",
            $parametros
        );
    }

    /**
     * Pré-vendas que o caixa pode importar agora: abertas dentro da validade e as que já estão
     * com este operador (para retomar depois de recarregar a página).
     *
     * @return array<int, object>
     */
    public function pendentesParaCaixa(int $idEmpresa, int $idOperador, ?int $idCaixaSessao): array
    {
        return $this->prepare(
            self::SELECT . " WHERE p.id_empresa = ?
               AND ((p.status = 'aberta' AND p.validade >= ?)
                    OR (p.status = 'no_caixa' AND " . self::NESTE_CAIXA_P . "))
             ORDER BY p.numero",
            [$idEmpresa, self::agora(), $idOperador, $idCaixaSessao]
        );
    }

    /**
     * Condição "a pré-venda está com este operador neste caixa". Gerente e administrador vendem
     * sem sessão de caixa (id_caixa_sessao nulo); o vendedor, com a sessão do caixa que abriu.
     * Parâmetros: id do operador, id da sessão de caixa (ou null).
     */
    public const NESTE_CAIXA   = 'id_usuario_caixa = ? AND id_caixa_sessao <=> ?';
    private const NESTE_CAIXA_P = 'p.id_usuario_caixa = ? AND p.id_caixa_sessao <=> ?';

    public static function estaNesteCaixa(object $preVenda, int $idOperador, ?int $idCaixaSessao): bool
    {
        return $preVenda->status === self::NO_CAIXA
            && (int) $preVenda->id_usuario_caixa === $idOperador
            && ($preVenda->id_caixa_sessao === null ? null : (int) $preVenda->id_caixa_sessao) === $idCaixaSessao;
    }

    /**
     * Quantidade do produto reservada por pré-vendas abertas (dentro da validade) ou no caixa.
     * A pré-venda informada fica de fora (é a que está sendo faturada).
     */
    public function quantidadeReservada(int $idEmpresa, int $idProduto, ?int $ignorarPreVenda = null): float
    {
        $linha = $this->prepareGetOne(
            "SELECT COALESCE(SUM(i.quantidade), 0) AS reservado
             FROM pre_vendas_itens i
             INNER JOIN pre_vendas p ON p.id = i.id_pre_venda
             WHERE i.id_empresa = ? AND i.id_produto = ? AND p.id <> ?
               AND (p.status = 'no_caixa' OR (p.status = 'aberta' AND p.validade >= ?))",
            [$idEmpresa, $idProduto, (int) $ignorarPreVenda, self::agora()]
        );

        return round((float) ($linha->reservado ?? 0), 3);
    }

    /** Próximo número da empresa. Chamar dentro da transação, depois de bloquear a empresa. */
    public function proximoNumero(int $idEmpresa): int
    {
        $linha = $this->prepareGetOne(
            'SELECT COALESCE(MAX(numero), 0) + 1 AS proximo FROM pre_vendas WHERE id_empresa = ?',
            [$idEmpresa]
        );

        return (int) ($linha->proximo ?? 1);
    }

    /** @param array<int, array<string, mixed>> $itens itens no formato de VendasEmSessaoRepository::montarItem */
    public function inserirItens(int $idEmpresa, int $idPreVenda, array $itens): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO pre_vendas_itens (id_pre_venda, id_empresa, id_produto, produto, unidade, quantidade, preco, tipo_preco, total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($itens as $item) {
            $stmt->execute([
                $idPreVenda, $idEmpresa, $item['id'], mb_substr((string) $item['produto'], 0, 255), $item['unidade'],
                $item['quantidade'], $item['preco'], $item['tipo_preco'], $item['total'],
            ]);
        }
    }

    /**
     * Hora da aplicação (PHP). As datas da pré-venda são gravadas e comparadas com ela, e não
     * com a hora do MySQL, que pode estar em outro fuso (no Docker o banco fica em UTC).
     */
    public static function agora(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Executa um UPDATE com parâmetros e devolve quantas linhas mudaram. */
    public function alterar(string $sql, array $parametros): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($parametros);
        return $stmt->rowCount();
    }

    /** Situação para exibição (aberta com validade vencida vira "expirada"). */
    public static function situacao(object $preVenda): string
    {
        if ($preVenda->status === self::ABERTA && strtotime((string) $preVenda->validade) < time()) {
            return self::EXPIRADA;
        }
        return (string) $preVenda->status;
    }

    public static function rotuloSituacao(string $situacao): array
    {
        return [
            self::ABERTA    => ['Aguardando caixa', 'warning'],
            self::NO_CAIXA  => ['No caixa', 'info'],
            self::FATURADA  => ['Faturada', 'success'],
            self::CANCELADA => ['Cancelada', 'secondary'],
            self::EXPIRADA  => ['Expirada', 'danger'],
        ][$situacao] ?? [$situacao, 'light'];
    }

    private const SELECT = "SELECT p.*, u.nome AS vendedor, c.nome AS cliente,
            c.cpf AS cliente_cpf, c.cnpj AS cliente_cnpj
        FROM pre_vendas p
        LEFT JOIN usuarios u ON u.id = p.id_vendedor
        LEFT JOIN clientes c ON c.id = p.id_cliente";

    private static function dataValida(string $data): ?string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $data);
        return $d && $d->format('Y-m-d') === $data ? $data : null;
    }
}
