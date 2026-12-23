<?php

namespace App\Services\PreVenda;

use App\Config\ConfigPerfil;
use App\Models\Cliente;
use App\Models\PreVenda;
use App\Models\Produto;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Pdv\PrecificacaoPdv;
use App\Services\Pdv\VendaInvalidaException;

/**
 * Venda balcão (pré-venda), no modelo dos ERPs de atacado/varejo:
 *  - Winthor: pedido "Balcão Reserva" na rotina 316, importado no caixa (rotina 2075);
 *  - Protheus: orçamento da Venda Assistida finalizado no TOTVS PDV;
 *  - Consinco: faturamento no PDV da pré-venda iniciada na loja.
 *
 * O vendedor monta a pré-venda no balcão (sem caixa aberto) e entrega o número ao cliente.
 * A pré-venda reserva o estoque até a validade. O caixa importa pelo número, recebe e emite
 * a NFC-e/NF-e; a venda fica no nome do vendedor da pré-venda (comissão).
 */
class PreVendaService
{
    public const VALIDADE_PADRAO_HORAS = 24;
    public const VALIDADE_MAXIMA_HORAS = 24 * 7;

    private PreVenda $preVendas;

    public function __construct()
    {
        $this->preVendas = new PreVenda();
    }

    /**
     * Grava a pré-venda do carrinho do balcão.
     *
     * @return array{status: bool, message?: string, id?: int, numero?: int}
     */
    public function criar(
        int $idEmpresa,
        int $idVendedor,
        VendasEmSessaoRepository $carrinho,
        ?int $idCliente = null,
        ?string $observacao = null,
        int $validadeHoras = self::VALIDADE_PADRAO_HORAS
    ): array {
        $itensSessao = $carrinho->itens();
        if (empty($itensSessao)) {
            return $this->erro('Adicione ao menos um produto à pré-venda.');
        }

        if ($idCliente) {
            if (!(new Cliente())->daEmpresa($idEmpresa, $idCliente)) {
                return $this->erro('Cliente não encontrado para esta empresa.');
            }
        }

        $validadeHoras = max(1, min(self::VALIDADE_MAXIMA_HORAS, $validadeHoras));
        $observacao    = mb_substr(trim((string) $observacao), 0, 255) ?: null;
        $produtos      = new Produto();

        $this->preVendas->beginTransaction();
        try {
            // Numeração por empresa: bloqueia a empresa para duas pré-vendas não pegarem o mesmo número.
            $this->preVendas->prepareGetOne('SELECT id FROM empresas WHERE id = ? FOR UPDATE', [$idEmpresa]);

            // Bloqueia os produtos antes de ler o reservado (mesma regra da finalização da venda).
            $ordem = array_map(fn($item) => (int) $item['id'], $itensSessao);
            sort($ordem);
            $bloqueados = [];
            foreach ($ordem as $idProduto) {
                $bloqueados[$idProduto] = $produtos->daEmpresa($idEmpresa, $idProduto, true);
            }

            $itens = [];
            foreach ($itensSessao as $itemSessao) {
                $produto = $bloqueados[(int) $itemSessao['id']] ?? null;
                if (!$produto) {
                    throw new VendaInvalidaException("O produto \"{$itemSessao['produto']}\" não está mais disponível. Remova-o da pré-venda.");
                }

                $quantidade = (float) $itemSessao['quantidade'];
                $unidade    = PrecificacaoPdv::unidadeValida($produto->unidade ?? 'UN');
                if ($erro = PrecificacaoPdv::validarQuantidade($quantidade, (int) ($produto->permite_fracionado ?? 0) === 1, $unidade)) {
                    throw new VendaInvalidaException("{$produto->nome}: {$erro}");
                }

                if ((int) $produto->ativar_quantidade === 1) {
                    $disponivel = round((float) $produto->quantidade - $this->preVendas->quantidadeReservada($idEmpresa, (int) $produto->id), 3);
                    if ($quantidade > $disponivel + 0.0001) {
                        $saldo = formataQuantidade(max(0, $disponivel));
                        throw new VendaInvalidaException("Estoque insuficiente de \"{$produto->nome}\": disponível {$saldo} {$unidade} (descontado o reservado em outras pré-vendas).");
                    }
                }

                $itens[] = VendasEmSessaoRepository::montarItem($produto, $quantidade);
            }

            $rateio = PrecificacaoPdv::ratearDesconto($itens, $carrinho->desconto());
            if ($rateio['erro'] !== null) {
                throw new VendaInvalidaException($rateio['erro']);
            }

            $subtotal = round(array_sum(array_column($itens, 'total')), 2);
            $desconto = round(array_sum(array_column($rateio['itens'], 'desconto')), 2);
            $numero   = $this->preVendas->proximoNumero($idEmpresa);

            $idPreVenda = (int) $this->preVendas->save([
                'id_empresa'  => $idEmpresa,
                'numero'      => $numero,
                'id_vendedor' => $idVendedor,
                'id_cliente'  => $idCliente ?: null,
                'status'      => PreVenda::ABERTA,
                'subtotal'    => $subtotal,
                'desconto'    => $desconto,
                'total'       => round($subtotal - $desconto, 2),
                'observacao'  => $observacao,
                'validade'    => date('Y-m-d H:i:s', strtotime(PreVenda::agora()) + $validadeHoras * 3600),
            ]);

            $this->preVendas->inserirItens($idEmpresa, $idPreVenda, $itens);

            $this->preVendas->commit();
        } catch (VendaInvalidaException $e) {
            $this->preVendas->rollback();
            return $this->erro($e->getMessage());
        } catch (\Throwable $e) {
            $this->preVendas->rollback();
            error_log('[PDV] Falha ao gravar pré-venda: ' . $e->getMessage());
            return $this->erro('Não foi possível gravar a pré-venda. Tente novamente.');
        }

        $carrinho->limparSessao();

        return ['status' => true, 'id' => $idPreVenda, 'numero' => $numero];
    }

