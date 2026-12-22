<?php

namespace App\Services\Fiscal;

use App\Models\DocumentoFiscal;
use App\Models\Empresa;

/**
 * Cálculo de CBS/IBS (LC 214/2025) de cada venda pela Calculadora RTC oficial da Receita.
 *
 * - Até 31/12/2026: alíquotas de referência da própria calculadora (CBS 0,9% / IBS 0,1%, ano-teste).
 * - A partir de 01/01/2027: a calculadora exige alíquotas nominais por item (.env RTC_ALIQUOTA_*);
 *   ela marca esse cálculo como simulado (calculoSimulado = true) e o sistema guarda esse sinal.
 * - Base de cálculo montada pela calculadora (gComponentesBC): valor do produto - desconto - ICMS.
 * - Empresa do Simples Nacional: não se aplica (calculadora do regime regular).
 * - A venda nunca é bloqueada: sem calculadora ou com cadastro incompleto, fica "pendente".
 */
class TributacaoRtcService
{
    public const CALCULADO        = 'calculado';
    public const CALCULO_SIMULADO = 'calculo_simulado';
    public const NAO_APLICAVEL    = 'nao_aplicavel';
    public const PENDENTE         = 'pendente';
    public const ERRO             = 'erro';

    public const MODELO_NFCE = 65;

    private CalculadoraRtcClient $cliente;

    public function __construct(?CalculadoraRtcClient $cliente = null)
    {
        $this->cliente = $cliente ?? new CalculadoraRtcClient();
    }

    /**
     * Calcula (ou recalcula) a tributação de uma venda já gravada e persiste o resultado.
     *
     * @return array<string, mixed> resumo para o comprovante
     */
    public function calcularVenda(int $idEmpresa, string $codigoVenda): array
    {
        $docs    = new DocumentoFiscal();
        $itens   = $docs->itensDaVenda($idEmpresa, $codigoVenda);
        $empresa = (new Empresa())->find($idEmpresa);
        $doc     = $docs->daVenda($idEmpresa, $codigoVenda);
        $fato    = new \DateTimeImmutable($doc->dh_fato_gerador ?? ($itens[0]->created_at ?? 'now'));

        $resultado = $this->calcular($empresa, $itens, $fato, $codigoVenda);
        $docs->registrar($idEmpresa, $codigoVenda, $fato, $resultado);

        return $resultado;
    }

    /**
     * Reprocessa vendas com tributação pendente ou com erro (após corrigir cadastro ou religar a calculadora).
     *
     * @return array{processadas: int, calculadas: int, pendentes: int}
     */
    public function reprocessarPendentes(int $idEmpresa, int $limite = 100): array
    {
        $contagem = ['processadas' => 0, 'calculadas' => 0, 'pendentes' => 0];
        foreach ((new DocumentoFiscal())->pendentes($idEmpresa, $limite) as $doc) {
            $r = $this->calcularVenda($idEmpresa, $doc->codigo_venda);
            $contagem['processadas']++;
            in_array($r['status'], [self::CALCULADO, self::CALCULO_SIMULADO, self::NAO_APLICAVEL], true)
                ? $contagem['calculadas']++
                : $contagem['pendentes']++;
        }
        return $contagem;
    }

