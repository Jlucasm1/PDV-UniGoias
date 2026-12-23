<!--Usando o Html Components-->
<?php

use App\Models\ConfigPdv;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$totalVendasNoDia = (float) ($totalVendasNoDia ?? 0);
$totalVendaNoDiaAnterior = $totalVendaNoDiaAnterior ?? null;
$totalValorVendaPorMeioDePagamentoNoDia = $totalValorVendaPorMeioDePagamentoNoDia ?? [];
$vendasGeralDoDia = $vendasGeralDoDia ?? [];
$usuarios = $usuarios ?? [];
$meiosPagamentos = $meiosPagamentos ?? [];
$produtos = $produtos ?? [];
$clientes = $clientes ?? [];
$pdvPadraoRoutes = [
    'adicionar' => BASEURL . '/pdvPadrao/colocarProdutosNaMesa',
    'mesa' => BASEURL . '/pdvPadrao/obterProdutosDaMesa',
    'quantidade' => BASEURL . '/pdvPadrao/alterarAquantidadeDeUmProdutoNaMesa',
    'retirar' => BASEURL . '/pdvPadrao/retirarProdutoDaMesa',
    'total' => BASEURL . '/pdvPadrao/obterValorTotalDosProdutosNaMesa',
    'troco' => BASEURL . '/pdvPadrao/calcularTroco',
    'codigo' => BASEURL . '/pdvPadrao/adicionarPorCodigo',
    'desconto' => BASEURL . '/pdvPadrao/aplicarDesconto',
    'save' => Session::appendTabToUrl(BASEURL . '/pdvPadrao/save'),
];
$idMeioCrediario = (int) ($idMeioCrediario ?? 0);
$pdvPadraoRoutes['credito'] = BASEURL . '/pdvPadrao/creditoCliente';
$pdvPadraoRoutes['preVendas'] = BASEURL . '/pdvPadrao/preVendasPendentes';
$pdvPadraoRoutes['importarPreVenda'] = BASEURL . '/pdvPadrao/importarPreVenda';
$pdvPadraoRoutes['desfazerPreVenda'] = BASEURL . '/pdvPadrao/desfazerPreVenda';
$preVendaImportada = $preVendaImportada ?? null;
$ultimoComprovante = Session::get('ultimo_comprovante');
Session::delete('ultimo_comprovante');

