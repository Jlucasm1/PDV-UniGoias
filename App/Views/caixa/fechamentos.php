<?php
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-list"></i> Fechamentos de caixa</h5>
            <?php FlashMessage::show(); ?>
            <?php if (!$fechamentos): ?>
                <p style="opacity:.7">Nenhum caixa fechado ainda.</p>
            <?php else: ?>
                <table class="table tabela-ajustada table-striped" style="width:100%;font-size:13px">
                    <thead>
                    <tr>
                        <th>Fechado em</th>
                        <th>Caixa</th>
                        <?php if ($gerencial): ?><th>Operador</th><?php endif; ?>
                        <th style="text-align:right">Esperado (dinheiro)</th>
                        <th style="text-align:right">Contado</th>
                        <th style="text-align:right">Diferença</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($fechamentos as $f): ?>
                        <?php $dif = $f->diferenca !== null ? (float) $f->diferenca : null; ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($f->fechado_em)); ?></td>
                            <td><?php echo $esc($f->caixa_nome); ?></td>
                            <?php if ($gerencial): ?><td><?php echo $esc($f->usuario_nome); ?></td><?php endif; ?>
                            <td style="text-align:right"><?php echo $f->valor_esperado !== null ? 'R$ ' . real($f->valor_esperado) : '—'; ?></td>
                            <td style="text-align:right">R$ <?php echo real($f->valor_fechamento ?? 0); ?></td>
                            <td style="text-align:right;<?php echo $dif !== null && abs($dif) >= 0.005 ? 'color:#c0392b;font-weight:bold' : ''; ?>">
                                <?php echo $dif === null ? '—' : ($dif < 0 ? '- ' : '') . 'R$ ' . real(abs($dif)); ?>
                            </td>
                            <td style="text-align:right">
                                <a class="btn btn-sm btn-outline-primary" href="<?php echo $esc($url('caixa/fechamento/' . (int) $f->id)); ?>">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
