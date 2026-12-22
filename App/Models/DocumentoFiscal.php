<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Documento fiscal de cada venda (uma linha por venda): tributação CBS/IBS pela calculadora oficial
 * e a emissão NF-e/NFC-e (número, chave, protocolo e XMLs).
 * status_transmissao: nao_transmitido, autorizada, rejeitada, pendente, contingencia, denegada, cancelada.
 */
class DocumentoFiscal extends Model
{
    protected string $table      = 'documentos_fiscais';
    protected bool   $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function daVenda(int $idEmpresa, string $codigoVenda): ?object
    {
        return $this->prepareGetOne(
            "SELECT * FROM documentos_fiscais WHERE id_empresa = ? AND codigo_venda = ?",
            [$idEmpresa, $codigoVenda]
        );
    }

    /** Itens ativos da venda com o cadastro fiscal atual do produto. */
    public function itensDaVenda(int $idEmpresa, string $codigoVenda): array
    {
        return $this->prepare(
            "SELECT v.id, v.id_produto, v.quantidade, v.unidade, v.preco, v.valor, v.desconto, v.created_at,
                    v.id_cliente, v.id_meio_pagamento, v.valor_recebido, v.troco, v.id_usuario,
                    p.nome AS produto_nome, p.codigo AS produto_codigo, p.codigo_interno, p.ncm, p.cclasstrib,
                    p.aliquota_icms, p.cfop, p.origem, p.cst_icms, p.reducao_bc_icms, p.cbenef, p.cst_pis_cofins
             FROM vendas v
             INNER JOIN produtos p ON p.id = v.id_produto
             WHERE v.id_empresa = ? AND v.codigo_venda = ? AND v.deleted_at IS NULL
             ORDER BY v.id",
            [$idEmpresa, $codigoVenda]
        );
    }

    public function pendentes(int $idEmpresa, int $limite = 100): array
    {
        return $this->prepare(
            "SELECT codigo_venda FROM documentos_fiscais
             WHERE id_empresa = ? AND status_tributacao IN ('pendente', 'erro')
             ORDER BY id LIMIT " . (int) $limite,
            [$idEmpresa]
        );
    }

    /** @return array<string, int> status => quantidade */
    public function resumoPorStatus(int $idEmpresa): array
    {
        $linhas = $this->prepare(
            "SELECT status_tributacao, COUNT(*) AS qtd FROM documentos_fiscais
             WHERE id_empresa = ? GROUP BY status_tributacao",
            [$idEmpresa]
        );
        return array_column(array_map(fn($l) => (array) $l, $linhas), 'qtd', 'status_tributacao');
    }

    public function listar(int $idEmpresa, ?string $status = null, int $limite = 200): array
    {
        $sql = "SELECT d.id, d.codigo_venda, d.status_tributacao, d.status_transmissao, d.mensagem,
                       d.dh_fato_gerador, d.v_bc_ibscbs, d.v_cbs, d.v_ibs_uf, d.v_ibs_mun, d.v_ibs,
                       d.versao_calculadora, d.tentativas, (d.grupo_ibscbs_xml IS NOT NULL) AS tem_xml,
                       d.modelo, d.serie, d.numero, d.chave, d.protocolo, d.ambiente, d.tp_emis, d.c_stat, d.x_motivo,
                       (d.xml_autorizado IS NOT NULL OR d.xml_assinado IS NOT NULL) AS tem_nota,
                       (SELECT SUM(v.valor) FROM vendas v
                             WHERE v.id_empresa = d.id_empresa AND v.codigo_venda = d.codigo_venda
                               AND v.deleted_at IS NULL) AS total_venda
                FROM documentos_fiscais d WHERE d.id_empresa = ?";
        $params = [$idEmpresa];
        if ($status) {
            $sql .= " AND d.status_tributacao = ?";
            $params[] = $status;
        }
        return $this->prepare($sql . " ORDER BY d.id DESC LIMIT " . (int) $limite, $params);
    }

