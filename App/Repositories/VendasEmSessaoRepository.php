<?php

namespace App\Repositories;

use App\Models\PreVenda;
use App\Models\Produto;
use App\Services\Pdv\PrecificacaoPdv;
use System\Session\Session;

/**
 * Carrinho da frente de caixa guardado na sessão (por aba).
 *
 * - Só aceita produtos da empresa logada.
 * - Quantidades decimais para produtos fracionados (KG, L, MT...).
 * - Preço de atacado aplicado automaticamente pela quantidade.
 * - Desconto da venda rateado e limitado pelo preço mínimo.
 * - Estoque reservado por pré-vendas (venda balcão) não pode ser vendido de novo.
 * Na finalização os preços são recalculados a partir do banco (FinalizarVendaService).
 *
 * A chave separa carrinhos da mesma aba: 'venda' é o caixa (PDV) e 'pre_venda' é o balcão.
 */
class VendasEmSessaoRepository
{
    public const CHAVE_CAIXA  = 'venda';
    public const CHAVE_BALCAO = 'pre_venda';

    private int $idEmpresa;
    private string $chaveItens;
    private string $chaveDesconto;
    private string $chavePreVenda;

    public function __construct(?int $idEmpresa = null, string $chave = self::CHAVE_CAIXA)
    {
        $this->idEmpresa     = $idEmpresa ?? (int) Session::get('idEmpresa');
        $this->chaveItens    = $chave;
        $this->chaveDesconto = $chave . '_desconto';
        $this->chavePreVenda = $chave . '_pre_venda_importada';
    }

    /** Pré-venda importada neste carrinho do caixa (ou null). */
    public function preVendaImportada(): ?int
    {
        $id = (int) (Session::get($this->chavePreVenda) ?? 0);
        return $id > 0 ? $id : null;
    }

    public function vincularPreVenda(int $idPreVenda): void
    {
        Session::set($this->chavePreVenda, $idPreVenda);
    }

    public function desvincularPreVenda(): void
    {
        Session::delete($this->chavePreVenda);
    }

    /**
     * Saldo que pode ser vendido: estoque menos o reservado por outras pré-vendas.
     * A pré-venda importada neste carrinho não conta (a reserva é dela).
     */
    public function saldoDisponivel(object $produto): float
    {
        $reservado = (new PreVenda())->quantidadeReservada(
            $this->idEmpresa, (int) $produto->id, $this->preVendaImportada()
        );
        return round((float) $produto->quantidade - $reservado, 3);
    }

    /**
     * Adiciona o produto ou soma a quantidade se ele já estiver no carrinho
     * (bipar o mesmo código duas vezes = 2 unidades).
     */
    public function colocarProdutosNaMesa($idProduto, $quantidade = 1)
    {
        $produto = (new Produto())->daEmpresa($this->idEmpresa, (int) $idProduto);
        if (!$produto) {
            return json_encode(['status' => false, 'message' => 'Produto não encontrado']);
        }

        $quantidade = PrecificacaoPdv::parseQuantidade($quantidade) ?? 1.0;
        $venda      = $this->obterVendaAtual();
        $atual      = isset($venda[$produto->id]) ? (float) $venda[$produto->id]['quantidade'] : 0.0;

        $resultado = $this->definirQuantidade($venda, $produto, $atual + $quantidade);
        if ($resultado !== null) {
            return json_encode(['status' => false, 'message' => $resultado]);
        }

        return json_encode([
            'status' => true,
            'item'   => $venda[$produto->id],
            'itens'  => array_values($venda),
        ]);
    }

    public function obterProdutosDaMesa($posicaoProduto = false)
    {
        $venda = $this->obterVendaAtual();

        if (empty($venda)) {
            return json_encode([]);
        }

        if ($posicaoProduto && $posicaoProduto == 'ultimo') {
            return json_encode($this->ultimoProdutoDaMesa());
        }

        return json_encode(array_values($venda));
    }

