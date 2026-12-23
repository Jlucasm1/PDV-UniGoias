<?php

namespace App\Controllers\Concerns;

use App\Models\CaixaSessao;
use App\Models\PreVenda;
use App\Models\Produto;
use App\Services\Crediario\CrediarioService;
use App\Services\Fiscal\ComprovanteVenda;
use App\Services\Fiscal\Nfe\EmissorNfeService;
use App\Services\Fiscal\TributacaoRtcService;
use App\Services\Pdv\FinalizarVendaService;
use App\Services\Pdv\PrecificacaoPdv;
use App\Services\PreVenda\PreVendaService;
use System\Session\Session;
use System\Session\Token;

/**
 * Ações do carrinho comuns ao PDV Padrão e ao PDV Diferencial.
 * Requer as propriedades $idEmpresa, $idUsuario e $vendasEmSessaoRepository.
 */
trait OperacoesFrenteCaixa
{
    public function colocarProdutosNaMesa($idProduto): void
    {
        $idProduto = (int) $idProduto;
        if ($idProduto <= 0) {
            $this->responderJson(['status' => false, 'message' => 'Produto inválido']);
            return;
        }

        $this->responderJson(json_decode($this->vendasEmSessaoRepository->colocarProdutosNaMesa($idProduto), true));
    }

    /**
     * Leitor de código de barras: aceita "codigo" ou "quantidade*codigo" (ex.: 2,5*7891234567890).
     */
    public function adicionarPorCodigo(): void
    {
        $entrada = trim((string) ($_POST['codigo'] ?? ''));
        if ($entrada === '') {
            $this->responderJson(['status' => false, 'message' => 'Informe o código do produto.']);
            return;
        }

        $quantidade = 1.0;
        if (strpos($entrada, '*') !== false) {
            [$qtdTexto, $entrada] = array_map('trim', explode('*', $entrada, 2));
            $quantidade = PrecificacaoPdv::parseQuantidade($qtdTexto);
            if ($quantidade === null) {
                $this->responderJson(['status' => false, 'message' => 'Quantidade inválida antes do "*".']);
                return;
            }
        }

        $produto = (new Produto())->porCodigoExatoNoPdv($this->idEmpresa, $entrada);
        if (!$produto) {
            $this->responderJson(['status' => false, 'message' => "Nenhum produto com o código \"{$entrada}\"."]);
            return;
        }

        $this->responderJson(json_decode(
            $this->vendasEmSessaoRepository->colocarProdutosNaMesa((int) $produto->id, $quantidade),
            true
        ));
    }

    public function obterProdutosDaMesa(?string $posicaoProduto = null): void
    {
        echo $this->vendasEmSessaoRepository->obterProdutosDaMesa($posicaoProduto);
    }

    public function alterarAquantidadeDeUmProdutoNaMesa($idProduto, $quantidade): void
    {
        $idProduto = (int) $idProduto;
        if ($idProduto <= 0) {
            $this->responderJson(['status' => false, 'quantidade_insuficiente' => false, 'message' => 'Parâmetros inválidos']);
            return;
        }

        $this->responderJson($this->vendasEmSessaoRepository->alterarAquantidadeDeUmProdutoNaMesa($idProduto, (string) $quantidade));
    }

    public function retirarProdutoDaMesa($idProduto): void
    {
        $this->vendasEmSessaoRepository->retirarProdutoDaMesa((int) $idProduto);
        $this->responderJson(['status' => true]);
    }

    public function obterValorTotalDosProdutosNaMesa(): void
    {
        echo $this->vendasEmSessaoRepository->obterValorTotalDosProdutosNaMesa();
    }

    public function aplicarDesconto(): void
    {
        $valor = formataValorMoedaParaGravacao((string) ($_POST['desconto'] ?? '0'));
        $this->responderJson($this->vendasEmSessaoRepository->aplicarDesconto((float) $valor));
    }

    public function calcularTroco(string $valorRecebido): void
    {
        $valor = out64($valorRecebido);
        $valor = trim(str_replace(['R$', '.'], '', $valor ?: ''));
        echo $this->vendasEmSessaoRepository->calcularTroco(formataValorMoedaParaGravacao($valor));
    }

    /**
     * Situação de crédito do cliente (limite, saldo, disponível, bloqueio) para venda a prazo.
     */
    public function creditoCliente($idCliente): void
    {
        $situacao = (new CrediarioService())->situacao($this->idEmpresa, (int) $idCliente);
        $situacao['max_parcelas'] = CrediarioService::maxParcelas();
        $situacao['prazo_maximo_dias'] = CrediarioService::prazoMaximoDias();
        $this->responderJson($situacao);
    }

