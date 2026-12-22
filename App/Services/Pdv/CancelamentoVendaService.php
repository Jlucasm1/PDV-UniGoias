<?php

namespace App\Services\Pdv;

use App\Models\CrediarioRecebimento;
use App\Models\DocumentoFiscal;
use App\Models\Produto;
use App\Models\Venda;
use App\Services\Crediario\CrediarioService;
use App\Services\Fiscal\TributacaoRtcService;

/**
 * Cancelamento de itens de venda: estorna estoque e parcelas do crediário na mesma transação
 * e recalcula o IBS/CBS depois. Venda com nota fiscal emitida só é cancelada pelo cancelamento da nota.
 */
class CancelamentoVendaService
{
    /** @throws VendaInvalidaException */
    public function cancelarItem(int $idEmpresa, int $idVenda, int $idUsuario): void
    {
        $this->executar($idEmpresa, $idUsuario, true, function (Venda $vendas) use ($idEmpresa, $idVenda): array {
            $item = $vendas->itemAtivoDaEmpresa($idEmpresa, $idVenda);
            if (!$item) {
                throw new VendaInvalidaException('Venda não encontrada.');
            }
            $this->exigirSemNota($idEmpresa, (string) $item->codigo_venda);
            return [$item];
        });
    }

    /**
     * Cancela todos os itens ativos da venda (usado depois que a SEFAZ homologa o cancelamento da nota).
     *
     * @throws VendaInvalidaException
     */
    public function cancelarVendaInteira(int $idEmpresa, string $codigoVenda, int $idUsuario): int
    {
        return $this->executar($idEmpresa, $idUsuario, false, function (Venda $vendas) use ($idEmpresa, $codigoVenda): array {
            return $vendas->prepare(
                "SELECT * FROM vendas WHERE id_empresa = ? AND codigo_venda = ? AND deleted_at IS NULL FOR UPDATE",
                [$idEmpresa, $codigoVenda]
            );
        });
    }

    /**
     * Confere, antes de pedir o cancelamento da nota à SEFAZ, se a venda poderá ser cancelada no sistema.
     *
     * @throws VendaInvalidaException
     */
    public function verificarCancelavel(int $idEmpresa, string $codigoVenda): void
    {
        if ((new CrediarioRecebimento())->existeParaVenda($idEmpresa, $codigoVenda)) {
            throw new VendaInvalidaException('Venda a prazo com parcelas já recebidas não pode ser cancelada.');
        }
    }

    /** @throws VendaInvalidaException */
    private function exigirSemNota(int $idEmpresa, string $codigoVenda): void
    {
        if ($codigoVenda === '') {
            return;
        }
        $doc = (new DocumentoFiscal())->daVenda($idEmpresa, $codigoVenda);
        $comNota = [DocumentoFiscal::TRANSMISSAO_AUTORIZADA, DocumentoFiscal::TRANSMISSAO_CONTINGENCIA, DocumentoFiscal::TRANSMISSAO_DENEGADA];
        if ($doc && in_array($doc->status_transmissao ?? null, $comNota, true)) {
            throw new VendaInvalidaException(
                'Esta venda tem nota fiscal emitida (nº ' . (int) $doc->numero . '). Cancele a nota no menu Fiscal: a venda inteira é cancelada junto.'
            );
        }
    }

    /**
     * @param callable(Venda): array<int, object> $carregarItens executado dentro da transação (itens bloqueados)
     * @throws VendaInvalidaException
     */
    private function executar(int $idEmpresa, int $idUsuario, bool $recalcular, callable $carregarItens): int
    {
        $vendas = new Venda();
        $vendas->beginTransaction();
        $codigos = [];
        try {
            $itens = $carregarItens($vendas);
            foreach ($itens as $item) {
                $vendas->update(['deleted_at' => timestamp(), 'id_usuario_cancelamento' => $idUsuario], (int) $item->id);
                if (!empty($item->id_produto) && (float) $item->quantidade > 0) {
                    (new Produto())->estornarEstoque($idEmpresa, (int) $item->id_produto, (float) $item->quantidade);
                }
                if (!empty($item->codigo_venda)) {
                    (new CrediarioService())->abaterCancelamento($idEmpresa, (string) $item->codigo_venda, (float) $item->valor);
                    $codigos[(string) $item->codigo_venda] = true;
                }
            }
            $vendas->commit();
        } catch (VendaInvalidaException $e) {
            $vendas->rollback();
            throw $e;
        } catch (\Throwable $e) {
            $vendas->rollback();
            error_log('[PDV] Cancelamento de venda: ' . $e->getMessage());
            throw new VendaInvalidaException('Não foi possível cancelar a venda.');
        }

        if ($recalcular) {
            foreach (array_keys($codigos) as $codigo) {
                try {
                    (new TributacaoRtcService())->calcularVenda($idEmpresa, $codigo);
                } catch (\Throwable $e) {
                    error_log('[PDV] Recalculo CBS/IBS após cancelamento: ' . $e->getMessage());
                }
            }
        }
        return count($itens);
    }
}
