<?php

use App\Models\Separacao;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$separacoes = $separacoes ?? [];
$filtros    = $filtros ?? [];
$situacoes  = [
    ''                     => 'Todas',
    Separacao::PENDENTE    => 'Pendentes',
    Separacao::CONCLUIDO   => 'Concluídas',
];
$totalPendentes = 0;
foreach ($separacoes as $s) {
    if (($s->status ?? '') === Separacao::PENDENTE) {
        $totalPendentes++;
    }
}
?>
<div class="row">
    <div class="col-lg-12"><?php FlashMessage::show(); ?></div>

    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <div>
                    <h5 class="card-title" style="margin-bottom:6px;"><i class="fas fa-dolly"></i> Separação de estoque</h5>
                    <small style="opacity:.75;">
                        Fila do estoque: cada venda faturada entra como <b>pendente</b> para separar e entregar.
                        Pendentes no filtro: <b><?= (int) $totalPendentes ?></b>
                    </small>
                </div>
            </div>

            <form method="get" action="<?= BASEURL ?>/separacao" class="form-row" style="margin-top:14px;align-items:flex-end">
                <input type="hidden" name="tab" value="<?= e(Session::currentTabId()) ?>">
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
            <table class="table table-striped" id="tabela-separacoes" style="font-size:13px">
                <thead>
                <tr>
                    <th>Venda</th>
                    <th>Faturada</th>
                    <th>Cliente</th>
                    <th>Vendedor</th>
                    <th style="text-align:center">Itens</th>
                    <th style="text-align:right">Total</th>
                    <th>Situação</th>
                    <th style="text-align:right">Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($separacoes)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:24px;color:#999">Nenhuma separação encontrada.</td></tr>
                <?php endif; ?>
                <?php foreach ($separacoes as $s): ?>
                    <?php [$rotulo, $cor] = Separacao::rotuloStatus((string) $s->status); ?>
                    <tr>
                        <td><code style="font-size:11px"><?= e(mb_substr((string) $s->codigo_venda, 0, 14)) ?></code></td>
                        <td><?= e((string) ($s->criado_em_fmt ?? '')) ?></td>
                        <td><?= $s->cliente ? e($s->cliente) : '<span style="opacity:.6">Consumidor</span>' ?></td>
                        <td><?= e((string) ($s->vendedor ?? '—')) ?></td>
                        <td style="text-align:center"><?= (int) $s->itens ?></td>
                        <td style="text-align:right">R$ <?= real($s->total) ?></td>
                        <td>
                            <span class="badge badge-<?= $cor ?>"><?= e($rotulo) ?></span>
                            <?php if (($s->status ?? '') === Separacao::CONCLUIDO && $s->concluido_em_fmt): ?>
                                <br><small style="opacity:.7"><?= e((string) $s->concluido_em_fmt) ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary botao-ver-itens" title="Ver itens"
                                    data-id="<?= (int) $s->id ?>">
                                <i class="fas fa-list"></i>
                            </button>
                            <?php if (($s->status ?? '') === Separacao::PENDENTE): ?>
                                <button type="button" class="btn btn-sm btn-outline-success botao-concluir" title="Marcar como separado/entregue"
                                        data-id="<?= (int) $s->id ?>">
                                    <i class="fas fa-check"></i> Concluir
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

<div class="modal fade" id="modal-itens-separacao" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-list"></i> Itens para separar</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body" id="corpo-itens-separacao">
                <p class="text-center" style="padding:20px">Carregando...</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const TOKEN_SEP = <?= json_encode(TOKEN) ?>;
    const ROTA_CONCLUIR = <?= json_encode(BASEURL . '/separacao/concluir') ?>;
    const ROTA_ITENS = <?= json_encode(BASEURL . '/separacao/itens/') ?>;

    function url(path) {
        return typeof appendTabToUrl === 'function' ? appendTabToUrl(path, window.PDV_TAB_ID || null) : path;
    }

    $(document).on('click', '.botao-ver-itens', function () {
        $('#corpo-itens-separacao').html('<p class="text-center" style="padding:20px">Carregando...</p>');
        $('#modal-itens-separacao').modal('show');
        $.get(url(ROTA_ITENS + $(this).data('id')), function (html) {
            $('#corpo-itens-separacao').html(html);
        });
    });

    $(document).on('click', '.botao-concluir', function () {
        const id = $(this).data('id');
        if (!window.confirm('Marcar esta separação como concluída (separada/entregue)?')) return;
        $.post(url(ROTA_CONCLUIR), { id: id, _token: TOKEN_SEP }, function (data) {
            const r = typeof data === 'object' ? data : (function () { try { return JSON.parse(data); } catch (e) { return null; } })();
            if (!r || !r.status) {
                modalValidacao('Separação', (r && r.message) ? String(r.message).replace(/[<>&]/g, '') : 'Não foi possível concluir. Recarregue a página.');
                return;
            }
            location.reload();
        });
    });
});
</script>