    /**
     * @param object|null $empresa
     * @param array<int, object> $itens linhas de vendas + dados fiscais do produto
     * @return array<string, mixed>
     */
    public function calcular(?object $empresa, array $itens, \DateTimeImmutable $fatoGerador, string $codigoVenda): array
    {
        if (!$itens) {
            return self::resultado(self::NAO_APLICAVEL, 'Venda sem itens ativos.');
        }
        if ($empresa && (int) ($empresa->regime_tributario ?? Empresa::REGIME_NORMAL) === Empresa::REGIME_SIMPLES) {
            return self::resultado(self::NAO_APLICAVEL, 'Empresa do Simples Nacional: CBS/IBS do regime regular não se aplica a esta venda.');
        }

        try {
            $operacao = self::montarOperacao($empresa, $itens, $fatoGerador, $codigoVenda, self::aliquotasNominaisConfiguradas());
        } catch (ConfiguracaoFiscalException $e) {
            return self::resultado(self::PENDENTE, $e->getMessage());
        }

        try {
            $resposta = $this->cliente->postJson('regime-geral', $operacao);
        } catch (CalculadoraIndisponivelException $e) {
            return self::resultado(self::PENDENTE, $e->getMessage(), $operacao);
        }

        if ($resposta['http'] !== 200 || !is_array($resposta['corpo'])) {
            $corpo = is_array($resposta['corpo']) ? $resposta['corpo'] : [];
            $msg = trim(($corpo['title'] ?? 'Erro') . ': ' . ($corpo['detail'] ?? $resposta['bruto']));
            return self::resultado(self::ERRO, $msg, $operacao, $resposta['bruto']);
        }

        $resultado = self::interpretarResposta($resposta['corpo'], $itens);
        $resultado['requisicao'] = $operacao;
        $resultado['resposta']   = $resposta['bruto'];
        $resultado['versao']     = trim(($resposta['cabecalhos']['x-calc-app-version'] ?? '') . ' / ' . ($resposta['cabecalhos']['x-calc-db-version'] ?? ''), ' /');
        if (isset($resposta['cabecalhos']['x-warning-dados-simulados'])) {
            $resultado['status']   = self::CALCULO_SIMULADO;
            $resultado['mensagem'] = 'Calculado com alíquotas nominais informadas (a Receita marca como simulado).';
        }

        try {
            $xml = $this->cliente->postJsonParaTexto('xml/generate?tipo=nfce', $resposta['bruto']);
            if ($xml['http'] === 200 && is_string($xml['corpo'])) {
                $resultado['grupo_xml'] = $xml['corpo'];
            }
        } catch (CalculadoraIndisponivelException $e) {
            // O XML pode ser gerado no reprocessamento; os valores já estão calculados.
        }

        return $resultado;
    }

    /**
     * Monta a operação no formato da API /regime-geral.
     *
     * @param array<int, object> $itens
     * @param array{cbs: float, ibsEstadual: float, ibsMunicipal: float}|null $aliquotas
     * @throws ConfiguracaoFiscalException
     */
    public static function montarOperacao(?object $empresa, array $itens, \DateTimeImmutable $fatoGerador, string $codigoVenda, ?array $aliquotas): array
    {
        $uf        = strtoupper(trim((string) ($empresa->uf ?? '')));
        $municipio = (int) ($empresa->codigo_municipio ?? 0);
        if (strlen($uf) !== 2 || $municipio <= 0) {
            throw new ConfiguracaoFiscalException('Configure UF e código IBGE do município da empresa no menu Fiscal CBS/IBS (dados fiscais do emitente).');
        }

        $exigeNominais = (int) $fatoGerador->format('Y') >= 2027;
        if ($exigeNominais && !$aliquotas) {
            throw new ConfiguracaoFiscalException('A partir de 2027 a calculadora exige alíquotas nominais: configure RTC_ALIQUOTA_CBS, RTC_ALIQUOTA_IBS_UF e RTC_ALIQUOTA_IBS_MUN no .env (valores definidos pelo contador).');
        }

        $semCadastro = [];
        $lista = [];
        foreach (array_values($itens) as $i => $item) {
            $ncm        = preg_replace('/\D/', '', (string) ($item->ncm ?? ''));
            $cClassTrib = preg_replace('/\D/', '', (string) ($item->cclasstrib ?? ''));
            if (strlen($ncm) !== 8 || strlen($cClassTrib) !== 6) {
                $semCadastro[] = $item->produto_nome ?? ('item ' . ($i + 1));
                continue;
            }

            $liquido = round((float) $item->valor, 2);
            $desconto = round((float) ($item->desconto ?? 0), 2);
            $vIcms = \App\Services\Fiscal\Nfe\RegrasNfe::valorIcmsParaBaseRtc($item, $liquido);

            $linha = [
                'numero'         => $i + 1,
                'ncm'            => $ncm,
                'cst'            => substr($cClassTrib, 0, 3),
                'cClassTrib'     => $cClassTrib,
                'quantidade'     => round((float) $item->quantidade, 4),
                'unidade'        => (string) ($item->unidade ?: 'UN'),
                'gComponentesBC' => [
                    'vProd' => round($liquido + $desconto, 2),
                    'vDesc' => $desconto,
                    'vICMS' => $vIcms,
                ],
            ];
            if ($exigeNominais) {
                $linha['aliquotasNominais'] = $aliquotas;
            }
            $lista[] = $linha;
        }

        if ($semCadastro) {
            throw new ConfiguracaoFiscalException('Produto sem NCM/cClassTrib: ' . implode(', ', array_unique($semCadastro)) . '.');
        }

        return [
            'id'           => substr(preg_replace('/[^A-Za-z0-9]/', '', $codigoVenda), 0, 44),
            'versao'       => '1.0.0',
            'dhFatoGerador' => $fatoGerador->format('Y-m-d\TH:i:sP'),
            'municipio'    => $municipio,
            'uf'           => $uf,
            'tpDoc'        => self::MODELO_NFCE,
            'itens'        => $lista,
        ];
    }

