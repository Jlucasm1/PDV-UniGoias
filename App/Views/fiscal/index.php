<?php
use App\Models\Empresa;
use App\Services\Fiscal\TributacaoRtcService as T;
use System\HtmlComponents\FlashMessage\FlashMessage;
use System\Session\Session;

$url = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$rotulos = [
    T::CALCULADO        => ['Calculado', 'success'],
    T::CALCULO_SIMULADO => ['Calculado c/ alíquota informada', 'warning'],
    T::NAO_APLICAVEL    => ['Não se aplica', 'secondary'],
    T::PENDENTE         => ['Pendente', 'info'],
    T::ERRO             => ['Erro', 'danger'],
];
$rotulosNota = [
    'nao_transmitido' => ['Sem nota', 'secondary'],
    'pendente'        => ['Pendente', 'info'],
    'contingencia'    => ['Contingência', 'warning'],
    'autorizada'      => ['Autorizada', 'success'],
    'rejeitada'       => ['Rejeitada', 'danger'],
    'denegada'        => ['Denegada', 'dark'],
    'cancelada'       => ['Cancelada', 'secondary'],
];
$emissaoAtiva = !empty($configNfe) && (int) $configNfe->ativo === 1;
$regimeAtual = (int) ($empresa->regime_tributario ?? Empresa::REGIME_NORMAL);
$pendentes = (int) ($resumo[T::PENDENTE] ?? 0) + (int) ($resumo[T::ERRO] ?? 0);
?>
<div class="row">
    <div class="card col-lg-12 content-div">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-landmark"></i> Fiscal — CBS e IBS (Reforma Tributária)</h5>
            <?php FlashMessage::show(); ?>

            <div class="alert <?php echo $calculadora['online'] ? 'alert-success' : 'alert-warning'; ?>" style="font-size:13px">
                <b>Calculadora oficial da Receita (RTC):</b> <?php echo $e($calculadora['mensagem']); ?>
                <?php if (!$calculadora['online']): ?>
                    <br>As vendas continuam normalmente; a tributação fica <b>pendente</b> e pode ser reprocessada depois.
                <?php endif; ?>
            </div>

            <div class="alert alert-light" style="font-size:12px;border:1px solid #ddd">
                O sistema calcula CBS/IBS por item com a calculadora oficial e grava o grupo IBSCBS na nota.
                Venda a consumidor sai em <b>NFC-e (modelo 65)</b>; venda a cliente com inscrição estadual (produtor rural, revenda)
                ou marcada no PDV sai em <b>NF-e (modelo 55)</b>.
                A partir de 01/01/2027 a calculadora exige as alíquotas nominais
                    (<?php echo $aliquotas2027
                        ? 'configuradas: CBS ' . $e($aliquotas2027['cbs']) . '%, IBS UF ' . $e($aliquotas2027['ibsEstadual']) . '%, IBS Mun ' . $e($aliquotas2027['ibsMunicipal']) . '%'
                        : '<b>ainda não configuradas</b> — defina RTC_ALIQUOTA_CBS, RTC_ALIQUOTA_IBS_UF e RTC_ALIQUOTA_IBS_MUN no .env com o contador'; ?>).
            </div>

            <div class="row">
                <div class="col-lg-5">
                    <h6><i class="fas fa-building"></i> Dados fiscais do emitente</h6>
                    <form method="post" action="<?php echo $e($url('fiscal/dadosEmpresa')); ?>">
                        <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
                        <div class="form-group">
                            <label for="fiscal-cnpj">CNPJ</label>
                            <input type="text" class="form-control" id="fiscal-cnpj" name="cnpj" maxlength="18"
                                   value="<?php echo $e($empresa->cnpj ?? ''); ?>">
                        </div>
                        <div style="display:grid;grid-template-columns:90px 1fr;gap:8px">
                            <div class="form-group">
                                <label for="fiscal-uf">UF</label>
                                <select class="form-control" id="fiscal-uf" name="uf" required>
                                    <option value="">—</option>
                                    <?php foreach ($ufs as $uf): ?>
                                        <option value="<?php echo $uf; ?>" <?php echo ($empresa->uf ?? '') === $uf ? 'selected' : ''; ?>><?php echo $uf; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="fiscal-ibge">Código do município (IBGE)</label>
                                <input type="text" class="form-control" id="fiscal-ibge" name="codigo_municipio" maxlength="7" required
                                       placeholder="5208707 (Goiânia)" value="<?php echo $e($empresa->codigo_municipio ?? ''); ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="fiscal-regime">Regime tributário</label>
                            <select class="form-control" id="fiscal-regime" name="regime_tributario" required>
                                <option value="<?php echo Empresa::REGIME_NORMAL; ?>" <?php echo $regimeAtual === Empresa::REGIME_NORMAL ? 'selected' : ''; ?>>Regime normal (Lucro Real / Presumido)</option>
                                <option value="<?php echo Empresa::REGIME_SIMPLES_EXCESSO; ?>" <?php echo $regimeAtual === Empresa::REGIME_SIMPLES_EXCESSO ? 'selected' : ''; ?>>Simples Nacional — excesso de sublimite</option>
                                <option value="<?php echo Empresa::REGIME_SIMPLES; ?>" <?php echo $regimeAtual === Empresa::REGIME_SIMPLES ? 'selected' : ''; ?>>Simples Nacional</option>
                            </select>
                        </div>
                        <button class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Salvar</button>
                    </form>
                    <p style="font-size:12px;opacity:.75;margin-top:8px">
                        Cada produto precisa de NCM e cClassTrib no cadastro (ex.: 200038 para insumos agropecuários do Anexo IX,
                        com redução de 60%). Confirme as classificações com o contador.
                    </p>
                </div>

                <div class="col-lg-7">
                    <h6><i class="fas fa-chart-pie"></i> Situação das vendas</h6>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px">
                        <a class="btn btn-sm <?php echo $filtro === null ? 'btn-dark' : 'btn-outline-dark'; ?>" href="<?php echo $e($url('fiscal')); ?>">Todas</a>
                        <?php foreach ($rotulos as $status => [$rotulo, $cor]): ?>
                            <a class="btn btn-sm <?php echo $filtro === $status ? 'btn-' . $cor : 'btn-outline-' . $cor; ?>"
                               href="<?php echo $e($url('fiscal') . (str_contains($url('fiscal'), '?') ? '&' : '?') . 'status=' . $status); ?>">
                                <?php echo $e($rotulo); ?> (<?php echo (int) ($resumo[$status] ?? 0); ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <form method="post" action="<?php echo $e($url('fiscal/reprocessar')); ?>">
                        <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
                        <button class="btn btn-warning btn-sm" <?php echo $pendentes === 0 ? 'disabled' : ''; ?>>
                            <i class="fas fa-sync"></i> Reprocessar pendentes e com erro (<?php echo $pendentes; ?>)
                        </button>
                    </form>
                </div>
            </div>

            <hr>
            <?php include BASE_PATH . '/App/Views/fiscal/_configNfe.php'; ?>

            <hr>
            <?php if (!$documentos): ?>
                <p style="opacity:.7">Nenhuma venda registrada<?php echo $filtro ? ' com esta situação' : ''; ?>.</p>
            <?php else: ?>
                <table class="table tabela-ajustada table-striped" style="width:100%;font-size:13px">
                    <thead>
                    <tr>
                        <th>Data</th>
                        <th>Venda</th>
                        <th style="text-align:right">Total</th>
                        <th style="text-align:right" class="hidden-when-mobile">Base IBS/CBS</th>
                        <th style="text-align:right">CBS</th>
                        <th style="text-align:right">IBS</th>
                        <th>Situação</th>
                        <th>Nota</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($documentos as $d): ?>
                        <?php [$rotulo, $cor] = $rotulos[$d->status_tributacao] ?? [$d->status_tributacao, 'secondary']; ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($d->dh_fato_gerador)); ?></td>
                            <td><small><?php echo $e($d->codigo_venda); ?></small></td>
                            <td style="text-align:right">R$ <?php echo real($d->total_venda ?? 0); ?></td>
                            <td style="text-align:right" class="hidden-when-mobile"><?php echo $d->v_bc_ibscbs !== null ? 'R$ ' . real($d->v_bc_ibscbs) : '—'; ?></td>
                            <td style="text-align:right"><?php echo $d->v_cbs !== null ? 'R$ ' . real($d->v_cbs) : '—'; ?></td>
                            <td style="text-align:right"><?php echo $d->v_ibs !== null ? 'R$ ' . real($d->v_ibs) : '—'; ?></td>
                            <td>
                                <span class="badge badge-<?php echo $cor; ?>"><?php echo $e($rotulo); ?></span>
                                <?php if (!empty($d->mensagem)): ?>
                                    <br><small style="opacity:.8"><?php echo $e(mb_strimwidth($d->mensagem, 0, 160, '…')); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php [$rotuloNota, $corNota] = $rotulosNota[$d->status_transmissao] ?? [$d->status_transmissao, 'secondary']; ?>
                                <span class="badge badge-<?php echo $corNota; ?>"><?php echo $e($rotuloNota); ?></span>
                                <?php if (!empty($d->numero)): ?>
                                    <br><small><?php echo (int) $d->modelo === 55 ? 'NF-e' : 'NFC-e'; ?> <?php echo (int) $d->numero; ?>/<?php echo (int) $d->serie; ?><?php echo (int) $d->ambiente === 2 ? ' · homolog.' : ''; ?></small>
                                <?php endif; ?>
                                <?php if (!empty($d->x_motivo) && $d->status_transmissao !== 'autorizada'): ?>
                                    <br><small style="opacity:.8"><?php echo $e(mb_strimwidth($d->x_motivo, 0, 160, '…')); ?></small>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;white-space:nowrap">
                                <?php if ((int) $d->tem_xml === 1): ?>
                                    <a class="btn btn-sm btn-outline-primary" title="Baixar grupo IBSCBS (XML)"
                                       href="<?php echo $e($url('fiscal/xml/' . $d->codigo_venda)); ?>"><i class="fas fa-file-code"></i></a>
                                <?php endif; ?>
                                <?php if ($emissaoAtiva && in_array($d->status_transmissao, ['nao_transmitido', 'pendente', 'contingencia', 'rejeitada'], true) && (float) ($d->total_venda ?? 0) > 0): ?>
                                    <form method="post" action="<?php echo $e($url('fiscal/transmitir/' . $d->codigo_venda)); ?>" style="display:inline">
                                        <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
                                        <button class="btn btn-sm btn-outline-success" title="Emitir / transmitir a nota"><i class="fas fa-paper-plane"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ((int) $d->tem_nota === 1 && in_array($d->status_transmissao, ['autorizada', 'contingencia'], true)): ?>
                                    <a class="btn btn-sm btn-outline-dark" title="DANFE/DANFCE (PDF)" target="_blank" rel="noopener"
                                       href="<?php echo $e($url('fiscal/danfe/' . $d->codigo_venda)); ?>"><i class="fas fa-print"></i></a>
                                <?php endif; ?>
                                <?php if ((int) $d->tem_nota === 1): ?>
                                    <a class="btn btn-sm btn-outline-secondary" title="XML da nota"
                                       href="<?php echo $e($url('fiscal/xmlNota/' . $d->codigo_venda)); ?>"><i class="fas fa-file-download"></i></a>
                                <?php endif; ?>
                                <?php if ($d->status_transmissao === 'cancelada'): ?>
                                    <a class="btn btn-sm btn-outline-secondary" title="XML do cancelamento"
                                       href="<?php echo $e($url('fiscal/xmlNota/' . $d->codigo_venda) . (str_contains($url('fiscal'), '?') ? '&' : '?') . 'tipo=cancelamento'); ?>"><i class="fas fa-ban"></i></a>
                                <?php endif; ?>
                                <?php if ($d->status_transmissao === 'autorizada'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Cancelar nota e venda"
                                            onclick="fiscalCancelarNota('<?php echo $e($d->codigo_venda); ?>', <?php echo (int) $d->numero; ?>)"><i class="fas fa-times"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<form method="post" id="fiscal-form-cancelar" style="display:none">
    <input type="hidden" name="_token" value="<?php echo $e(TOKEN); ?>">
    <input type="hidden" name="justificativa" id="fiscal-justificativa">
</form>
<script>
    function fiscalCancelarNota(codigo, numero) {
        var just = window.prompt('Cancelar a nota nº ' + numero + ' na SEFAZ e a venda inteira (estoque e crediário são estornados).\n' +
            'Prazo: NFC-e até 30 minutos, NF-e até 24 horas após a autorização.\n\nJustificativa (mínimo 15 caracteres):');
        if (just === null) return;
        if (just.trim().length < 15) { alert('A justificativa precisa de pelo menos 15 caracteres.'); return; }
        var form = document.getElementById('fiscal-form-cancelar');
        form.action = <?php echo json_encode($url('fiscal/cancelarNota/__COD__')); ?>.replace('__COD__', encodeURIComponent(codigo));
        document.getElementById('fiscal-justificativa').value = just.trim();
        form.submit();
    }
</script>
