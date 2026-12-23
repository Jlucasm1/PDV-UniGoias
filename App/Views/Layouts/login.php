<?php
$appName = $_ENV['APPLICATION_NAME'] ?? 'PDV MASTER';
$assetVersion = '20261223ux';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b1f3a">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($appName) ?> — Entrar</title>
    <base href="<?= BASEURL ?>">
    <link rel="shortcut icon" href="<?= BASEURL ?>/img/favicon.png"/>
    <link rel="stylesheet" href="<?= BASEURL ?>/assets/css/bootstrap.min.css?v=<?= $assetVersion ?>">
    <link rel="stylesheet" href="<?= BASEURL ?>/lib/fontawesome/css/all.min.css?v=5.15.4">
    <link rel="stylesheet" href="<?= BASEURL ?>/css/app.css?v=<?= $assetVersion ?>">
    <style>
        body { min-height: 100vh; margin: 0; background: var(--pdv-bg) !important; }
        .login-shell { min-height: 100vh; display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); }
        .login-brand {
            position: relative; overflow: hidden; color: #e2e8f0;
            background: radial-gradient(1200px 600px at -10% -10%, #1d4ed8 0%, transparent 55%),
                        linear-gradient(160deg, #0b1f3a 0%, #0f2a4f 60%, #102f59 100%);
            padding: 56px clamp(32px, 6vw, 88px); display: flex; flex-direction: column; justify-content: space-between;
        }
        .login-brand::after {
            content: ""; position: absolute; right: -120px; bottom: -120px; width: 420px; height: 420px; border-radius: 50%;
            border: 60px solid rgba(96, 165, 250, .08); pointer-events: none;
        }
        .login-logo { display: flex; align-items: center; gap: 12px; font-weight: 700; font-size: 18px; color: #fff; }
        .login-logo .pdv-logo-mark { width: 42px; height: 42px; flex-basis: 42px; font-size: 19px; }
        .login-brand h1 { color: #fff; font-size: clamp(1.7rem, 2.6vw, 2.4rem); font-weight: 750; line-height: 1.15; margin: 0 0 14px; max-width: 520px; }
        .login-brand p.lead { color: #b6c3d8; font-size: 1.02rem; max-width: 500px; margin: 0 0 28px; }
        .login-recursos { list-style: none; padding: 0; margin: 0; display: grid; gap: 14px; max-width: 480px; }
        .login-recursos li { display: flex; gap: 12px; align-items: flex-start; color: #d5deeb; font-size: 14.5px; }
        .login-recursos i {
            flex: 0 0 34px; width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center;
            background: rgba(96, 165, 250, .14); color: #93c5fd; font-size: 15px;
        }
        .login-recursos b { color: #fff; display: block; font-weight: 600; }
        .login-rodape-marca { color: #8496b0; font-size: 12.5px; }

        .login-form-area { display: flex; align-items: center; justify-content: center; padding: 40px 24px; }
        .login-card { width: 100%; max-width: 400px; }
        .login-card h2 { font-size: 1.6rem; font-weight: 750; margin: 0 0 6px; color: var(--pdv-text); }
        .login-card .login-sub { color: var(--pdv-muted); margin: 0 0 28px; }
        .login-card .form-control { height: 46px !important; }
        .login-senha { position: relative; }
        .login-senha .form-control { padding-right: 48px !important; }
        .login-ver-senha {
            position: absolute; right: 4px; top: 50%; transform: translateY(-50%);
            width: 40px; height: 38px; border: 0; background: transparent; color: var(--pdv-muted); border-radius: 6px;
        }
        .login-ver-senha:hover { color: var(--pdv-text); background: var(--pdv-surface-alt); }
        .login-capslock { display: none; color: var(--pdv-warning); font-size: 12.5px; margin-top: 6px; }
        .login-capslock.ativo { display: block; }
        .login-dica { display: flex; gap: 8px; align-items: flex-start; font-size: 13px; color: var(--pdv-muted); margin: 4px 0 18px; }
        .login-dica i { color: var(--pdv-info); margin-top: 2px; }
        .form-subtitle { font-size: 1rem; font-weight: 500; color: var(--pdv-muted); margin: 0 0 16px; }
        .form-links { margin-top: 14px; font-size: 14px; }
        .login-rodape { margin-top: 28px; font-size: 12.5px; color: var(--pdv-muted); text-align: center; }

        @media (max-width: 900px) {
            .login-shell { grid-template-columns: 1fr; }
            .login-brand { padding: 28px 24px; }
            .login-brand h1, .login-brand p.lead, .login-recursos, .login-rodape-marca { display: none; }
            .login-form-area { align-items: flex-start; padding-top: 32px; }
        }
    </style>
</head>
<body>
<div class="login-shell">
    <aside class="login-brand" aria-label="Sobre o sistema">
        <div class="login-logo">
            <span class="pdv-logo-mark" aria-hidden="true"><i class="fas fa-cash-register"></i></span>
            <?= htmlspecialchars($appName) ?>
        </div>
        <div>
            <h1>Frente de caixa e gestão para a sua loja agro.</h1>
            <p class="lead">Venda no balcão, receba no caixa e acompanhe crediário, notas e tributos em um só lugar.</p>
            <ul class="login-recursos">
                <li><i class="fas fa-store" aria-hidden="true"></i><span><b>Venda balcão</b>Pré-venda com estoque reservado até o pagamento.</span></li>
                <li><i class="fas fa-handshake" aria-hidden="true"></i><span><b>Crediário do produtor</b>Parcelas e venda para a safra com limite de crédito.</span></li>
                <li><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i><span><b>NF-e, NFC-e e CBS/IBS</b>Tributação da reforma calculada pela calculadora oficial.</span></li>
            </ul>
        </div>
        <div class="login-rodape-marca">&copy; <?= date('Y') ?> <?= htmlspecialchars($appName) ?></div>
    </aside>

    <main class="login-form-area">
        <div class="login-card">
            <?php $this->viewRender(); ?>
            <p class="login-rodape">&copy; <?= date('Y') ?> <?= htmlspecialchars($appName) ?> · Todos os direitos reservados</p>
        </div>
    </main>
</div>

<script src="<?= BASEURL ?>/assets/js/core/jquery.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/assets/js/core/bootstrap.min.js?v=<?= $assetVersion ?>"></script>
<script src="<?= BASEURL ?>/js/helpers.js?v=<?= $assetVersion ?>"></script>
<script>
(function () {
    var senha = document.getElementById('password');
    var botao = document.getElementById('login-ver-senha');
    var aviso = document.getElementById('login-capslock');
    if (senha && botao) {
        botao.addEventListener('click', function () {
            var mostrar = senha.type === 'password';
            senha.type = mostrar ? 'text' : 'password';
            botao.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
            botao.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
            botao.innerHTML = mostrar ? '<i class="fas fa-eye-slash" aria-hidden="true"></i>' : '<i class="fas fa-eye" aria-hidden="true"></i>';
            senha.focus();
        });
    }
    if (senha && aviso) {
        var verificar = function (e) { if (e.getModifierState) aviso.classList.toggle('ativo', e.getModifierState('CapsLock')); };
        senha.addEventListener('keyup', verificar);
        senha.addEventListener('keydown', verificar);
    }
    var form = document.getElementById('form-login');
    if (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Entrando...'; }
        });
    }
})();
</script>
</body>
</html>