    /** @return array<int, array<string, mixed>> */
    public function itens(): array
    {
        return array_values($this->obterVendaAtual());
    }

    public function idDosProdutosNaMesa()
    {
        return array_map(fn($item) => $item['id'], $this->itens());
    }

    /**
     * @return array{status: bool, message?: string, quantidade_insuficiente?: bool, unidades?: float, item?: array}
     */
    public function alterarAquantidadeDeUmProdutoNaMesa($idProduto, $quantidade): array
    {
        $venda = $this->obterVendaAtual();
        if (!isset($venda[(int) $idProduto])) {
            return ['status' => false, 'message' => 'Produto não está no carrinho.'];
        }

        $produto = (new Produto())->daEmpresa($this->idEmpresa, (int) $idProduto);
        if (!$produto) {
            $this->retirarProdutoDaMesa($idProduto);
            return ['status' => false, 'message' => 'Produto não está mais disponível.'];
        }

        $qtd = PrecificacaoPdv::parseQuantidade($quantidade);
        if ($qtd === null) {
            return ['status' => false, 'message' => 'Quantidade inválida.'];
        }

        $erro = $this->definirQuantidade($venda, $produto, $qtd);
        if ($erro !== null) {
            $controla   = (int) $produto->ativar_quantidade === 1;
            $disponivel = $controla ? $this->saldoDisponivel($produto) : (float) $produto->quantidade;
            return [
                'status'                  => false,
                'message'                 => $erro,
                'quantidade_insuficiente' => $controla && $qtd > $disponivel,
                'unidades'                => $disponivel,
            ];
        }

        return ['status' => true, 'quantidade_insuficiente' => false, 'item' => $venda[$produto->id]];
    }

    public function retirarProdutoDaMesa($idProduto)
    {
        $venda = $this->obterVendaAtual();

        if (isset($venda[(int) $idProduto])) {
            unset($venda[(int) $idProduto]);
            $this->salvarVendaAtual($venda);
        }
    }

    /**
     * @return array{subtotal: float, desconto: float, total: float, desconto_maximo: float, aviso: ?string}
     */
    public function totais(): array
    {
        $itens    = $this->itens();
        $subtotal = 0.0;
        foreach ($itens as $item) {
            $subtotal += (float) $item['total'];
        }

        $desconto = (float) (Session::get($this->chaveDesconto) ?? 0);
        $aviso    = null;
        if ($desconto > 0) {
            $rateio = PrecificacaoPdv::ratearDesconto($itens, $desconto);
            if ($rateio['erro'] !== null || empty($itens)) {
                // Itens mudaram e o desconto deixou de caber: zera para não finalizar errado.
                $aviso    = empty($itens) ? null : 'O desconto foi removido: ' . $rateio['erro'];
                $desconto = 0.0;
                Session::delete($this->chaveDesconto);
            }
        }

        return [
            'subtotal'        => round($subtotal, 2),
            'desconto'        => round($desconto, 2),
            'total'           => round($subtotal - $desconto, 2),
            'desconto_maximo' => PrecificacaoPdv::descontoMaximo($itens),
            'aviso'           => $aviso,
        ];
    }

    public function obterValorTotalDosProdutosNaMesa()
    {
        return json_encode($this->totais());
    }

    /**
     * @return array{status: bool, message: ?string, totais: array}
     */
    public function aplicarDesconto(float $desconto): array
    {
        $desconto = round(max(0, $desconto), 2);
        if ($desconto > 0) {
            $rateio = PrecificacaoPdv::ratearDesconto($this->itens(), $desconto);
            if ($rateio['erro'] !== null) {
                return ['status' => false, 'message' => $rateio['erro'], 'totais' => $this->totais()];
            }
            Session::set($this->chaveDesconto, $desconto);
        } else {
            Session::delete($this->chaveDesconto);
        }

        return ['status' => true, 'message' => null, 'totais' => $this->totais()];
    }

    public function desconto(): float
    {
        return (float) (Session::get($this->chaveDesconto) ?? 0);
    }

