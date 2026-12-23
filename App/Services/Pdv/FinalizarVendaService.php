<?php

namespace App\Services\Pdv;

use App\Models\Cliente;
use App\Models\MeioPagamento;
use App\Models\PreVenda;
use App\Models\Produto;
use App\Models\Separacao;
use App\Models\Venda;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Crediario\CrediarioService;

/**
 * Fecha a venda do carrinho em uma única transação:
 *  - relê cada produto do banco (da empresa) com bloqueio de linha;
 *  - recalcula preço (varejo/atacado), valida quantidade e estoque;
 *  - rateia o desconto respeitando o preço mínimo;
 *  - grava os itens e baixa o estoque de forma atômica;
 *  - respeita o estoque reservado por outras pré-vendas e, se a venda veio de uma
 *    pré-venda (venda balcão), marca a pré-venda como faturada na mesma transação.
 * Preço e troco enviados pelo navegador não são confiáveis e são recalculados aqui.
 */
class FinalizarVendaService
{
    public const MEIO_DINHEIRO = 1;
    public const MEIO_BOLETO   = 4;

    private VendasEmSessaoRepository $carrinho;

    public function __construct(VendasEmSessaoRepository $carrinho)
    {
        $this->carrinho = $carrinho;
    }

    /**
     * @param array{
     *   id_empresa: int, id_usuario: int, id_meio_pagamento: int,
     *   id_cliente?: ?int, id_caixa_sessao?: ?int, data_compensacao?: ?string,
     *   valor_recebido?: ?float, id_pre_venda?: ?int, id_operador?: int,
     *   crediario?: array{parcelas?: int|string, primeiro_vencimento?: ?string, intervalo_dias?: int|string}
     * } $dados
     * @return array{status: bool, message?: string, codigo_venda?: string, itens?: array,
     *               subtotal?: float, desconto?: float, total?: float, troco?: ?float, cliente?: ?object}
     */
    public function finalizar(array $dados): array
    {
        $idEmpresa = (int) $dados['id_empresa'];
        $itensSessao = $this->carrinho->itens();

        if (empty($itensSessao)) {
            return $this->erro('Nenhum produto foi adicionado à venda.');
        }

        $idMeio = (int) ($dados['id_meio_pagamento'] ?? 0);
        $meios  = new MeioPagamento();
        $meio   = $idMeio > 0 ? $meios->find($idMeio) : null;
        if (!$meio) {
            return $this->erro('Selecione um meio de pagamento válido.');
        }
        $aPrazo = $idMeio === $meios->idCrediario();

        $cliente   = null;
        $idCliente = (int) ($dados['id_cliente'] ?? 0);
        if ($idCliente > 0) {
            $cliente = (new Cliente())->daEmpresa($idEmpresa, $idCliente);
            if (!$cliente) {
                return $this->erro('Cliente não encontrado para esta empresa.');
            }
        }
        if ($aPrazo && !$cliente) {
            return $this->erro('Venda a prazo exige um cliente identificado.');
        }

        $vendaModel   = new Venda();
        $produtoModel = new Produto();
        $preVendas    = new PreVenda();
        $idPreVenda   = (int) ($dados['id_pre_venda'] ?? 0) ?: null;
        $preVenda     = null;
        $vendaModel->beginTransaction();

        try {
            if ($idPreVenda) {
                // Bloqueia a pré-venda antes dos produtos: o caixa que chegar depois espera e falha aqui.
                $preVenda = $preVendas->daEmpresa($idEmpresa, $idPreVenda, true);
                $idOperador = (int) ($dados['id_operador'] ?? $dados['id_usuario']);
                if (!$preVenda || !PreVenda::estaNesteCaixa($preVenda, $idOperador, ((int) ($dados['id_caixa_sessao'] ?? 0)) ?: null)) {
                    throw new VendaInvalidaException('A pré-venda importada não está mais neste caixa (foi faturada, cancelada ou liberada). Desfaça a importação e importe de novo.');
                }
            }

            $itens = [];
            $controlaEstoque = [];
            // 1º bloqueia todos os produtos (sempre na mesma ordem, para não travar com outro caixa);
            // só depois lê o reservado, para enxergar pré-vendas gravadas enquanto esperava o bloqueio.
            $bloqueados = [];
            $ordem = array_map(fn($item) => (int) $item['id'], $itensSessao);
            sort($ordem);
            foreach ($ordem as $idProduto) {
                $bloqueados[$idProduto] = $produtoModel->daEmpresa($idEmpresa, $idProduto, true);
            }

            foreach ($itensSessao as $itemSessao) {
                $produto = $bloqueados[(int) $itemSessao['id']] ?? null;
                if (!$produto) {
                    throw new VendaInvalidaException("O produto \"{$itemSessao['produto']}\" não está mais disponível. Remova-o do carrinho.");
                }

                $quantidade = (float) $itemSessao['quantidade'];
                $unidade    = PrecificacaoPdv::unidadeValida($produto->unidade ?? 'UN');
                $erroQtd    = PrecificacaoPdv::validarQuantidade($quantidade, (int) ($produto->permite_fracionado ?? 0) === 1, $unidade);
                if ($erroQtd) {
                    throw new VendaInvalidaException("{$produto->nome}: {$erroQtd}");
                }

                if ((int) $produto->ativar_quantidade === 1) {
                    $disponivel = round((float) $produto->quantidade - $preVendas->quantidadeReservada($idEmpresa, (int) $produto->id, $idPreVenda), 3);
                    if ($quantidade > $disponivel + 0.0001) {
                        $saldo = formataQuantidade(max(0, $disponivel));
                        throw new VendaInvalidaException("Estoque insuficiente de \"{$produto->nome}\": disponível {$saldo} {$unidade} (descontado o reservado em pré-vendas).");
                    }
                }

                $itens[] = VendasEmSessaoRepository::montarItem($produto, $quantidade);
                $controlaEstoque[(int) $produto->id] = (int) $produto->ativar_quantidade === 1;
            }

            $rateio = PrecificacaoPdv::ratearDesconto($itens, $this->carrinho->desconto());
            if ($rateio['erro'] !== null) {
                throw new VendaInvalidaException($rateio['erro']);
            }
            $itens = $rateio['itens'];

            $subtotal = round(array_sum(array_column($itens, 'total')), 2);
            $desconto = round(array_sum(array_column($itens, 'desconto')), 2);
            $total    = round($subtotal - $desconto, 2);

            $valorRecebido = $dados['valor_recebido'] ?? null;
            $troco         = null;
            if ($idMeio === self::MEIO_DINHEIRO && $valorRecebido !== null && $valorRecebido > 0) {
                if ($valorRecebido + 0.001 < $total) {
                    throw new VendaInvalidaException('O valor pago é menor que o total da venda.');
                }
                $troco = round($valorRecebido - $total, 2);
            }

            $codigoVenda = $this->gerarCodigoVenda();

            $parcelas = [];
            if ($aPrazo) {
                $parcelas = (new CrediarioService())->gerarTitulosDaVenda(
                    $idEmpresa, $cliente, $codigoVenda, $total, $dados['crediario'] ?? []
                );
            }
            $dataCompensacao = $idMeio === self::MEIO_BOLETO ? ($dados['data_compensacao'] ?? null) ?: null : null;

            foreach ($itens as $item) {
                $registro = [
                    'id_usuario'        => (int) $dados['id_usuario'],
                    'id_meio_pagamento' => $idMeio,
                    'id_empresa'        => $idEmpresa,
                    'id_cliente'        => $cliente->id ?? null,
                    'id_caixa_sessao'   => $dados['id_caixa_sessao'] ?? null,
                    'id_produto'        => $item['id'],
                    'preco'             => $item['preco'],
                    'quantidade'        => $item['quantidade'],
                    'unidade'           => $item['unidade'],
                    'tipo_preco'        => $item['tipo_preco'],
                    'valor'             => round($item['total'] - $item['desconto'], 2),
                    'desconto'          => $item['desconto'],
                    'codigo_venda'      => $codigoVenda,
                    'data_compensacao'  => $dataCompensacao,
                ];
                if ($troco !== null) {
                    $registro['valor_recebido'] = $valorRecebido;
                    $registro['troco']          = $troco;
                }
                $vendaModel->save($registro);

                if ($controlaEstoque[$item['id']]
                    && !$produtoModel->baixarEstoque($idEmpresa, (int) $item['id'], (float) $item['quantidade'])) {
                    throw new VendaInvalidaException("Estoque insuficiente de \"{$item['produto']}\".");
                }
            }

            if ($preVenda) {
                $preVendas->alterar(
                    "UPDATE pre_vendas SET status = 'faturada', codigo_venda = ?, faturada_em = ?,
                            id_usuario_faturamento = ?, updated_at = ?
                     WHERE id = ? AND id_empresa = ? AND status = 'no_caixa'",
                    [$codigoVenda, PreVenda::agora(), (int) ($dados['id_operador'] ?? $dados['id_usuario']), PreVenda::agora(), $preVenda->id, $idEmpresa]
                );
            }

            // Toda venda faturada gera uma tarefa de separação para o estoque (vendedor = quem
            // atendeu, para rastreio). Idempotente: na mesma transação da venda.
            (new Separacao())->criarParaVenda(
                $idEmpresa,
                $codigoVenda,
                (int) $dados['id_usuario'] ?: null,
                $cliente->id ?? null
            );

            $vendaModel->commit();
        } catch (VendaInvalidaException $e) {
            $vendaModel->rollback();
            return $this->erro($e->getMessage());
        } catch (\Throwable $e) {
            $vendaModel->rollback();
            error_log('[PDV] Falha ao finalizar venda: ' . $e->getMessage());
            return $this->erro('Não foi possível salvar a venda. Tente novamente.');
        }

        $this->carrinho->limparSessao();

        // Itens da nota com o valor líquido (após desconto).
        $itensNota = array_map(function ($item) {
            $item['total_bruto'] = $item['total'];
            $item['total']       = round($item['total'] - $item['desconto'], 2);
            return $item;
        }, $itens);

        return [
            'status'       => true,
            'codigo_venda' => $codigoVenda,
            'itens'        => $itensNota,
            'subtotal'     => $subtotal,
            'desconto'     => $desconto,
            'total'        => $total,
            'troco'        => $troco,
            'cliente'      => $cliente,
            'parcelas'     => $parcelas,
            'meio'         => $meio->legenda ?? null,
            'pre_venda'    => $preVenda ? (int) $preVenda->numero : null,
        ];
    }

    private function gerarCodigoVenda(): string
    {
        return date('YmdHis') . bin2hex(random_bytes(6));
    }

    private function erro(string $mensagem): array
    {
        return ['status' => false, 'message' => $mensagem];
    }
}