    /**
     * Importa a pré-venda no carrinho do caixa: reserva para este caixa, coloca os itens com o
     * preço de agora e reaplica o desconto. Diferenças com a pré-venda voltam como avisos.
     *
     * @return array{status: bool, message?: string, pre_venda?: array, avisos?: string[]}
     */
    public function importar(int $idEmpresa, int $numero, ?int $idCaixaSessao, int $idOperador, VendasEmSessaoRepository $carrinho): array
    {
        $idCaixaSessao = $idCaixaSessao ?: null;
        if ($carrinho->preVendaImportada()) {
            return $this->erro('Já existe uma pré-venda neste caixa. Finalize a venda ou desfaça a importação antes de importar outra.');
        }
        if ($carrinho->possuiItensNaVenda()) {
            return $this->erro('O carrinho já tem itens. Finalize ou retire os itens antes de importar a pré-venda.');
        }

        $preVenda = $this->preVendas->porNumero($idEmpresa, $numero);
        if (!$preVenda) {
            return $this->erro("Pré-venda Nº {$numero} não encontrada.");
        }

        $situacao = PreVenda::situacao($preVenda);
        $mesmoCaixa = PreVenda::estaNesteCaixa($preVenda, $idOperador, $idCaixaSessao);
        if (!$mesmoCaixa && $situacao !== PreVenda::ABERTA) {
            $motivo = [
                PreVenda::NO_CAIXA  => 'já está sendo atendida em outro caixa',
                PreVenda::FATURADA  => 'já foi faturada',
                PreVenda::CANCELADA => 'foi cancelada',
                PreVenda::EXPIRADA  => 'passou da validade; peça ao vendedor uma nova pré-venda',
            ][$situacao] ?? 'não está disponível';
            return $this->erro("A pré-venda Nº {$numero} {$motivo}.");
        }

        // Troca de status condicionada: dois caixas importando juntos, só um consegue.
        $alteradas = $this->preVendas->alterar(
            "UPDATE pre_vendas SET status = 'no_caixa', id_caixa_sessao = ?, id_usuario_caixa = ?, importada_em = ?, updated_at = ?
             WHERE id = ? AND id_empresa = ?
               AND ((status = 'aberta' AND validade >= ?) OR (status = 'no_caixa' AND " . PreVenda::NESTE_CAIXA . "))",
            [$idCaixaSessao, $idOperador, PreVenda::agora(), PreVenda::agora(), $preVenda->id, $idEmpresa,
             PreVenda::agora(), $idOperador, $idCaixaSessao]
        );
        if ($alteradas === 0 && !$mesmoCaixa) {
            return $this->erro("A pré-venda Nº {$numero} acabou de ser importada por outro caixa ou deixou de estar disponível.");
        }

        $carrinho->vincularPreVenda((int) $preVenda->id);

        $avisos = [];
        foreach ($this->preVendas->itens($idEmpresa, (int) $preVenda->id) as $item) {
            $resposta = json_decode($carrinho->colocarProdutosNaMesa((int) $item->id_produto, (float) $item->quantidade), true);
            if (empty($resposta['status'])) {
                $avisos[] = "{$item->produto}: " . ($resposta['message'] ?? 'não foi possível incluir') . '.';
            }
        }

        if ((float) $preVenda->desconto > 0) {
            $desconto = $carrinho->aplicarDesconto((float) $preVenda->desconto);
            if (!$desconto['status']) {
                $avisos[] = 'O desconto de R$ ' . real($preVenda->desconto) . ' não coube nos preços atuais: ' . $desconto['message'];
            }
        }

        $totalAgora = $carrinho->totais()['total'];
        if (empty($avisos) && abs($totalAgora - (float) $preVenda->total) > 0.009) {
            $avisos[] = 'Os preços mudaram desde a pré-venda: total era R$ ' . real($preVenda->total)
                . ' e agora é R$ ' . real($totalAgora) . '.';
        }

        return [
            'status'    => true,
            'pre_venda' => self::resumo($preVenda),
            'avisos'    => $avisos,
        ];
    }

