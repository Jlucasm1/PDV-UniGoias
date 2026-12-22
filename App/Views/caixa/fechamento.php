<?php
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$valorContado = $sessao->fechado_em ? (float) $sessao->valor_fechamento : null;
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body" id="relatorio-fechamento">
            <h5 class="card-title">
                <i class="fas fa-cash-register"></i>
                <?php echo $sessao->fechado_em ? 'Fechamento de caixa' : 'Caixa em andamento'; ?> — <?php echo $esc($sessao->caixa_nome); ?>
            </h5>
            <?php FlashMessage::show(); ?>
            <p style="font-size:13px">
                Operador: <b><?php echo $esc($sessao->usuario_nome); ?></b> ·
                Abertura: <b><?php echo date('d/m/Y H:i', strtotime($sessao->aberto_em)); ?></b>
                <?php if ($sessao->fechado_em): ?>
                    · Fechamento: <b><?php echo date('d/m/Y H:i', strtotime($sessao->fechado_em)); ?></b>
                <?php endif; ?>
            </p>

            <?php include __DIR__ . '/_resumo.php'; ?>
            <?php include __DIR__ . '/_movimentos.php'; ?>
            <?php if (!$sessao->fechado_em && $podeMovimentar): ?>
                <?php $idSessaoMovimento = (int) $sessao->id; $voltarMovimento = 'fechamento'; include __DIR__ . '/_formMovimento.php'; ?>
            <?php endif; ?>

            <?php if (!empty($sessao->observacao_fechamento)): ?>
                <p style="font-size:13px"><b>Observação:</b> <?php echo nl2br($esc($sessao->observacao_fechamento)); ?></p>
            <?php endif; ?>
        </div>
        <div class="card-body d-print-none" style="padding-top:0">
            <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Imprimir</button>
            <a class="btn btn-sm btn-secondary" href="<?php echo $esc($url('caixa/fechamentos')); ?>"><i class="fas fa-list"></i> Fechamentos</a>
            <a class="btn btn-sm btn-light" href="<?php echo $esc($url('home')); ?>">Início</a>
        </div>
    </div>
</div>
