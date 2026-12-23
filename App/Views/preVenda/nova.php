<?php

use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$produtos = $produtos ?? [];
$clientes = $clientes ?? [];
$validadePadrao = (int) ($validadePadrao ?? 24);
$rotasBalcao = [
    'adicionar'  => BASEURL . '/preVenda/colocarProdutosNaMesa',
    'mesa'       => BASEURL . '/preVenda/obterProdutosDaMesa',
    'quantidade' => BASEURL . '/preVenda/alterarAquantidadeDeUmProdutoNaMesa',
    'retirar'    => BASEURL . '/preVenda/retirarProdutoDaMesa',
    'total'      => BASEURL . '/preVenda/obterValorTotalDosProdutosNaMesa',
    'codigo'     => BASEURL . '/preVenda/adicionarPorCodigo',
    'desconto'   => BASEURL . '/preVenda/aplicarDesconto',
];
$validades = [4 => '4 horas', 8 => '8 horas', 24 => '24 horas', 48 => '2 dias', 72 => '3 dias', 168 => '7 dias'];
?>
<style>
    .balcao-toolbar { display: grid; grid-template-columns: 2fr 1fr auto; gap: 10px; align-items: end; }
    .balcao-total { border: 1px solid #d8e2ef; border-radius: 12px; padding: 14px; background: #f8fbff; }
    .tabela-balcao td { padding-top: 4px !important; padding-bottom: 4px !important; font-size: 13px; vertical-align: middle !important; }
    .campo-quantidade { border: 1px solid #dee2e6; width: 60px; text-align: center; }
    @media only screen and (max-width: 900px) { .balcao-toolbar { grid-template-columns: 1fr; } }
</style>

<div class="row">
    <div class="col-lg-12"><?php FlashMessage::show(); ?></div>

    <div class="card col-lg-12 content-div">
        <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
                <h5 class="card-title" style="margin-bottom:6px;"><i class="fas fa-store"></i> Venda balcão — nova pré-venda</h5>
                <small style="opacity:.75;">
                    Monte o pedido com o cliente no balcão. Ao gravar, o sistema gera um número: o cliente paga no caixa,
                    que importa a pré-venda e emite a nota. O estoque fica reservado até a validade.
                </small>
            </div>
            <a href="<?= Session::appendTabToUrl(BASEURL . '/preVenda') ?>" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-list"></i> Pré-vendas do dia
            </a>
        </div>
    </div>

    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <div class="balcao-toolbar">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="busca_produto_balcao">Código de barras / buscar produto <small style="opacity:.7">(F2)</small></label>
                    <input type="text" class="form-control" id="busca_produto_balcao" autocomplete="off" autofocus
                           placeholder="Bipe o código e Enter · 2,5*código para quantidade · ou digite o nome">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="produto_balcao_id">Produto</label>
                    <select class="form-control" id="produto_balcao_id">
                        <option value="">Selecione</option>
                        <?php foreach ($produtos as $produto): ?>
                            <option value="<?= (int) $produto->id ?>"
                                    data-nome="<?= e(mb_strtolower(normalizaTexto($produto->nome), 'UTF-8')) ?>"
                                    data-codigo="<?= e(mb_strtolower(normalizaTexto((string) ($produto->codigo ?? '')), 'UTF-8')) ?>">
                                <?= e($produto->nome) ?> - R$ <?= real($produto->preco) ?>/<?= e($produto->unidade ?? 'UN') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" class="btn btn-success" id="botao-adicionar-balcao">
                    <i class="fas fa-plus"></i> Adicionar
                </button>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="card col-lg-8 content-div">
        <div class="card-body" style="overflow-x:auto!important;">
            <h5 class="card-title"><i class="fas fa-shopping-basket"></i> Itens da pré-venda</h5>
            <table class="table tabela-balcao" id="tabela-balcao" style="width:100%;">
                <thead>
                <tr>
                    <th>Produto</th>
                    <th class="hidden-when-mobile">Preço</th>
                    <th>QTD</th>
                    <th>Total</th>
                    <th></th>
                </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    <div class="card col-lg-4 content-div">
        <div class="card-body">
            <form method="post" action="<?= Session::appendTabToUrl(BASEURL . '/preVenda/salvar') ?>" id="form-pre-venda">
                <input type="hidden" name="_token" value="<?= TOKEN ?>"/>
                <input type="hidden" name="tab" value="<?= e(Session::currentTabId()) ?>">

                <div class="balcao-total">
                    <div style="display:flex;justify-content:space-between;font-size:13px">
                        <span>Subtotal</span><span id="subtotal-balcao">R$ 0,00</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:6px 0">
                        <label for="desconto_balcao" style="margin:0;font-size:13px">Desconto (R$)</label>
                        <input type="text" class="form-control form-control-sm" id="desconto_balcao" inputmode="decimal"
                               placeholder="0,00" style="max-width:120px;text-align:right">
                    </div>
                    <div style="text-align:right;margin-top:-4px"><small id="desconto-maximo-balcao" style="opacity:.7"></small></div>
                    <label for="total-balcao">Total da pré-venda</label>
                    <input type="text" class="form-control" id="total-balcao" readonly placeholder="R$ 0,00" style="font-size:22px;font-weight:bold">
                </div>

                <div class="form-group" style="margin-top:12px;">
                    <label for="id_cliente_balcao">Cliente / produtor <small style="opacity:.7">(opcional)</small></label>
                    <select class="form-control" name="id_cliente" id="id_cliente_balcao">
                        <option value="">Consumidor não identificado</option>
                        <?php foreach ($clientes as $cliente): ?>
                            <?php $documento = ($cliente->cnpj ?? '') ?: ($cliente->cpf ?? ''); ?>
                            <option value="<?= (int) $cliente->id ?>"><?= e($cliente->nome) . ($documento ? ' - ' . e($documento) : '') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small style="opacity:.7">Para crediário ou NF-e, identifique o cliente.</small>
                </div>

                <div class="form-group">
                    <label for="validade_horas_balcao">Reservar estoque por</label>
                    <select class="form-control" name="validade_horas" id="validade_horas_balcao">
                        <?php foreach ($validades as $horas => $rotulo): ?>
                            <option value="<?= $horas ?>" <?= $horas === $validadePadrao ? 'selected' : '' ?>><?= $rotulo ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="observacao_balcao">Observação <small style="opacity:.7">(sai no comprovante)</small></label>
                    <textarea class="form-control" name="observacao" id="observacao_balcao" rows="2" maxlength="255"
                              placeholder="Ex.: retira na expedição, carregar no caminhão da fazenda"></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block" id="botao-gravar-balcao" disabled>
                    <i class="fas fa-check"></i> Gravar pré-venda e gerar número
                </button>
            </form>
        </div>
    </div>
</div>

<script src="<?= BASEURL ?>/js/venda/frenteCaixaAgro.js?v=20261223"></script>
<script>
// O jQuery e os helpers só são carregados no fim do layout, depois desta view.
document.addEventListener('DOMContentLoaded', function () {
    const ROTAS = <?= json_encode($rotasBalcao, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    const TOKEN_BALCAO = <?= json_encode(TOKEN) ?>;
    const IDS_TOTAIS = { total: '#total-balcao', subtotal: '#subtotal-balcao', desconto: '#desconto_balcao', descontoMaximo: '#desconto-maximo-balcao' };

    function url(path) {
        return typeof appendTabToUrl === 'function' ? appendTabToUrl(path, window.PDV_TAB_ID || null) : path;
    }

    function lerJson(data) {
        if (typeof data === 'object') return data;
        if (typeof data === 'string' && /<(html|!DOCTYPE|body|form)/i.test(data)) {
            return { status: false, message: 'Sua sessão desta aba expirou. Recarregue a página e tente novamente.' };
        }
        try { return JSON.parse(data); } catch (e) { return null; }
    }

    function linha(item) {
        return "<tr id='balcao-item-" + Number(item.id) + "'>" +
            "<td>" + fcCelulaProduto(item) + "</td>" +
            "<td class='hidden-when-mobile'>" + fcCelulaPreco(item) + "</td>" +
            "<td>" + fcInputQuantidade(item, 'alterarQuantidadeBalcao') + "</td>" +
            "<td>" + real(item.total) + "</td>" +
            "<td><button type='button' class='btn-sm btn-link' title='Retirar' onclick='retirarItemBalcao(" + Number(item.id) + ")'>" +
            "<i class='fas fa-times' style='color:#cc0000;font-size:18px'></i></button></td></tr>";
    }

    function vazio() {
        const tem = $('#tabela-balcao tbody tr[id^="balcao-item-"]').length > 0;
        if (!tem) {
            $('#tabela-balcao tbody').html("<tr><td colspan='5' style='text-align:center;padding:20px;color:#999'>Nenhum item na pré-venda.</td></tr>");
        }
        $('#botao-gravar-balcao').prop('disabled', !tem);
    }

    function mostrarItem(item) {
        if (!item || typeof item.id === 'undefined') return;
        $('#tabela-balcao tbody tr:not([id^="balcao-item-"])').remove();
        const atual = $('#balcao-item-' + Number(item.id));
        if (atual.length) atual.replaceWith(linha(item)); else $('#tabela-balcao tbody').append(linha(item));
        vazio();
    }

    function carregarItens() {
        $.get(url(ROTAS.mesa), function (data) {
            const itens = lerJson(data) || [];
            $('#tabela-balcao tbody').html('');
            $.each(itens, function (i, item) { mostrarItem(item); });
            vazio();
        });
    }

    function atualizarTotais() {
        $.get(url(ROTAS.total), function (data) { fcRenderizarTotais(lerJson(data) || { total: 0 }, IDS_TOTAIS); });
    }

    function adicionar(id) {
        $.get(url(ROTAS.adicionar + '/' + id), function (data) {
            const r = lerJson(data);
            if (!r || r.status === false) {
                modalValidacao('Produto', fcEscape(r && r.message ? r.message : 'Não foi possível adicionar o produto.'));
                return;
            }
            mostrarItem(r.item);
            atualizarTotais();
        });
    }

    window.alterarQuantidadeBalcao = function (id, quantidade, campo) {
        const qtd = fcNormalizarQtd(quantidade);
        if (!qtd) {
            campo.val(campo.data('anterior'));
            modalValidacao('Quantidade', 'Informe uma quantidade maior que zero.');
            return;
        }
        $.get(url(ROTAS.quantidade + '/' + id + '/' + qtd), function (data) {
            const r = lerJson(data);
            if (!r || r.status === false) {
                campo.val(campo.data('anterior'));
                modalValidacao('Quantidade', fcEscape(r && r.message ? r.message : 'Não foi possível alterar a quantidade.'));
                return;
            }
            mostrarItem(r.item);
            atualizarTotais();
        });
    };

    window.retirarItemBalcao = function (id) {
        $.get(url(ROTAS.retirar + '/' + id), function () {
            $('#balcao-item-' + Number(id)).remove();
            vazio();
            atualizarTotais();
        });
    };

    $('#botao-adicionar-balcao').on('click', function () {
        const id = $('#produto_balcao_id').val();
        if (!id) { modalValidacao('Produto', 'Selecione um produto para adicionar.'); return; }
        adicionar(id);
    });

    $('#desconto_balcao').on('change', function () {
        fcAplicarDesconto(url(ROTAS.desconto), $(this).val(), TOKEN_BALCAO, function (totais) {
            fcRenderizarTotais(totais, IDS_TOTAIS);
        });
    });

    $('#busca_produto_balcao').on('input', function () {
        const termo = String($(this).val() || '').toLowerCase();
        $('#produto_balcao_id option').each(function () {
            if (!this.value) return;
            const achou = (this.dataset.nome || '').indexOf(termo) !== -1 || (this.dataset.codigo || '').indexOf(termo) !== -1;
            $(this).prop('hidden', termo !== '' && !achou);
        });
    });

    fcLigarLeitorDeCodigo('#busca_produto_balcao', url(ROTAS.codigo), TOKEN_BALCAO, function (item) {
        mostrarItem(item);
        atualizarTotais();
        $('#produto_balcao_id option').prop('hidden', false);
    });

    $(document).on('keydown', function (evento) {
        if (evento.key === 'F2') { evento.preventDefault(); $('#busca_produto_balcao').focus().select(); }
    });

    $('#form-pre-venda').on('submit', function () {
        if ($('#botao-gravar-balcao').prop('disabled')) return false;
        $('#botao-gravar-balcao').prop('disabled', true).html("<i class='fas fa-spinner fa-spin'></i> Gravando...");
        return true;
    });

    carregarItens();
    atualizarTotais();
});
</script>
