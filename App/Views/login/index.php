<?php
use System\Session\Session;
$error = Session::getFlash('error');
?>
<h2>Entrar</h2>
<p class="login-sub">Use o e-mail e a senha cadastrados pela sua empresa.</p>

<?php if ($error): ?>
    <div class="alert alert-danger" role="alert">
        <i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<form method="POST" action="<?= BASEURL ?>/login/logar" id="form-login">
    <input type="hidden" name="tab" value="<?= htmlspecialchars(Session::currentTabId()) ?>">
    <div class="form-group">
        <label for="email">E-mail</label>
        <input type="email" class="form-control" id="email" name="email" inputmode="email"
               autocomplete="username" placeholder="nome@empresa.com.br" required autofocus>
    </div>
    <div class="form-group">
        <label for="password">Senha</label>
        <div class="login-senha">
            <input type="password" class="form-control" id="password" name="password"
                   autocomplete="current-password" required aria-describedby="login-capslock">
            <button type="button" class="login-ver-senha" id="login-ver-senha" aria-label="Mostrar senha" aria-pressed="false">
                <i class="fas fa-eye" aria-hidden="true"></i>
            </button>
        </div>
        <div class="login-capslock" id="login-capslock" role="status">
            <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> Caps Lock está ativado.
        </div>
    </div>
    <div class="form-check mb-2">
        <input type="checkbox" class="form-check-input" id="remember" name="remember">
        <label class="form-check-label" for="remember">Manter conectado neste computador</label>
    </div>
    <p class="login-dica">
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        <span>Vendedores escolhem e abrem o caixa depois de entrar.</span>
    </p>
    <button type="submit" class="btn btn-primary btn-lg btn-block">
        <i class="fas fa-sign-in-alt" aria-hidden="true"></i> Entrar
    </button>
</form>
