<?php
use App\Models\CrediarioTitulo;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$data = static fn(?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';
$temAberto = false;
foreach ($titulos as $t) {
    if ($t->status === CrediarioTitulo::ABERTO) { $temAberto = true; break; }
}
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title">
                <a href="<?php echo $e($url('crediario')); ?>" title="Voltar"><i class="fas fa-arrow-left"></i></a>
                <i class="fas fa-handshake"></i> Crediário — <?php echo $e($cliente->nome); ?>
            </h5>
            <?php FlashMessage::show(); ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin:10px 0 18px">
                <div style="border:1px solid #ddd;border-radius:10px;padding:10px">
                    <small>Limite</small><br><b style="font-size:17px">R$ <?php echo real($situacao['limite']); ?></b>
                </div>
                <div style="border:1px solid #ddd;border-radius:10px;padding:10px">
                    <small>Saldo devedor (principal)</small><br><b style="font-size:17px">R$ <?php echo real($situacao['saldo']); ?></b>
                </div>
                <div style="border:1px solid #ddd;border-radius:10px;padding:10px">
                    <small>Disponível para compra</small><br><b style="font-size:17px">R$ <?php echo real($situacao['disponivel']); ?></b>
                </div>
                <div style="border:1px solid #f1b0b7;border-radius:10px;padding:10px;background:#fff5f5">
                    <small>Para quitar hoje (com encargos)</small><br><b style="font-size:17px;color:#c0392b">R$ <?php echo real($totalDevidoHoje); ?></b>
                </div>
            </div>

            <?php if ($situacao['motivo']): ?>
                <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> <?php echo $e($situacao['motivo']); ?></div>
            <?php endif; ?>

            <div class="row">
                <div class="col-lg-6">
                    <h6><i class="fas fa-hand-holding-usd"></i> Receber pagamento</h6>
                    <?php if ($temAberto): ?>
                        <form method="post" action="<?php echo $e($url('crediario/receber')); ?>"
                              onsubmit="return confirm('Confirmar o recebimento de R$ ' + this.valor.value + '?');">
                            <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
                            <input type="hidden" name="id_cliente" value="<?php echo (int) $cliente->id; ?>">
                            <div class="form-group">
                                <label for="crediario-valor">Valor recebido (R$)</label>
                                <input type="text" class="form-control campo-moeda" id="crediario-valor" name="valor" required
                                       placeholder="<?php echo real($totalDevidoHoje); ?>">
                                <small style="opacity:.75">O pagamento quita primeiro as parcelas mais antigas (multa, juros e depois o principal).</small>
                            </div>
                            <div class="form-group">
                                <label for="crediario-meio">Forma de pagamento</label>
                                <select class="form-control" id="crediario-meio" name="id_meio_pagamento" required>
                                    <option value="">Selecione</option>
                                    <?php foreach ($meios as $m): ?>
                                        <option value="<?php echo (int) $m->id; ?>"><?php echo $e($m->legenda); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="btn btn-success btn-sm"><i class="fas fa-check"></i> Registrar recebimento</button>
                        </form>
                    <?php else: ?>
                        <p style="opacity:.7">Nenhuma parcela em aberto.</p>
                    <?php endif; ?>
                    <p style="font-size:12px;opacity:.75;margin-top:8px">
                        Atraso: multa de <?php echo $e(str_replace('.', ',', (string) $parametros['multa'])); ?>% (uma vez por parcela)
                        e juros de <?php echo $e(str_replace('.', ',', (string) $parametros['juros'])); ?>% ao mês, pro rata dia.
                        <?php if ($parametros['tolerancia'] > 0): ?>
                            Novas compras a prazo são bloqueadas após <?php echo (int) $parametros['tolerancia']; ?> dia(s) de atraso.
                        <?php else: ?>
                            Novas compras a prazo são bloqueadas enquanto houver parcela vencida.
                        <?php endif; ?>
                    </p>
                </div>

                <div class="col-lg-6">
                    <h6><i class="fas fa-sliders-h"></i> Limite de crédito</h6>
                    <?php if ($podeDefinirLimite): ?>
                        <form method="post" action="<?php echo $e($url('crediario/limite')); ?>">
                            <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
                            <input type="hidden" name="id_cliente" value="<?php echo (int) $cliente->id; ?>">
                            <div class="form-group">
                                <label for="crediario-limite">Limite (R$)</label>
                                <input type="text" class="form-control campo-moeda" id="crediario-limite" name="limite_credito"
                                       value="<?php echo real($cliente->limite_credito ?? 0); ?>">
                            </div>
                            <div class="form-group">
                                <label for="crediario-ie">Inscrição estadual de produtor rural</label>
                                <input type="text" class="form-control" id="crediario-ie" name="inscricao_estadual" maxlength="20"
                                       value="<?php echo $e($cliente->inscricao_estadual ?? ''); ?>">
                            </div>
                            <div class="form-check" style="margin-bottom:10px">
                                <input type="checkbox" class="form-check-input" id="crediario-bloqueado" name="credito_bloqueado" value="1"
                                    <?php echo (int) ($cliente->credito_bloqueado ?? 0) === 1 ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="crediario-bloqueado">Bloquear novas vendas a prazo</label>
                            </div>
                            <button class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Salvar</button>
                        </form>
                    <?php else: ?>
                        <p style="opacity:.75">Limite atual: R$ <?php echo real($cliente->limite_credito ?? 0); ?>. Somente gerente ou administrador pode alterar.</p>
                    <?php endif; ?>
                </div>
            </div>

            <hr>
            <h6><i class="fas fa-list-ol"></i> Parcelas</h6>
            <?php if (!$titulos): ?>
                <p style="opacity:.7">Nenhuma venda a prazo para este cliente.</p>
            <?php else: ?>
                <table class="table tabela-ajustada table-striped" style="width:100%">
                    <thead>
                    <tr>
                        <th>Venda</th>
                        <th>Parcela</th>
                        <th>Vencimento</th>
                        <th style="text-align:right">Valor</th>
                        <th style="text-align:right" class="hidden-when-mobile">Pago</th>
                        <th style="text-align:right">Saldo hoje</th>
                        <th>Situação</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($titulos as $t): ?>
                        <?php
                        $enc = $t->encargos_hoje;
                        $atrasado = $enc && $enc['dias_atraso'] > 0;
                        ?>
                        <tr>
                            <td><small><?php echo $e($t->codigo_venda); ?></small></td>
                            <td><?php echo (int) $t->numero_parcela; ?>/<?php echo (int) $t->total_parcelas; ?></td>
                            <td><?php echo $data($t->vencimento); ?></td>
                            <td style="text-align:right">R$ <?php echo real($t->valor); ?></td>
                            <td style="text-align:right" class="hidden-when-mobile">
                                R$ <?php echo real((float) $t->valor_pago_principal + (float) $t->valor_pago_encargos); ?>
                            </td>
                            <td style="text-align:right">
                                <?php if ($enc): ?>
                                    R$ <?php echo real($enc['total']); ?>
                                    <?php if ($atrasado): ?>
                                        <br><small style="color:#c0392b">
                                            <?php echo (int) $enc['dias_atraso']; ?> dia(s) · multa R$ <?php echo real($enc['multa']); ?>
                                            · juros R$ <?php echo real($enc['juros'] + $enc['pendente']); ?>
                                        </small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t->status === CrediarioTitulo::PAGO): ?>
                                    <span class="badge badge-success">paga em <?php echo $data($t->pago_em); ?></span>
                                <?php elseif ($t->status === CrediarioTitulo::CANCELADO): ?>
                                    <span class="badge badge-secondary">cancelada</span>
                                <?php elseif ($atrasado): ?>
                                    <span class="badge badge-danger">vencida</span>
                                <?php else: ?>
                                    <span class="badge badge-info">a vencer</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h6 style="margin-top:18px"><i class="fas fa-receipt"></i> Recebimentos</h6>
            <?php if (!$recebimentos): ?>
                <p style="opacity:.7">Nenhum recebimento registrado.</p>
            <?php else: ?>
                <table class="table tabela-ajustada" style="width:100%">
                    <thead>
                    <tr>
                        <th>Data</th>
                        <th>Código</th>
                        <th>Forma</th>
                        <th style="text-align:right">Principal</th>
                        <th style="text-align:right" class="hidden-when-mobile">Juros + multa</th>
                        <th style="text-align:right">Total</th>
                        <th class="hidden-when-mobile">Operador</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recebimentos as $r): ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($r->data)); ?></td>
                            <td><small><?php echo $e($r->codigo_recebimento); ?></small></td>
                            <td><?php echo $e($r->meio_pagamento ?? '—'); ?></td>
                            <td style="text-align:right">R$ <?php echo real($r->principal); ?></td>
                            <td style="text-align:right" class="hidden-when-mobile">R$ <?php echo real((float) $r->juros + (float) $r->multa); ?></td>
                            <td style="text-align:right"><b>R$ <?php echo real($r->total); ?></b></td>
                            <td class="hidden-when-mobile"><?php echo $e($r->usuario ?? '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
