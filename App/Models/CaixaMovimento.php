<?php

namespace App\Models;

use System\Model\Model;

/**
 * Sangria (retirada de dinheiro da gaveta) e suprimento (reforço de troco) de uma sessão de caixa.
 * Não há exclusão: um lançamento errado é corrigido com o movimento contrário, para manter a trilha.
 */
class CaixaMovimento extends Model
{
    public const SANGRIA    = 'sangria';
    public const SUPRIMENTO = 'suprimento';
    public const TIPOS      = [self::SANGRIA, self::SUPRIMENTO];

    protected string $table      = 'caixa_movimentos';
    protected bool   $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        new Caixa(); // garante as tabelas do caixa
    }

    /** Movimentos da sessão, com o nome de quem registrou. */
    public function daSessao(int $idEmpresa, int $idSessao): array
    {
        return $this->prepare(
            "SELECT m.id, m.tipo, m.valor, m.motivo, m.created_at, u.nome AS usuario_nome
             FROM caixa_movimentos m
             INNER JOIN usuarios u ON u.id = m.id_usuario
             WHERE m.id_empresa = ? AND m.id_caixa_sessao = ?
             ORDER BY m.id",
            [$idEmpresa, $idSessao]
        );
    }

    /** Totais por tipo da sessão: tipo => {total, qtd}. */
    public function totaisDaSessao(int $idEmpresa, int $idSessao): array
    {
        return $this->prepare(
            "SELECT tipo, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
             FROM caixa_movimentos WHERE id_empresa = ? AND id_caixa_sessao = ?
             GROUP BY tipo",
            [$idEmpresa, $idSessao]
        );
    }

    /** Um movimento da empresa com caixa, operador da sessão e quem registrou (para o comprovante). */
    public function daEmpresa(int $idEmpresa, int $id): ?object
    {
        return $this->prepareGetOne(
            "SELECT m.*, u.nome AS usuario_nome, cs.id_usuario AS id_operador, op.nome AS operador_nome,
                    c.nome AS caixa_nome, cs.aberto_em
             FROM caixa_movimentos m
             INNER JOIN usuarios u ON u.id = m.id_usuario
             INNER JOIN caixa_sessoes cs ON cs.id = m.id_caixa_sessao
             INNER JOIN usuarios op ON op.id = cs.id_usuario
             INNER JOIN caixas c ON c.id = cs.id_caixa
             WHERE m.id_empresa = ? AND m.id = ?",
            [$idEmpresa, $id]
        );
    }
}
