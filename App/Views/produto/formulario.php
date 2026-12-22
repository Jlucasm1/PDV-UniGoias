<?php
use App\Services\Pdv\PrecificacaoPdv;

$unidadeAtual    = PrecificacaoPdv::unidadeValida($produto->unidade ?? 'UN');
$fracionadoAtual = (int) ($produto->permite_fracionado ?? 0) === 1;
$qtdMinimaAtual  = (float) ($produto->qtd_minima_atacado ?? 0);
?>
<style>
    .configuracao_produto { padding-top:10px;margin-bottom:15px;border-bottom:1px solid #eee; }
    .toggle-wrap { display:flex;align-items:center;gap:8px;margin:4px 0; }
    .toggle-wrap input[type=checkbox] { width:16px;height:16px;cursor:pointer; }
    .qtd-off { opacity:0.4;pointer-events:none; }
</style>

<?php if (isset($produto->id) && !empty($produto->codigo)): ?>
<div class="text-center" style="background:#fffcf5;padding:8px;margin-bottom:10px">
    <?php echo codigoDeBarrasParaSvg($produto->codigo); ?><br>
    <small><?php echo $produto->codigo; ?></small>
</div>
<?php endif; ?>

<form method="post"
      action="<?php echo isset($produto->id) ? BASEURL.'/produto/update' : BASEURL.'/produto/save'; ?>"
      enctype="multipart/form-data"
      id="form-produto">

    <input type="hidden" name="_token" value="<?php echo TOKEN; ?>">
    <?php if (isset($produto->id)): ?>
        <input type="hidden" name="id" value="<?php echo $produto->id; ?>">
    <?php endif; ?>

    <div class="configuracao_produto">
        <div class="row">
            <div class="col-6">
                <div class="toggle-wrap">
                    <input type="checkbox" id="chk_vendas" name="mostrar_em_vendas"
                        <?php echo (!isset($produto->mostrar_em_vendas) || $produto->mostrar_em_vendas == 1) ? 'checked' : ''; ?>>
                    <label for="chk_vendas"><small>Mostrar no PDV</small></label>
                </div>
            </div>
            <div class="col-6">
                <div class="toggle-wrap">
                    <input type="checkbox" id="chk_estoque" name="ativar_quantidade"
                        <?php echo (!isset($produto->ativar_quantidade) || $produto->ativar_quantidade == 1) ? 'checked' : ''; ?>>
                    <label for="chk_estoque"><small>Controlar estoque</small></label>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="form-group">
                <label>Nome *</label>
                <input type="text" class="form-control" name="nome" id="nome"
                       placeholder="Ex: Ração Bovina 40kg"
                       value="<?php echo isset($produto->nome) ? e($produto->nome) : ''; ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Preço *</label>
                <input type="text" class="form-control" name="preco" id="preco"
                       placeholder="0,00" oninput="atualizarMargemProduto()"
                       value="<?php echo isset($produto->preco) ? number_format((float)$produto->preco, 2, ',', '.') : ''; ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label>Custo (compra)</label>
                <input type="text" class="form-control" name="preco_compra" id="preco_compra"
                       placeholder="0,00" oninput="atualizarMargemProduto()"
                       value="<?php echo isset($produto->preco_compra) ? number_format((float)$produto->preco_compra, 2, ',', '.') : ''; ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label>Preço mínimo de venda</label>
                <input type="text" class="form-control" name="preco_minimo" id="preco_minimo"
                       placeholder="0,00" oninput="atualizarMargemProduto()"
                       value="<?php echo isset($produto->preco_minimo) ? number_format((float)$produto->preco_minimo, 2, ',', '.') : ''; ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label>Margem</label>
                <div id="info-margem" style="padding-top:8px;font-size:13px">-</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Unidade de venda</label>
                <select class="form-control" name="unidade" id="unidade">
                    <?php foreach (PrecificacaoPdv::UNIDADES as $sigla => $nomeUnidade): ?>
                        <option value="<?php echo $sigla; ?>" <?php echo $sigla === $unidadeAtual ? 'selected' : ''; ?>>
                            <?php echo $sigla . ' - ' . $nomeUnidade; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="toggle-wrap" style="margin-top:6px">
                    <input type="checkbox" id="chk_fracionado" name="permite_fracionado" <?php echo $fracionadoAtual ? 'checked' : ''; ?>>
                    <label for="chk_fracionado"><small>Vende fracionado (ex.: 2,5 KG)</small></label>
                </div>
            </div>
        </div>
        <div class="col-md-3" id="div-qtd">
            <div class="form-group">
                <label>Qtd. Estoque</label>
                <input type="number" class="form-control" name="quantidade" id="quantidade"
                       min="0" step="<?php echo $fracionadoAtual ? '0.001' : '1'; ?>" placeholder="0"
                       value="<?php echo isset($produto->quantidade) ? rtrim(rtrim(number_format((float) $produto->quantidade, 3, '.', ''), '0'), '.') : 0; ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Preço atacado</label>
                <input type="text" class="form-control" name="preco_atacado" id="preco_atacado"
                       placeholder="0,00 (opcional)"
                       value="<?php echo !empty($produto->preco_atacado) && (float) $produto->preco_atacado > 0 ? number_format((float) $produto->preco_atacado, 2, ',', '.') : ''; ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Atacado a partir de</label>
                <input type="text" class="form-control" name="qtd_minima_atacado" id="qtd_minima_atacado"
                       placeholder="Ex: 10"
                       value="<?php echo $qtdMinimaAtual > 0 ? formataQuantidade($qtdMinimaAtual) : ''; ?>">
                <small style="opacity:.7">Quantidade na mesma venda</small>
            </div>
        </div>
        <div class="col-md-12">
            <small style="font-weight:bold;opacity:.8"><i class="fas fa-landmark"></i> Tributação (CBS/IBS) — confirme com o contador</small>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="ncm">NCM</label>
                <input type="text" class="form-control" name="ncm" id="ncm" maxlength="10" placeholder="Ex: 31052000"
                       value="<?php echo isset($produto->ncm) ? e($produto->ncm) : ''; ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="cclasstrib">cClassTrib</label>
                <input type="text" class="form-control" name="cclasstrib" id="cclasstrib" maxlength="6" list="lista-cclasstrib"
                       placeholder="Ex: 200038" value="<?php echo isset($produto->cclasstrib) ? e($produto->cclasstrib) : ''; ?>">
                <datalist id="lista-cclasstrib">
                    <option value="000001">Tributação integral</option>
                    <option value="200038">Insumos agropecuários (Anexo IX) — redução 60%</option>
                    <option value="200036">Produtos agropecuários in natura — redução 60%</option>
                    <option value="200034">Alimentos destinados ao consumo humano (Anexo VII) — redução 60%</option>
                    <option value="200003">Alimentação humana (Anexo I) — redução 100%</option>
                    <option value="200002">Fornecimento a produtor rural não contribuinte — redução 100%</option>
                    <option value="515001">Insumos agropecuários (Anexo IX) com diferimento</option>
                </datalist>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="aliquota_icms">Alíquota ICMS (%)</label>
                <input type="text" class="form-control" name="aliquota_icms" id="aliquota_icms" placeholder="0"
                       value="<?php echo isset($produto->aliquota_icms) && (float) $produto->aliquota_icms > 0 ? e(str_replace('.', ',', (string) (float) $produto->aliquota_icms)) : ''; ?>">
                <small style="opacity:.7">Com CST 20 aplica-se sobre a base reduzida; o ICMS sai da base do IBS/CBS</small>
            </div>
        </div>
        <?php $pf = static fn(string $campo) => isset($produto->{$campo}) ? e((string) $produto->{$campo}) : ''; ?>
        <div class="col-md-12">
            <small style="font-weight:bold;opacity:.8"><i class="fas fa-file-invoice"></i> Nota fiscal (NF-e/NFC-e)</small>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="cfop">CFOP</label>
                <input type="text" class="form-control" name="cfop" id="cfop" maxlength="4" placeholder="5102" list="lista-cfop" value="<?php echo $pf('cfop'); ?>">
                <datalist id="lista-cfop">
                    <option value="5101">Venda de produção do estabelecimento</option>
                    <option value="5102">Venda de mercadoria adquirida de terceiros</option>
                    <option value="5405">Venda de mercadoria com ICMS-ST já retido</option>
                </datalist>
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="origem">Origem</label>
                <select class="form-control" name="origem" id="origem">
                    <?php foreach ([0 => '0 - Nacional', 1 => '1 - Estrangeira (importação direta)', 2 => '2 - Estrangeira (mercado interno)',
                                    3 => '3 - Nacional, importado 40% a 70%', 5 => '5 - Nacional, importado até 40%', 8 => '8 - Nacional, importado acima de 70%'] as $cod => $rot): ?>
                        <option value="<?php echo $cod; ?>" <?php echo (int) ($produto->origem ?? 0) === $cod ? 'selected' : ''; ?>><?php echo e($rot); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="cst_icms">CST/CSOSN ICMS</label>
                <input type="text" class="form-control" name="cst_icms" id="cst_icms" maxlength="3" list="lista-cst-icms" placeholder="00 ou 102" value="<?php echo $pf('cst_icms'); ?>">
                <datalist id="lista-cst-icms">
                    <option value="00">Tributada integralmente</option>
                    <option value="20">Com redução de base de cálculo</option>
                    <option value="40">Isenta</option>
                    <option value="41">Não tributada</option>
                    <option value="51">Diferimento</option>
                    <option value="60">ICMS cobrado anteriormente por ST</option>
                    <option value="102">Simples Nacional sem crédito</option>
                    <option value="500">Simples Nacional - ST cobrado anteriormente</option>
                </datalist>
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="reducao_bc_icms">Redução BC (%)</label>
                <input type="text" class="form-control" name="reducao_bc_icms" id="reducao_bc_icms" placeholder="0"
                       value="<?php echo isset($produto->reducao_bc_icms) && (float) $produto->reducao_bc_icms > 0 ? e(str_replace('.', ',', (string) (float) $produto->reducao_bc_icms)) : ''; ?>">
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="cbenef">cBenef</label>
                <input type="text" class="form-control" name="cbenef" id="cbenef" maxlength="10" placeholder="GO......" value="<?php echo $pf('cbenef'); ?>">
                <small style="opacity:.7">Obrigatório em GO p/ CST 20/40/41/50/51</small>
            </div>
        </div>
        <div class="col-md-2">
            <div class="form-group">
                <label for="cst_pis_cofins">CST PIS/COFINS</label>
                <input type="text" class="form-control" name="cst_pis_cofins" id="cst_pis_cofins" maxlength="2" list="lista-cst-pis" placeholder="01" value="<?php echo $pf('cst_pis_cofins'); ?>">
                <datalist id="lista-cst-pis">
                    <option value="01">Tributável - alíquota básica</option>
                    <option value="04">Monofásica - revenda a alíquota zero</option>
                    <option value="06">Alíquota zero (ex.: fertilizantes, defensivos, sementes)</option>
                    <option value="07">Isenta</option>
                    <option value="49">Outras operações de saída</option>
                </datalist>
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label>Código de Barras</label>
                <input type="text" class="form-control" name="codigo" id="codigo"
                       placeholder="Deixe vazio para gerar automaticamente"
                       value="<?php echo isset($produto->codigo) ? e($produto->codigo) : ''; ?>">
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label>Imagem</label>
                <input type="file" class="form-control" name="imagem" accept="image/*" id="inp-imagem">
                <div style="margin-top:6px">
                    <?php if (!empty($produto->imagem)): ?>
                        <img src="<?php echo BASEURL.'/'.$produto->imagem; ?>" id="img-preview"
                             style="width:55px;height:55px;object-fit:cover;border-radius:6px;border:1px solid #ddd">
                    <?php else: ?>
                        <img src="" id="img-preview" style="display:none;width:55px;height:55px;object-fit:cover;border-radius:6px;border:1px solid #ddd">
                        <i class="fas fa-box-open" id="img-icon" style="font-size:36px;color:#ccc"></i>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-12">
            <div class="form-group">
                <label>Descrição</label>
                <textarea class="form-control" name="descricao" rows="2"
                          placeholder="Descrição opcional"><?php echo isset($produto->descricao) ? e(strip_tags($produto->descricao)) : ''; ?></textarea>
            </div>
        </div>
    </div>

    <div style="text-align:right;margin-top:5px">
        <button type="button" class="btn btn-default" data-dismiss="modal" style="margin-right:6px">
            Cancelar
        </button>
        <button type="button" class="btn btn-success" onclick="salvarProduto()">
            <i class="fas fa-save"></i> Salvar
        </button>
    </div>
</form>

<script>
(function(){
    // Controle do campo quantidade
    function syncQtd() {
        var on = document.getElementById('chk_estoque').checked;
        document.getElementById('div-qtd').className = 'col-md-3' + (on ? '' : ' qtd-off');
        document.getElementById('quantidade').readOnly = !on;
    }
    syncQtd();
    document.getElementById('chk_estoque').addEventListener('change', syncQtd);

    // Estoque com casas decimais apenas para produto fracionado
    document.getElementById('chk_fracionado').addEventListener('change', function () {
        document.getElementById('quantidade').step = this.checked ? '0.001' : '1';
    });

    // Preview imagem
    document.getElementById('inp-imagem').addEventListener('change', function(){
        var f = this.files[0]; if (!f) return;
        var r = new FileReader();
        r.onload = function(e){
            var p = document.getElementById('img-preview');
            var i = document.getElementById('img-icon');
            p.src = e.target.result; p.style.display = 'inline-block';
            if (i) i.style.display = 'none';
        };
        r.readAsDataURL(f);
    });

    // Submit
    window.salvarProduto = function(){
        var nome  = document.getElementById('nome').value.trim();
        var preco = document.getElementById('preco').value.trim();
        if (!nome)  { modalValidacao('Validação', 'Informe o <b>Nome</b> do produto.'); return; }
        if (!preco) { modalValidacao('Validação', 'Informe o <b>Preço</b> do produto.'); return; }

        // Normaliza preço: "9,90" → "9.90"
        var precoNorm = preco.replace(/[^\d,]/g, '').replace(',', '.');
        document.getElementById('preco').value = precoNorm;

        var form = document.getElementById('form-produto');
        if (typeof ensureTabHiddenField === 'function') {
            ensureTabHiddenField(form, typeof getCurrentTabId === 'function' ? getCurrentTabId() : null);
        }
        var formData = new FormData(form);

        fetch(form.action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-Tab-Id': typeof getCurrentTabId === 'function' ? getCurrentTabId() : ''
            }
        })
            .then(function(resp){ return resp.json(); })
            .then(function(retorno){
                if (retorno && retorno.status) {
                    fecharModalERecarregar();
                    return;
                }
                modalValidacao('Erro', retorno && retorno.message ? retorno.message : 'Não foi possível salvar o produto.');
            })
            .catch(function(){
                modalValidacao('Erro', 'Não foi possível salvar o produto.');
            });
    };
})();
</script>

<script>
function parseMoedaBR(v) {
    v = String(v || '').replace(/[^\d,]/g, '').replace(',', '.');
    return parseFloat(v) || 0;
}
function atualizarMargemProduto() {
    var preco = parseMoedaBR($('#preco').val());
    var custo = parseMoedaBR($('#preco_compra').val());
    var minimo = parseMoedaBR($('#preco_minimo').val());
    var el = $('#info-margem');
    if (!preco || !custo) { el.text('-'); return; }
    var mg = (preco - custo) / preco * 100;
    var t = 'Tabela: ' + mg.toFixed(1) + '%';
    if (minimo) {
        var mm = (minimo - custo) / minimo * 100;
        t += '<br>No mínimo: ' + mm.toFixed(1) + '%';
        el.css('color', mm < 0 ? '#cc0000' : '#2d8a34');
    }
    el.html(t);
}
atualizarMargemProduto();
</script>
