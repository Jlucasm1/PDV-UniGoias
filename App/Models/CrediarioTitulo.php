<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Parcela (título a receber) de uma venda no crediário.
 */
class CrediarioTitulo extends Model
{
    protected string $table      = 'crediario_titulos';
    protected bool   $timestamps = true;

    public const ABERTO    = 'aberto';
    public const PAGO      = 'pago';
    public const CANCELADO = 'cancelado';

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    /** Principal ainda devido pelo cliente (sem encargos). */
    public function saldoDevedor(int $idEmpresa, int $idCliente): float
    {
        $linha = $this->prepareGetOne(
            "SELECT COALESCE(SUM(valor - valor_pago_principal), 0) AS saldo
             FROM crediario_titulos
             WHERE id_empresa = ? AND id_cliente = ? AND status = 'aberto'",
            [$idEmpresa, $idCliente]
        );
        return round((float) ($linha->saldo ?? 0), 2);
    }

    /** Títulos em aberto vencidos há mais de N dias. */
    public function vencidos(int $idEmpresa, int $idCliente, int $toleranciaDias = 0): array
    {
        return $this->prepare(
            "SELECT * FROM crediario_titulos
             WHERE id_empresa = ? AND id_cliente = ? AND status = 'aberto'
               AND vencimento < DATE_SUB(CURDATE(), INTERVAL ? DAY)
             ORDER BY vencimento",
            [$idEmpresa, $idCliente, max(0, $toleranciaDias)]
        );
    }

    /** Títulos em aberto do cliente, do mais antigo ao mais novo. */
    public function abertos(int $idEmpresa, int $idCliente, bool $bloquear = false): array
    {
        return $this->prepare(
            "SELECT * FROM crediario_titulos
             WHERE id_empresa = ? AND id_cliente = ? AND status = 'aberto'
             ORDER BY vencimento, id" . ($bloquear ? ' FOR UPDATE' : ''),
            [$idEmpresa, $idCliente]
        );
    }

    public function daVenda(int $idEmpresa, string $codigoVenda, bool $bloquear = false): array
    {
        return $this->prepare(
            "SELECT * FROM crediario_titulos
             WHERE id_empresa = ? AND codigo_venda = ?
             ORDER BY numero_parcela" . ($bloquear ? ' FOR UPDATE' : ''),
            [$idEmpresa, $codigoVenda]
        );
    }

    public function historico(int $idEmpresa, int $idCliente, int $limite = 100): array
    {
        return $this->prepare(
            "SELECT * FROM crediario_titulos
             WHERE id_empresa = ? AND id_cliente = ?
             ORDER BY (status = 'aberto') DESC, vencimento DESC, id DESC
             LIMIT " . (int) $limite,
            [$idEmpresa, $idCliente]
        );
    }

    /** Resumo da carteira: clientes com saldo, vencido e limite. */
    public function carteira(int $idEmpresa): array
    {
        return $this->prepare(
            "SELECT c.id, c.nome, c.cpf, c.cnpj, c.limite_credito, c.credito_bloqueado,
                    COALESCE(SUM(CASE WHEN t.status = 'aberto' THEN t.valor - t.valor_pago_principal END), 0) AS saldo,
                    COALESCE(SUM(CASE WHEN t.status = 'aberto' AND t.vencimento < CURDATE()
                                      THEN t.valor - t.valor_pago_principal END), 0) AS vencido,
                    MIN(CASE WHEN t.status = 'aberto' THEN t.vencimento END) AS proximo_vencimento
             FROM clientes c
             LEFT JOIN crediario_titulos t ON t.id_cliente = c.id AND t.id_empresa = c.id_empresa
             WHERE c.id_empresa = ? AND c.deleted_at IS NULL
               AND (c.limite_credito > 0 OR t.id IS NOT NULL)
             GROUP BY c.id, c.nome, c.cpf, c.cnpj, c.limite_credito, c.credito_bloqueado
             ORDER BY vencido DESC, saldo DESC, c.nome",
            [$idEmpresa]
        );
    }
}
