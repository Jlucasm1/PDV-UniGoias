function pdvBuildUrl(path) {
    var base = getDomain() + path;
    if (typeof appendTabToUrl === 'function') {
        return appendTabToUrl(base, window.PDV_TAB_ID || null);
    }
    return base;
}

$(document).ready(function () {
    obterProdutosDaMesa();
    obterValorTotalDosProdutosNaMesa();
    handleAoMudarMeioDePagamento();

    fcLigarLeitorDeCodigo('#leitor-codigo-diferencial', pdvBuildUrl("/pdvDiferencial/adicionarPorCodigo"), window.PDV_TOKEN, function (item) {
        renderizarOuAtualizarProdutoNaMesa(item);
        obterValorTotalDosProdutosNaMesa();
        calcularTroco();
    });

    window.crediarioDiferencial = fcLigarCrediario({
        meio: '#id_meio_pagamento',
        cliente: '#id_cliente_diferencial',
        painel: '#painel-crediario-diferencial',
        parcelas: '#crediario_parcelas_diferencial',
        vencimento: '#crediario_vencimento_diferencial',
        intervalo: '#crediario_intervalo_diferencial',
        info: '#credito-info-diferencial',
        previa: '#crediario-previa-diferencial',
        idMeioCrediario: window.PDV_ID_MEIO_CREDIARIO || 0,
        urlCredito: function (id) { return pdvBuildUrl("/pdvDiferencial/creditoCliente/" + id); }
    });

    $(document).on('keydown', function (evento) {
        if (evento.key === 'F2') {
            evento.preventDefault();
            $('#leitor-codigo-diferencial').focus().select();
        } else if (evento.key === 'F4') {
            evento.preventDefault();
            $('#id_meio_pagamento').focus();
        } else if (evento.key === 'F6') {
            evento.preventDefault();
            abrirModalPreVendaDiferencial();
        }
    });

    var avisosPreVenda = sessionStorage.getItem('pdv_avisos_pre_venda');
    if (avisosPreVenda) {
        sessionStorage.removeItem('pdv_avisos_pre_venda');
        try {
            modalValidacao('Confira a pré-venda', JSON.parse(avisosPreVenda).map(fcEscape).join('<br>'));
        } catch (e) {}
    }

    $('#numero_pre_venda_diferencial').on('keydown', function (evento) {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            importarPreVendaDiferencial($(this).val());
        }
    });
    $('#modal-pre-venda-diferencial').on('shown.bs.modal', function () {
        $('#numero_pre_venda_diferencial').val('').focus();
    });
});

/* ---- Venda balcão: importar a pré-venda montada pelo vendedor ---- */

function abrirModalPreVendaDiferencial() {
    var importada = window.PDV_PRE_VENDA_IMPORTADA;
    if (importada) {
        modalValidacao('Pré-venda', 'A pré-venda Nº ' + Number(importada.numero) + ' já está neste caixa. Finalize a venda ou desfaça a importação.');
        return;
    }
    $('#lista-pre-vendas-diferencial').html("<div style='padding:12px;color:#999'>Carregando...</div>");
    $('#modal-pre-venda-diferencial').modal('show');
    $.get(pdvBuildUrl("/pdvDiferencial/preVendasPendentes"), function (data) {
        var r = parseJsonSeguro(data);
        var lista = r && r.pre_vendas ? r.pre_vendas : [];
        if (!lista.length) {
            $('#lista-pre-vendas-diferencial').html("<div style='padding:12px;color:#999'>Nenhuma pré-venda aguardando caixa.</div>");
            return;
        }
        var html = "<table class='table table-sm table-hover' style='font-size:13px'><thead><tr><th>Nº</th><th>Vendedor</th><th>Cliente</th>" +
            "<th style='text-align:right'>Total</th><th>Validade</th><th></th></tr></thead><tbody>";
        $.each(lista, function (i, p) {
            var validade = String(p.validade || '');
            html += "<tr><td><b>" + Number(p.numero) + "</b>" + (p.situacao === 'no_caixa' ? " <span class='badge badge-info'>neste caixa</span>" : '') + "</td>" +
                "<td>" + fcEscape(p.vendedor) + "</td><td>" + (p.cliente ? fcEscape(p.cliente) : "<span style='opacity:.6'>Consumidor</span>") + "</td>" +
                "<td style='text-align:right'>" + real(p.total) + "</td><td>" + fcEscape(validade.substr(8, 2) + '/' + validade.substr(5, 2) + ' ' + validade.substr(11, 5)) + "</td>" +
                "<td><button type='button' class='btn btn-sm btn-primary' onclick='importarPreVendaDiferencial(" + Number(p.numero) + ")'>Importar</button></td></tr>";
        });
        $('#lista-pre-vendas-diferencial').html(html + "</tbody></table>");
    });
}

