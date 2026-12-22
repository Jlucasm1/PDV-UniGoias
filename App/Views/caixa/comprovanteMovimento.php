<?php
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$sangria = $movimento->tipo === \App\Models\CaixaMovimento::SANGRIA;
?>
<div class="row">
    <div class="card col-lg-6 content-div">
        <div class="card-body">
            <div class="d-print-none"><?php FlashMessage::show(); ?></div>
            <div style="border:1px solid #222;padding:14px;font-size:13px">
                <div style="text-align:center;font-weight:bold;font-size:15px">
                    COMPROVANTE DE <?php echo $sangria ? 'SANGRIA' : 'SUPRIMENTO'; ?> DE CAIXA
                </div>
                <div style="text-align:center;margin-bottom:10px">nº <?php echo (int) $movimento->id; ?></div>
                <p>
                    Caixa: <b><?php echo $esc($movimento->caixa_nome); ?></b><br>
                    Operador do caixa: <b><?php echo $esc($movimento->operador_nome); ?></b><br>
                    Lançado por: <b><?php echo $esc($movimento->usuario_nome); ?></b><br>
                    Data/hora: <b><?php echo date('d/m/Y H:i:s', strtotime($movimento->created_at)); ?></b>
                </p>
                <p style="font-size:18px;text-align:center;margin:12px 0">
                    <?php echo $sangria ? 'Retirado da gaveta' : 'Colocado na gaveta'; ?>: <b>R$ <?php echo real($movimento->valor); ?></b>
                </p>
                <p>Motivo: <?php echo $esc($movimento->motivo); ?></p>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:40px;text-align:center;font-size:11px">
                    <div style="border-top:1px solid #222;padding-top:4px">Operador do caixa</div>
                    <div style="border-top:1px solid #222;padding-top:4px"><?php echo $sangria ? 'Quem recebeu o dinheiro' : 'Quem entregou o dinheiro'; ?></div>
                </div>
            </div>
        </div>
        <div class="card-body d-print-none" style="padding-top:0">
            <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Imprimir</button>
            <a class="btn btn-sm btn-light" href="<?php echo $esc($url('home')); ?>">Início</a>
        </div>
    </div>
</div>
