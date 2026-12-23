<?php

// ================================================================
// PDV MASTER — Front Controller Principal
// ================================================================

// ---- Controle de erros -----------------------------------------
$dotenvPath = __DIR__ . '/.env';

if (!file_exists($dotenvPath)) {
    require_once __DIR__ . '/System/Bootstrap/install.php';
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->safeLoad();

if (
    ($_ENV['APP_ENV'] ?? 'local') !== 'production' &&
    ($_ENV['APP_DISPLAY_ERRORS'] ?? 'true') === 'true'
) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ---- Headers ---------------------------------------------------
header('Content-Type: text/html; charset=UTF-8');

// ---- Sessão ----------------------------------------------------
System\Session\Session::start();
System\Session\Token::verify();

// ---- Timezone --------------------------------------------------
date_default_timezone_set($_ENV['TIMEZONE'] ?? 'America/Sao_Paulo');

// ---- Constantes globais ----------------------------------------
$forwardedProtocol = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
    || $forwardedProtocol === 'https';
$protocol = $isHttps ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
define('BASEURL', $protocol . '://' . $host . $basePath);
if (!defined('BASE_PATH')) {
    define('BASE_PATH',  __DIR__);
}

// ---- Cabeçalhos de segurança ------------------------------------
// Não revela a versão do PHP.
header_remove('X-Powered-By');
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    // Anticlickjacking sem quebrar scripts/estilos inline já existentes.
    header("Content-Security-Policy: frame-ancestors 'self'");
    // HSTS só faz sentido sob HTTPS.
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Extrair controller e method para helpers de menu ativo
$uri   = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$parts = explode('/', $uri);
define('CONTROLLER_NAME', ucfirst($parts[0] ?? 'Login') . 'Controller');
define('METHOD_NAME',     $parts[1] ?? 'index');
define('TOKEN', System\Session\Token::generate());

// Vendedor: frente de caixa (início/caixa, PDV, venda balcão, crediário, DANFE da venda) e catálogo/consulta de preços.
// As demais áreas (cadastros, relatórios, fiscal, configurações) continuam fechadas para ele.
$rotaVendedorPermitida = static function (array $parts): bool {
    $prefixo = strtolower($parts[0] ?? '');
    if (in_array($prefixo, ['', 'login', 'catalogo', 'home', 'caixa', 'pdvpadrao', 'pdvdiferencial', 'crediario', 'prevenda'], true)) {
        return true;
    }
    // Catálogo do PDV diferencial: rotas do PdvDiferencialController fora do prefixo pdvDiferencial.
    if (in_array($prefixo, ['pesquisarprodutopornome', 'pesquisarprodutoporcodigodebarra'], true)) {
        return true;
    }
    return $prefixo === 'fiscal' && strtolower($parts[1] ?? '') === 'danfe';
};
if (System\Session\Session::has('logged')
    && (int) System\Session\Session::get('idPerfil') === App\Config\ConfigPerfil::vendedor()
    && !$rotaVendedorPermitida($parts)
) {
    $ajax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || isset($_SERVER['HTTP_X_TAB_ID']);
    if ($ajax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['status' => false, 'message' => 'Área não disponível para vendedores.']);
        exit;
    }
    header('Location: ' . System\Session\Session::appendTabToUrl(BASEURL . '/home'));
    exit;
}

// ---- Roteador --------------------------------------------------
use System\Route\GetRoute;
use System\Route\SelectController;

$route = new SelectController(new GetRoute());

require_once __DIR__ . '/routes/routes.php';