    /**
     * Desfaz a importação no caixa: a pré-venda volta para "aguardando caixa" e o carrinho é limpo.
     */
    public function desfazerImportacao(int $idEmpresa, ?int $idCaixaSessao, int $idOperador, VendasEmSessaoRepository $carrinho): array
    {
        $idPreVenda = $carrinho->preVendaImportada();
        $carrinho->limparSessao();

        if ($idPreVenda) {
            $this->preVendas->alterar(
                "UPDATE pre_vendas SET status = 'aberta', id_caixa_sessao = NULL, id_usuario_caixa = NULL, importada_em = NULL, updated_at = ?
                 WHERE id = ? AND id_empresa = ? AND status = 'no_caixa' AND " . PreVenda::NESTE_CAIXA,
                [PreVenda::agora(), $idPreVenda, $idEmpresa, $idOperador, $idCaixaSessao ?: null]
            );
        }

        return ['status' => true];
    }

    /**
     * Gerente libera uma pré-venda presa em um caixa (aba fechada, queda de energia...).
     */
    public function liberar(int $idEmpresa, int $idPreVenda, int $idPerfil): array
    {
        if (!in_array($idPerfil, ConfigPerfil::perfisComAcessoGerencial(), true)) {
            return $this->erro('Somente o gerente pode liberar uma pré-venda que está no caixa.');
        }

        $alteradas = $this->preVendas->alterar(
            "UPDATE pre_vendas SET status = 'aberta', id_caixa_sessao = NULL, id_usuario_caixa = NULL, importada_em = NULL, updated_at = ?
             WHERE id = ? AND id_empresa = ? AND status = 'no_caixa'",
            [PreVenda::agora(), $idPreVenda, $idEmpresa]
        );

        return $alteradas > 0 ? ['status' => true] : $this->erro('A pré-venda não está em nenhum caixa.');
    }

    /**
     * Cancela a pré-venda e libera a reserva. O vendedor só cancela as próprias.
     */
    public function cancelar(int $idEmpresa, int $idPreVenda, int $idUsuario, int $idPerfil, ?string $motivo = null): array
    {
        $preVenda = $this->preVendas->daEmpresa($idEmpresa, $idPreVenda);
        if (!$preVenda) {
            return $this->erro('Pré-venda não encontrada.');
        }

        $gerencial = in_array($idPerfil, ConfigPerfil::perfisComAcessoGerencial(), true);
        if (!$gerencial && (int) $preVenda->id_vendedor !== $idUsuario) {
            return $this->erro('Você só pode cancelar as suas pré-vendas.');
        }
        if ($preVenda->status === PreVenda::NO_CAIXA) {
            return $this->erro('A pré-venda está sendo atendida no caixa. Peça ao caixa para desfazer a importação.');
        }
        if ($preVenda->status !== PreVenda::ABERTA) {
            return $this->erro('Só é possível cancelar uma pré-venda que ainda não foi faturada.');
        }

        $alteradas = $this->preVendas->alterar(
            "UPDATE pre_vendas SET status = 'cancelada', cancelada_em = ?, id_usuario_cancelamento = ?,
                    motivo_cancelamento = ?, updated_at = ?
             WHERE id = ? AND id_empresa = ? AND status = 'aberta'",
            [PreVenda::agora(), $idUsuario, mb_substr(trim((string) $motivo), 0, 255) ?: null, PreVenda::agora(), $idPreVenda, $idEmpresa]
        );

        return $alteradas > 0
            ? ['status' => true]
            : $this->erro('A pré-venda acabou de ser importada por um caixa e não pode ser cancelada agora.');
    }

    /** Dados da pré-venda que a tela do caixa precisa. */
    public static function resumo(object $preVenda): array
    {
        return [
            'id'          => (int) $preVenda->id,
            'numero'      => (int) $preVenda->numero,
            'id_vendedor' => (int) $preVenda->id_vendedor,
            'vendedor'    => (string) ($preVenda->vendedor ?? ''),
            'id_cliente'  => $preVenda->id_cliente ? (int) $preVenda->id_cliente : null,
            'cliente'     => $preVenda->cliente ?? null,
            'total'       => round((float) $preVenda->total, 2),
            'observacao'  => $preVenda->observacao ?? null,
            'validade'    => $preVenda->validade,
            'situacao'    => PreVenda::situacao($preVenda),
        ];
    }

    private function erro(string $mensagem): array
    {
        return ['status' => false, 'message' => $mensagem];
    }
}
