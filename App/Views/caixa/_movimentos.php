<?php
/**
 * Lista de sangrias/suprimentos da sessão. Espera $movimentos (CaixaMovimento::daSessao).
 */
$escMov = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$urlMov = static fn(string $rota): string => \System\Session\Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
?>
<?php if (!empty($movimentos)): ?>
    <h6 style="margin-top:12px"><i class="fas fa-exchange-alt"></i> Sangrias e suprimentos</h6>
    <table class="table table-sm" style="width:100%;font-size:13px">
        <thead>
        <tr><th>Hora</th><th>Tipo</th><th>Motivo</th><th>Lançado por</th><th style="text-align:right">Valor</th><th class="d-print-none"></th></tr>
        </thead>
        <tbody>
        <?php foreach ($movimentos as $m): ?>
            <?php $sangria = $m->tipo === \App\Models\CaixaMovimento::SANGRIA; ?>
            <tr>
                <td><?php echo date('d/m H:i', strtotime($m->created_at)); ?></td>
                <td><span class="badge badge-<?php echo $sangria ? 'warning' : 'info'; ?>"><?php echo $sangria ? 'Sangria' : 'Suprimento'; ?></span></td>
                <td><?php echo $escMov($m->motivo); ?></td>
                <td><?php echo $escMov($m->usuario_nome); ?></td>
                <td style="text-align:right"><?php echo $sangria ? '− ' : '+ '; ?>R$ <?php echo real($m->valor); ?></td>
                <td class="d-print-none" style="text-align:right">
                    <a class="btn btn-sm btn-outline-secondary" title="Comprovante" href="<?php echo $escMov($urlMov('caixa/comprovanteMovimento/' . (int) $m->id)); ?>"><i class="fas fa-print"></i></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