    /**
     * Grava/atualiza o resultado da calculadora e replica os valores nos itens da venda.
     */
    public function registrar(int $idEmpresa, string $codigoVenda, \DateTimeImmutable $fatoGerador, array $resultado): void
    {
        $tot = $resultado['totais'] ?? [];
        $stmt = $this->db->prepare(
            "INSERT INTO documentos_fiscais
                (id_empresa, codigo_venda, modelo, status_tributacao, mensagem, dh_fato_gerador,
                 v_bc_ibscbs, v_cbs, v_ibs_uf, v_ibs_mun, v_ibs, versao_calculadora,
                 requisicao_json, resposta_json, grupo_ibscbs_xml, tentativas, created_at, updated_at)
             VALUES (?, ?, 65, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                status_tributacao = VALUES(status_tributacao), mensagem = VALUES(mensagem),
                v_bc_ibscbs = VALUES(v_bc_ibscbs), v_cbs = VALUES(v_cbs), v_ibs_uf = VALUES(v_ibs_uf),
                v_ibs_mun = VALUES(v_ibs_mun), v_ibs = VALUES(v_ibs),
                versao_calculadora = VALUES(versao_calculadora), requisicao_json = VALUES(requisicao_json),
                resposta_json = VALUES(resposta_json), grupo_ibscbs_xml = VALUES(grupo_ibscbs_xml),
                tentativas = tentativas + 1, updated_at = NOW()"
        );
        $stmt->execute([
            $idEmpresa,
            $codigoVenda,
            $resultado['status'],
            $resultado['mensagem'],
            $fatoGerador->format('Y-m-d H:i:s'),
            $tot['v_bc'] ?? null,
            $tot['v_cbs'] ?? null,
            $tot['v_ibs_uf'] ?? null,
            $tot['v_ibs_mun'] ?? null,
            $tot['v_ibs'] ?? null,
            $resultado['versao'] ?? null,
            $resultado['requisicao'] ? json_encode($resultado['requisicao'], JSON_UNESCAPED_UNICODE) : null,
            $resultado['resposta'] ?? null,
            $resultado['grupo_xml'] ?? null,
        ]);

        $item = $this->db->prepare(
            "UPDATE vendas SET cclasstrib = ?, v_bc_ibscbs = ?, v_cbs = ?, v_ibs = ?
             WHERE id = ? AND id_empresa = ?"
        );
        foreach ($resultado['itens'] ?? [] as $linha) {
            $item->execute([$linha['cclasstrib'], $linha['v_bc'], $linha['v_cbs'], $linha['v_ibs'], $linha['id_venda'], $idEmpresa]);
        }
    }

    public const TRANSMISSAO_AUTORIZADA   = 'autorizada';
    public const TRANSMISSAO_REJEITADA    = 'rejeitada';
    public const TRANSMISSAO_PENDENTE     = 'pendente';
    public const TRANSMISSAO_CONTINGENCIA = 'contingencia';
    public const TRANSMISSAO_DENEGADA     = 'denegada';
    public const TRANSMISSAO_CANCELADA    = 'cancelada';

    private const CAMPOS_EMISSAO = [
        'modelo', 'serie', 'numero', 'chave', 'protocolo', 'ambiente', 'tp_emis', 'c_stat', 'x_motivo',
        'status_transmissao', 'xml_assinado', 'xml_autorizado', 'dh_autorizacao', 'xml_cancelamento',
        'justificativa_cancelamento',
    ];

    /** Atualiza os dados de emissão do documento da venda (cria a linha se a tributação ainda não a criou). */
    public function atualizarEmissao(int $idEmpresa, string $codigoVenda, array $campos): void
    {
        $campos = array_intersect_key($campos, array_flip(self::CAMPOS_EMISSAO));
        if (!$campos) {
            return;
        }
        if (!$this->daVenda($idEmpresa, $codigoVenda)) {
            $this->db->prepare(
                "INSERT INTO documentos_fiscais (id_empresa, codigo_venda, status_tributacao, dh_fato_gerador, created_at, updated_at)
                 VALUES (?, ?, 'pendente', NOW(), NOW(), NOW())"
            )->execute([$idEmpresa, $codigoVenda]);
        }
        $sets = implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($campos)));
        $this->db->prepare("UPDATE documentos_fiscais SET {$sets}, updated_at = NOW() WHERE id_empresa = ? AND codigo_venda = ?")
            ->execute(array_merge(array_values($campos), [$idEmpresa, $codigoVenda]));
    }

    /** Vendas cuja nota ainda precisa ser transmitida (falha de comunicação, contingência ou rejeição). */
    public function paraTransmitir(int $idEmpresa, int $limite = 50): array
    {
        return $this->prepare(
            "SELECT codigo_venda, status_transmissao FROM documentos_fiscais
             WHERE id_empresa = ? AND status_transmissao IN ('pendente', 'contingencia', 'rejeitada')
             ORDER BY id LIMIT " . (int) $limite,
            [$idEmpresa]
        );
    }

    /** Maior número já atribuído no modelo/série (para não deixar a numeração voltar). */
    public function maiorNumero(int $idEmpresa, int $modelo, int $serie): int
    {
        $linha = $this->prepareGetOne(
            "SELECT MAX(numero) AS n FROM documentos_fiscais WHERE id_empresa = ? AND modelo = ? AND serie = ?",
            [$idEmpresa, $modelo, $serie]
        );
        return (int) ($linha->n ?? 0);
    }

    public function resumoTransmissao(int $idEmpresa): array
    {
        $linhas = $this->prepare(
            "SELECT status_transmissao, COUNT(*) AS qtd FROM documentos_fiscais WHERE id_empresa = ? GROUP BY status_transmissao",
            [$idEmpresa]
        );
        return array_column(array_map(fn($l) => (array) $l, $linhas), 'qtd', 'status_transmissao');
    }
}