function importarPreVendaDiferencial(numero) {
    numero = String(numero || '').replace(/\D/g, '');
    if (!numero) {
        modalValidacao('Pré-venda', 'Informe o número da pré-venda.');
        return;
    }
    $('#botao-confirmar-importacao-diferencial').prop('disabled', true);
    $.post(pdvBuildUrl("/pdvDiferencial/importarPreVenda"), { numero: numero, _token: window.PDV_TOKEN }, function (data) {
        var r = parseJsonSeguro(data);
        $('#botao-confirmar-importacao-diferencial').prop('disabled', false);
        if (!r || !r.status) {
            modalValidacao('Pré-venda', fcEscape(r && r.message ? r.message : 'Não foi possível importar a pré-venda.'));
            return;
        }
        if (r.avisos && r.avisos.length) {
            sessionStorage.setItem('pdv_avisos_pre_venda', JSON.stringify(r.avisos));
        }
        window.location.reload();
    }).fail(function (xhr) {
        $('#botao-confirmar-importacao-diferencial').prop('disabled', false);
        modalValidacao('Erro', 'Falha: HTTP ' + xhr.status);
    });
}

function desfazerPreVendaDiferencial() {
    if (!window.confirm('Desfazer a importação? Os itens saem do caixa e a pré-venda volta para a fila.')) return;
    $.post(pdvBuildUrl("/pdvDiferencial/desfazerPreVenda"), { _token: window.PDV_TOKEN }, function (data) {
        var r = parseJsonSeguro(data);
        if (!r || !r.status) {
            modalValidacao('Pré-venda', fcEscape(r && r.message ? r.message : 'Não foi possível desfazer a importação.'));
            return;
        }
        window.location.reload();
    });
}

function colocarProdutosNaMesa(id, item, seProdutoEsgotado) {
    if (seProdutoEsgotado == 'esgotado') {
        modalValidacao('Validação', 'Produto esgotado.<br>Reabasteça o estoque.');
        return false;
    }
    var rota = pdvBuildUrl("/pdvDiferencial/colocarProdutosNaMesa/" + id);
    modalValidacao('Adicionando', 'Aguarde...');
    $.get(rota, function (data) {
        var resposta = parseJsonSeguro(data);
        if (!resposta || resposta.status === false || !itemDaMesaValido(resposta.item)) {
            obterProdutosDaMesa();
            modalValidacao('Erro', (resposta && resposta.message) ? resposta.message : 'Não foi possível adicionar o produto.');
            return;
        }
        renderizarOuAtualizarProdutoNaMesa(resposta.item);
        obterValorTotalDosProdutosNaMesa();
        calcularTroco();
        setTimeout(modalValidacaoClose, 600);
    });
}

function obterProdutosDaMesa() {
    var rota = pdvBuildUrl("/pdvDiferencial/obterProdutosDaMesa");
    $.get(rota, function (data) {
        var produtos = parseJsonSeguro(data) || [];
        var t = "";
        if (produtos.length != 0) {
            $.each(produtos, function (i, v) {
                if (itemDaMesaValido(v)) {
                    t += montarLinhaProduto(v);
                }
            });
        }
        verificaSeTemProdutosNaMesa(t);
        $(".tabela-de-produto tbody").html(t);
    });
}

function obterOultimoProdutoColocadoNaMesa() {
    var rota = pdvBuildUrl("/pdvDiferencial/obterProdutosDaMesa/ultimo");
    $.get(rota, function (data) {
        var value = parseJsonSeguro(data);
        renderizarOuAtualizarProdutoNaMesa(value);
        obterValorTotalDosProdutosNaMesa();
    });
}

function montarLinhaProduto(value) {
    var t = "<tr id='id-tr-" + value.id + "'>";
    if (!value.imagem || value.imagem == '') {
        t += "<td><i class='fas fa-box-open' style='font-size:20px'></i></td>";
    } else {
        t += "<td><img class='img-produto-seleionado' src='" + getDomain() + "/" + value.imagem + "'></td>";
    }
    t += "<td>" + fcCelulaProduto(value) + "</td>";
    t += "<td class='hidden-when-mobile'>" + fcCelulaPreco(value) + "</td>";
    t += "<td>" + fcInputQuantidade(value, 'alterarAquantidadeDeUmProdutoNaMesa') + "</td>";
    t += "<td class='pegarTotal'>" + real(value.total) + "</td>";
    t += "<td><button class='btn-sm btn-link' onclick='retirarProdutoDaMesa(" + value.id + ", this)'><i class='fas fa-times' style='color:#cc0000;font-size:18px'></i></button></td>";
    t += "</tr>";
    return t;
}