?>
<style type="text/css">
    .imagem-perfil {
        width: 30px;
        height: 30px;
        object-fit: cover;
        object-position: center;
        border-radius: 50%;
    }

    .pdv-quick-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 10px;
        margin-top: 12px;
    }

    .pdv-quick-item {
        border: 1px solid #d8e2ef;
        border-radius: 12px;
        padding: 12px;
        background: #fff;
        transition: .2s ease;
        cursor: pointer;
        text-align: left;
    }

    .pdv-quick-item:hover {
        border-color: #42a5f5;
        box-shadow: 0 4px 12px rgba(33, 150, 243, 0.12);
    }

    .pdv-quick-item strong,
    .pdv-quick-item small {
        display: block;
    }

    .pdv-quick-toolbar {
        display: grid;
        grid-template-columns: 2fr 1fr auto;
        gap: 10px;
        align-items: end;
    }

    .card-two {
        margin-top: 10px;
        border-radius: 3px;
        box-shadow: none;
        border: 1px solid #dddddd;
        padding-left: 3px;
        padding-right: 3px;
    }

    .tabela-ajustada tr td {
        padding-top: 2px !important;
        padding-bottom: 2px !important;
        font-size: 12px;
    }

    .tabela-ajustada th {
        font-size: 13px !important;
    }

    .campo-quantidade {
        border: 1px solid #dee2e6;
        width: 60px;
        text-align: center;
    }

    .pdv-total-box {
        border: 1px solid #d8e2ef;
        border-radius: 12px;
        padding: 14px;
        background: #f8fbff;
    }

    @media only screen and (max-width: 900px) {
        .pdv-quick-toolbar {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="row">
    <div class="col-lg-12"><?php FlashMessage::show(); ?></div>
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <div>
                    <h5 class="card-title" style="margin-bottom:6px;">
                        <i class="<?php echo ConfigPdv::iconeTipo(ConfigPdv::TIPO_PADRAO); ?>"></i>
                        <?php echo ConfigPdv::nomeTipo(ConfigPdv::TIPO_PADRAO); ?>
                    </h5>
                    <small style="opacity:.75;">
                        Frente de caixa com passagem rápida de itens e fechamento direto no balcão.
                    </small>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="botao-importar-pre-venda" onclick="abrirModalPreVendaPadrao()">
                        <i class="fas fa-file-import"></i> Importar pré-venda <small>(F6)</small>
                    </button>
                    <span class="badge badge-primary" style="padding:8px 12px;font-size:12px;">Venda rápida</span>
                </div>
            </div>
        </div>
    </div>

    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-cash-register"></i> Passar Itens no Caixa</h5>

            <div class="pdv-quick-toolbar">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="busca_produto_padrao">Código de barras / buscar produto <small style="opacity:.7">(F2)</small></label>
                    <input type="text" class="form-control" id="busca_produto_padrao" autocomplete="off" autofocus
                           placeholder="Bipe o código e Enter · 2,5*código para quantidade · ou digite o nome">
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label for="produto_rapido_id">Produto</label>
                    <select class="form-control" id="produto_rapido_id">
                        <option value="">Selecione</option>
                        <?php foreach ($produtos as $produto): ?>
                            <option value="<?php echo $produto->id; ?>"
                                    data-nome="<?php echo e(mb_strtolower(normalizaTexto($produto->nome), 'UTF-8')); ?>"
                                    data-codigo="<?php echo e(mb_strtolower(normalizaTexto((string) ($produto->codigo ?? '')), 'UTF-8')); ?>">
                                <?php echo e($produto->nome); ?> - R$ <?php echo real($produto->preco); ?>/<?php echo e($produto->unidade ?? 'UN'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="button" class="btn btn-success" onclick="adicionarProdutoSelecionadoNoPadrao()">
                    <i class="fas fa-plus"></i> Adicionar
                </button>
            </div>

            <div class="pdv-quick-grid" id="atalhos-produtos-padrao">
                <?php foreach (array_slice($produtos, 0, 8) as $produto): ?>
                    <?php $esgotado = ((int) ($produto->ativar_quantidade ?? 0) === 1 && (int) ($produto->quantidade ?? 0) <= 0); ?>
                    <button type="button" class="pdv-quick-item"
                            onclick="colocarProdutosNoCaixaPadrao(<?php echo $produto->id; ?>, '<?php echo $esgotado ? 'esgotado' : 'ok'; ?>')">
                        <strong><?php echo e($produto->nome); ?></strong>
                        <small>R$ <?php echo real($produto->preco); ?>/<?php echo e($produto->unidade ?? 'UN'); ?></small>
                        <?php if ((float) ($produto->preco_atacado ?? 0) > 0 && (float) ($produto->qtd_minima_atacado ?? 0) > 0): ?>
                            <small style="color:#2e7d32;">Atacado R$ <?php echo real($produto->preco_atacado); ?> (≥ <?php echo formataQuantidade($produto->qtd_minima_atacado); ?>)</small>
                        <?php endif; ?>
                        <?php if ($esgotado): ?>
                            <small style="color:#c62828;">Sem estoque</small>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($preVendaImportada): ?>
<div class="row">
    <div class="col-lg-12">
        <div class="alert alert-info" id="faixa-pre-venda-padrao" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
                <i class="fas fa-store"></i>
                <b>Pré-venda Nº <?= (int) $preVendaImportada['numero'] ?></b> importada ·
                vendedor <b><?= e($preVendaImportada['vendedor']) ?></b> ·
                <?= $preVendaImportada['cliente'] ? 'cliente <b>' . e($preVendaImportada['cliente']) . '</b>' : 'consumidor não identificado' ?> ·
                total da pré-venda R$ <?= real($preVendaImportada['total']) ?>
                <?php if (!empty($preVendaImportada['observacao'])): ?>
                    <br><small>Obs.: <?= e($preVendaImportada['observacao']) ?></small>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger" id="botao-desfazer-pre-venda" onclick="desfazerPreVendaPadrao()">
                <i class="fas fa-undo"></i> Desfazer importação
            </button>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <div class="card col-lg-8 content-div">
        <div class="card-body" style="overflow-x:auto!important;">
            <h5 class="card-title"><i class="fas fa-shopping-basket"></i> Itens da Venda</h5>
            <table class="table tabela-ajustada tabela-de-produto-padrao" style="width:100%;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Produto</th>
                        <th class="hidden-when-mobile">Preço</th>
                        <th>QTD</th>
                        <th>Total</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    <div class="card col-lg-4 content-div">
        <div class="card-body">
            <form method="post" action="<?php echo $pdvPadraoRoutes['save']; ?>" onsubmit="return validarVendaPadrao();">
                <input type="hidden" name="_token" value="<?php echo TOKEN; ?>"/>
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars(Session::currentTabId()); ?>">
                <input type="hidden" name="troco" id="troco_padrao_hidden" value="">

                <div class="pdv-total-box">
                    <div style="display:flex;justify-content:space-between;font-size:13px">
                        <span>Subtotal</span><span id="subtotal-padrao">R$ 0,00</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:6px 0">
                        <label for="desconto_padrao" style="margin:0;font-size:13px">Desconto (R$)</label>
                        <input type="text" class="form-control form-control-sm" id="desconto_padrao" inputmode="decimal"
                               placeholder="0,00" style="max-width:120px;text-align:right" onchange="aplicarDescontoPadrao()">
                    </div>
                    <div style="text-align:right;margin-top:-4px"><small id="desconto-maximo-padrao" style="opacity:.7"></small></div>
                    <label for="b-mostra-valor-total-padrao">Total da venda</label>
                    <input type="text" class="form-control" id="b-mostra-valor-total-padrao" readonly placeholder="R$ 0,00"
                           style="font-size:22px;font-weight:bold">
                </div>
                <div class="form-group" style="margin-top:12px;">
                    <label for="id_cliente_padrao">Cliente / produtor <small style="opacity:.7">(opcional)</small></label>
                    <select class="form-control" name="id_cliente" id="id_cliente_padrao">
                        <option value="">Consumidor não identificado</option>
                        <?php foreach ($clientes as $cliente): ?>
                            <?php $documentoCliente = ($cliente->cnpj ?? '') ?: ($cliente->cpf ?? ''); ?>
                            <option value="<?php echo (int) $cliente->id; ?>" <?php echo $preVendaImportada && (int) $preVendaImportada['id_cliente'] === (int) $cliente->id ? 'selected' : ''; ?>>
                                <?php echo e($cliente->nome) . ($documentoCliente ? ' - ' . e($documentoCliente) : ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-check" style="margin-top:6px;">
                        <input class="form-check-input" type="checkbox" name="emitir_nfe" value="1" id="emitir_nfe_padrao">
                        <label class="form-check-label" for="emitir_nfe_padrao" style="font-size:12px">
                            Emitir NF-e (modelo 55) em vez de NFC-e <small style="opacity:.7">— automático para cliente com inscrição estadual</small>
                        </label>
                    </div>
                </div>

                <div class="form-group" style="margin-top:12px;">
                    <label for="id_usuario_padrao">Vendedor *</label>
                    <?php if ($preVendaImportada): ?>
                        <input type="text" class="form-control" id="id_usuario_padrao" readonly
                               value="<?= e($preVendaImportada['vendedor']) ?> (da pré-venda)">
                    <?php else: ?>
                    <select class="form-control" name="id_usuario" id="id_usuario_padrao">
                        <?php foreach ($usuarios as $usuario): ?>
                            <option value="<?php echo $usuario->id; ?>" <?php echo $usuario->id == Session::get('idUsuario') ? 'selected' : ''; ?>>
                                <?php echo e($usuario->nome); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="id_meio_pagamento_padrao">Meio de pagamento * <small style="opacity:.7">(F4)</small></label>
                    <select class="form-control" name="id_meio_pagamento" id="id_meio_pagamento_padrao" onchange="handlePagamentoPadrao()">
                        <option value="selecione">Selecione</option>
                        <?php foreach ($meiosPagamentos as $pagamento): ?>
                            <option value="<?php echo $pagamento->id; ?>">
                                <?php echo $pagamento->legenda; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="painel-crediario-padrao" style="display:none;border:1px dashed #8a6d3b;border-radius:10px;padding:10px;margin-bottom:12px;background:#fffdf5">
                    <b><i class="fas fa-handshake"></i> Venda a prazo (crediário)</b>
                    <div id="credito-info-padrao" style="font-size:12px;margin:6px 0"></div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">
                        <div>
                            <label for="crediario_parcelas_padrao" style="font-size:12px">Parcelas</label>
                            <input type="number" min="1" max="12" value="1" class="form-control form-control-sm" name="crediario_parcelas" id="crediario_parcelas_padrao">
                        </div>
                        <div>
                            <label for="crediario_vencimento_padrao" style="font-size:12px">1º vencimento</label>
                            <input type="date" class="form-control form-control-sm" name="crediario_primeiro_vencimento" id="crediario_vencimento_padrao">
                        </div>
                        <div>
                            <label for="crediario_intervalo_padrao" style="font-size:12px">A cada (dias)</label>
                            <input type="number" min="1" max="365" value="30" class="form-control form-control-sm" name="crediario_intervalo_dias" id="crediario_intervalo_padrao">
                        </div>
                    </div>
                    <small style="opacity:.75">Venda para a safra: 1 parcela com o vencimento na data da colheita.</small>
                    <div id="crediario-previa-padrao" style="font-size:12px;margin-top:6px"></div>
                </div>
                <div class="form-group" id="div-valor-recebido-padrao" style="display:none;">
                    <label for="valor_recebido_padrao" id="label-valor-pago-padrao">Valor pago</label>
                    <input type="text" class="form-control campo-moeda" id="valor_recebido_padrao" name="valor_recebido"
                           placeholder="R$ 0,00" onblur="calcularTrocoPadrao();">
                </div>

                <div class="form-group" id="div-troco-padrao" style="display:none;">
                    <label for="input_troco_padrao">Troco</label>
                    <input type="text" class="form-control" id="input_troco_padrao" readonly placeholder="R$ 0,00">
                </div>

                <button type="submit" class="btn btn-success btn-block" id="button-confirmar-venda-padrao" disabled>
                    <i class="fas fa-save"></i> Finalizar venda rápida
                </button>
            </form>
        </div>
    </div>
</div>

<div class="row">
    <div class="card card-two col-lg-6 content-div">
        <div class="card-body">
            <h5 class="card-title" style="text-align:center">
                <i class="fas fa-cart-arrow-down" style="color:#00cc99"></i>
                Últimas 10 vendas no dia!
            </h5>

            <center><small>Hoje: <?php echo date('d/m'); ?></small></center>

            <?php if (count($vendasGeralDoDia) > 0): ?>
                <table class="table tabela-ajustada table-striped">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Valor</th>
                        <th>Pagamento</th>
                        <th>Hora</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($vendasGeralDoDia as $venda): ?>
                        <tr>
                            <td><img class="imagem-perfil" src="<?php echo BASEURL . '/' . $venda->imagem; ?>"></td>
                            <td>R$ <?php echo number_format($venda->valor, 2, ',', '.'); ?></td>
                            <td><?php echo $venda->legenda; ?></td>
                            <td><?php echo $venda->data; ?>h</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <br><br><br>
                <center>
                    <i class="fas fa-sad-tear" style="font-size:40px;opacity:0.70"></i>
                    <br><br>
                    <h6 style="opacity:0.70">Não houve vendas hoje!</h6>
                </center>
            <?php endif; ?>
        </div>
    </div>

    <div class="card card-two col-lg-6 content-div">
        <div class="card-body">
            <h5 class="card-title" style="text-align:center">
                <i class="fas fa-cart-arrow-down" style="color:#00cc99;"></i>
                Vendido até o momento
            </h5>

            <center><small>Hoje: <?php echo date('d/m'); ?></small></center>

            <center style="margin-top:20px">
                <div>
                    <h3>R$ <?php echo number_format($totalVendasNoDia, 2, ',', '.'); ?></h3>
                    <?php foreach ($totalValorVendaPorMeioDePagamentoNoDia as $tipo): ?>
                        <span class="badge" style="background:#d9eefc;padding:5px;margin:2px;">
                            <?php echo $tipo->legenda; ?> R$ <?php echo real($tipo->totalVendas); ?>
                        </span>
                    <?php endforeach; ?>
                </div>

                <br><br>

                <?php if (is_null($totalVendaNoDiaAnterior)): ?>
                    <small>Nenhuma venda foi realizada ontem!</small>
                <?php else: ?>
                    <small>Vendido ontem: <b>R$ <?php echo real($totalVendaNoDiaAnterior); ?></b></small>
                <?php endif; ?>
            </center>
        </div>
    </div>
</div>

<div id="modal-cupom-fiscal-padrao" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="titulo-cupom-fiscal-padrao" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="titulo-cupom-fiscal-padrao"><i class="fas fa-receipt"></i> Comprovante de venda</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="cupom-fiscal-body-padrao"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" onclick="imprimirCupomFiscalPadrao()">
                    <i class="fas fa-print"></i> Imprimir
                </button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div id="modal-pre-venda-padrao" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="titulo-pre-venda-padrao" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="titulo-pre-venda-padrao"><i class="fas fa-file-import"></i> Importar pré-venda (venda balcão)</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div style="display:flex;gap:8px;align-items:flex-end">
                    <div style="flex:1">
                        <label for="numero_pre_venda_padrao">Número da pré-venda</label>
                        <input type="text" inputmode="numeric" class="form-control" id="numero_pre_venda_padrao" autocomplete="off"
                               placeholder="Digite o número do comprovante e Enter" style="font-size:20px">
                    </div>
                    <button type="button" class="btn btn-primary" id="botao-confirmar-importacao" onclick="importarPreVendaPadrao($('#numero_pre_venda_padrao').val())">
                        <i class="fas fa-check"></i> Importar
                    </button>
                </div>
                <h6 style="margin-top:18px">Aguardando caixa</h6>
                <div id="lista-pre-vendas-padrao" style="max-height:320px;overflow-y:auto"></div>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo BASEURL; ?>/assets/js/core/jquery.min.js"></script>
<script src="<?php echo BASEURL; ?>/js/venda/frenteCaixaAgro.js"></script>
<script type="text/javascript">
    const PDV_PADRAO_ROUTES = <?php echo json_encode($pdvPadraoRoutes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const PDV_PADRAO_TOKEN = <?php echo json_encode(TOKEN); ?>;
    const ULTIMO_COMPROVANTE = <?php echo json_encode($ultimoComprovante, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    const ID_MEIO_CREDIARIO = <?php echo $idMeioCrediario; ?>;
    const PRE_VENDA_IMPORTADA = <?php echo json_encode($preVendaImportada, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    let crediarioPadrao = null;

    function pdvPadraoUrl(path) {
        if (typeof appendTabToUrl === 'function') {
            return appendTabToUrl(path, window.PDV_TAB_ID || null);
        }
        return path;
    }

    $(function () {
        obterProdutosNoCaixaPadrao();
        obterValorTotalDosProdutosNoCaixaPadrao();
        handlePagamentoPadrao();
        if (ULTIMO_COMPROVANTE) {
            abrirModalCupomFiscalPadrao(ULTIMO_COMPROVANTE);
        }

        var avisosPreVenda = sessionStorage.getItem('pdv_avisos_pre_venda');
        if (avisosPreVenda) {
            sessionStorage.removeItem('pdv_avisos_pre_venda');
            try {
                modalValidacao('Confira a pré-venda', JSON.parse(avisosPreVenda).map(fcEscape).join('<br>'));
            } catch (e) {}
        }

        $('#numero_pre_venda_padrao').on('keydown', function (evento) {
            if (evento.key === 'Enter') {
                evento.preventDefault();
                importarPreVendaPadrao($(this).val());
            }
        });
        $('#modal-pre-venda-padrao').on('shown.bs.modal', function () {
            $('#numero_pre_venda_padrao').val('').focus();
        });

        crediarioPadrao = fcLigarCrediario({
            meio: '#id_meio_pagamento_padrao',
            cliente: '#id_cliente_padrao',
            painel: '#painel-crediario-padrao',
            parcelas: '#crediario_parcelas_padrao',
            vencimento: '#crediario_vencimento_padrao',
            intervalo: '#crediario_intervalo_padrao',
            info: '#credito-info-padrao',
            previa: '#crediario-previa-padrao',
            idMeioCrediario: ID_MEIO_CREDIARIO,
            urlCredito: function (id) { return pdvPadraoUrl(PDV_PADRAO_ROUTES.credito + '/' + id); }
        });

        fcLigarLeitorDeCodigo('#busca_produto_padrao', pdvPadraoUrl(PDV_PADRAO_ROUTES.codigo), PDV_PADRAO_TOKEN, function (item) {
            renderizarOuAtualizarProdutoNoCaixaPadrao(item);
            obterValorTotalDosProdutosNoCaixaPadrao();
            calcularTrocoPadrao();
            $('#produto_rapido_id option').prop('hidden', false);
        });

        $(document).on('keydown', function (evento) {
            if (evento.key === 'F2') {
                evento.preventDefault();
                $('#busca_produto_padrao').focus().select();
            } else if (evento.key === 'F4') {
                evento.preventDefault();
                $('#id_meio_pagamento_padrao').focus();
            } else if (evento.key === 'F6') {
                evento.preventDefault();
                abrirModalPreVendaPadrao();
            }
        });

        $('#busca_produto_padrao').on('input', function () {
            const termo = ($(this).val() || '').toLowerCase();
            $('#produto_rapido_id option').each(function () {
                if (!this.value) return;
                const nome = (this.dataset.nome || '');
                const codigo = (this.dataset.codigo || '');
                $(this).prop('hidden', termo !== '' && nome.indexOf(termo) === -1 && codigo.indexOf(termo) === -1);
            });
        });
    });

    /* ---- Venda balcão: importar a pré-venda montada pelo vendedor ---- */

    function abrirModalPreVendaPadrao() {
        if (PRE_VENDA_IMPORTADA) {
            modalValidacao('Pré-venda', 'A pré-venda Nº ' + Number(PRE_VENDA_IMPORTADA.numero) + ' já está neste caixa. Finalize a venda ou desfaça a importação.');
            return;
        }
        $('#lista-pre-vendas-padrao').html("<div style='padding:12px;color:#999'>Carregando...</div>");
        $('#modal-pre-venda-padrao').modal('show');
        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.preVendas), function (data) {
            var r = parseJsonSeguroPadrao(data);
            var lista = r && r.pre_vendas ? r.pre_vendas : [];
            if (!lista.length) {
                $('#lista-pre-vendas-padrao').html("<div style='padding:12px;color:#999'>Nenhuma pré-venda aguardando caixa.</div>");
                return;
            }
            var html = "<table class='table table-sm table-hover' style='font-size:13px'><thead><tr><th>Nº</th><th>Vendedor</th><th>Cliente</th>" +
                "<th style='text-align:right'>Total</th><th>Validade</th><th></th></tr></thead><tbody>";
            $.each(lista, function (i, p) {
                html += "<tr><td><b>" + Number(p.numero) + "</b>" + (p.situacao === 'no_caixa' ? " <span class='badge badge-info'>neste caixa</span>" : '') + "</td>" +
                    "<td>" + fcEscape(p.vendedor) + "</td><td>" + (p.cliente ? fcEscape(p.cliente) : "<span style='opacity:.6'>Consumidor</span>") + "</td>" +
                    "<td style='text-align:right'>" + real(p.total) + "</td><td>" + fcEscape(String(p.validade).substr(8, 2) + '/' + String(p.validade).substr(5, 2) + ' ' + String(p.validade).substr(11, 5)) + "</td>" +
                    "<td><button type='button' class='btn btn-sm btn-primary' onclick='importarPreVendaPadrao(" + Number(p.numero) + ")'>Importar</button></td></tr>";
            });
            $('#lista-pre-vendas-padrao').html(html + "</tbody></table>");
        });
    }

    function importarPreVendaPadrao(numero) {
        numero = String(numero || '').replace(/\D/g, '');
        if (!numero) {
            modalValidacao('Pré-venda', 'Informe o número da pré-venda.');
            return;
        }
        $('#botao-confirmar-importacao').prop('disabled', true);
        $.post(pdvPadraoUrl(PDV_PADRAO_ROUTES.importarPreVenda), { numero: numero, _token: PDV_PADRAO_TOKEN }, function (data) {
            var r = parseJsonSeguroPadrao(data);
            $('#botao-confirmar-importacao').prop('disabled', false);
            if (!r || !r.status) {
                modalValidacao('Pré-venda', fcEscape(r && r.message ? r.message : 'Não foi possível importar a pré-venda.'));
                return;
            }
            if (r.avisos && r.avisos.length) {
                sessionStorage.setItem('pdv_avisos_pre_venda', JSON.stringify(r.avisos));
            }
            location.reload();
        });
    }

    function desfazerPreVendaPadrao() {
        if (!window.confirm('Desfazer a importação? Os itens saem do caixa e a pré-venda volta para a fila.')) return;
        $.post(pdvPadraoUrl(PDV_PADRAO_ROUTES.desfazerPreVenda), { _token: PDV_PADRAO_TOKEN }, function (data) {
            var r = parseJsonSeguroPadrao(data);
            if (!r || !r.status) {
                modalValidacao('Pré-venda', fcEscape(r && r.message ? r.message : 'Não foi possível desfazer a importação.'));
                return;
            }
            location.reload();
        });
    }

    function adicionarProdutoSelecionadoNoPadrao() {
        var id = $("#produto_rapido_id").val();
        if (!id) {
            modalValidacao('Validação', 'Selecione um produto para adicionar.');
            return false;
        }
        colocarProdutosNoCaixaPadrao(id, 'ok');
    }

    function abrirModalCupomFiscalPadrao(nota) {
        window.__cupomFiscalPadraoAtual = nota;
        $("#cupom-fiscal-body-padrao").html(fcMontarComprovante(nota));
        $("#modal-cupom-fiscal-padrao").modal({ backdrop: 'static' });
    }

    function imprimirCupomFiscalPadrao() {
        fcImprimirComprovante(window.__cupomFiscalPadraoAtual);
    }

    function colocarProdutosNoCaixaPadrao(id, estoque) {
        if (estoque === 'esgotado') {
            modalValidacao('Validação', 'Produto sem estoque para venda.');
            return false;
        }

        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.adicionar + "/" + id), function (data) {
            var resposta = parseJsonSeguroPadrao(data);
            if (!resposta || resposta.status === false) {
                modalValidacao('Erro', resposta && resposta.message ? resposta.message : 'Não foi possível adicionar o produto.');
                return;
            }
            renderizarOuAtualizarProdutoNoCaixaPadrao(resposta.item);
            obterValorTotalDosProdutosNoCaixaPadrao();
            calcularTrocoPadrao();
        });
    }

    function obterProdutosNoCaixaPadrao() {
        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.mesa), function (data) {
            var produtos = parseJsonSeguroPadrao(data) || [];
            var html = "";
            if (produtos.length) {
                $.each(produtos, function (i, item) {
                    if (itemDaMesaValidoPadrao(item)) {
                        html += montarLinhaProdutoPadrao(item);
                    }
                });
            }
            verificaSeTemProdutosNoCaixaPadrao(html);
            $(".tabela-de-produto-padrao tbody").html(html);
        });
    }

    function montarLinhaProdutoPadrao(value) {
        var t = "<tr id='id-tr-padrao-" + value.id + "'>";
        if (!value.imagem || value.imagem == '') {
            t += "<td><i class='fas fa-box-open' style='font-size:20px'></i></td>";
        } else {
            t += "<td><img class='imagem-perfil' src='" + getDomain() + "/" + value.imagem + "'></td>";
        }
        t += "<td>" + fcCelulaProduto(value) + "</td>";
        t += "<td class='hidden-when-mobile'>" + fcCelulaPreco(value) + "</td>";
        t += "<td>" + fcInputQuantidade(value, 'alterarQuantidadeNoCaixaPadrao') + "</td>";
        t += "<td>" + real(value.total) + "</td>";
        t += "<td><button type='button' class='btn-sm btn-link' onclick='retirarProdutoNoCaixaPadrao(" + value.id + ", this)'><i class='fas fa-times' style='color:#cc0000;font-size:18px'></i></button></td>";
        t += "</tr>";
        return t;
    }

    function itemDaMesaValidoPadrao(value) {
        return !!(value && typeof value.id !== 'undefined' && typeof value.produto !== 'undefined' && typeof value.total !== 'undefined');
    }

    function parseJsonSeguroPadrao(data) {
        if (typeof data === 'object') return data;
        if (typeof data === 'string' && /<(html|!DOCTYPE|body|form)/i.test(data)) {
            return { status: false, html_response: true, message: 'Sua sessão desta aba expirou ou perdeu o contexto. Recarregue a página e tente novamente.' };
        }
        try { return JSON.parse(data); } catch (e) { return null; }
    }

    function renderizarOuAtualizarProdutoNoCaixaPadrao(value) {
        if (!itemDaMesaValidoPadrao(value)) return;
        var tbody = $(".tabela-de-produto-padrao tbody");
        var tr = $("#id-tr-padrao-" + value.id);
        var linha = montarLinhaProdutoPadrao(value);

        verificaSeTemProdutosNoCaixaPadrao(linha);

        if (tr.length) {
            tr.replaceWith(linha);
        } else {
            if (tbody.find("td[colspan='6']").length) {
                tbody.html("");
            }
            tbody.append(linha);
        }
    }

    function alterarQuantidadeNoCaixaPadrao(id, quantidade, element) {
        var normalizada = fcNormalizarQtd(quantidade);
        if (!normalizada) {
            element.val(element.data('anterior'));
            modalValidacao('Validação', 'Informe uma quantidade maior que zero.');
            return;
        }
        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.quantidade + "/" + id + "/" + normalizada), function (data) {
            var obj = parseJsonSeguroPadrao(data);
            if (!obj || obj.status === false) {
                element.val(element.data('anterior'));
                modalValidacao('Quantidade', fcEscape(obj && obj.message ? obj.message : 'Não foi possível alterar a quantidade.'));
                return;
            }
            renderizarOuAtualizarProdutoNoCaixaPadrao(obj.item);
            obterValorTotalDosProdutosNoCaixaPadrao();
            calcularTrocoPadrao();
        });
    }

    function retirarProdutoNoCaixaPadrao(id, item) {
        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.retirar + "/" + id), function () {
            $(item).closest('tr').remove();
            obterValorTotalDosProdutosNoCaixaPadrao();
            verificaSeTemProdutosNoCaixaPadrao($(".tabela-de-produto-padrao tbody tr").length);
            calcularTrocoPadrao();
        });
    }

    function obterValorTotalDosProdutosNoCaixaPadrao() {
        $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.total), function (data) {
            fcRenderizarTotais(parseJsonSeguroPadrao(data) || { total: 0 }, {
                total: '#b-mostra-valor-total-padrao',
                subtotal: '#subtotal-padrao',
                desconto: '#desconto_padrao',
                descontoMaximo: '#desconto-maximo-padrao'
            });
        });
    }

    function aplicarDescontoPadrao() {
        fcAplicarDesconto(pdvPadraoUrl(PDV_PADRAO_ROUTES.desconto), $('#desconto_padrao').val(), PDV_PADRAO_TOKEN, function (totais) {
            fcRenderizarTotais(totais, {
                total: '#b-mostra-valor-total-padrao',
                subtotal: '#subtotal-padrao',
                desconto: '#desconto_padrao',
                descontoMaximo: '#desconto-maximo-padrao'
            });
            $('#desconto_padrao').val(Number(totais.desconto) > 0 ? Number(totais.desconto).toLocaleString('pt-BR', { minimumFractionDigits: 2 }) : '');
            calcularTrocoPadrao();
        });
    }

    function verificaSeTemProdutosNoCaixaPadrao(t) {
        if (t.length == 0 || t == 1) {
            $(".tabela-de-produto-padrao tbody").html("<tr><td colspan='6' style='text-align:center;padding:20px;color:#999'>Nenhum item passado no caixa.</td></tr>");
            $("#button-confirmar-venda-padrao").prop('disabled', true);
            $("#id_meio_pagamento_padrao").prop('disabled', true);
            reiniciaPagamentoPadrao();
        } else {
            $("#button-confirmar-venda-padrao").prop('disabled', false);
            $("#id_meio_pagamento_padrao").prop('disabled', false);
        }
    }

    function handlePagamentoPadrao() {
        var meio = parseInt($("#id_meio_pagamento_padrao").val(), 10);
        if (meio === 1) {
            $("#div-valor-recebido-padrao").show('fast');
            $("#div-troco-padrao").show('fast');
            calcularTrocoPadrao();
        } else {
            $("#div-valor-recebido-padrao").hide('fast');
            $("#div-troco-padrao").hide('fast');
            $("#troco_padrao_hidden").val('');
            $("#button-confirmar-venda-padrao").prop('disabled', $(".tabela-de-produto-padrao tbody tr").length === 0);
        }
    }

    function calcularTrocoPadrao() {
        var valorRecebido = $("#valor_recebido_padrao").val();
        var meioPagamento = $("#id_meio_pagamento_padrao").val();
        if (meioPagamento != 'selecione' && meioPagamento == 1) {
            $.get(pdvPadraoUrl(PDV_PADRAO_ROUTES.troco + "/" + in64(valorRecebido)), function (data) {
                var troco = parseJsonSeguroPadrao(data);
                if (troco && troco.message) {
                    $("#button-confirmar-venda-padrao").prop('disabled', true);
                    $("#valor_recebido_padrao").css("background", '#f6e1e1');
                    $("#label-valor-pago-padrao").html("<br><b style='color:#c34747'>" + troco.message + "</b>");
                } else {
                    $("#button-confirmar-venda-padrao").prop('disabled', false);
                    $("#valor_recebido_padrao").css("background", 'transparent');
                    $("#label-valor-pago-padrao").text("Valor pago");
                }
                var valorTroco = troco && typeof troco.valor !== 'undefined' ? troco.valor : 0;
                $("#input_troco_padrao").val(Number(valorTroco).toLocaleString('pt-BR', { minimumFractionDigits: 2 }));
                $("#troco_padrao_hidden").val(valorTroco);
            });
        }
    }

    function reiniciaPagamentoPadrao() {
        $("#id_meio_pagamento_padrao").prop('selectedIndex', 0);
        $("#valor_recebido_padrao").val('');
        $("#input_troco_padrao").val('');
        $("#troco_padrao_hidden").val('');
        $("#div-troco-padrao").hide('fast');
        $("#div-valor-recebido-padrao").hide('fast');
        $("#valor_recebido_padrao").css("background", 'transparent');
        $("#label-valor-pago-padrao").text("Valor pago");
    }

    function validarVendaPadrao() {
        if ($("#id_meio_pagamento_padrao").val() == 'selecione') {
            modalValidacao('Validação', 'Selecione um meio de pagamento.');
            return false;
        }
        var erroCrediario = crediarioPadrao ? crediarioPadrao.validar() : null;
        if (erroCrediario) {
            modalValidacao('Crediário', fcEscape(erroCrediario));
            return false;
        }
        if ($("#button-confirmar-venda-padrao").prop('disabled')) {
            modalValidacao('Validação', 'Adicione itens válidos antes de finalizar a venda.');
            return false;
        }
        modalValidacao('Salvando', 'Processando venda rápida...');
        $(".close").hide();
        return true;
    }
</script>
