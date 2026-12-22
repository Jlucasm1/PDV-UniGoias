<?php
/**
 * Configuração da emissão NF-e/NFC-e. Espera $configNfe, $resumoNotas, $bibliotecaNfe, $e, $url.
 * CSC e certificado nunca voltam para a tela: ficam cifrados no banco.
 */
$c = $configNfe ?: (object) [];
$v = static fn(string $campo, $padrao = '') => $c->{$campo} ?? $padrao;
$validade = !empty($c->certificado_validade) ? strtotime($c->certificado_validade) : null;
$diasValidade = $validade ? (int) floor(($validade - time()) / 86400) : null;
$pendentesNota = (int) ($resumoNotas['pendente'] ?? 0) + (int) ($resumoNotas['contingencia'] ?? 0) + (int) ($resumoNotas['rejeitada'] ?? 0);
?>
<h6><i class="fas fa-file-invoice"></i> Emissão de NF-e / NFC-e</h6>

<?php if (!$bibliotecaNfe): ?>
    <div class="alert alert-danger" style="font-size:12px">
        O servidor ainda não tem a biblioteca de NF-e: rode <code>composer install</code> e habilite as extensões PHP
        <code>soap</code> e <code>openssl</code>.
    </div>
<?php endif; ?>

<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;font-size:13px">
    <span class="badge badge-<?php echo (int) $v('ativo', 0) === 1 ? 'success' : 'secondary'; ?>">
        <?php echo (int) $v('ativo', 0) === 1 ? 'Emissão ligada' : 'Emissão desligada'; ?>
    </span>
    <?php if ((int) $v('ativo', 0) === 1): ?>
        <span class="badge badge-<?php echo (int) $v('ambiente', 2) === 1 ? 'danger' : 'warning'; ?>">
            <?php echo (int) $v('ambiente', 2) === 1 ? 'PRODUÇÃO' : 'Homologação (sem valor fiscal)'; ?>
        </span>
    <?php endif; ?>
    <?php if ($validade): ?>
        <span class="badge badge-<?php echo $diasValidade < 0 ? 'danger' : ($diasValidade <= 30 ? 'warning' : 'light'); ?>" style="border:1px solid #ccc">
            Certificado: <?php echo $e($v('certificado_titular')); ?> · vence <?php echo date('d/m/Y', $validade); ?>
            <?php echo $diasValidade < 0 ? '(VENCIDO)' : "({$diasValidade} dias)"; ?>
        </span>
    <?php endif; ?>
    <?php foreach (['autorizada' => 'autorizadas', 'contingencia' => 'em contingência', 'pendente' => 'pendentes', 'rejeitada' => 'rejeitadas', 'cancelada' => 'canceladas'] as $st => $rot): ?>
        <?php if (!empty($resumoNotas[$st])): ?>
            <span class="badge badge-light" style="border:1px solid #ccc"><?php echo (int) $resumoNotas[$st] . ' ' . $rot; ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($pendentesNota > 0 && (int) $v('ativo', 0) === 1): ?>
        <form method="post" action="<?php echo $e($url('fiscal/transmitirPendentes')); ?>" style="display:inline">
            <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
            <button class="btn btn-sm btn-success"><i class="fas fa-paper-plane"></i> Transmitir pendentes (<?php echo $pendentesNota; ?>)</button>
        </form>
    <?php endif; ?>
</div>
<?php if (!empty($resumoNotas['contingencia'])): ?>
    <div class="alert alert-warning" style="font-size:12px">
        Há NFC-e emitida em contingência offline: transmita em até 24 horas da emissão.
    </div>
<?php endif; ?>