function itemDaMesaValido(value) {
    return !!(
        value &&
        typeof value.id !== 'undefined' &&
        typeof value.produto !== 'undefined' &&
        typeof value.preco !== 'undefined' &&
        typeof value.quantidade !== 'undefined' &&
        typeof value.total !== 'undefined'
    );
}

function parseJsonSeguro(data) {
    if (typeof data === 'object') {
        return data;
    }
    try {
        return JSON.parse(data);
    } catch (e) {
        return null;
    }
}

function renderizarOuAtualizarProdutoNaMesa(value) {
    if (!itemDaMesaValido(value)) {
        return;
    }

    var t = montarLinhaProduto(value);
    var tbody = $(".tabela-de-produto tbody");
    var tr = $("#id-tr-" + value.id);

    verificaSeTemProdutosNaMesa(t);

    if (tr.length) {
        tr.replaceWith(t);
    } else {
        if (tbody.find("td[colspan='6']").length) {
            tbody.html("");
        }
        tbody.append(t);
    }
}

function alterarAquantidadeDeUmProdutoNaMesa(id, quantidade, element) {
    var normalizada = fcNormalizarQtd(quantidade);
    if (!normalizada) {
        element.val(element.data('anterior'));
        modalValidacao('Validação', 'Informe uma quantidade maior que zero.');
        return;
    }
    var rota = pdvBuildUrl("/pdvDiferencial/alterarAquantidadeDeUmProdutoNaMesa/" + id + "/" + normalizada);
    $.get(rota, function (data) {
        var obj = parseJsonSeguro(data);
        if (!obj || obj.status === false) {
            element.val(element.data('anterior'));
            modalValidacao('Quantidade', fcEscape(obj && obj.message ? obj.message : 'Não foi possível alterar a quantidade.'));
            return;
        }
        renderizarOuAtualizarProdutoNaMesa(obj.item);
        obterValorTotalDosProdutosNaMesa();
        calcularTroco();
    });
}

function retirarProdutoDaMesa(id, item) {
    var rota = pdvBuildUrl("/pdvDiferencial/retirarProdutoDaMesa/" + id);
    $.get(rota, function () {
        var tr = $(item).closest('tr');
        tr.fadeOut(300, function () {
            tr.remove();
            obterValorTotalDosProdutosNaMesa();
            verificaSeTemProdutosNaMesa($(".tabela-de-produto tbody tr").length);
            calcularTroco();
        });
    });
}

function obterValorTotalDosProdutosNaMesa() {
    var rota = pdvBuildUrl("/pdvDiferencial/obterValorTotalDosProdutosNaMesa/");
    $.get(rota, function (data) {
        fcRenderizarTotais(parseJsonSeguro(data) || { total: 0 }, {
            total: '#b-mostra-valor-total',
            subtotal: '#subtotal-diferencial',
            desconto: '#desconto_diferencial',
            descontoMaximo: '#desconto-maximo-diferencial'
        });
    });
}

function aplicarDescontoDiferencial() {
    fcAplicarDesconto(pdvBuildUrl("/pdvDiferencial/aplicarDesconto"), $('#desconto_diferencial').val(), window.PDV_TOKEN, function (totais) {
        fcRenderizarTotais(totais, {
            total: '#b-mostra-valor-total',
            subtotal: '#subtotal-diferencial',
            desconto: '#desconto_diferencial',
            descontoMaximo: '#desconto-maximo-diferencial'
        });
        $('#desconto_diferencial').val(Number(totais.desconto) > 0 ? Number(totais.desconto).toLocaleString('pt-BR', { minimumFractionDigits: 2 }) : '');
        calcularTroco();
    });
}

