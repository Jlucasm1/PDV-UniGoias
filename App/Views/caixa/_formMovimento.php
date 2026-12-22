<?php
/**
 * Formulário de sangria/suprimento. Espera $idSessaoMovimento (int) e $voltarMovimento ('home'|'fechamento').
 */
$sufixo = (int) $idSessaoMovimento;
?>
<form method="post" action="<?php echo htmlspecialchars(\System\Session\Session::appendTabToUrl(BASEURL . '/caixa/movimento'), ENT_QUOTES, 'UTF-8'); ?>"
      class="d-print-none" style="border:1px dashed #bbb;border-radius:8px;padding:10px;margin-top:10px">
    <input type="hidden" name="_token" value="<?php echo TOKEN; ?>">
    <input type="hidden" name="id_sessao" value="<?php echo $sufixo; ?>">
    <input type="hidden" name="voltar" value="<?php echo $voltarMovimento === 'fechamento' ? 'fechamento' : 'home'; ?>">
    <b style="font-size:13px"><i class="fas fa-exchange-alt"></i> Sangria / suprimento</b>
    <div style="display:flex;gap:12px;margin:6px 0;font-size:13px">
        <label style="margin:0"><input type="radio" name="tipo" value="sangria" checked> Sangria <small style="opacity:.7">(retirar dinheiro)</small></label>
        <label style="margin:0"><input type="radio" name="tipo" value="suprimento"> Suprimento <small style="opacity:.7">(reforço de troco)</small></label>
    </div>
    <div style="display:grid;grid-template-columns:130px 1fr;gap:8px">
        <input type="text" class="form-control form-control-sm campo-moeda" name="valor" placeholder="R$ 0,00" required
               aria-label="Valor" id="mov-valor-<?php echo $sufixo; ?>">
        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255" required
               placeholder="Motivo (ex.: depósito no cofre, troco do cofre)" aria-label="Motivo" id="mov-motivo-<?php echo $sufixo; ?>">
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px">
        <label style="margin:0;font-size:12px"><input type="checkbox" name="imprimir" value="1" checked> Imprimir comprovante</label>
        <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-check"></i> Lançar</button>
    </div>
</form>
