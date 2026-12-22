/*
 * Frente de caixa agro: funções compartilhadas pelo PDV Padrão e pelo PDV Diferencial.
 * - Quantidade fracionada (KG, L, MT...) com vírgula decimal
 * - Indicação de preço de atacado
 * - Desconto na venda limitado pelo preço mínimo
 * - Leitor de código de barras: "codigo" ou "quantidade*codigo" + Enter
 */

function fcEscape(valor) {
    return String(valor == null ? '' : valor).replace(/[&<>"']/g, function (s) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[s];
    });
}

/** 2.5 -> "2,5"; 3 -> "3" */
function fcQtd(valor) {
    return Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
}

/** "2,5" / "2.5" / "1.250,75" -> "2.5" / "2.5" / "1250.75" (formato aceito na URL e no servidor) */
function fcNormalizarQtd(texto) {
    texto = String(texto == null ? '' : texto).trim();
    if (texto.indexOf(',') !== -1) {
        texto = texto.replace(/\./g, '').replace(',', '.');
    }
    var numero = Number(texto);
    return isFinite(numero) && numero > 0 ? String(Math.round(numero * 1000) / 1000) : '';
}

/** Nome do produto + selo de atacado ou dica de quanto falta para o atacado. */
function fcCelulaProduto(item) {
    var html = fcEscape(item.produto);
    var unidade = fcEscape(item.unidade || 'UN');

    if (item.tipo_preco === 'atacado') {
        html += " <span class='badge badge-success' title='Preço de atacado aplicado'>ATACADO</span>";
    } else if (Number(item.preco_atacado) > 0 && Number(item.qtd_minima_atacado) > 0) {
        html += "<br><small style='color:#8a6d3b'>Atacado " + real(item.preco_atacado) + "/" + unidade +
            " a partir de " + fcQtd(item.qtd_minima_atacado) + " " + unidade + "</small>";
    }
    return html;
}

/** Preço unitário com a unidade, ex.: "R$ 4,90/KG". */
function fcCelulaPreco(item) {
    return real(item.preco) + "<small>/" + fcEscape(item.unidade || 'UN') + "</small>";
}

/** Campo de quantidade: aceita vírgula quando o produto é fracionado. */
function fcInputQuantidade(item, nomeFuncao) {
    var fracionado = Number(item.permite_fracionado) === 1;
    return "<div style='display:flex;align-items:center;gap:4px'>" +
        "<input type='text' inputmode='" + (fracionado ? 'decimal' : 'numeric') + "' class='campo-quantidade' style='width:80px'" +
        " value='" + fcQtd(item.quantidade) + "' data-anterior='" + fcQtd(item.quantidade) + "'" +
        " onchange=\"" + nomeFuncao + "(" + Number(item.id) + ", this.value, $(this))\">" +
        "<small>" + fcEscape(item.unidade || 'UN') + "</small></div>";
}

/** Mostra subtotal, desconto, total e o desconto máximo permitido. */
function fcRenderizarTotais(totais, ids) {
    totais = totais || {};
    window.__fcTotalAtual = Number(totais.total || 0);
    $(document).trigger('fc:totais', [totais]);
    $(ids.total).val(real(totais.total || 0));
    if (ids.subtotal) $(ids.subtotal).text(real(totais.subtotal || 0));
    if (ids.desconto) {
        var campo = $(ids.desconto);
        if (!campo.is(':focus')) {
            campo.val(Number(totais.desconto) > 0 ? Number(totais.desconto).toLocaleString('pt-BR', { minimumFractionDigits: 2 }) : '');
        }
    }
    if (ids.descontoMaximo) {
        $(ids.descontoMaximo).text(Number(totais.subtotal) > 0 ? 'Máx. ' + real(totais.desconto_maximo || 0) : '');
    }
    if (totais.aviso) {
        modalValidacao('Desconto', fcEscape(totais.aviso));
    }
}

function fcAplicarDesconto(url, valor, token, callback) {
    $.post(url, { desconto: valor || '0', _token: token }, function (data) {
        var resposta = typeof data === 'object' ? data : JSON.parse(data);
        if (!resposta.status) {
            modalValidacao('Desconto não permitido', fcEscape(resposta.message));
        }
        callback(resposta.totais || {});
    });
}

/**
 * Liga o leitor de código de barras ao campo: Enter envia o código.
 * Aceita "7891234567890" ou "2,5*7891234567890".
 */
