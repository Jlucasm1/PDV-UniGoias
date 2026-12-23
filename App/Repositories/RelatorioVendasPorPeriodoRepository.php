<?php

namespace App\Repositories;

use App\Models\Venda;
use App\Services\RelatorioPDFService\GerarRelatorioDeVendasPorPeriodoPDFService;
use App\Services\RelatorioXlsService\GerarRelatorioDeVendasPorPeriodoXlsService;

class RelatorioVendasPorPeriodoRepository
{
    protected $venda;

    public function __construct()
    {
        $this->venda = new Venda();
    }

    /**
     * Fragmento opcional "AND vendas.id_usuario = ?" com o parâmetro já acumulado.
     * Mantém os valores fora do SQL (prepared statements) para evitar injeção.
     */
    private function filtroPorUsuario($idUsuario, array &$params): string
    {
        if ($idUsuario) {
            $params[] = (int) $idUsuario;
            return 'AND vendas.id_usuario = ? ';
        }
        return '';
    }

    public function totalVendidoPorMeioDePagamento(array $periodo, $idUsuario = false, $idEmpresa = false)
    {
        $params = [(int) $idEmpresa, $periodo['de'], $periodo['ate']];
        $filtroUsuario = $this->filtroPorUsuario($idUsuario, $params);

        return $this->venda->prepare(
            "SELECT meios_pagamentos.id AS idMeioPagamento,
            meios_pagamentos.legenda, SUM(vendas.valor) AS totalVendas FROM vendas
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            WHERE vendas.id_empresa = ?
            AND DATE(vendas.created_at) BETWEEN ? AND ? {$filtroUsuario}
            AND vendas.deleted_at IS NULL
            GROUP BY vendas.id_meio_pagamento",
            $params
        );
    }

    public function totalDasVendas(array $periodo, $idUsuario = false, $idEmpresa = false)
    {
        $params = [(int) $idEmpresa, $periodo['de'], $periodo['ate']];
        $filtroUsuario = $this->filtroPorUsuario($idUsuario, $params);

        $query = $this->venda->prepare(
            "SELECT SUM(valor) AS totalVendas FROM vendas WHERE id_empresa = ?
            AND DATE(vendas.created_at) BETWEEN ? AND ? {$filtroUsuario}
            AND vendas.deleted_at IS NULL",
            $params
        );

        return $query[0]->totalVendas;
    }

    public function gerarRelatioDeVendasPorPeriodoXls(array $periodo, $idUsuario = false, $idEmpresa = false)
    {
        $periodo = ['de' => $periodo['de'], 'ate' => $periodo['ate']];
        $vendas  = $this->vendasPorPeriodo($periodo, $idUsuario, $idEmpresa);

        $gerarXls = new GerarRelatorioDeVendasPorPeriodoXlsService();
        $gerarXls->setDiretorio('public/arquivos_temporarios');
        $gerarXls->setNomeDoArquivo('Relatorio de vendas por periodo' . $idEmpresa);
        $gerarXls->setPeriodo([
            'de'  => date('d/m/Y', strtotime($periodo['de'])),
            'ate' => date('d/m/Y', strtotime($periodo['ate']))
        ]);
        $gerarXls->gerarXsl($vendas);
    }

    public function vendasPorPeriodo(array $periodo, $idUsuario = false, $idEmpresa = false)
    {
        $params = [(int) $idEmpresa, $periodo['de'], $periodo['ate']];
        $filtroUsuario = $this->filtroPorUsuario($idUsuario, $params);

        return $this->venda->prepare(
            "SELECT produtos.imagem AS produtoImagem, produtos.nome AS produtoNome,
            vendas.id AS idVenda, vendas.valor, DATE_FORMAT(vendas.created_at, '%H:%i') AS hora,
            vendas.codigo_venda AS codigoVenda,
            DATE_FORMAT(vendas.created_at, '%d/%m/%Y') AS data,
            meios_pagamentos.legenda, usuarios.id, usuarios.nome AS nomeUsuario, usuarios.imagem,
            vendas.preco, vendas.quantidade, vendas.unidade, vendas.data_compensacao,
            produtos.id AS idProduto, produtos.nome AS nomeProduto,
            produtos.codigo AS produtoCodigo, produtos.descricao AS produtoDescricao
            FROM vendas
            INNER JOIN usuarios ON vendas.id_usuario = usuarios.id
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            LEFT JOIN produtos ON vendas.id_produto = produtos.id
            WHERE vendas.id_empresa = ?
            AND DATE(vendas.created_at) BETWEEN ? AND ? {$filtroUsuario}
            AND vendas.deleted_at IS NULL
            ORDER BY vendas.created_at DESC",
            $params
        );
    }

