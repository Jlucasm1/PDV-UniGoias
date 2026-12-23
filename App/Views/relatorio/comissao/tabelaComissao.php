<?php
$linhas     = $linhas ?? [];
$percentual = (float) ($percentual ?? 0);

$totalVendido = 0.0;
$totalComissao = 0.0;
foreach ($linhas as $l) {
    $totalVendido  += (float) $l->totalVendido;
    $totalComissao += (float) $l->comissao;
}
?>
<div class="card-body" style="overflow-x:auto">
    <table class="table table-striped" style="font-size:13px">
        <thead>
        <tr>
            <th>Vendedor</th>
            <th style="text-align:center">Vendas</th>
            <th style="text-align:right">Total vendido</th>
            <th style="text-align:center">%</th>
            <th style="text-align:right">Comissão</th>
        </tr>
        </thead>
        <tbody>
        <?php if (empty($linhas)): ?>
            <tr><td colspan="5" style="text-align:center;padding:24px;color:#999">Nenhuma venda no período.</td></tr>
        <?php endif; ?>
        <?php foreach ($linhas as $l): ?>
            <tr>
                <td><?= e((string) $l->nomeUsuario) ?></td>
                <td style="text-align:center"><?= (int) $l->numVendas ?></td>
                <td style="text-align:right">R$ <?= real($l->totalVendido) ?></td>
                <td style="text-align:center"><?= number_format($percentual, 2, ',', '.') ?>%</td>
                <td style="text-align:right"><b>R$ <?= real($l->comissao) ?></b></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <?php if (!empty($linhas)): ?>
        <tfoot>
            <tr style="font-weight:bold;border-top:2px solid #ccc">
                <td>Total</td>
                <td style="text-align:center">—</td>
                <td style="text-align:right">R$ <?= real($totalVendido) ?></td>
                <td style="text-align:center">—</td>
                <td style="text-align:right">R$ <?= real($totalComissao) ?></td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>
</div>