function fcLigarLeitorDeCodigo(seletor, url, token, aoAdicionar) {
    $(document).on('keydown', seletor, function (evento) {
        if (evento.key !== 'Enter') return;
        evento.preventDefault();

        var campo = $(this);
        var codigo = String(campo.val() || '').trim();
        if (!codigo) return;

        $.post(url, { codigo: codigo, _token: token }, function (data) {
            var resposta = typeof data === 'object' ? data : JSON.parse(data);
            if (!resposta || resposta.status === false) {
                modalValidacao('Produto', fcEscape(resposta && resposta.message ? resposta.message : 'Produto não encontrado.'));
                campo.select();
                return;
            }
            campo.val('').focus();
            aoAdicionar(resposta.item);
        });
    });
}

/* ------------------------------------------------------------------
 * Crediário (venda a prazo)
 * ------------------------------------------------------------------ */

function fcMoeda(valor) {
    return Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fcDataBr(iso) {
    if (!iso) return '-';
    var p = String(iso).substring(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
}

/** Mesma regra do servidor: parcelas iguais, diferença de centavos na 1ª. */
function fcSimularParcelas(total, quantidade, primeiroVencimento, intervaloDias) {
    var centavos = Math.round(Number(total || 0) * 100);
    quantidade = Math.max(1, parseInt(quantidade, 10) || 1);
    intervaloDias = Math.max(1, parseInt(intervaloDias, 10) || 30);
    if (!primeiroVencimento || centavos <= 0) return [];
    var base = Math.floor(centavos / quantidade);
    var resto = centavos - base * quantidade;
    var parcelas = [];
    for (var i = 0; i < quantidade; i++) {
        var d = new Date(primeiroVencimento + 'T12:00:00');
        d.setDate(d.getDate() + i * intervaloDias);
        parcelas.push({ numero: i + 1, valor: (base + (i === 0 ? resto : 0)) / 100, vencimento: d.toISOString().substring(0, 10) });
    }
    return parcelas;
}

function fcDataPadraoVencimento(dias) {
    var d = new Date();
    d.setDate(d.getDate() + (dias || 30));
    return d.toISOString().substring(0, 10);
}

/**
 * Liga o painel de crediário de um PDV.
 * cfg: { meio, cliente, painel, parcelas, vencimento, intervalo, info, previa, idMeioCrediario, urlCredito(idCliente) }
 * Retorna função validar() -> mensagem de erro ou null.
 */
function fcTotalAtual() {
    return Number(window.__fcTotalAtual || 0);
}

function fcLigarCrediario(cfg) {
    var situacao = null;

    function aPrazo() {
        return String($(cfg.meio).val()) === String(cfg.idMeioCrediario);
    }

    function atualizarPrevia() {
        if (!aPrazo()) return;
        var parcelas = fcSimularParcelas(fcTotalAtual(), $(cfg.parcelas).val(), $(cfg.vencimento).val(), $(cfg.intervalo).val());
        var html = parcelas.map(function (p) {
            return "<div style='display:flex;justify-content:space-between'><span>" + p.numero + "ª - " + fcDataBr(p.vencimento) + "</span><b>R$ " + fcMoeda(p.valor) + "</b></div>";
        }).join('');
        $(cfg.previa).html(html);
    }

    function carregarCredito() {
        situacao = null;
        var idCliente = $(cfg.cliente).val();
        if (!aPrazo()) return;
        if (!idCliente) {
            $(cfg.info).html("<span style='color:#c62828'>Selecione o cliente/produtor para vender a prazo.</span>");
            return;
        }
        $(cfg.info).text('Consultando crédito...');
        $.get(cfg.urlCredito(idCliente), function (data) {
            situacao = typeof data === 'object' ? data : JSON.parse(data);
            var cor = situacao.bloqueado ? '#c62828' : '#2e7d32';
            var html = "Limite R$ " + fcMoeda(situacao.limite) + " · Em aberto R$ " + fcMoeda(situacao.saldo) +
                "<br><b style='color:" + cor + "'>Disponível R$ " + fcMoeda(situacao.disponivel) + "</b>";
            if (situacao.vencido > 0) html += "<br><span style='color:#c62828'>Vencido: R$ " + fcMoeda(situacao.vencido) + "</span>";
            if (situacao.motivo) html += "<br><span style='color:#c62828'>" + fcEscape(situacao.motivo) + "</span>";
            $(cfg.info).html(html);
            $(cfg.parcelas).attr('max', situacao.max_parcelas || 12);
        });
    }

    function alternar() {
        if (aPrazo()) {
            $(cfg.painel).show('fast');
            if (!$(cfg.vencimento).val()) $(cfg.vencimento).val(fcDataPadraoVencimento(30));
            carregarCredito();
            atualizarPrevia();
        } else {
            $(cfg.painel).hide('fast');
        }
    }

    $(document).on('change', cfg.meio, alternar);
    $(document).on('change', cfg.cliente, carregarCredito);
    $(document).on('fc:totais', atualizarPrevia);
    $(document).on('change input', [cfg.parcelas, cfg.vencimento, cfg.intervalo].join(','), atualizarPrevia);
    alternar();

    return {
        atualizar: atualizarPrevia,
        validar: function () {
            if (!aPrazo()) return null;
            if (!$(cfg.cliente).val()) return 'Venda a prazo exige um cliente/produtor identificado.';
            if (!$(cfg.vencimento).val()) return 'Informe o primeiro vencimento.';
            if (situacao && situacao.bloqueado) return situacao.motivo || 'Cliente sem crédito disponível.';
            if (situacao && fcTotalAtual() > Number(situacao.disponivel) + 0.001) {
                return 'Limite insuficiente. Disponível: R$ ' + fcMoeda(situacao.disponivel) + '.';
            }
            return null;
        }
    };
}

/* ------------------------------------------------------------------
 * Comprovante de venda (substitui a antiga NF simulada)
 * ------------------------------------------------------------------ */

function fcMontarComprovante(nota) {
    nota = nota || {};
    var emitente = nota.emitente || {};
    var consumidor = nota.consumidor || {};
    var totais = nota.totais || {};
    var trib = nota.tributacao || {};
    var tt = trib.totais || null;
    var itens = nota.itens || [];
    var b = "border:1px solid #999;padding:6px;margin-bottom:8px";

    var html = "<div style='font-family:Arial,sans-serif;font-size:12px;color:#222;max-width:760px;margin:0 auto'>";
    html += "<div style='border:1px solid #222;padding:10px'>";
    html += "<div style='text-align:center;border-bottom:1px solid #222;padding-bottom:8px;margin-bottom:8px'>";
    html += "<div style='font-size:16px;font-weight:bold;text-transform:uppercase'>" + fcEscape(emitente.nome || '') + "</div>";
    html += "<div>" + (emitente.cnpj ? "CNPJ " + fcEscape(emitente.cnpj) + " · " : "") + fcEscape(emitente.uf || '') + (emitente.telefone ? " · Tel: " + fcEscape(emitente.telefone) : "") + "</div>";
    html += "</div>";
    html += fcCabecalhoNota(nota.nota, b);
    html += "<div style='" + b + "'><b>Venda</b> " + fcEscape(nota.codigo_venda || '') + " · " + fcEscape(nota.emitida_em || '') + "</div>";
    html += "<div style='" + b + "'><b>Cliente</b><br>" + fcEscape(consumidor.nome || 'Consumidor não identificado') + (consumidor.documento ? " - CPF/CNPJ: " + fcEscape(consumidor.documento) : "") + "</div>";

    html += "<table style='width:100%;border-collapse:collapse;margin-bottom:8px' border='1' cellpadding='5'><thead><tr style='background:#f1f3f5'>" +
        "<th style='text-align:left'>Descrição</th><th style='width:90px'>Qtd</th><th style='width:110px;text-align:right'>Valor</th></tr></thead><tbody>";
    itens.forEach(function (item) {
        var trib = '';
        if (item.v_cbs !== null && item.v_cbs !== undefined) {
            trib = "<br><small>cClassTrib " + fcEscape(item.cclasstrib || '') + (Number(item.reducao) > 0 ? " (red. " + fcMoeda(item.reducao) + "%)" : "") +
                " · CBS R$ " + fcMoeda(item.v_cbs) + " · IBS R$ " + fcMoeda(item.v_ibs) + "</small>";
        }
        html += "<tr><td>" + fcEscape(item.produto) + (item.tipo_preco === 'atacado' ? " <small>(atacado)</small>" : "") +
            "<br><small>" + fcQtd(item.quantidade) + " " + fcEscape(item.unidade || 'UN') + " x R$ " + fcMoeda(item.preco) + "</small>" + trib + "</td>" +
            "<td style='text-align:center'>" + fcQtd(item.quantidade) + " " + fcEscape(item.unidade || 'UN') + "</td>" +
            "<td style='text-align:right'>R$ " + fcMoeda(item.total) + "</td></tr>";
    });
    html += "</tbody></table>";

    html += "<div style='display:grid;grid-template-columns:1fr 1fr;gap:8px'>";
    html += "<div style='border:1px solid #999;padding:8px'><b>Tributos (Reforma Tributária)</b><br>";
    if (tt) {
        html += "Base CBS/IBS: R$ " + fcMoeda(tt.v_bc) + "<br>CBS: R$ " + fcMoeda(tt.v_cbs) + "<br>IBS: R$ " + fcMoeda(tt.v_ibs) +
            " <small>(UF " + fcMoeda(tt.v_ibs_uf) + " / Mun " + fcMoeda(tt.v_ibs_mun) + ")</small>";
    }
    html += "<br><small>" + fcEscape(trib.descricao || '') + (trib.mensagem ? "<br>" + fcEscape(trib.mensagem) : "") + "</small></div>";
    html += "<div style='border:1px solid #999;padding:8px'><b>Totais</b><br>Produtos: R$ " + fcMoeda(totais.subtotal);
    if (Number(totais.desconto) > 0) html += "<br>Desconto: - R$ " + fcMoeda(totais.desconto);
    html += "<br><span style='font-size:14px'><b>Total: R$ " + fcMoeda(totais.total) + "</b></span>";
    html += "<br>Pagamento: " + fcEscape(nota.meio_pagamento || '-');
    if (nota.troco !== null && nota.troco !== undefined) html += "<br>Troco: R$ " + fcMoeda(nota.troco);
    html += "</div></div>";

    if (nota.parcelas && nota.parcelas.length) {
        html += "<div style='" + b + ";margin-top:8px'><b>Crediário - parcelas</b><table style='width:100%;margin-top:4px'>";
        nota.parcelas.forEach(function (p) {
            html += "<tr><td>" + p.numero + "/" + nota.parcelas.length + "</td><td>Vencimento " + fcDataBr(p.vencimento) + "</td><td style='text-align:right'>R$ " + fcMoeda(p.valor) + "</td></tr>";
        });
        html += "</table><div style='margin-top:18px;border-top:1px solid #222;width:60%;text-align:center;font-size:11px'>Assinatura do cliente - reconheço a dívida acima</div></div>";
    }

    html += "</div></div>";
    return html;
}

/* Situação da NF-e/NFC-e da venda e link do DANFE/DANFCE oficial. */
function fcCabecalhoNota(nf, b) {
    var html = "<div style='text-align:center;margin-bottom:8px'>";
    if (!nf) {
        html += "<div style='font-weight:bold;font-size:14px'>COMPROVANTE DE VENDA</div>";
        html += "<div style='font-size:11px'>Não é documento fiscal · emissão de NF-e/NFC-e desligada</div></div>";
        return html;
    }
    var autorizada = nf.status === 'autorizada';
    var contingencia = nf.status === 'contingencia';
    var titulo = (autorizada || contingencia) ? (nf.descricao || 'Nota') + " nº " + fcEscape(String(nf.numero || '')) + " · série " + fcEscape(String(nf.serie || ''))
        : "COMPROVANTE DE VENDA";
    html += "<div style='font-weight:bold;font-size:14px'>" + titulo + "</div>";
    if (nf.homologacao) {
        html += "<div style='font-size:11px;color:#b00'>AMBIENTE DE HOMOLOGAÇÃO - SEM VALOR FISCAL</div>";
    }
    if (autorizada) {
        html += "<div style='font-size:11px'>Autorizada · protocolo " + fcEscape(nf.protocolo || '') + "</div>";
    } else if (contingencia) {
        html += "<div style='font-size:11px;color:#b00'>Emitida em contingência offline - pendente de autorização</div>";
    } else {
        html += "<div style='font-size:11px;color:#b00'>Nota fiscal não autorizada (" + fcEscape(nf.status || '') + "): " + fcEscape(nf.mensagem || '') + "</div>";
    }
    html += "</div>";
    if (nf.chave) {
        html += "<div style='" + b + ";font-size:11px;word-break:break-all'><b>Chave de acesso</b><br>" + fcEscape(String(nf.chave).replace(/(\d{4})(?=\d)/g, '$1 ')) + "</div>";
    }
    if (nf.danfe_url) {
        var base = (typeof getDomain === 'function') ? getDomain() + '/' : '';
        html += "<div style='" + b + ";text-align:center' class='fc-danfe-link'><a href='" + fcEscape(base + nf.danfe_url) + "' target='_blank' rel='noopener'>" +
            "Imprimir " + (nf.modelo === 55 ? 'DANFE' : 'DANFCE') + " oficial (PDF)</a></div>";
    }
    return html;
}

function fcImprimirComprovante(nota) {
    if (!nota) return;
    var janela = window.open('', '_blank');
    if (!janela) return;
    janela.document.write("<html><head><title>Comprovante de venda</title></head><body>" + fcMontarComprovante(nota) + "</body></html>");
    janela.document.close();
    janela.focus();
    janela.print();
}
