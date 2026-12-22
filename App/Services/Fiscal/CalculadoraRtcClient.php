<?php

namespace App\Services\Fiscal;

/**
 * Cliente HTTP da Calculadora RTC oficial da Receita Federal
 * (github.com/ReceitaFederal/calculadora-rtc-regime-regular).
 *
 * .env:
 *   CALCULADORA_RTC_URL      ex.: http://calculadora-rtc:8080/api/calculadora
 *   CALCULADORA_RTC_TIMEOUT  segundos (padrão 8)
 */
class CalculadoraRtcClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct(?string $baseUrl = null, ?int $timeout = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) envConfig('CALCULADORA_RTC_URL', ''), '/');
        $this->timeout = $timeout ?? (int) envConfig('CALCULADORA_RTC_TIMEOUT', 8);
    }

    public function configurada(): bool
    {
        return $this->baseUrl !== '';
    }

    /**
     * @return array{http: int, corpo: mixed, bruto: string, cabecalhos: array<string, string>}
     * @throws CalculadoraIndisponivelException
     */
    public function postJson(string $caminho, array $payload): array
    {
        return $this->requisitar('POST', $caminho, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'application/json');
    }

    /** @throws CalculadoraIndisponivelException */
    public function postJsonParaTexto(string $caminho, string $json): array
    {
        return $this->requisitar('POST', $caminho, $json, 'application/json');
    }

    /** @throws CalculadoraIndisponivelException */
    public function get(string $caminho): array
    {
        return $this->requisitar('GET', $caminho, null, null);
    }

    private function requisitar(string $metodo, string $caminho, ?string $corpo, ?string $tipo): array
    {
        if (!$this->configurada()) {
            throw new CalculadoraIndisponivelException('CALCULADORA_RTC_URL não configurada no .env.');
        }

        $cabecalhos = [];
        $ch = curl_init($this->baseUrl . '/' . ltrim($caminho, '/'));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(3, $this->timeout),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => array_filter([
                'Accept: application/json, application/xml',
                $tipo ? "Content-Type: {$tipo}" : null,
            ]),
            CURLOPT_HEADERFUNCTION => function ($ch, $linha) use (&$cabecalhos) {
                $partes = explode(':', $linha, 2);
                if (count($partes) === 2) {
                    $cabecalhos[strtolower(trim($partes[0]))] = trim($partes[1]);
                }
                return strlen($linha);
            },
        ]);
        if ($corpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }

        $resposta = curl_exec($ch);
        $http     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro     = curl_error($ch);
        curl_close($ch);

        if ($resposta === false || $http === 0) {
            throw new CalculadoraIndisponivelException('Calculadora RTC indisponível: ' . ($erro ?: 'sem resposta'));
        }
        if ($http >= 500) {
            throw new CalculadoraIndisponivelException("Calculadora RTC retornou HTTP {$http}.");
        }

        $json = json_decode((string) $resposta, true);
        return [
            'http'       => $http,
            'corpo'      => $json ?? $resposta,
            'bruto'      => (string) $resposta,
            'cabecalhos' => $cabecalhos,
        ];
    }
}
