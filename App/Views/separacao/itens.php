<?php
use App\Models\Separacao;

$separacao = $separacao ?? null;
$itens     = $itens ?? [];
[$rotulo, $cor] = Separacao::rotuloStatus((string) ($separacao->status ?? ''));
?>
<div style="margin-bottom:12px;font-size:13px">
    <div><b>Venda:</b> <code><?= e((string) ($separacao->codigo_venda ?? '')) ?></code>
        <span class="badge badge-<?= $cor ?>" style="margin-left:6px"><?= e($rotulo) ?></span></div>
    <div><b>Cliente:</b> <?= ($separacao && $separacao->cliente) ? e($separacao->cliente) : 'Consumidor' ?></div>
    <div><b>Vendedor:</b> <?= e((string) ($separacao->vendedor ?? '—')) ?></div>
    <div><b>Faturada em:</b> <?= e((string) ($separacao->criado_em_fmt ?? '')) ?></div>
</div>

<table class="table table-sm table-bordered" style="font-size:13px">
    <thead>
    <tr>
        <th>Produto</th>
        <th>Código</th>
        <th style="text-align:right">Qtd</th>
        <th>Un.</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($itens)): ?>
        <tr><td colspan="4" style="text-align:center;padding:16px;color:#999">Sem itens.</td></tr>
    <?php endif; ?>
    <?php foreach ($itens as $i): ?>
        <tr>
            <td><?= e((string) ($i->produto ?? 'Produto removido')) ?></td>
            <td><?= e((string) ($i->codigo ?? '—')) ?></td>
            <td style="text-align:right"><?= formataQuantidade((float) $i->quantidade) ?></td>
            <td><?= e((string) ($i->unidade ?? 'UN')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