<details <?php echo !$configNfe ? 'open' : ''; ?>>
    <summary style="cursor:pointer;font-size:13px;margin-bottom:8px"><b>Configurar emissão</b> (emitente, séries, CSC e certificado A1)</summary>
    <div class="alert alert-light" style="font-size:12px;border:1px solid #ddd">
        Comece em <b>homologação</b>: as notas vão para o ambiente de testes da SEFAZ e não têm valor fiscal.
        Para produção é preciso o credenciamento da empresa como emissora de NFC-e/NF-e na SEFAZ do estado,
        o <b>CSC</b> (código de segurança do contribuinte, gerado no portal da SEFAZ) e o certificado digital <b>A1</b> (.pfx) do CNPJ.
        Revise CFOP, CST/CSOSN e cBenef dos produtos com o contador.
    </div>
    <form method="post" enctype="multipart/form-data" action="<?php echo $e($url('fiscal/configNfe')); ?>" autocomplete="off">
        <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
        <div class="row">
            <div class="col-lg-6">
                <div class="form-check" style="margin-bottom:8px">
                    <input class="form-check-input" type="checkbox" name="ativo" value="1" id="nfe-ativo" <?php echo (int) $v('ativo', 0) === 1 ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="nfe-ativo"><b>Emitir nota nas vendas do PDV</b></label>
                </div>
                <div class="form-group">
                    <label for="nfe-ambiente">Ambiente</label>
                    <select class="form-control form-control-sm" name="ambiente" id="nfe-ambiente">
                        <option value="2" <?php echo (int) $v('ambiente', 2) === 2 ? 'selected' : ''; ?>>Homologação (testes, sem valor fiscal)</option>
                        <option value="1" <?php echo (int) $v('ambiente', 2) === 1 ? 'selected' : ''; ?>>Produção</option>
                    </select>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                    <div class="form-group"><label for="nfe-razao">Razão social *</label>
                        <input class="form-control form-control-sm" id="nfe-razao" name="razao_social" maxlength="60" value="<?php echo $e($v('razao_social')); ?>"></div>
                    <div class="form-group"><label for="nfe-fantasia">Nome fantasia</label>
                        <input class="form-control form-control-sm" id="nfe-fantasia" name="nome_fantasia" maxlength="60" value="<?php echo $e($v('nome_fantasia')); ?>"></div>
                    <div class="form-group"><label for="nfe-ie">Inscrição estadual *</label>
                        <input class="form-control form-control-sm" id="nfe-ie" name="ie" maxlength="14" value="<?php echo $e($v('ie')); ?>"></div>
                    <div class="form-group"><label for="nfe-fone">Telefone</label>
                        <input class="form-control form-control-sm" id="nfe-fone" name="telefone" maxlength="14" value="<?php echo $e($v('telefone')); ?>"></div>
                    <div class="form-group"><label for="nfe-cep">CEP *</label>
                        <input class="form-control form-control-sm" id="nfe-cep" name="cep" maxlength="9" value="<?php echo $e($v('cep')); ?>"></div>
                    <div class="form-group"><label for="nfe-mun">Município *</label>
                        <input class="form-control form-control-sm" id="nfe-mun" name="municipio" maxlength="60" value="<?php echo $e($v('municipio')); ?>"></div>
                </div>
                <div class="form-group"><label for="nfe-lgr">Logradouro *</label>
                    <input class="form-control form-control-sm" id="nfe-lgr" name="logradouro" maxlength="60" value="<?php echo $e($v('logradouro')); ?>"></div>
                <div style="display:grid;grid-template-columns:90px 1fr 1fr;gap:8px">
                    <div class="form-group"><label for="nfe-nro">Número *</label>
                        <input class="form-control form-control-sm" id="nfe-nro" name="numero" maxlength="10" value="<?php echo $e($v('numero')); ?>"></div>
                    <div class="form-group"><label for="nfe-cpl">Complemento</label>
                        <input class="form-control form-control-sm" id="nfe-cpl" name="complemento" maxlength="60" value="<?php echo $e($v('complemento')); ?>"></div>
                    <div class="form-group"><label for="nfe-bairro">Bairro *</label>
                        <input class="form-control form-control-sm" id="nfe-bairro" name="bairro" maxlength="60" value="<?php echo $e($v('bairro')); ?>"></div>
                </div>
            </div>
            <div class="col-lg-6">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                    <div class="form-group"><label for="nfe-serie65">Série NFC-e</label>
                        <input type="number" min="0" max="889" class="form-control form-control-sm" id="nfe-serie65" name="serie_nfce" value="<?php echo (int) $v('serie_nfce', 1); ?>"></div>
                    <div class="form-group"><label for="nfe-prox65">Próximo nº NFC-e</label>
                        <input type="number" min="1" class="form-control form-control-sm" id="nfe-prox65" name="proximo_nfce" value="<?php echo (int) $v('proximo_nfce', 1); ?>"></div>
                    <div class="form-group"><label for="nfe-serie55">Série NF-e</label>
                        <input type="number" min="0" max="889" class="form-control form-control-sm" id="nfe-serie55" name="serie_nfe" value="<?php echo (int) $v('serie_nfe', 1); ?>"></div>
                    <div class="form-group"><label for="nfe-prox55">Próximo nº NF-e</label>
                        <input type="number" min="1" class="form-control form-control-sm" id="nfe-prox55" name="proximo_nfe" value="<?php echo (int) $v('proximo_nfe', 1); ?>"></div>
                    <div class="form-group"><label for="nfe-pis">Alíquota PIS (%)</label>
                        <input class="form-control form-control-sm" id="nfe-pis" name="aliquota_pis" value="<?php echo $e($v('aliquota_pis', '0.65')); ?>"></div>
                    <div class="form-group"><label for="nfe-cofins">Alíquota COFINS (%)</label>
                        <input class="form-control form-control-sm" id="nfe-cofins" name="aliquota_cofins" value="<?php echo $e($v('aliquota_cofins', '3.00')); ?>"></div>
                    <div class="form-group"><label for="nfe-cscid">ID do CSC (NFC-e)</label>
                        <input class="form-control form-control-sm" id="nfe-cscid" name="csc_id" maxlength="6" value="<?php echo $e($v('csc_id')); ?>"></div>
                    <div class="form-group"><label for="nfe-csc">CSC <?php echo !empty($c->csc_cifrado) ? '<small>(gravado — preencha só para trocar)</small>' : ''; ?></label>
                        <input type="password" class="form-control form-control-sm" id="nfe-csc" name="csc" maxlength="36" autocomplete="new-password"></div>
                </div>
                <div class="form-group">
                    <label for="nfe-cert">Certificado A1 (.pfx) <?php echo !empty($c->certificado_cifrado) ? '<small>(gravado — envie só para trocar)</small>' : ''; ?></label>
                    <input type="file" class="form-control-file" id="nfe-cert" name="certificado" accept=".pfx,.p12">
                </div>
                <div class="form-group">
                    <label for="nfe-cert-senha">Senha do certificado</label>
                    <input type="password" class="form-control form-control-sm" id="nfe-cert-senha" name="certificado_senha" autocomplete="new-password">
                </div>
                <p style="font-size:11px;opacity:.75">
                    As alíquotas de PIS/COFINS valem para produtos com CST 01/02 (cumulativo: 0,65% e 3%; não cumulativo: 1,65% e 7,6%).
                    Produto sem CST de PIS/COFINS no cadastro usa 01 (ou 49 no Simples Nacional). Insumos agropecuários com
                    alíquota zero devem ter CST 06 no cadastro do produto. Confirme com o contador.
                </p>
            </div>
        </div>
        <button class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Salvar configuração</button>
    </form>
</details>