    public function agrupamentoDeVendasPorPeriodo(array $periodo, $idUsuario = false, $idEmpresa = false)
    {
        $params = [(int) $idEmpresa, $periodo['de'], $periodo['ate']];
        $filtroUsuario = $this->filtroPorUsuario($idUsuario, $params);

        return $this->venda->prepare(
            "SELECT COUNT(*) AS produtosNaVenda, SUM(vendas.valor) AS total,
            vendas.id AS idVenda, vendas.valor, DATE_FORMAT(vendas.created_at, '%H:%i') AS hora,
            vendas.codigo_venda AS codigoVenda,
            DATE_FORMAT(vendas.created_at, '%d/%m/%Y') AS data,
            meios_pagamentos.legenda, usuarios.id, usuarios.nome AS nomeUsuario, usuarios.imagem,
            vendas.preco, vendas.quantidade, vendas.unidade, vendas.data_compensacao
            FROM vendas
            INNER JOIN usuarios ON vendas.id_usuario = usuarios.id
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            WHERE vendas.id_empresa = ?
            AND DATE(vendas.created_at) BETWEEN ? AND ? {$filtroUsuario}
            AND vendas.deleted_at IS NULL
            GROUP BY vendas.codigo_venda
            ORDER BY vendas.created_at DESC",
            $params
        );
    }

    // ✅ CORRIGIDO — parâmetro obrigatório estava depois do opcional (fatal no PHP 8)
    public function itensDaVenda($idEmpresa, $codigoVenda = false)
    {
        return $this->venda->prepare(
            "SELECT produtos.imagem AS produtoImagem, produtos.nome AS produtoNome,
            vendas.id AS idVenda, vendas.valor, DATE_FORMAT(vendas.created_at, '%H:%i') AS hora,
            vendas.codigo_venda AS codigoVenda,
            DATE_FORMAT(vendas.created_at, '%d/%m/%Y') AS data,
            meios_pagamentos.legenda, usuarios.id, usuarios.nome AS nomeUsuario, usuarios.imagem,
            vendas.preco, vendas.quantidade, vendas.unidade, vendas.data_compensacao,
            produtos.id AS idProduto, produtos.nome AS nomeProduto,
            produtos.codigo AS produtoCodigo, produtos.descricao AS produtoDescricao
            FROM vendas
            INNER JOIN usuarios ON vendas.id_usuario = usuarios.id
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            LEFT JOIN produtos ON vendas.id_produto = produtos.id
            WHERE vendas.id_empresa = ?
            AND vendas.codigo_venda = ?
            AND vendas.deleted_at IS NULL
            ORDER BY vendas.created_at DESC",
            [(int) $idEmpresa, (string) $codigoVenda]
        );
    }

    public function detalhesDePagamentoItensDaVenda($idEmpresa, $codigoVenda)
    {
        $resultado = $this->venda->prepare(
            "SELECT usuarios.nome AS nomeUsuario, codigo_venda,
            id_meio_pagamento, legenda as meioPagamento,
            SUM(valor) AS total, valor_recebido,
            valor_recebido - SUM(valor) AS troco FROM vendas
            INNER JOIN meios_pagamentos ON vendas.id_meio_pagamento = meios_pagamentos.id
            INNER JOIN usuarios ON vendas.id_usuario = usuarios.id
            WHERE vendas.id_empresa = ?
            AND codigo_venda = ?",
            [(int) $idEmpresa, (string) $codigoVenda]
        );

        return $resultado[0] ?? (object) [
            'nomeUsuario' => null,
            'codigo_venda' => null,
            'id_meio_pagamento' => null,
            'meioPagamento' => null,
            'total' => 0,
            'valor_recebido' => 0,
            'troco' => 0,
        ];
    }

    // ✅ CORRIGIDO — $empresa era required depois de opcionais (fatal no PHP 8)
    public function gerarRelatioDeVendasPorPeriodoPDF(array $periodo, $idUsuario = false, $idEmpresa = false, $empresa = null)
    {
        $periodo = ['de' => $periodo['de'], 'ate' => $periodo['ate']];
        $vendas  = $this->vendasPorPeriodo($periodo, $idUsuario, $idEmpresa);

        $pdfService = new GerarRelatorioDeVendasPorPeriodoPDFService();
        $pdfService->setDiretorio('public/arquivos_temporarios');
        $pdfService->setNomeDoArquivo('Relatorio de vendas por periodo' . $idEmpresa);
        $pdfService->setPeriodo([
            'de'  => date('d/m/Y', strtotime($periodo['de'])),
            'ate' => date('d/m/Y', strtotime($periodo['ate']))
        ]);
        $pdfService->setTotalVendas($this->totalDasVendas($periodo, $idUsuario, $idEmpresa));
        $pdfService->setEmpresa($empresa);
        $pdfService->gerarPDF($vendas);
    }

    public function periodoDisponivelParaConsulta($idEmpresa)
    {
        $query = $this->venda->prepareGetOne(
            "SELECT DATE_FORMAT(created_at, '%d/%m/%Y') AS primeiraVenda,
            (SELECT DATE_FORMAT(created_at, '%d/%m/%Y') FROM vendas WHERE
            id_empresa = ?
            AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 1) AS ultimaVenda
            FROM vendas WHERE id_empresa = ?
            AND deleted_at IS NULL ORDER BY created_at ASC LIMIT 1",
            [(int) $idEmpresa, (int) $idEmpresa]
        );

        if (!isset($query->primeiraVenda) || !isset($query->ultimaVenda)) {
            return (object) ['primeiraVenda' => null, 'ultimaVenda' => null];
        }

        return $query;
    }
}
