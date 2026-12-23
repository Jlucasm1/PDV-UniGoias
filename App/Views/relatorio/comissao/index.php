<?php
$percentual = (float) ($percentual ?? 0);
$periodoDisponivelParaConsulta = $periodoDisponivelParaConsulta ?? (object) ['primeiraVenda' => null, 'ultimaVenda' => null];
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-hand-holding-usd"></i> Comissão por vendedor</h5>
            <div class="alert <?= $percentual > 0 ? 'alert-info' : 'alert-warning' ?>" style="margin-top:10px">
                <?php if ($percentual > 0): ?>
                    Percentual de comissão da empresa: <b><?= number_format($percentual, 2, ',', '.') ?>%</b>
                    sobre o total vendido por vendedor no período.
                <?php else: ?>
                    Nenhum percentual de comissão configurado. Defina em <b>Configurações</b> para calcular os valores.
                <?php endif; ?>
            </div>
        </div>

        <form method="POST" action="<?= BASEURL ?>/relatorio/comissaoChamadaAjax" id="form-comissao">
            <input type="hidden" name="_token" value="<?= TOKEN ?>"/>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="periodo_de">Período de</label>
                        <input type="date" class="form-control" name="de" id="periodo_de"
                               value="<?= date('Y-m') . '-01' ?>">
                        <small style="color:#999">Primeira venda: <?= $periodoDisponivelParaConsulta->primeiraVenda ?? 'Não realizada!' ?></small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="periodo_ate">Período até</label>
                        <input type="date" class="form-control" name="ate" id="periodo_ate" value="<?= date('Y-m-d') ?>">
                        <small style="color:#999">Última venda: <?= $periodoDisponivelParaConsulta->ultimaVenda ?? 'Não realizada!' ?></small>
                    </div>
                </div>
                <div class="col-md-4" style="display:flex;align-items:flex-end">
                    <button type="submit" class="btn btn-sm btn-success" id="buscar-comissao">
                        <i class="fas fa-search"></i> Buscar
                    </button>
                </div>
            </div>
        </form>
        <br>
    </div>
</div>

<div class="row">
    <div class="card col-lg-12 content-div">
        <div id="div-tabela-comissao"></div>
        <br>
    </div>
</div>

<script src="<?= BASEURL ?>/assets/js/core/jquery.min.js"></script>
<script type="text/javascript">
    $("#buscar-comissao").click(function () {
        comissao();
        return false;
    });

    comissao();

    function comissao() {
        $('#div-tabela-comissao').html('<br><center><h3>Carregando...</h3></center>');
        var rota = $('#form-comissao').attr('action');
        $.post(rota, $('#form-comissao').serialize(), function (resultado) {
            $('#div-tabela-comissao').html(resultado);
        });
    }
</script>
