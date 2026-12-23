<!--Usando o Html Components-->
<?php

use App\Models\ConfigPdv;
use System\HtmlComponents\Modal\Modal;

?>
<?php $GLOBALS['pdv_diferencial'] = true; ?>
<?php $clientes = $clientes ?? []; ?>
<?php $preVendaImportada = $preVendaImportada ?? null; ?>
<script src="<?php echo BASEURL; ?>/js/venda/frenteCaixaAgro.js"></script>
<script>window.PDV_TOKEN = <?php echo json_encode(TOKEN); ?>;
window.PDV_ID_MEIO_CREDIARIO = <?php echo (int) ($idMeioCrediario ?? 0); ?>;
window.PDV_PRE_VENDA_IMPORTADA = <?php echo json_encode($preVendaImportada, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;</script>
<style type="text/css">
    #data-compensacao { transition: opacity .3s ease-out; opacity: 0; height: 0; overflow: hidden; }
    #data-compensacao.visivel { opacity: 1; height: auto; }
    .campo-quantidade { border: 1px solid var(--pdv-border-strong); border-radius: 6px; width: 64px; text-align: center; height: 32px; }
    .img-produto-seleionado { width: 30px; height: 30px; object-fit: cover; border-radius: 8px; border: 1px solid var(--pdv-border); }
    .pdv-resumo-linha { display: flex; justify-content: space-between; align-items: center; font-size: 14px; color: var(--pdv-text-2); }
    @media (min-width: 992px) { .pdv-coluna-pagamento { position: sticky; top: 84px; align-self: flex-start; } }
</style>

<!--Caixa de pesquisa-->
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div class="pdv-page-head">
                <div>
                    <h5 class="card-title">
                        <i class="<?php echo ConfigPdv::iconeTipo(ConfigPdv::TIPO_DIFERENCIAL); ?>" aria-hidden="true"></i>
                        <?php echo ConfigPdv::nomeTipo(ConfigPdv::TIPO_DIFERENCIAL); ?>
                    </h5>
                    <small>
                        <?php echo ConfigPdv::descricaoTipo(ConfigPdv::TIPO_DIFERENCIAL); ?>
                        · Atalhos: <kbd>F2</kbd> código de barras, <kbd>F4</kbd> pagamento, <kbd>F6</kbd> pré-venda
                    </small>
                </div>
                <div class="pdv-page-actions">
                    <button type="button" class="btn btn-outline-primary" id="botao-importar-pre-venda-diferencial" onclick="abrirModalPreVendaDiferencial()">
                        <i class="fas fa-file-import" aria-hidden="true"></i> Importar pré-venda <kbd>F6</kbd>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($preVendaImportada): ?>
    <div class="col-lg-12" style="padding:0">
        <div class="alert alert-info" id="faixa-pre-venda-diferencial" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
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
            <button type="button" class="btn btn-sm btn-outline-danger" id="botao-desfazer-pre-venda-diferencial" onclick="desfazerPreVendaDiferencial()">
                <i class="fas fa-undo"></i> Desfazer importação
            </button>
        </div>
    </div>
    <?php endif; ?>

    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <label for="busca-nome-diferencial"><i class="fas fa-search" aria-hidden="true"></i> Buscar por nome</label>
                    <input type="search" class="form-control" id="busca-nome-diferencial" placeholder="Digite o nome do produto" autocomplete="off"
                    onkeyup="pesquisarProdutoPorNome($(this).val())">
                </div>
                <div class="col-md-6">
                    <label for="leitor-codigo-diferencial"><i class="fas fa-barcode" aria-hidden="true"></i> Código de barras <kbd>F2</kbd></label>
                    <input type="text" class="form-control" id="leitor-codigo-diferencial" autocomplete="off" autofocus
                    placeholder="Bipe e Enter · 2,5*código para quantidade"
                    onkeyup="if (event.key !== 'Enter') pesquisarProdutoPorCodigoDeBarras($(this).val())">
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Carrega os produtos-->
<div class="row">
    <div class="card col-lg-8 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-box-open"></i> Produtos</h5>
            <div id="carregar-produtos"></div>
        </div>
    </div>

    <div class="card col-lg-4 content-div div-realizar-pagamento pdv-coluna-pagamento">
        <div class="card-body div-card-body-realizar-pagamento">

            <h5 class="card-title"><i class="fas fa-receipt" aria-hidden="true"></i> Pagamento</h5>
            <div class="pdv-resumo-linha">
                <span>Subtotal</span><span id="subtotal-diferencial">R$ 0,00</span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:6px 0">
                <label for="desconto_diferencial" style="margin:0;font-size:13px">Desconto (R$)</label>
                <input type="text" class="form-control form-control-sm" id="desconto_diferencial" inputmode="decimal"
                       placeholder="0,00" style="max-width:120px;text-align:right" onchange="aplicarDescontoDiferencial()">
            </div>
            <div style="text-align:right;margin-top:-4px"><small id="desconto-maximo-diferencial" style="opacity:.7"></small></div>
            <label for="b-mostra-valor-total" style="margin-top:6px">Total a pagar</label>
            <input type="text" class="form-control" id="b-mostra-valor-total" readonly placeholder="R$ 0,00"
                   style="font-size:24px" aria-live="polite">
            <hr>
            <div class="form-group">
                <label for="id_cliente_diferencial">Cliente / produtor <small style="opacity:.7">(opcional)</small></label>
                <select class="form-control" id="id_cliente_diferencial">
                    <option value="">Consumidor não identificado</option>
                    <?php foreach ($clientes as $cliente): ?>
                        <?php $documentoCliente = ($cliente->cnpj ?? '') ?: ($cliente->cpf ?? ''); ?>
                        <option value="<?php echo (int) $cliente->id; ?>" <?php echo $preVendaImportada && (int) $preVendaImportada['id_cliente'] === (int) $cliente->id ? 'selected' : ''; ?>>
                            <?php echo e($cliente->nome) . ($documentoCliente ? ' - ' . e($documentoCliente) : ''); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-check" style="margin-top:6px;">
                    <input class="form-check-input" type="checkbox" value="1" id="emitir_nfe_diferencial">
                    <label class="form-check-label" for="emitir_nfe_diferencial" style="font-size:12px">
                        Emitir NF-e (modelo 55) em vez de NFC-e <small style="opacity:.7">— automático para cliente com inscrição estadual</small>
                    </label>
                </div>
            </div>

            <?php if ($preVendaImportada): ?>
            <div class="form-group">
                <label for="vendedor_pre_venda_diferencial">Vendedor</label>
                <input type="text" class="form-control" id="vendedor_pre_venda_diferencial" readonly
                       value="<?= e($preVendaImportada['vendedor']) ?> (da pré-venda)">
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="id_meio_pagamento">Meios de pagamento *</label>
                <select class="form-control" name="id_meio_pagamento" id="id_meio_pagamento" onchange="handleAoMudarMeioDePagamento()">
                    <option value="selecione">Selecione</option>
                    <?php foreach ($meiosPagamentos as $pagamento): ?>
                        <option value="<?php echo $pagamento->id; ?>">
                            <?php echo $pagamento->legenda; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="painel-crediario-diferencial" style="display:none;border:1px dashed #8a6d3b;border-radius:10px;padding:10px;margin-bottom:12px;background:#fffdf5">
                <b><i class="fas fa-handshake"></i> Venda a prazo (crediário)</b>
                <div id="credito-info-diferencial" style="font-size:12px;margin:6px 0"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">
                    <div>
                        <label for="crediario_parcelas_diferencial" style="font-size:12px">Parcelas</label>
                        <input type="number" min="1" max="12" value="1" class="form-control form-control-sm" id="crediario_parcelas_diferencial">
                    </div>
                    <div>
                        <label for="crediario_vencimento_diferencial" style="font-size:12px">1º vencimento</label>
                        <input type="date" class="form-control form-control-sm" id="crediario_vencimento_diferencial">
                    </div>
                    <div>
                        <label for="crediario_intervalo_diferencial" style="font-size:12px">A cada (dias)</label>
                        <input type="number" min="1" max="365" value="30" class="form-control form-control-sm" id="crediario_intervalo_diferencial">
                    </div>
                </div>
                <small style="opacity:.75">Venda para a safra: 1 parcela com o vencimento na data da colheita.</small>
                <div id="crediario-previa-diferencial" style="font-size:12px;margin-top:6px"></div>
            </div>

            <div class="form-group" id="div-valor-recebido" style="display:none">
                <label for="valor_recebido" id="label-valor-pago">Valor pago</label>
                <input type="text" class="form-control campo-moeda" id="valor_recebido" name="valor_recebido" placeholder="R$ 00,00"
                onblur="calcularTroco();">
            </div>

            <div id="div-troco" style="display:none">
                Troco <br>
                <input type="text" class="form-control campo-moeda" id="input_troco" readonly placeholder="R$ 00,00">
            </div>

            <div class="form-group" id="data-compensacao">
                <label for="data_compensacao_boleto">Data de compensação</label>
                <input type="date" class="form-control" id="data_compensacao_boleto" name="data_compensacao_boleto">
            </div>

            <button type="button" class="btn btn-lg btn-success btn-block" id="button-confirmar-venda" onclick="saveVendasViaSession('<?php echo TOKEN; ?>')">
                <i class="fas fa-check-circle" aria-hidden="true"></i> Finalizar venda
            </button>

        </div>
    </div>
</div>

<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body" style="overflow-x:auto!important;">
            <h5 class="card-title">
                <i class="fas fa-cart-arrow-down"></i>
                Itens selecionados
            </h5>
            <table class="table tabela-ajustada tabela-de-produto" style="width:100%;">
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
                <tfoot></tfoot>
            </table>
        </div>
    </div>
</div>

<div id="modal-cupom-fiscal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="titulo-cupom-fiscal" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="titulo-cupom-fiscal"><i class="fas fa-receipt"></i> Comprovante de venda</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="cupom-fiscal-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" onclick="imprimirCupomFiscalAtual()">
                    <i class="fas fa-print"></i> Imprimir
                </button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div id="modal-pre-venda-diferencial" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="titulo-pre-venda-diferencial" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="titulo-pre-venda-diferencial"><i class="fas fa-file-import"></i> Importar pré-venda (venda balcão)</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div style="display:flex;gap:8px;align-items:flex-end">
                    <div style="flex:1">
                        <label for="numero_pre_venda_diferencial">Número da pré-venda</label>
                        <input type="text" inputmode="numeric" class="form-control" id="numero_pre_venda_diferencial" autocomplete="off"
                               placeholder="Digite o número do comprovante e Enter" style="font-size:20px">
                    </div>
                    <button type="button" class="btn btn-primary" id="botao-confirmar-importacao-diferencial" onclick="importarPreVendaDiferencial($('#numero_pre_venda_diferencial').val())">
                        <i class="fas fa-check"></i> Importar
                    </button>
                </div>
                <h6 style="margin-top:18px">Aguardando caixa</h6>
                <div id="lista-pre-vendas-diferencial" style="max-height:320px;overflow-y:auto"></div>
            </div>
        </div>
    </div>
</div>
