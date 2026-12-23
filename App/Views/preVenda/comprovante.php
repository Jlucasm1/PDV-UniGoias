<?php

use App\Models\PreVenda;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$itens = $itens ?? [];
[$rotulo, $cor] = PreVenda::rotuloSituacao($situacao);
$documentoCliente = ($preVenda->cliente_cnpj ?? '') ?: ($preVenda->cliente_cpf ?? '');
$numero = str_pad((string) $preVenda->numero, 6, '0', STR_PAD_LEFT);
?>
<style id="estilo-comprovante-pre-venda">
    #comprovante-pre-venda { max-width: 380px; margin: 0 auto; font-family: 'Courier New', monospace; font-size: 12px; color: #000;
        background: #fff; border: 1px dashed #999; padding: 14px; }
    #comprovante-pre-venda .cpv-centro { text-align: center; }
    #comprovante-pre-venda .cpv-numero { font-size: 30px; font-weight: bold; letter-spacing: 2px; margin: 6px 0; }
    #comprovante-pre-venda table { width: 100%; border-collapse: collapse; font-size: 11px; }
    #comprovante-pre-venda td, #comprovante-pre-venda th { padding: 2px 0; vertical-align: top; }
    #comprovante-pre-venda .cpv-linha { border-top: 1px dashed #000; margin: 6px 0; }
    #comprovante-pre-venda .cpv-dir { text-align: right; }
    #comprovante-pre-venda .cpv-total { font-size: 15px; font-weight: bold; }
</style>

<div class="row">
    <div class="col-lg-12"><?php FlashMessage::show(); ?></div>
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
                <h5 class="card-title" style="margin:0"><i class="fas fa-receipt"></i> Pré-venda Nº <?= $numero ?>
                    <span class="badge badge-<?= $cor ?>" style="font-size:12px;vertical-align:middle"><?= e($rotulo) ?></span>
                </h5>
                <div>
                    <button type="button" class="btn btn-primary btn-sm" id="botao-imprimir-pre-venda"><i class="fas fa-print"></i> Imprimir</button>
                    <a href="<?= Session::appendTabToUrl(BASEURL . '/preVenda/nova') ?>" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> Nova pré-venda</a>
                    <a href="<?= Session::appendTabToUrl(BASEURL . '/preVenda') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-list"></i> Lista</a>
                </div>
            </div>

            <div id="comprovante-pre-venda">
                <div class="cpv-centro">
                    <b><?= e($empresa->nome ?? '') ?></b><br>
                    <?php if (!empty($empresa->cnpj)): ?>CNPJ <?= e($empresa->cnpj) ?><br><?php endif; ?>
                    <div class="cpv-linha"></div>
                    PRÉ-VENDA (VENDA BALCÃO)
                    <div class="cpv-numero">Nº <?= $numero ?></div>
                    Emitida em <?= date('d/m/Y H:i', strtotime((string) $preVenda->created_at)) ?><br>
                    Válida até <b><?= date('d/m/Y H:i', strtotime((string) $preVenda->validade)) ?></b>
                </div>
                <div class="cpv-linha"></div>
                Vendedor: <?= e($preVenda->vendedor ?? '') ?><br>
                Cliente: <?= $preVenda->cliente ? e($preVenda->cliente) . ($documentoCliente ? ' - ' . e($documentoCliente) : '') : 'Consumidor não identificado' ?>
                <div class="cpv-linha"></div>
                <table>
                    <thead>
                    <tr><th style="text-align:left">Item</th><th class="cpv-dir">Qtd</th><th class="cpv-dir">Unit.</th><th class="cpv-dir">Total</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($itens as $i => $item): ?>
                        <tr>
                            <td colspan="4"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?> <?= e($item->produto) ?><?= $item->tipo_preco === 'atacado' ? ' (ATACADO)' : '' ?></td>
                        </tr>
                        <tr>
                            <td></td>
                            <td class="cpv-dir"><?= formataQuantidade((float) $item->quantidade) ?> <?= e($item->unidade) ?></td>
                            <td class="cpv-dir"><?= real($item->preco) ?></td>
                            <td class="cpv-dir"><?= real($item->total) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cpv-linha"></div>
                <table>
                    <tr><td>Subtotal</td><td class="cpv-dir">R$ <?= real($preVenda->subtotal) ?></td></tr>
                    <?php if ((float) $preVenda->desconto > 0): ?>
                        <tr><td>Desconto</td><td class="cpv-dir">- R$ <?= real($preVenda->desconto) ?></td></tr>
                    <?php endif; ?>
                    <tr class="cpv-total"><td>TOTAL</td><td class="cpv-dir">R$ <?= real($preVenda->total) ?></td></tr>
                </table>
                <?php if (!empty($preVenda->observacao)): ?>
                    <div class="cpv-linha"></div>
                    Obs.: <?= e($preVenda->observacao) ?>
                <?php endif; ?>
                <div class="cpv-linha"></div>
                <div class="cpv-centro">
                    <b>APRESENTE ESTE NÚMERO NO CAIXA PARA PAGAR</b><br>
                    Documento sem valor fiscal. A nota fiscal é emitida no caixa.<br>
                    Preços sujeitos a confirmação no pagamento.
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('botao-imprimir-pre-venda').addEventListener('click', function () {
        const janela = window.open('', '_blank');
        if (!janela) return;
        const estilo = document.getElementById("estilo-comprovante-pre-venda").outerHTML;
        janela.document.write('<html><head><title>Pré-venda Nº <?= $numero ?></title>' + estilo +
            '<style>#comprovante-pre-venda{border:none}</style></head><body>' +
            document.getElementById('comprovante-pre-venda').outerHTML + '</body></html>');
        janela.document.close();
        janela.focus();
        janela.print();
    });
});
</script>
