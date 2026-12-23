<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

/**
 * Controle de tentativas de login para mitigar força-bruta / credential stuffing.
 * Chaveado por IP + email (sha1), com bloqueio temporário após N falhas.
 */
class LoginTentativa extends Model
{
    protected string $table = 'login_tentativas';
    protected bool $timestamps = false;

    /** Falhas toleradas antes do bloqueio. */
    private const MAX_TENTATIVAS = 5;

    /** Duração do bloqueio, em minutos. */
    private const BLOQUEIO_MINUTOS = 15;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    private function identificador(string $email): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return sha1(strtolower($ip . '|' . trim($email)));
    }

    /** Segundos restantes de bloqueio (0 se liberado). */
    public function segundosBloqueado(string $email): int
    {
        try {
            // O tempo restante é calculado no próprio MySQL (NOW() x bloqueado_ate),
            // evitando divergência de fuso entre o banco e o PHP.
            $registro = $this->prepareGetOne(
                "SELECT TIMESTAMPDIFF(SECOND, NOW(), bloqueado_ate) AS restante
                 FROM login_tentativas
                 WHERE identificador = ? AND bloqueado_ate IS NOT NULL AND bloqueado_ate > NOW()",
                [$this->identificador($email)]
            );
        } catch (\Throwable $e) {
            return 0; // Sem a tabela/permissão, não bloqueia o login legítimo.
        }

        if (!$registro || !isset($registro->restante)) {
            return 0;
        }

        return max(0, (int) $registro->restante);
    }

    /** Registra uma falha e aplica bloqueio ao atingir o limite. */
    public function registrarFalha(string $email): void
    {
        $id = $this->identificador($email);
        try {
            $this->prepare(
                "INSERT INTO login_tentativas (identificador, tentativas, updated_at)
                 VALUES (?, 1, NOW())
                 ON DUPLICATE KEY UPDATE
                    bloqueado_ate = IF(tentativas + 1 >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), bloqueado_ate),
                    tentativas = tentativas + 1,
                    updated_at = NOW()",
                [$id, self::MAX_TENTATIVAS, self::BLOQUEIO_MINUTOS]
            );
        } catch (\Throwable $e) {
            // Ignora silenciosamente: a proteção é best-effort e não deve derrubar o login.
        }
    }

    /** Limpa o contador após login bem-sucedido. */
    public function registrarSucesso(string $email): void
    {
        try {
            $this->prepare(
                "DELETE FROM login_tentativas WHERE identificador = ?",
                [$this->identificador($email)]
            );
        } catch (\Throwable $e) {
            // Ignora.
        }
    }
}
