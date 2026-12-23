<?php

use App\Models\PreVenda;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$preVendas = $preVendas ?? [];
$filtros   = $filtros ?? [];
$gerencial = (bool) ($gerencial ?? false);
$idUsuario = (int) ($idUsuario ?? 0);
$situacoes = [
    ''                  => 'Todas',
    PreVenda::ABERTA    => 'Aguardando caixa',
    PreVenda::NO_CAIXA  => 'No caixa',
    PreVenda::FATURADA  => 'Faturadas',
    PreVenda::EXPIRADA  => 'Expiradas',
    PreVenda::CANCELADA => 'Canceladas',
];
$totalAguardando = 0.0;
foreach ($preVendas as $p) {
    if (PreVenda::situacao($p) === PreVenda::ABERTA) {
        $totalAguardando += (float) $p->total;
    }
}
?>
<div class="row">
    <div class="col-lg-12"><?php FlashMessage::show(); ?></div>

    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <div>
                    <h5 class="card-title" style="margin-bottom:6px;"><i class="fas fa-store"></i> Venda balcão (pré-vendas)</h5>
                    <small style="opacity:.75;">
                        <?= $gerencial ? 'Pré-vendas de todos os vendedores.' : 'Suas pré-vendas.' ?>
                        O caixa importa pelo número (tecla F6 no PDV). Aguardando caixa no filtro: <b>R$ <?= real($totalAguardando) ?></b>
                    </small>
                </div>
                <a href="<?= Session::appendTabToUrl(BASEURL . '/preVenda/nova') ?>" class="btn btn-success" id="botao-nova-pre-venda">
                    <i class="fas fa-plus"></i> Nova pré-venda
                </a>
            </div>

            <form method="get" action="<?= BASEURL ?>/preVenda" class="form-row" style="margin-top:14px;align-items:flex-end">
                <input type="hidden" name="tab" value="<?= e(Session::currentTabId()) ?>">
                <div class="form-group col-md-2">
                    <label for="filtro_numero">Número</label>
                    <input type="number" min="1" class="form-control" name="numero" id="filtro_numero" value="<?= $filtros['numero'] ?: '' ?>">
                </div>
                <div class="form-group col-md-3">
                    <label for="filtro_status">Situação</label>
                    <select class="form-control" name="status" id="filtro_status">
                        <?php foreach ($situacoes as $valor => $rotulo): ?>
                            <option value="<?= $valor ?>" <?= ($filtros['status'] ?? '') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label for="filtro_de">De</label>
                    <input type="date" class="form-control" name="de" id="filtro_de" value="<?= e($filtros['de'] ?? '') ?>">
                </div>
                <div class="form-group col-md-2">
                    <label for="filtro_ate">Até</label>
                    <input type="date" class="form-control" name="ate" id="filtro_ate" value="<?= e($filtros['ate'] ?? '') ?>">
                </div>
                <div class="form-group col-md-3">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filtrar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card col-lg-12 content-div">
        <div class="card-body" style="overflow-x:auto">
            <table class="table table-striped" id="tabela-pre-vendas" style="font-size:13px">
                <thead>
                <tr>
                    <th>Nº</th>
                    <th>Emitida</th>
                    <th>Vendedor</th>
                    <th>Cliente</th>
                    <th style="text-align:right">Total</th>
                    <th>Validade</th>
                    <th>Situação</th>
                    <th style="text-align:right">Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($preVendas)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:24px;color:#999">Nenhuma pré-venda encontrada.</td></tr>
                <?php endif; ?>
                <?php foreach ($preVendas as $p): ?>
                    <?php
                    $situacao = PreVenda::situacao($p);
                    [$rotulo, $cor] = PreVenda::rotuloSituacao($situacao);
                    $podeCancelar = in_array($situacao, [PreVenda::ABERTA, PreVenda::EXPIRADA], true)
                        && ($gerencial || (int) $p->id_vendedor === $idUsuario);
                    ?>
                    <tr data-numero="<?= (int) $p->numero ?>">
                        <td><b><?= (int) $p->numero ?></b></td>
                        <td><?= date('d/m H:i', strtotime((string) $p->created_at)) ?></td>
                        <td><?= e($p->vendedor ?? '') ?></td>
                        <td><?= $p->cliente ? e($p->cliente) : '<span style="opacity:.6">Consumidor</span>' ?></td>
                        <td style="text-align:right">R$ <?= real($p->total) ?></td>
                        <td><?= date('d/m H:i', strtotime((string) $p->validade)) ?></td>
                        <td>
                            <span class="badge badge-<?= $cor ?>"><?= e($rotulo) ?></span>
                            <?php if ($situacao === PreVenda::CANCELADA && $p->motivo_cancelamento): ?>
                                <br><small style="opacity:.7"><?= e($p->motivo_cancelamento) ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            <a class="btn btn-sm btn-outline-primary" title="Ver / imprimir"
                               href="<?= Session::appendTabToUrl(BASEURL . '/preVenda/comprovante/' . (int) $p->id) ?>">
                                <i class="fas fa-print"></i>
                            </a>
                            <?php if ($podeCancelar): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger botao-cancelar-pre-venda" title="Cancelar"
                                        data-id="<?= (int) $p->id ?>" data-numero="<?= (int) $p->numero ?>">
                                    <i class="fas fa-ban"></i>
                                </button>
                            <?php endif; ?>
                            <?php if ($situacao === PreVenda::NO_CAIXA && $gerencial): ?>
                                <button type="button" class="btn btn-sm btn-outline-warning botao-liberar-pre-venda"
                                        title="Liberar do caixa (aba fechada, caixa travado)"
                                        data-id="<?= (int) $p->id ?>" data-numero="<?= (int) $p->numero ?>">
                                    <i class="fas fa-unlock"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-cancelar-pre-venda" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-ban"></i> Cancelar pré-venda Nº <span id="cancelar-numero"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p style="font-size:13px">O estoque reservado volta a ficar disponível. Esta ação não pode ser desfeita.</p>
                <label for="cancelar-motivo">Motivo</label>
                <input type="text" class="form-control" id="cancelar-motivo" maxlength="255" placeholder="Ex.: cliente desistiu">
                <input type="hidden" id="cancelar-id">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Voltar</button>
                <button type="button" class="btn btn-danger" id="confirmar-cancelar-pre-venda">Cancelar pré-venda</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const TOKEN_BALCAO = <?= json_encode(TOKEN) ?>;
    const ROTA_CANCELAR = <?= json_encode(BASEURL . '/preVenda/cancelar') ?>;
    const ROTA_LIBERAR = <?= json_encode(BASEURL . '/preVenda/liberar') ?>;

    function url(path) {
        return typeof appendTabToUrl === 'function' ? appendTabToUrl(path, window.PDV_TAB_ID || null) : path;
    }

    function responder(data) {
        const r = typeof data === 'object' ? data : (function () { try { return JSON.parse(data); } catch (e) { return null; } })();
        if (!r || !r.status) {
            modalValidacao('Pré-venda', (r && r.message) ? String(r.message).replace(/[<>&]/g, '') : 'Não foi possível concluir. Recarregue a página.');
            return;
        }
        location.reload();
    }

    $(document).on('click', '.botao-cancelar-pre-venda', function () {
        $('#cancelar-id').val($(this).data('id'));
        $('#cancelar-numero').text($(this).data('numero'));
        $('#cancelar-motivo').val('');
        $('#modal-cancelar-pre-venda').modal('show');
    });

    $('#confirmar-cancelar-pre-venda').on('click', function () {
        $('#modal-cancelar-pre-venda').modal('hide');
        $.post(url(ROTA_CANCELAR), { id: $('#cancelar-id').val(), motivo: $('#cancelar-motivo').val(), _token: TOKEN_BALCAO }, responder);
    });

    $(document).on('click', '.botao-liberar-pre-venda', function () {
        const numero = $(this).data('numero');
        if (!window.confirm('Liberar a pré-venda Nº ' + numero + ' do caixa? Use só se o caixa não estiver mais atendendo esse cliente.')) return;
        $.post(url(ROTA_LIBERAR), { id: $(this).data('id'), _token: TOKEN_BALCAO }, responder);
    });
});
</script>
