<?php
/**
 * Tabela de conferência do caixa. Espera $resumo (FechamentoCaixaService::resumo)
 * e, opcionalmente, $valorContado (float|null) para mostrar a diferença.
 */
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$valorContado = $valorContado ?? null;
?>
<table class="table table-sm" style="width:100%;font-size:13px">
    <thead>
    <tr>
        <th>Forma de pagamento</th>
        <th style="text-align:right">Vendas à vista</th>
        <th style="text-align:right">Recebido do crediário</th>
        <th style="text-align:right">Total</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($resumo['linhas'])): ?>
        <tr><td colspan="4" style="opacity:.7">Nenhuma entrada neste caixa.</td></tr>
    <?php endif; ?>
    <?php foreach ($resumo['linhas'] as $l): ?>
        <tr>
            <td><?php echo $e($l['meio']); ?></td>
            <td style="text-align:right">
                R$ <?php echo real($l['vendas']); ?>
                <?php if ($l['qtd_vendas'] > 0): ?><br><small style="opacity:.7"><?php echo (int) $l['qtd_vendas']; ?> venda(s)</small><?php endif; ?>
            </td>
            <td style="text-align:right">
                R$ <?php echo real($l['recebimentos']); ?>
                <?php if ($l['qtd_recebimentos'] > 0): ?><br><small style="opacity:.7"><?php echo (int) $l['qtd_recebimentos']; ?> recebimento(s)</small><?php endif; ?>
            </td>
            <td style="text-align:right"><b>R$ <?php echo real($l['total']); ?></b></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr style="border-top:2px solid #333">
        <th>Total de entradas</th>
        <th style="text-align:right">R$ <?php echo real($resumo['totais']['vendas_a_vista']); ?></th>
        <th style="text-align:right">R$ <?php echo real($resumo['totais']['recebimentos_crediario']); ?></th>
        <th style="text-align:right">R$ <?php echo real($resumo['totais']['entradas']); ?></th>
    </tr>
    </tfoot>
</table>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;font-size:13px">
    <div style="border:1px solid #ddd;border-radius:8px;padding:8px">
        <small>Vendido a prazo (não entra na gaveta)</small><br>
        <b>R$ <?php echo real($resumo['a_prazo']['total']); ?></b>
        <small style="opacity:.7">(<?php echo (int) $resumo['a_prazo']['qtd']; ?> venda(s))</small>
    </div>
    <div style="border:1px solid #ddd;border-radius:8px;padding:8px">
        <small>Faturamento (à vista + a prazo)</small><br>
        <b>R$ <?php echo real($resumo['totais']['faturamento']); ?></b>
    </div>
    <div style="border:1px solid #8a6d3b;border-radius:8px;padding:8px;background:#fffdf5">
        <small>Dinheiro esperado na gaveta</small><br>
        <b style="font-size:16px">R$ <?php echo real($resumo['dinheiro_esperado']); ?></b><br>
        <?php $mov = $resumo['movimentos'] ?? ['suprimentos' => 0, 'sangrias' => 0, 'qtd_suprimentos' => 0, 'qtd_sangrias' => 0]; ?>
        <small style="opacity:.7">
            abertura R$ <?php echo real($resumo['valor_abertura']); ?> + entradas em dinheiro
            <?php if ((float) $mov['suprimentos'] > 0): ?><br>+ suprimentos R$ <?php echo real($mov['suprimentos']); ?><?php endif; ?>
            <?php if ((float) $mov['sangrias'] > 0): ?><br>− sangrias R$ <?php echo real($mov['sangrias']); ?> (<?php echo (int) $mov['qtd_sangrias']; ?>)<?php endif; ?>
        </small>
    </div>
    <?php if ($valorContado !== null): ?>
        <?php $dif = round((float) $valorContado - (float) $resumo['dinheiro_esperado'], 2); ?>
        <div style="border:1px solid <?php echo abs($dif) < 0.005 ? '#28a745' : '#c0392b'; ?>;border-radius:8px;padding:8px">
            <small>Contado no fechamento</small><br>
            <b>R$ <?php echo real($valorContado); ?></b><br>
            <small style="color:<?php echo abs($dif) < 0.005 ? '#28a745' : '#c0392b'; ?>">
                <?php echo abs($dif) < 0.005 ? 'Sem diferença' : (($dif < 0 ? 'Falta' : 'Sobra') . ' de R$ ' . real(abs($dif))); ?>
            </small>
        </div>
    <?php endif; ?>
</div>
<p style="font-size:12px;opacity:.75;margin-top:8px">
    Cartão, Pix e boleto são conferidos pelo extrato. Recebimentos do crediário feitos fora do caixa
    (por gerente, sem caixa aberto) não entram aqui.
</p>
