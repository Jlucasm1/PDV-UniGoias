<?php
use App\Config\ConfigPerfil;
use App\Models\ConfigPdv;
use System\Session\Session;

$idEmpresaSessao = Session::get('idEmpresa');
$configPdv = !empty($idEmpresaSessao) ? (new ConfigPdv())->configPdv($idEmpresaSessao) : (object) [];
$appName   = $_ENV['APPLICATION_NAME'] ?? 'PDV MASTER';
$tabUrl = static fn(string $rota): string => Session::appendTabToUrl(BASEURL . '/' . ltrim($rota, '/'));
// Vendedor: frente de caixa e catálogo (sem cadastros de usuários)
$somenteCatalogo = (int) Session::get('idPerfil') === ConfigPerfil::vendedor();
$assetVersion = '20261223ux';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"/>
<?php if (Session::semAbaIdentificada() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'): ?>
    <script>
    // Página aberta sem ?tab= (URL digitada ou favorito): recarrega já na aba do navegador.
    // Sem isso a página nasce na sessão "_default" e o JS opera em outra (carrinho e token divergem).
    (function () {
        try {
            var chave = 'pdv_master_tab_id';
            var aba = window.sessionStorage.getItem(chave);
            if (!aba) {
                aba = 'tab_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
                window.sessionStorage.setItem(chave, aba);
            }
            var url = new URL(window.location.href);
            if (!url.searchParams.get('tab')) {
                url.searchParams.set('tab', aba);
                window.location.replace(url.toString());
            }
        } catch (e) {}
    })();
    </script>
<?php endif; ?>
    <base href="<?= BASEURL ?>">
    <meta http-equiv="X-UA-Compatible" content="IE=edge"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no"/>
    <title><?= htmlspecialchars($appName) ?></title>
    <link rel="shortcut icon" href="<?= BASEURL ?>/img/favicon.png"/>

    <meta name="theme-color" content="#0b1f3a"/>

    <!-- Bootstrap & Paper Dashboard (tema base) -->
    <link rel="stylesheet" href="<?= BASEURL ?>/assets/css/bootstrap.min.css?v=<?= $assetVersion ?>">
    <link rel="stylesheet" href="<?= BASEURL ?>/assets/css/paper-dashboard.css?v=<?= $assetVersion ?>">

    <!-- Ícones servidos pelo próprio sistema (sem CDN externo) -->
    <link rel="stylesheet" href="<?= BASEURL ?>/lib/fontawesome/css/all.min.css?v=5.15.4">

    <!-- CSS locais -->
    <link rel="stylesheet" href="<?= BASEURL ?>/css/select2.css?v=<?= $assetVersion ?>">
    <link rel="stylesheet" href="<?= BASEURL ?>/css/w3cform.css?v=<?= $assetVersion ?>">
    <link rel="stylesheet" href="<?= BASEURL ?>/css/confirm.css?v=<?= $assetVersion ?>">

    <!-- Design system do PDV MASTER: sempre por último -->
    <link rel="stylesheet" href="<?= BASEURL ?>/css/app.css?v=<?= $assetVersion ?>">
</head>
<body>
<a class="pdv-skip-link" href="#conteudo-principal">Pular para o conteúdo</a>
<div class="wrapper">

    <!-- Sidebar -->
    <div class="sidebar" id="app-sidebar" data-color="blue" data-active-color="primary">
        <div class="logo">
            <a href="<?= $tabUrl('home') ?>" class="simple-text logo-normal" aria-label="<?= e($appName) ?> — início">
                <span class="pdv-logo-mark" aria-hidden="true"><i class="fas fa-cash-register"></i></span>
                <span>
                    <?= e($appName) ?>
                    <span class="pdv-logo-sub">Gestão e frente de caixa</span>
                </span>
            </a>
        </div>
        <?php require_once 'menuLeft.php'; ?>
    </div>
    <!-- /Sidebar -->

    <div class="main-panel">
        <!-- Navbar -->
        <nav class="navbar navbar-expand-lg navbar-absolute fixed-top navbar-transparent">
            <div class="container-fluid">
                <div class="navbar-wrapper">
                    <div class="navbar-toggle">
                        <button type="button" class="navbar-toggler" aria-label="Abrir menu" aria-controls="app-sidebar" aria-expanded="false">
                            <span class="navbar-toggler-bar bar1"></span>
                            <span class="navbar-toggler-bar bar2"></span>
                            <span class="navbar-toggler-bar bar3"></span>
                        </button>
                    </div>
                    <?php
                        $nomeUsuario = (string) (Session::get('nomeUsuario') ?? '');
                        $inicialUsuario = mb_strtoupper(mb_substr(trim($nomeUsuario) !== '' ? trim($nomeUsuario) : '?', 0, 1, 'UTF-8'), 'UTF-8');
                        $imgPerfil = Session::get('imagem');
                    ?>
                    <a class="navbar-brand" href="<?= $tabUrl($somenteCatalogo ? 'home' : 'usuario') ?>" title="<?= e($nomeUsuario) ?>">
                        <?php if ($imgPerfil): ?>
                            <img class="avatar-perfil" src="<?= BASEURL . '/' . e($imgPerfil) ?>" alt="">
                        <?php else: ?>
                            <span class="pdv-avatar-inicial" aria-hidden="true"><?= e($inicialUsuario) ?></span>
                        <?php endif; ?>
                        <span class="pdv-user">
                            <span class="pdv-user-nome"><?= e($nomeUsuario) ?></span>
                            <span class="pdv-user-meta">
                                <span class="pdv-chip pdv-chip--perfil"><?= e(Session::get('legendaPerfil') ?? '') ?></span>
                                <?php if (Session::get('nomeCaixaAtual')): ?>
                                    <span class="pdv-chip pdv-chip--ok" title="Caixa aberto">
                                        <i class="fas fa-circle" aria-hidden="true"></i> <?= e(Session::get('nomeCaixaAtual')) ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </span>
                    </a>
                </div>

                <div class="collapse navbar-collapse justify-content-end" id="navigation">
                    <ul class="navbar-nav">
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle pdv-menu-usuario" href="#" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" id="menu-conta">
                                <i class="fas fa-cog" aria-hidden="true"></i>
                                <span>Conta</span>
                            </a>
                            <div class="dropdown-menu dropdown-menu-right" aria-labelledby="menu-conta">
                                <?php if (!$somenteCatalogo): ?>
                                <a class="dropdown-item" href="<?= $tabUrl('usuario') ?>">
                                    <i class="fas fa-users"></i> Usuários
                                </a>
                                <?php endif; ?>
                                <?php if (ConfigPerfil::isSuperAdmin((int) Session::get('idPerfil'))): ?>
                                    <a class="dropdown-item" href="<?= $tabUrl('empresa') ?>">
                                        <i class="fas fa-store"></i> Empresas
                                    </a>
                                <?php endif; ?>
                                <?php if (in_array((int) Session::get('idPerfil'), ConfigPerfil::perfisAdministrativos(), true)): ?>
                                    <a class="dropdown-item" href="<?= $tabUrl('configuracao') ?>">
                                        <i class="fas fa-cogs"></i> Configurações PDV
                                    </a>
                                    <a class="dropdown-item" href="<?= $tabUrl('logs') ?>">
                                        <i class="fas fa-file-alt"></i> Logs de Acesso
                                    </a>
                                <?php endif; ?>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item text-danger" href="<?= $tabUrl('login/logout') ?>">
                                    <i class="fas fa-sign-out-alt"></i> Sair do Sistema
                                </a>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        <!-- /Navbar -->

        <main class="content" id="conteudo-principal" tabindex="-1">
            <?php $this->viewRender(); ?>
        </main>
    </div>
</div>

<!-- Modal de validacao global -->
<div id="modal-validacao" class="modal fade" role="dialog" aria-modal="true" aria-labelledby="modal-validacao-titulo">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-validacao-titulo"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">&times;</button>
            </div>
            <div class="modal-body">
                <div id="modal-body-content"></div>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="<?= BASEURL ?>/assets/js/core/jquery.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/assets/js/core/popper.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/assets/js/core/bootstrap.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/assets/js/plugins/perfect-scrollbar.jquery.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/js/helpers.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/js/mask.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/assets/js/paper-dashboard.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/js/select2.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/js/confirm.js?v=<?= $assetVersion ?>"></script>
<script>
(function () {
    var toggle = document.querySelector('.navbar .navbar-toggle');
    var button = toggle && toggle.querySelector('.navbar-toggler');
    var sidebar = document.getElementById('app-sidebar');
    if (!toggle || !button || !sidebar) return;

    function fecharMenu() {
        document.documentElement.classList.remove('nav-open');
        toggle.classList.remove('toggled');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-label', 'Abrir menu');
        var fundo = document.getElementById('bodyClick');
        if (fundo) fundo.remove();
    }

    toggle.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();

        if (document.documentElement.classList.contains('nav-open')) {
            fecharMenu();
            return;
        }

        document.documentElement.classList.add('nav-open');
        toggle.classList.add('toggled');
        button.setAttribute('aria-expanded', 'true');
        button.setAttribute('aria-label', 'Fechar menu');

        var fundo = document.createElement('div');
        fundo.id = 'bodyClick';
        fundo.addEventListener('click', fecharMenu);
        document.body.appendChild(fundo);
    });

    sidebar.addEventListener('click', function (event) {
        if (event.target.closest('a')) fecharMenu();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') fecharMenu();
    });
})();
</script>
<script>
$(function () {
    $('.campo-moeda').maskMoney({ prefix: 'R$ ', allowNegative: false, thousands: '.', decimal: ',', affixesStay: false });

    <?php if (Session::get('idCaixaSessao')): ?>
    function pingCaixa() {
        $.get('<?= BASEURL ?>/caixa/ping');
    }
    pingCaixa();
    setInterval(pingCaixa, 60000);
    <?php endif; ?>
});
</script>
<script>
window.PDV_TAB_ID = <?= json_encode(Session::currentTabId(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php if (!empty($GLOBALS['pdv_diferencial'])): ?>
<script src="<?= BASEURL ?>/js/venda/funcoesPdvAvancado.js?v=<?= $assetVersion ?>"></script>
<script>
function pesquisarProdutoPorNome(nome) {
    $("#carregar-produtos").html("<div class='pdv-vazio'><i class='fas fa-spinner fa-spin'></i>Carregando produtos...</div>");
    let base = $('base').attr('href') || '<?= BASEURL ?>';
    let url = base.replace(/\/$/, '') + "/pesquisarProdutoPorNome";
    url += nome ? ("/" + in64(nome)) : "";
    $("#carregar-produtos").load(url);
}

function pesquisarProdutoPorCodigoDeBarras(codigo) {
    $("#carregar-produtos").html("<div class='pdv-vazio'><i class='fas fa-spinner fa-spin'></i>Carregando produtos...</div>");
    let base = $('base').attr('href') || '<?= BASEURL ?>';
    let url = base.replace(/\/$/, '') + "/pesquisarProdutoPorCodigoDeBarra";
    url += codigo ? ("/" + in64(codigo)) : "";
    $("#carregar-produtos").load(url);
}

$(function () {
    if ($("#carregar-produtos").length) {
        pesquisarProdutoPorNome(false);
    }
});
</script>
<?php endif; ?>
</body>
</html>