    /**
     * Fecha a venda do carrinho, calcula CBS/IBS na Calculadora RTC e monta o comprovante.
     *
     * @return array{status: bool, message?: string, nota_fiscal?: array}
     */
    protected function finalizarVendaDoCarrinho(int $idUsuarioVenda): array
    {
        $token = (string) ($_POST['_token'] ?? '');
        if (!Token::validate($token)) {
            return ['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.'];
        }

        if (!empty($_POST['emitir_nfe']) && (int) ($_POST['id_cliente'] ?? 0) <= 0) {
            return ['status' => false, 'message' => 'NF-e (modelo 55) exige o cliente identificado. Selecione o cliente ou desmarque a NF-e.'];
        }

        $valorRecebido = trim((string) ($_POST['valor_recebido'] ?? ''));
        $valorRecebido = $valorRecebido === '' ? null : (float) formataValorMoedaParaGravacao($valorRecebido);

        $resultado = (new FinalizarVendaService($this->vendasEmSessaoRepository))->finalizar([
            'id_empresa'        => $this->idEmpresa,
            'id_usuario'        => $idUsuarioVenda,
            'id_meio_pagamento' => (int) ($_POST['id_meio_pagamento'] ?? 0),
            'id_cliente'        => (int) ($_POST['id_cliente'] ?? 0) ?: null,
            'id_caixa_sessao'   => (int) Session::get('idCaixaSessao') ?: null,
            'data_compensacao'  => $_POST['data_compensacao'] ?? null,
            'valor_recebido'    => $valorRecebido,
            'id_pre_venda'      => $this->vendasEmSessaoRepository->preVendaImportada(),
            'id_operador'       => $this->idUsuario,
            'crediario'         => [
                'parcelas'            => $_POST['crediario_parcelas'] ?? 1,
                'primeiro_vencimento' => $_POST['crediario_primeiro_vencimento'] ?? null,
                'intervalo_dias'      => $_POST['crediario_intervalo_dias'] ?? 30,
            ],
        ]);

        if (!$resultado['status']) {
            return $resultado;
        }

        (new CaixaSessao())->atualizarAtividade($this->idEmpresa, $this->idUsuario);

        // Fora da transação da venda: se a calculadora falhar, a venda já está salva e o
        // cálculo fica pendente para reprocessamento.
        try {
            $tributacao = (new TributacaoRtcService())->calcularVenda($this->idEmpresa, $resultado['codigo_venda']);
        } catch (\Throwable $e) {
            error_log('[PDV] Falha na tributação CBS/IBS: ' . $e->getMessage());
            $tributacao = ['status' => TributacaoRtcService::PENDENTE, 'mensagem' => 'Tributação será reprocessada.', 'itens' => [], 'totais' => null];
        }

        // NFC-e (consumidor) ou NF-e (cliente com IE ou pedido pelo operador). Falha na emissão
        // não desfaz a venda: o documento fica pendente/rejeitado para retransmitir no menu Fiscal.
        $emissao = null;
        try {
            $emissao = (new EmissorNfeService())->emitirVenda(
                $this->idEmpresa,
                (string) $resultado['codigo_venda'],
                !empty($_POST['emitir_nfe'])
            );
            if (($emissao['status'] ?? '') === 'nao_configurado') {
                $emissao = null;
            }
        } catch (\Throwable $e) {
            error_log('[PDV] Emissão NF-e/NFC-e: ' . $e->getMessage());
            $emissao = ['status' => 'pendente', 'mensagem' => 'Nota não emitida agora: transmita no menu Fiscal.'];
        }

        $nota = ComprovanteVenda::montar($this->idEmpresa, $resultado, $tributacao, $resultado['meio'] ?? null, $emissao);

        return ['status' => true, 'nota_fiscal' => $nota];
    }

    /* ------------------------------------------------------------------
     * Venda balcão: importar no caixa a pré-venda montada pelo vendedor
     * ------------------------------------------------------------------ */

    /** Pré-vendas que este caixa pode importar (e a que já está importada). */
    public function preVendasPendentes(): void
    {
        $idCaixaSessao = (int) Session::get('idCaixaSessao');
        $lista = array_map(
            fn($p) => PreVendaService::resumo($p),
            (new PreVenda())->pendentesParaCaixa($this->idEmpresa, $this->idUsuario, $idCaixaSessao ?: null)
        );

        $this->responderJson([
            'status'     => true,
            'importada'  => $this->vendasEmSessaoRepository->preVendaImportada(),
            'pre_vendas' => $lista,
        ]);
    }

    public function importarPreVenda(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            $this->responderJson(['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.']);
            return;
        }

        $numero = (int) preg_replace('/\D/', '', (string) ($_POST['numero'] ?? ''));
        if ($numero <= 0) {
            $this->responderJson(['status' => false, 'message' => 'Informe o número da pré-venda.']);
            return;
        }

        $resultado = (new PreVendaService())->importar(
            $this->idEmpresa, $numero, (int) Session::get('idCaixaSessao') ?: null, $this->idUsuario, $this->vendasEmSessaoRepository
        );
        if ($resultado['status']) {
            (new CaixaSessao())->atualizarAtividade($this->idEmpresa, $this->idUsuario);
        }
        $this->responderJson($resultado);
    }

    public function desfazerPreVenda(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            $this->responderJson(['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.']);
            return;
        }

        $this->responderJson((new PreVendaService())->desfazerImportacao(
            $this->idEmpresa, (int) Session::get('idCaixaSessao') ?: null, $this->idUsuario, $this->vendasEmSessaoRepository
        ));
    }

    /** Pré-venda importada no carrinho, para a faixa de aviso do PDV. */
    protected function preVendaDoCarrinho(): ?array
    {
        $id = $this->vendasEmSessaoRepository->preVendaImportada();
        $preVenda = $id ? (new PreVenda())->daEmpresa($this->idEmpresa, $id) : null;
        return $preVenda ? PreVendaService::resumo($preVenda) : null;
    }

    protected function responderJson($payload): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