    /**
     * Extrai valores por item e totais da resposta da calculadora.
     *
     * @param array<string, mixed> $corpo
     * @param array<int, object> $itens na mesma ordem enviada
     */
    public static function interpretarResposta(array $corpo, array $itens): array
    {
        $itens = array_values($itens);
        $porItem = [];
        $simulado = false;

        foreach ($corpo['objetos'] ?? [] as $obj) {
            $n = (int) ($obj['nObj'] ?? 0);
            $g = $obj['tribCalc']['IBSCBS'] ?? null;
            if (!$g || !isset($itens[$n - 1])) {
                continue;
            }
            $simulado = $simulado || !empty($obj['calculoSimulado']);
            $grupo = $g['gIBSCBS'] ?? [];
            $porItem[] = [
                'id_venda'   => (int) $itens[$n - 1]->id,
                'id_produto' => (int) $itens[$n - 1]->id_produto,
                'cst'        => $g['CST'] ?? null,
                'cclasstrib' => $g['cClassTrib'] ?? null,
                'v_bc'       => (float) ($grupo['vBC'] ?? 0),
                'p_cbs'      => (float) ($grupo['gCBS']['pCBS'] ?? 0),
                'v_cbs'      => (float) ($grupo['gCBS']['vCBS'] ?? 0),
                'v_ibs'      => (float) ($grupo['vIBS'] ?? 0),
                'reducao'    => (float) ($grupo['gCBS']['gRed']['pRedAliq'] ?? 0),
            ];
        }

        $tot = $corpo['total']['tribCalc']['IBSCBSTot'] ?? [];
        $resultado = self::resultado($simulado ? self::CALCULO_SIMULADO : self::CALCULADO, null);
        $resultado['itens']  = $porItem;
        $resultado['totais'] = [
            'v_bc'      => (float) ($tot['vBCIBSCBS'] ?? 0),
            'v_cbs'     => (float) ($tot['gCBS']['vCBS'] ?? 0),
            'v_ibs_uf'  => (float) ($tot['gIBS']['gIBSUF']['vIBSUF'] ?? 0),
            'v_ibs_mun' => (float) ($tot['gIBS']['gIBSMun']['vIBSMun'] ?? 0),
            'v_ibs'     => (float) ($tot['gIBS']['vIBS'] ?? 0),
        ];
        return $resultado;
    }

    /** @return array{cbs: float, ibsEstadual: float, ibsMunicipal: float}|null */
    public static function aliquotasNominaisConfiguradas(): ?array
    {
        $cbs = envConfig('RTC_ALIQUOTA_CBS');
        $uf  = envConfig('RTC_ALIQUOTA_IBS_UF');
        $mun = envConfig('RTC_ALIQUOTA_IBS_MUN');
        if ($cbs === null || $uf === null || $mun === null) {
            return null;
        }
        return ['cbs' => (float) $cbs, 'ibsEstadual' => (float) $uf, 'ibsMunicipal' => (float) $mun];
    }

    private static function resultado(string $status, ?string $mensagem, ?array $requisicao = null, ?string $resposta = null): array
    {
        return [
            'status'     => $status,
            'mensagem'   => $mensagem,
            'itens'      => [],
            'totais'     => null,
            'requisicao' => $requisicao,
            'resposta'   => $resposta,
            'grupo_xml'  => null,
            'versao'     => null,
        ];
    }
}
