<?php

namespace App\Services\LoginRemeber;

use App\Models\Usuario;
use DateInterval;
use DateTime;
use Exception;

class LoginRemeber
{
    private $user;
    private $cookieName = "tonie_remember";
    private $expireDate = "P1M";

    public function __construct($user = null)
    {
        $this->user = $user;
    }

    public function execute()
    {
        // Token imprevisível entregue ao cliente; no banco guardamos apenas o hash.
        $rawToken = bin2hex(random_bytes(32));
        $date = $this->getExpirationDate();

        $this->saveUserData([
            "remember_token" => self::hashToken($rawToken),
            "remember_expire_date" => $date,
        ]);
        $this->createCookieData($rawToken, $date);
    }

    /**
     * Hash determinístico do token para armazenamento/comparação (evita token em texto puro no banco).
     * Base64 do SHA-256 (43 chars) para caber na coluna remember_token VARCHAR(60) existente.
     */
    public static function hashToken(string $rawToken): string
    {
        return rtrim(base64_encode(hash('sha256', $rawToken, true)), '=');
    }

    /** @return string
     * @throws Exception
     */
    private function getExpirationDate()
    {
        $date = new DateTime();
        $interval = new DateInterval($this->expireDate);
        $date = $date->add($interval);
        $date = $date->format('Y-m-d H:i:s');

        return $date;
    }

    /**
     * @param array $data
     */
    private function saveUserData(array $data)
    {
        $usuario = new Usuario;
        $usuario->update($data, $this->user->id);
    }

    private function createCookieData(string $rawToken, string $expire)
    {
        $expireTimestamp = (new DateTime($expire))->getTimestamp();

        // Secure só sob HTTPS, para não quebrar ambientes HTTP internos.
        $secure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        try {
            // Vida do cookie alinhada à expiração no banco (não mais 1 ano fixo),
            // com HttpOnly/Secure/SameSite para proteger o token.
            setcookie($this->cookieName, $rawToken, [
                'expires'  => $expireTimestamp,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } catch (\Exception $e) {
            dd($e->getMessage());
        }
    }

    public function getRememberCookie()
    {
        return isset($_COOKIE[$this->cookieName]) ? $_COOKIE[$this->cookieName] : null;
    }

    /** @return string */
    public function getCookieName(): string
    {
        return $this->cookieName;
    }

    public function deleteRememberCookie()
    {
        if (isset($_COOKIE[$this->cookieName])) {
            unset($_COOKIE[$this->cookieName]);
            // Mesmo path/flags do set, para a remoção valer.
            setcookie($this->cookieName, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}