function saveVendasViaSession(token) {
    var meioPagamento   = $('#id_meio_pagamento').val();
    var dataCompensacao = $('#data_compensacao_boleto').val();
    var valorRecebido   = $("#valor_recebido").val();

    if (meioPagamento == "selecione") {
        modalValidacao('Atenção', 'Selecione um meio de pagamento.');
        return false;
    }
    if (meioPagamento == 4 && dataCompensacao == "") {
        modalValidacao('Atenção', 'Informe a data de compensação do boleto.');
        return;
    }

    var erroCrediario = window.crediarioDiferencial ? window.crediarioDiferencial.validar() : null;
    if (erroCrediario) {
        modalValidacao('Crediário', fcEscape(erroCrediario));
        return false;
    }

    $("#button-confirmar-venda").prop('disabled', true);
    modalValidacao('Salvando', 'Processando...');

    var payload = {
        'id_meio_pagamento': meioPagamento,
        'id_cliente':        $('#id_cliente_diferencial').val() || '',
        'data_compensacao':  dataCompensacao,
        'valor_recebido':    meioPagamento == 1 ? (valorRecebido || '') : '',
        'crediario_parcelas':            $('#crediario_parcelas_diferencial').val() || '',
        'crediario_primeiro_vencimento': $('#crediario_vencimento_diferencial').val() || '',
        'crediario_intervalo_dias':      $('#crediario_intervalo_diferencial').val() || '',
        'emitir_nfe':        $('#emitir_nfe_diferencial').is(':checked') ? '1' : '',
        '_token':           token || window.PDV_TOKEN
    };

    var rota = pdvBuildUrl("/pdvDiferencial/saveVendasViaSession");

    $.post(rota, payload, function (result) {
        var resp = parseJsonSeguro(result);

        if (resp && resp.status) {
            modalValidacaoClose();
            if (resp.nota_fiscal) {
                abrirModalCupomFiscal(resp.nota_fiscal);
            } else {
                modalValidacao('Sucesso', 'Venda registrada com sucesso!');
                setTimeout(function () { window.location.reload(); }, 1200);
            }
        } else {
            var msg = (resp && resp.message) ? resp.message
                    : 'Verifique o carrinho e tente novamente.';
            modalValidacao('Erro ao salvar', fcEscape(msg));
            $("#button-confirmar-venda").prop('disabled', false);
        }
    }).fail(function (xhr) {
        modalValidacao('Erro', 'Falha: HTTP ' + xhr.status);
        $("#button-confirmar-venda").prop('disabled', false);
    });
}

function abrirModalCupomFiscal(nota) {
    window.__cupomFiscalAtual = nota;
    $("#cupom-fiscal-body").html(fcMontarComprovante(nota));
    $("#modal-cupom-fiscal").modal({ backdrop: 'static', keyboard: false });
    $("#modal-cupom-fiscal").off('hidden.bs.modal.cupom').on('hidden.bs.modal.cupom', function () {
        window.location.reload();
    });
}

function imprimirCupomFiscalAtual() {
    fcImprimirComprovante(window.__cupomFiscalAtual);
}

function verificaSeTemProdutosNaMesa(t) {
    if (t.length == 0 || t == 1) {
        var vazio = "<tr><td colspan='6' style='text-align:center;padding:20px;color:#999'>Nenhum produto selecionado!</td></tr>";
        $(".tabela-de-produto tbody").html(vazio);
        reiniciaElementosDePagamento();
        $("#id_meio_pagamento").prop('disabled', true);
        $("#button-confirmar-venda").prop('disabled', true);
    } else {
        $("#id_meio_pagamento").prop('disabled', false);
        $("#button-confirmar-venda").prop('disabled', false);
    }
}

function handleAoMudarMeioDePagamento() {
    var elMeio = document.querySelector("#id_meio_pagamento");
    var elData = document.querySelector("#data-compensacao");
    if (!elMeio) return;
    var meio = parseInt(elMeio.value);
    if (meio == 1) {
        $("#div-valor-recebido").show('fast');
        $("#div-troco").show('fast');
        calcularTroco();
    } else {
        $("#div-valor-recebido").hide('fast');
        $("#div-troco").hide('fast');
        $("#button-confirmar-venda").prop('disabled', false);
    }
    if (meio !== 4) {
        elData.classList.remove("visivel");
        elData.value = "";
    } else {
        elData.classList.add("visivel");
    }
}

function calcularTroco() {
    var valorRecebido = $("#valor_recebido").val();
    var meioPagamento = $("#id_meio_pagamento").val();
    if (meioPagamento != 'selecione' && meioPagamento == 1) {
        $("#div-troco").show('fast');
        $("#input_troco").val('...');
        var rota = pdvBuildUrl("/pdvDiferencial/calcularTroco/" + in64(valorRecebido));
        $.get(rota, function (data) {
            var troco = parseJsonSeguro(data) || { valor: 0, message: false };
            if (troco.message != false) {
                $("#button-confirmar-venda").prop('disabled', true);
                $("#valor_recebido").css("background", '#f6e1e1');
                $("#label-valor-pago").html("<br><b style='color:#c34747'>" + troco.message + "</b>");
            } else {
                $("#button-confirmar-venda").prop('disabled', false);
                $("#valor_recebido").css("background", 'transparent');
                $("#label-valor-pago").text("Valor pago");
            }
            $("#input_troco").val(troco.valor.toLocaleString('pt-BR', { minimumFractionDigits: 2 }));
        });
    }
}

function reiniciaElementosDePagamento() {
    $("#id_meio_pagamento").prop('selectedIndex', 0);
    $("#valor_recebido").val('');
    $("#input_troco").val('');
    $("#div-troco").hide('fast');
    $("#div-valor-recebido").hide('fast');
    $("#valor_recebido").css("background", 'transparent');
    $("#label-valor-pago").text("Valor pago");
}