    public function limparSessao()
    {
        Session::delete($this->chaveItens);
        Session::delete($this->chaveDesconto);
        Session::delete($this->chavePreVenda);
    }

    public function calcularTroco($valorRecebido)
    {
        $total         = $this->totais()['total'];
        $valorRecebido = (float) $valorRecebido;

        if ($valorRecebido < $total) {
            return json_encode(['valor' => 0.00, 'message' => 'O valor pago é insuficiente.']);
        }

        return json_encode(['valor' => round($valorRecebido - $total, 2), 'message' => false]);
    }

    public function possuiItensNaVenda(): bool
    {
        return !empty($this->obterVendaAtual());
    }

    /**
     * Valida e grava a quantidade do item, recalculando a faixa de preço.
     * Retorna mensagem de erro ou null.
     */
    private function definirQuantidade(array &$venda, object $produto, float $quantidade): ?string
    {
        $fracionado = (int) ($produto->permite_fracionado ?? 0) === 1;
        $unidade    = PrecificacaoPdv::unidadeValida($produto->unidade ?? 'UN');

        if ($erro = PrecificacaoPdv::validarQuantidade($quantidade, $fracionado, $unidade)) {
            return $erro;
        }

        if ((int) $produto->ativar_quantidade === 1) {
            $disponivel = $this->saldoDisponivel($produto);
            if ($quantidade > $disponivel + 0.0001) {
                $saldo     = formataQuantidade(max(0, $disponivel));
                $reservado = round((float) $produto->quantidade - $disponivel, 3);
                $aviso     = $reservado > 0 ? ' (' . formataQuantidade($reservado) . " {$unidade} reservado em pré-venda)" : '';
                return $disponivel <= 0
                    ? 'Produto sem estoque' . $aviso
                    : "Estoque insuficiente: disponível {$saldo} {$unidade}{$aviso}.";
            }
        }

        $venda[(int) $produto->id] = self::montarItem($produto, $quantidade);
        $this->salvarVendaAtual($venda);
        return null;
    }

    /** @return array<string, mixed> */
    public static function montarItem(object $produto, float $quantidade): array
    {
        $preco = PrecificacaoPdv::precoUnitario($produto, $quantidade);

        return [
            'id'                 => (int) $produto->id,
            'produto'            => (string) $produto->nome,
            'codigo'             => $produto->codigo ?? null,
            'unidade'            => PrecificacaoPdv::unidadeValida($produto->unidade ?? 'UN'),
            'permite_fracionado' => (int) ($produto->permite_fracionado ?? 0),
            'preco'              => $preco['preco'],
            'preco_varejo'       => round((float) $produto->preco, 2),
            'preco_atacado'      => round((float) ($produto->preco_atacado ?? 0), 2),
            'qtd_minima_atacado' => (float) ($produto->qtd_minima_atacado ?? 0),
            'preco_minimo'       => round((float) ($produto->preco_minimo ?? 0), 2),
            'tipo_preco'         => $preco['tipo'],
            'imagem'             => $produto->imagem ?? null,
            'quantidade'         => $quantidade,
            'total'              => PrecificacaoPdv::totalItem($preco['preco'], $quantidade),
        ];
    }

    private function ultimoProdutoDaMesa(): ?array
    {
        $itens = $this->itens();
        return empty($itens) ? null : (end($itens) ?: null);
    }

    /** @return array<int, array<string, mixed>> indexado pelo id do produto */
    private function obterVendaAtual(): array
    {
        $venda = Session::get($this->chaveItens);
        if (!is_array($venda)) {
            return [];
        }

        // Descarta itens de formatos antigos/corrompidos da sessão.
        return array_filter($venda, fn($item) => is_array($item)
            && isset($item['id'], $item['produto'], $item['preco'], $item['quantidade'], $item['total'])
            && (int) $item['id'] > 0
            && (float) $item['quantidade'] > 0);
    }

    private function salvarVendaAtual(array $venda): void
    {
        Session::set($this->chaveItens, $venda);
    }
}
