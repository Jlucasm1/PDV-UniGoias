<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class Produto extends Model
{
    protected string $table      = 'produtos';
    protected bool   $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /**
     * Produto ativo pertencente à empresa (nunca de outra empresa).
     */
    public function daEmpresa(int $idEmpresa, int $idProduto, bool $bloquearParaAtualizacao = false): ?object
    {
        if ($idEmpresa <= 0 || $idProduto <= 0) {
            return null;
        }

        return $this->prepareGetOne(
            "SELECT * FROM produtos
             WHERE id = ? AND id_empresa = ? AND deleted_at IS NULL"
            . ($bloquearParaAtualizacao ? ' FOR UPDATE' : ''),
            [$idProduto, $idEmpresa]
        );
    }

    /**
     * Busca exata por código de barras ou código interno (leitor no PDV).
     */
    public function porCodigoExatoNoPdv(int $idEmpresa, string $codigo): ?object
    {
        $codigo = trim($codigo);
        if ($idEmpresa <= 0 || $codigo === '') {
            return null;
        }

        return $this->prepareGetOne(
            "SELECT * FROM produtos
             WHERE id_empresa = ? AND deleted_at IS NULL AND mostrar_em_vendas = 1
               AND (codigo = ? OR codigo_interno = ?)
             ORDER BY (codigo = ?) DESC
             LIMIT 1",
            [$idEmpresa, $codigo, $codigo, $codigo]
        );
    }

    /**
     * Baixa atômica: só debita se houver saldo. Retorna false se o estoque não cobre a venda.
     */
    public function baixarEstoque(int $idEmpresa, int $idProduto, float $quantidade): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE produtos SET quantidade = quantidade - ?
             WHERE id = ? AND id_empresa = ? AND ativar_quantidade = 1 AND quantidade >= ?"
        );
        $stmt->execute([$quantidade, $idProduto, $idEmpresa, $quantidade]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Devolve ao estoque a quantidade de uma venda cancelada.
     */
    public function estornarEstoque(int $idEmpresa, int $idProduto, float $quantidade): void
    {
        $stmt = $this->db->prepare(
            "UPDATE produtos SET quantidade = quantidade + ?
             WHERE id = ? AND id_empresa = ? AND ativar_quantidade = 1"
        );
        $stmt->execute([$quantidade, $idProduto, $idEmpresa]);
    }

    /**
     * Produtos da empresa (com filtro de nome opcional)
     */
    public function produtos(int $idEmpresa, $nome = false): array
    {
        if ($idEmpresa <= 0) {
            return [];
        }

        $sql    = "SELECT * FROM produtos WHERE id_empresa = ? AND deleted_at IS NULL";
        $params = [$idEmpresa];
        if ($nome) {
            $sql     .= " AND nome LIKE ?";
            $params[] = '%' . $nome . '%';
        }

        return $this->prepare($sql . " ORDER BY nome", $params);
    }

    /**
     * Produtos visíveis no PDV (filtra por nome, código de barras ou código interno)
     */
    public function produtosNoPdv(int $idEmpresa, $nome = false): array
    {
        if ($idEmpresa <= 0) {
            return [];
        }

        $sql    = "SELECT * FROM produtos WHERE id_empresa = ? AND deleted_at IS NULL AND mostrar_em_vendas = 1";
        $params = [$idEmpresa];
        if ($nome) {
            $sql     .= " AND (nome LIKE ? OR codigo = ? OR codigo_interno = ?)";
            array_push($params, '%' . $nome . '%', $nome, $nome);
        }

        return $this->prepare($sql . " ORDER BY nome", $params);
    }

    /**
     * Busca por código de barras no PDV
     */
    public function produtosNoPdvFiltrarPorCodigoDeBarra(int $idEmpresa, $codigo = false): array
    {
        if ($idEmpresa <= 0) {
            return [];
        }

        $sql    = "SELECT * FROM produtos WHERE id_empresa = ? AND deleted_at IS NULL AND mostrar_em_vendas = 1";
        $params = [$idEmpresa];
        if ($codigo) {
            $sql     .= " AND (codigo LIKE ? OR codigo_interno = ?)";
            array_push($params, '%' . $codigo . '%', $codigo);
        }

        return $this->prepare($sql . " ORDER BY nome", $params);
    }

    /**
     * Busca produto por coluna específica
     */
    public function getBy(int $idEmpresa, ?string $column = null, $value = null): array
    {
        $sql  = "SELECT * FROM produtos WHERE id_empresa = :id_empresa AND deleted_at IS NULL";
        $data = [':id_empresa' => $idEmpresa];

        if ($column !== null && $value !== null) {
            $sql  .= " AND {$column} = :colval";
            $data[':colval'] = $value;
        }

        return $this->prepare($sql, $data);
    }

    public function quantidadeDeProdutosCadastrados(int $idEmpresa): object
    {
        if ($idEmpresa <= 0) {
            return (object)['ativos' => 0, 'inativos' => 0];
        }

        $ativos   = $this->queryGetOne("SELECT COUNT(*) qtd FROM produtos WHERE id_empresa = {$idEmpresa} AND deleted_at IS NULL");
        $inativos = $this->queryGetOne("SELECT COUNT(*) qtd FROM produtos WHERE id_empresa = {$idEmpresa} AND deleted_at IS NOT NULL");
        return (object)['ativos' => $ativos->qtd ?? 0, 'inativos' => $inativos->qtd ?? 0];
    }

    public function informacaoesGeraisDosProdutos(int $idEmpresa): object
    {
        if ($idEmpresa <= 0) {
            return (object) ['maisCaro' => 0, 'maisBarato' => 0];
        }

        return $this->queryGetOne("
            SELECT MAX(preco) AS maisCaro, MIN(preco) AS maisBarato
            FROM produtos WHERE id_empresa = {$idEmpresa} AND deleted_at IS NULL
        ");
    }

    /**
     * Decrementa estoque após venda
     */
    public function decrementaQuantidadeProduto(int $idProduto, float $quantidadeVendida): void
    {
        $produto = $this->find($idProduto);
        if ($produto && $produto->ativar_quantidade && $quantidadeVendida <= $produto->quantidade) {
            $nova = $produto->quantidade - $quantidadeVendida;
            $this->update(['quantidade' => $nova], $idProduto);
        }
    }
}
