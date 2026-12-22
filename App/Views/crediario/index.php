<?php
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$totalSaldo   = array_sum(array_map(fn($c) => (float) $c->saldo, $carteira));
$totalVencido = array_sum(array_map(fn($c) => (float) $c->vencido, $carteira));
$totalLimite  = array_sum(array_map(fn($c) => (float) $c->limite_credito, $carteira));
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-handshake"></i> Crediário — vendas a prazo</h5>
            <?php FlashMessage::show(); ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:10px 0 18px">
                <div style="border:1px solid #ddd;border-radius:10px;padding:10px">
                    <small>A receber</small><br><b style="font-size:18px">R$ <?php echo real($totalSaldo); ?></b>
                </div>
                <div style="border:1px solid #f1b0b7;border-radius:10px;padding:10px;background:#fff5f5">
                    <small>Vencido</small><br><b style="font-size:18px;color:#c0392b">R$ <?php echo real($totalVencido); ?></b>
                </div>
                <div style="border:1px solid #ddd;border-radius:10px;padding:10px">
                    <small>Limite concedido</small><br><b style="font-size:18px">R$ <?php echo real($totalLimite); ?></b>
                </div>
            </div>

            <form class="form-inline" style="gap:6px;margin-bottom:14px" onsubmit="if(this.c.value){window.location=this.action.replace('__ID__', this.c.value);} return false;"
                  action="<?php echo $e($url('crediario/cliente/__ID__')); ?>">
                <label for="crediario-abrir-cliente" style="margin-right:6px">Abrir ficha do cliente:</label>
                <select class="form-control form-control-sm" name="c" id="crediario-abrir-cliente" style="min-width:260px">
                    <option value="">Selecione…</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?php echo (int) $c->id; ?>"><?php echo $e($c->nome); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-primary">Abrir</button>
                <?php if ($podeDefinirLimite): ?>
                    <small style="margin-left:8px;opacity:.75">Para liberar crediário a um novo cliente, abra a ficha e defina o limite.</small>
                <?php endif; ?>
            </form>

            <?php if (!$carteira): ?>
                <p style="opacity:.7">Nenhum cliente com limite de crédito ou parcelas em aberto.</p>
            <?php else: ?>
                <table class="table tabela-ajustada table-striped" style="width:100%">
                    <thead>
                    <tr>
                        <th>Cliente / produtor</th>
                        <th class="hidden-when-mobile" style="text-align:right">Limite</th>
                        <th style="text-align:right">Saldo devedor</th>
                        <th style="text-align:right">Vencido</th>
                        <th class="hidden-when-mobile">Próx. vencimento</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($carteira as $c): ?>
                        <tr>
                            <td>
                                <?php echo $e($c->nome); ?>
                                <?php if ((int) $c->credito_bloqueado === 1): ?>
                                    <span class="badge badge-danger">bloqueado</span>
                                <?php endif; ?>
                            </td>
                            <td class="hidden-when-mobile" style="text-align:right">R$ <?php echo real($c->limite_credito); ?></td>
                            <td style="text-align:right">R$ <?php echo real($c->saldo); ?></td>
                            <td style="text-align:right;<?php echo (float) $c->vencido > 0 ? 'color:#c0392b;font-weight:bold' : ''; ?>">
                                R$ <?php echo real($c->vencido); ?>
                            </td>
                            <td class="hidden-when-mobile">
                                <?php echo $c->proximo_vencimento ? date('d/m/Y', strtotime($c->proximo_vencimento)) : '—'; ?>
                            </td>
                            <td style="text-align:right">
                                <a class="btn btn-sm btn-primary" href="<?php echo $e($url('crediario/cliente/' . (int) $c->id)); ?>">
                                    <i class="fas fa-folder-open"></i> Ficha
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
