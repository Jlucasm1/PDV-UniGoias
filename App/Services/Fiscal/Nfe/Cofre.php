<?php

namespace App\Services\Fiscal\Nfe;

use App\Services\Fiscal\ConfiguracaoFiscalException;

/**
 * Cifra segredos fiscais (certificado A1, senha, CSC) antes de gravar no banco.
 * AES-256-GCM com chave derivada de NFE_CHAVE_CRIPTO (ou HASH, se ela não existir).
 * Trocar a chave torna os segredos ilegíveis: será preciso reenviar o certificado e o CSC.
 */
final class Cofre
{
    private const PREFIXO = 'v1:';

    private static function chave(): string
    {
        $segredo = (string) envConfig('NFE_CHAVE_CRIPTO', envConfig('HASH', ''));
        if (strlen($segredo) < 16) {
            throw new ConfiguracaoFiscalException('Defina NFE_CHAVE_CRIPTO no .env (mínimo 16 caracteres) para guardar o certificado com segurança.');
        }
        return hash('sha256', 'pdv-nfe|' . $segredo, true);
    }

    public static function cifrar(string $texto): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt($texto, 'aes-256-gcm', self::chave(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cifrado === false) {
            throw new \RuntimeException('Falha ao cifrar segredo fiscal.');
        }
        return self::PREFIXO . base64_encode($iv . $tag . $cifrado);
    }

    public static function decifrar(?string $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (!str_starts_with($valor, self::PREFIXO)) {
            throw new ConfiguracaoFiscalException('Segredo fiscal em formato desconhecido. Reenvie o certificado/CSC.');
        }
        $bruto = base64_decode(substr($valor, strlen(self::PREFIXO)), true);
        if ($bruto === false || strlen($bruto) < 29) {
            throw new ConfiguracaoFiscalException('Segredo fiscal corrompido. Reenvie o certificado/CSC.');
        }
        $texto = openssl_decrypt(substr($bruto, 28), 'aes-256-gcm', self::chave(), OPENSSL_RAW_DATA, substr($bruto, 0, 12), substr($bruto, 12, 16));
        if ($texto === false) {
            throw new ConfiguracaoFiscalException('Não foi possível ler o certificado/CSC: a chave de criptografia mudou. Reenvie-os em Fiscal.');
        }
        return $texto;
    }
}
