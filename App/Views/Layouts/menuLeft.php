<?php
use App\Config\ConfigPerfil;
use System\Session\Session;

$perfilAtual = (int) Session::get('idPerfil');
$isVendedor = $perfilAtual === ConfigPerfil::vendedor();
$temAcessoGerencial = in_array($perfilAtual, ConfigPerfil::perfisComAcessoGerencial(), true);
$caixaAberto = (bool) Session::get('idCaixaSessao');
$pdvBloqueadoParaVendedor = $isVendedor && !$caixaAberto;
$pdvDiferencial = (int) ($configPdv->id_tipo_pdv ?? 1) !== 1;
$rotaPdv = $pdvDiferencial ? 'pdvDiferencial' : 'pdvPadrao';
$tabUrl = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));

// Item do menu: marca a rota atual (classe + aria-current) com o helper existente.
$item = static function (string $rota, string $icone, string $rotulo, string $rotaAtiva = '', string $tag = '') use ($tabUrl): void {
    ob_start();
    currentRouteFromMenu($rotaAtiva !== '' ? $rotaAtiva : $rota);
    $ativo = trim((string) ob_get_clean()) !== '';
    ?>
        <li>
            <a href="<?= $tabUrl($rota) ?>" class="<?= $ativo ? 'currentRouteFromMenu' : '' ?>" <?= $ativo ? 'aria-current="page"' : '' ?>>
                <i class="<?= $icone ?>" aria-hidden="true"></i>
                <p><?= e($rotulo) ?><?php if ($tag !== ''): ?> <span class="pdv-nav-tag"><?= e($tag) ?></span><?php endif; ?></p>
            </a>
        </li>
    <?php
};
?>
<div class="sidebar-wrapper">
    <ul class="nav" aria-label="Menu principal">

        <?php $item('home', 'fas fa-th-large', $isVendedor ? 'Início / Meu caixa' : 'Painel'); ?>

        <li class="pdv-nav-section" role="presentation">Vendas</li>

        <?php if ($pdvBloqueadoParaVendedor): ?>
        <li>
            <a href="#" class="disabled" aria-disabled="true" onclick="return false;" title="Abra um caixa para acessar o PDV.">
                <i class="fas fa-cash-register" aria-hidden="true"></i>
                <p>
                    <span>Frente de caixa<span class="pdv-nav-hint"><i class="fas fa-lock" aria-hidden="true" style="width:auto;font-size:10px;margin-right:4px"></i>Abra um caixa para usar</span></span>
                </p>
            </a>
        </li>
        <?php else: ?>
            <?php $item($rotaPdv, 'fas fa-cash-register', 'Frente de caixa', '', $pdvDiferencial ? 'Diferencial' : 'Padrão'); ?>
        <?php endif; ?>

        <?php $item('preVenda', 'fas fa-store', 'Venda balcão', '', 'Pré-venda'); ?>
        <?php $item('crediario', 'fas fa-handshake', 'Crediário'); ?>
        <?php $item('catalogo', 'fas fa-search-dollar', 'Consulta de preços', 'catalogo/index'); ?>

        <?php if (!$isVendedor): ?>
            <?php $item('pedido', 'fas fa-clipboard-list', 'Pedidos'); ?>
            <?php $item('separacao', 'fas fa-dolly', 'Separação', 'separacao', 'Estoque'); ?>
        <?php endif; ?>

        <?php $podeGerenciarCatalogo = (new \App\Rules\CatalogoAcesso())->podeGerenciarCatalogo(); ?>
        <?php if ($temAcessoGerencial || $podeGerenciarCatalogo || !$isVendedor): ?>
        <li class="pdv-nav-section" role="presentation">Cadastros</li>
        <?php endif; ?>

        <?php if ($temAcessoGerencial): ?>
            <?php $item('produto', 'fas fa-box', 'Produtos'); ?>
        <?php endif; ?>

        <?php if (!$isVendedor): ?>
            <?php $item('cliente', 'fas fa-user-friends', 'Clientes'); ?>
        <?php endif; ?>

        <?php if ($podeGerenciarCatalogo): ?>
            <?php $item('catalogo/gerenciar', 'fas fa-book-open', 'Catálogo', 'catalogo/gerenciar'); ?>
        <?php endif; ?>

        <?php if ($temAcessoGerencial && !$isVendedor): ?>
        <li class="pdv-nav-section" role="presentation">Financeiro</li>
            <?php $item('fluxoDeCaixa/index', 'fas fa-wallet', 'Fluxo de caixa', 'fluxoDeCaixa'); ?>
            <?php $item('caixa/fechamentos', 'fas fa-clipboard-check', 'Fechamentos', 'caixa'); ?>

        <li class="pdv-nav-section" role="presentation">Gestão</li>
            <?php $item('relatorio/vendasPorPeriodo', 'fas fa-chart-bar', 'Relatórios', 'relatorio'); ?>
            <?php $item('relatorio/comissao', 'fas fa-hand-holding-usd', 'Comissão', 'relatorio/comissao'); ?>
            <?php $item('fiscal', 'fas fa-file-invoice-dollar', 'Fiscal', '', 'CBS/IBS'); ?>
        <?php endif; ?>
    </ul>
</div>
