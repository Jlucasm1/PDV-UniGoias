<?php

namespace App\Services\Fiscal\Nfe;

use App\Models\Cliente;
use App\Models\ClienteEndereco;
use App\Models\ConfigNfe;
use App\Models\CrediarioTitulo;
use App\Models\DocumentoFiscal as Doc;
use App\Models\Empresa;
use App\Models\MeioPagamento;
use App\Services\Fiscal\ConfiguracaoFiscalException;
use App\Services\Fiscal\TributacaoRtcService;
use NFePHP\Common\Certificate;
use NFePHP\Common\Soap\SoapInterface;
use NFePHP\DA\NFe\Danfce;
use NFePHP\DA\NFe\Danfe;
use NFePHP\NFe\Common\Standardize;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Tools;

/**
 * Emissão da NF-e (55) e NFC-e (65) da venda: numeração, assinatura com o certificado A1,
 * transmissão síncrona à SEFAZ, contingência offline da NFC-e, cancelamento e DANFE.
 *
 * A venda nunca é desfeita por falha na emissão: o documento fica pendente/rejeitado e
 * pode ser retransmitido no menu Fiscal.
 */
class EmissorNfeService
{
    public const AUTORIZADO = [100, 150, 120];
    public const DENEGADO   = [110, 205, 301, 302, 303];

    private ?SoapInterface $soap;
    private TributacaoRtcService $tributacao;
    private Doc $docs;

    public function __construct(?SoapInterface $soap = null, ?TributacaoRtcService $tributacao = null)
    {
        $this->soap = $soap;
        $this->tributacao = $tributacao ?? new TributacaoRtcService();
        $this->docs = new Doc();
    }

    public static function schema(): string
    {
        return (string) envConfig('NFE_SCHEMA', 'PL_010i');
    }

    /**
     * Emite (ou retransmite) a nota da venda.
     *
     * @return array{status: string, mensagem: ?string, modelo?: int, serie?: int, numero?: int, chave?: ?string,
     *               protocolo?: ?string, ambiente?: int, contingencia?: bool}
     */
    public function emitirVenda(int $idEmpresa, string $codigoVenda, bool $forcarNfe = false): array
    {
        $cfg = (new ConfigNfe())->daEmpresa($idEmpresa);
        if (!$cfg || (int) $cfg->ativo !== 1) {
            return ['status' => 'nao_configurado', 'mensagem' => 'Emissão de NF-e/NFC-e desligada (menu Fiscal).'];
        }

        $doc = $this->docs->daVenda($idEmpresa, $codigoVenda);
        if ($doc && in_array($doc->status_transmissao, [Doc::TRANSMISSAO_AUTORIZADA, Doc::TRANSMISSAO_CANCELADA, Doc::TRANSMISSAO_DENEGADA], true)) {
            return $this->resultadoDoDocumento($doc);
        }

        if (!$doc || in_array($doc->status_tributacao, [TributacaoRtcService::PENDENTE, TributacaoRtcService::ERRO], true)) {
            try {
                $this->tributacao->calcularVenda($idEmpresa, $codigoVenda);
            } catch (\Throwable $e) {
                error_log('[PDV] Tributação antes da emissão: ' . $e->getMessage());
            }
            $doc = $this->docs->daVenda($idEmpresa, $codigoVenda);
        }

        try {
            $empresa = (new Empresa())->find($idEmpresa);
            $itens = $this->docs->itensDaVenda($idEmpresa, $codigoVenda);
            if (!$itens) {
                return ['status' => 'nao_aplicavel', 'mensagem' => 'Venda sem itens ativos.'];
            }
            $cliente = !empty($itens[0]->id_cliente) ? (new Cliente())->daEmpresa($idEmpresa, (int) $itens[0]->id_cliente) : null;
            $jaNumerada = $doc && !empty($doc->numero);
            $modelo = $jaNumerada ? (int) $doc->modelo : RegrasNfe::modelo($cliente, $forcarNfe);

            // Retransmissão do mesmo XML (falha de comunicação ou contingência): consulta antes de reenviar.
            if ($jaNumerada && !empty($doc->xml_assinado)
                && in_array($doc->status_transmissao, [Doc::TRANSMISSAO_PENDENTE, Doc::TRANSMISSAO_CONTINGENCIA], true)) {
                $tools = $this->ferramentas($cfg, $empresa, $modelo);
                return $this->retransmitir($tools, $idEmpresa, $codigoVenda, $doc);
            }

            $dados = $this->dadosDaNota($cfg, $empresa, $cliente, $itens, $doc, $modelo, $idEmpresa, $codigoVenda);
            // Validação completa antes de consumir número.
            MontadorNfe::montar($dados + ['serie' => 1, 'numero' => 1], self::schema());
            $tools = $this->ferramentas($cfg, $empresa, $modelo);

            if (!$jaNumerada) {
                $num = (new ConfigNfe())->reservarNumero($idEmpresa, $modelo);
                $this->docs->atualizarEmissao($idEmpresa, $codigoVenda, [
                    'modelo' => $modelo, 'serie' => $num['serie'], 'numero' => $num['numero'], 'ambiente' => (int) $cfg->ambiente,
                ]);
                $doc = $this->docs->daVenda($idEmpresa, $codigoVenda);
            }

            $dados['serie'] = (int) $doc->serie;
            $dados['numero'] = (int) $doc->numero;
            return $this->assinarETransmitir($tools, $idEmpresa, $codigoVenda, $dados);
        } catch (NfeInvalidaException | ConfiguracaoFiscalException $e) {
            $this->docs->atualizarEmissao($idEmpresa, $codigoVenda, [
                'status_transmissao' => Doc::TRANSMISSAO_REJEITADA, 'c_stat' => null, 'x_motivo' => mb_substr($e->getMessage(), 0, 255),
            ]);
            return ['status' => Doc::TRANSMISSAO_REJEITADA, 'mensagem' => $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('[PDV] Emissão NF-e: ' . $e->getMessage());
            $this->docs->atualizarEmissao($idEmpresa, $codigoVenda, [
                'status_transmissao' => Doc::TRANSMISSAO_PENDENTE, 'x_motivo' => mb_substr('Falha na emissão: ' . $e->getMessage(), 0, 255),
            ]);
            return ['status' => Doc::TRANSMISSAO_PENDENTE, 'mensagem' => 'Não foi possível emitir agora: ' . $e->getMessage()];
        }
    }

    /** Transmite as notas pendentes, em contingência ou rejeitadas (após corrigir o cadastro). */
    public function transmitirPendentes(int $idEmpresa, int $limite = 50): array
    {
        $r = ['processadas' => 0, 'autorizadas' => 0, 'outras' => 0];
        foreach ($this->docs->paraTransmitir($idEmpresa, $limite) as $d) {
            $res = $this->emitirVenda($idEmpresa, $d->codigo_venda);
            $r['processadas']++;
            $res['status'] === Doc::TRANSMISSAO_AUTORIZADA ? $r['autorizadas']++ : $r['outras']++;
        }
        return $r;
    }

    /**
     * Cancela a nota autorizada na SEFAZ (evento 110111). Não mexe na venda: quem chama decide.
     *
     * @return array{status: bool, mensagem: string}
     */
    public function cancelar(int $idEmpresa, string $codigoVenda, string $justificativa): array
    {
        $justificativa = trim(preg_replace('/\s+/', ' ', $justificativa));
        if (mb_strlen($justificativa) < 15) {
            return ['status' => false, 'mensagem' => 'A justificativa do cancelamento precisa de pelo menos 15 caracteres.'];
        }
        $doc = $this->docs->daVenda($idEmpresa, $codigoVenda);
        if (!$doc || $doc->status_transmissao !== Doc::TRANSMISSAO_AUTORIZADA || empty($doc->protocolo)) {
            return ['status' => false, 'mensagem' => 'Só é possível cancelar nota autorizada.'];
        }
        $cfg = (new ConfigNfe())->daEmpresa($idEmpresa);
        $empresa = (new Empresa())->find($idEmpresa);
        try {
            $tools = $this->ferramentas($cfg, $empresa, (int) $doc->modelo);
            $resposta = $tools->sefazCancela($doc->chave, $justificativa, $doc->protocolo);
            $std = (new Standardize())->toStd($resposta);
            $cStat = (int) ($std->retEvento->infEvento->cStat ?? $std->cStat ?? 0);
            $xMotivo = (string) ($std->retEvento->infEvento->xMotivo ?? $std->xMotivo ?? '');
            if (!in_array($cStat, [135, 155, 573], true)) {
                return ['status' => false, 'mensagem' => "SEFAZ recusou o cancelamento ({$cStat}): {$xMotivo}"];
            }
            $xml = $cStat === 573 ? null : Complements::toAuthorize($tools->lastRequest, $resposta);
            $this->docs->atualizarEmissao($idEmpresa, $codigoVenda, [
                'status_transmissao' => Doc::TRANSMISSAO_CANCELADA, 'xml_cancelamento' => $xml,
                'justificativa_cancelamento' => mb_substr($justificativa, 0, 255), 'c_stat' => $cStat, 'x_motivo' => mb_substr($xMotivo, 0, 255),
            ]);
            return ['status' => true, 'mensagem' => 'Nota cancelada na SEFAZ.'];
        } catch (\Throwable $e) {
            return ['status' => false, 'mensagem' => 'Falha ao cancelar: ' . $e->getMessage()];
        }
    }

    /** PDF do DANFE (NF-e) ou DANFCE (NFC-e). */
    public function danfe(int $idEmpresa, string $codigoVenda): ?string
    {
        $doc = $this->docs->daVenda($idEmpresa, $codigoVenda);
        if (!$doc) {
            return null;
        }
        $xml = $doc->xml_autorizado ?: ($doc->status_transmissao === Doc::TRANSMISSAO_CONTINGENCIA ? $doc->xml_assinado : null);
        if (!$xml) {
            return null;
        }
        // A biblioteca do QR Code emite avisos de depreciação no PHP 8.1+: com display_errors ligado
        // eles iriam para o meio do PDF.
        $nivel = error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        ob_start();
        try {
            if ((int) $doc->modelo === RegrasNfe::MODELO_NFCE) {
                $da = new Danfce($xml);
                $da->setPaperWidth(80);
            } else {
                $da = new Danfe($xml);
            }
            $da->creditsIntegratorFooter(MontadorNfe::VERSAO_PROCESSO);
            return $da->render();
        } finally {
            ob_end_clean();
            error_reporting($nivel);
        }
    }

    // ------------------------------------------------------------------

    private function assinarETransmitir(Tools $tools, int $idEmpresa, string $codigo, array $dados): array
    {
        $montada = MontadorNfe::montar($dados, self::schema());
        try {
            $assinado = $tools->signNFe($montada['xml']);
        } catch (\Throwable $e) {
            throw new NfeInvalidaException('XML recusado na validação do leiaute: ' . $e->getMessage());
        }
        $this->docs->atualizarEmissao($idEmpresa, $codigo, [
            'chave' => $montada['chave'], 'tp_emis' => (int) ($dados['tpEmis'] ?? 1), 'xml_assinado' => $assinado,
            'status_transmissao' => Doc::TRANSMISSAO_PENDENTE, 'c_stat' => null, 'x_motivo' => null,
        ]);

        try {
            $resposta = $tools->sefazEnviaLote([$assinado], str_pad((string) random_int(1, 999999999), 15, '0', STR_PAD_LEFT), 1);
        } catch (\Throwable $e) {
            return $this->falhaDeComunicacao($tools, $idEmpresa, $codigo, $dados, $e);
        }
        return $this->processarRetorno($tools, $idEmpresa, $codigo, $assinado, $montada['chave'], $resposta);
    }

    private function falhaDeComunicacao(Tools $tools, int $idEmpresa, string $codigo, array $dados, \Throwable $e): array
    {
        $motivo = 'SEFAZ indisponível: ' . $e->getMessage();
        // NFC-e: contingência offline (tpEmis 9) — o cupom sai na hora e é transmitido depois (prazo de 24h).
        if ((int) $dados['modelo'] === RegrasNfe::MODELO_NFCE && (int) ($dados['tpEmis'] ?? 1) === 1) {
            $agora = $dados['dhEmi'];
            $dados['tpEmis'] = 9;
            $dados['dhCont'] = $agora;
            $dados['xJust'] = 'Falha de comunicacao com a SEFAZ autorizadora';
            $montada = MontadorNfe::montar($dados, self::schema());
            $assinado = $tools->signNFe($montada['xml']);
            $this->docs->atualizarEmissao($idEmpresa, $codigo, [
                'chave' => $montada['chave'], 'tp_emis' => 9, 'xml_assinado' => $assinado,
                'status_transmissao' => Doc::TRANSMISSAO_CONTINGENCIA, 'x_motivo' => mb_substr($motivo, 0, 255),
            ]);
            return array_merge($this->resultadoDoDocumento($this->docs->daVenda($idEmpresa, $codigo)),
                ['mensagem' => 'NFC-e emitida em contingência offline: será transmitida quando a SEFAZ voltar (prazo de 24h).']);
        }
        $this->docs->atualizarEmissao($idEmpresa, $codigo, [
            'status_transmissao' => Doc::TRANSMISSAO_PENDENTE, 'x_motivo' => mb_substr($motivo, 0, 255),
        ]);
        return ['status' => Doc::TRANSMISSAO_PENDENTE, 'mensagem' => $motivo . ' Transmita novamente no menu Fiscal.'];
    }

    private function retransmitir(Tools $tools, int $idEmpresa, string $codigo, object $doc): array
    {
        try {
            $consulta = $tools->sefazConsultaChave($doc->chave);
            $st = (new Standardize())->toStd($consulta);
            if (in_array((int) ($st->cStat ?? 0), self::AUTORIZADO, true)) {
                return $this->processarRetorno($tools, $idEmpresa, $codigo, $doc->xml_assinado, $doc->chave, $consulta);
            }
            $resposta = $tools->sefazEnviaLote([$doc->xml_assinado], str_pad((string) random_int(1, 999999999), 15, '0', STR_PAD_LEFT), 1);
        } catch (\Throwable $e) {
            $this->docs->atualizarEmissao($idEmpresa, $codigo, ['x_motivo' => mb_substr('SEFAZ indisponível: ' . $e->getMessage(), 0, 255)]);
            return array_merge($this->resultadoDoDocumento($this->docs->daVenda($idEmpresa, $codigo)),
                ['mensagem' => 'SEFAZ ainda indisponível: ' . $e->getMessage()]);
        }
        return $this->processarRetorno($tools, $idEmpresa, $codigo, $doc->xml_assinado, $doc->chave, $resposta);
    }

    private function processarRetorno(Tools $tools, int $idEmpresa, string $codigo, string $assinado, string $chave, string $resposta): array
    {
        $std = (new Standardize())->toStd($resposta);
        $cStat = (int) ($std->cStat ?? 0);

        // Envio assíncrono (alguma UF não aceitou o síncrono): consulta o recibo.
        if ($cStat === 103 && !empty($std->infRec->nRec)) {
            for ($i = 0; $i < 3; $i++) {
                sleep(2);
                $resposta = $tools->sefazConsultaRecibo((string) $std->infRec->nRec);
                $std = (new Standardize())->toStd($resposta);
                if ((int) ($std->cStat ?? 0) !== 105) {
                    break;
                }
            }
            $cStat = (int) ($std->cStat ?? 0);
        }

        $prot = $std->protNFe->infProt ?? null;
        $cStatNota = (int) ($prot->cStat ?? $cStat);
        $xMotivo = (string) ($prot->xMotivo ?? $std->xMotivo ?? '');

        if ($cStatNota === 204 || $cStatNota === 539) {
            // Duplicidade: a nota pode já ter sido autorizada numa tentativa anterior.
            $consulta = $tools->sefazConsultaChave($chave);
            $sc = (new Standardize())->toStd($consulta);
            if (in_array((int) ($sc->cStat ?? 0), self::AUTORIZADO, true)) {
                return $this->processarRetorno($tools, $idEmpresa, $codigo, $assinado, $chave, $consulta);
            }
        }

        if ($prot && in_array($cStatNota, self::AUTORIZADO, true)) {
            $this->docs->atualizarEmissao($idEmpresa, $codigo, [
                'status_transmissao' => Doc::TRANSMISSAO_AUTORIZADA,
                'xml_autorizado'     => Complements::toAuthorize($assinado, $resposta),
                'protocolo'          => (string) $prot->nProt,
                'dh_autorizacao'     => date('Y-m-d H:i:s', strtotime((string) $prot->dhRecbto)),
                'c_stat'             => $cStatNota, 'x_motivo' => mb_substr($xMotivo, 0, 255),
            ]);
        } elseif ($prot && in_array($cStatNota, self::DENEGADO, true)) {
            $this->docs->atualizarEmissao($idEmpresa, $codigo, [
                'status_transmissao' => Doc::TRANSMISSAO_DENEGADA, 'protocolo' => (string) ($prot->nProt ?? ''),
                'c_stat' => $cStatNota, 'x_motivo' => mb_substr($xMotivo, 0, 255),
            ]);
        } else {
            $this->docs->atualizarEmissao($idEmpresa, $codigo, [
                'status_transmissao' => Doc::TRANSMISSAO_REJEITADA, 'c_stat' => $cStatNota ?: null,
                'x_motivo' => mb_substr("Rejeição {$cStatNota}: {$xMotivo}", 0, 255),
            ]);
        }
        return $this->resultadoDoDocumento($this->docs->daVenda($idEmpresa, $codigo));
    }

    private function resultadoDoDocumento(object $doc): array
    {
        $mensagem = match ($doc->status_transmissao) {
            Doc::TRANSMISSAO_AUTORIZADA   => 'Autorizada: protocolo ' . $doc->protocolo,
            Doc::TRANSMISSAO_CONTINGENCIA => 'Emitida em contingência offline.',
            default                       => $doc->x_motivo,
        };
        return [
            'status'      => $doc->status_transmissao,
            'mensagem'    => $mensagem,
            'modelo'      => (int) $doc->modelo,
            'serie'       => (int) $doc->serie,
            'numero'      => (int) $doc->numero,
            'chave'       => $doc->chave,
            'protocolo'   => $doc->protocolo,
            'ambiente'    => (int) $doc->ambiente,
            'contingencia'=> (int) $doc->tp_emis === 9,
            'qrcode'      => self::qrCode($doc->xml_autorizado ?: $doc->xml_assinado),
        ];
    }

    public static function qrCode(?string $xml): ?string
    {
        if (!$xml || !preg_match('/<qrCode>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?<\/qrCode>/s', $xml, $m)) {
            return null;
        }
        return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** @throws ConfiguracaoFiscalException */
    private function ferramentas(object $cfg, ?object $empresa, int $modelo): Tools
    {
        $cnpj = RegrasNfe::somenteDigitos($empresa->cnpj ?? '');
        if (strlen($cnpj) !== 14 || empty($empresa->uf)) {
            throw new ConfiguracaoFiscalException('Cadastre CNPJ e UF da empresa em Fiscal > Dados do emitente.');
        }
        $pfx = Cofre::decifrar($cfg->certificado_cifrado ?? null);
        $senha = Cofre::decifrar($cfg->certificado_senha_cifrada ?? null);
        if (!$pfx) {
            throw new ConfiguracaoFiscalException('Envie o certificado digital A1 (.pfx) em Fiscal > Emissão NF-e/NFC-e.');
        }
        $csc = Cofre::decifrar($cfg->csc_cifrado ?? null);
        if ($modelo === RegrasNfe::MODELO_NFCE && (!$csc || empty($cfg->csc_id))) {
            throw new ConfiguracaoFiscalException('NFC-e exige o CSC e o ID do CSC fornecidos pela SEFAZ.');
        }
        $config = [
            'atualizacao' => date('Y-m-d H:i:s'),
            'tpAmb'       => (int) $cfg->ambiente,
            'razaosocial' => (string) $cfg->razao_social,
            'cnpj'        => $cnpj,
            'siglaUF'     => strtoupper($empresa->uf),
            'schemes'     => self::schema(),
            'versao'      => '4.00',
            'CSC'         => (string) $csc,
            'CSCid'       => (string) ($cfg->csc_id ?? ''),
        ];
        try {
            $certificado = Certificate::readPfx(base64_decode($pfx), (string) $senha);
        } catch (\Throwable $e) {
            throw new ConfiguracaoFiscalException('Certificado digital inválido ou senha incorreta.');
        }
        if ($certificado->isExpired()) {
            throw new ConfiguracaoFiscalException('Certificado digital vencido em ' . $certificado->getValidTo()->format('d/m/Y') . '.');
        }
        $tools = new Tools(json_encode($config), $certificado);
        $tools->model((string) $modelo);
        if ($this->soap) {
            $tools->loadSoapClass($this->soap);
        }
        return $tools;
    }

    /** Monta a estrutura de MontadorNfe a partir da venda gravada. */
    private function dadosDaNota(object $cfg, ?object $empresa, ?object $cliente, array $itens, ?object $doc, int $modelo, int $idEmpresa, string $codigo): array
    {
        $faltando = [];
        foreach (['razao_social' => 'razão social', 'ie' => 'inscrição estadual', 'logradouro' => 'logradouro', 'numero' => 'número',
                  'bairro' => 'bairro', 'municipio' => 'município', 'cep' => 'CEP'] as $campo => $rotulo) {
            if (trim((string) ($cfg->{$campo} ?? '')) === '') {
                $faltando[] = $rotulo;
            }
        }
        if (empty($empresa->codigo_municipio)) {
            $faltando[] = 'código IBGE do município';
        }
        if ($faltando) {
            throw new NfeInvalidaException('Dados do emitente incompletos: ' . implode(', ', $faltando) . '.');
        }

        $regime = (int) ($empresa->regime_tributario ?? Empresa::REGIME_NORMAL);
        $crt = match ($regime) {
            Empresa::REGIME_SIMPLES => RegrasNfe::CRT_SIMPLES,
            Empresa::REGIME_SIMPLES_EXCESSO => RegrasNfe::CRT_SIMPLES_EXCESSO,
            default => RegrasNfe::CRT_NORMAL,
        };

        $dh = new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get()));
        $ano = (int) $dh->format('Y');
        $tributado = $doc && in_array($doc->status_tributacao, [TributacaoRtcService::CALCULADO, TributacaoRtcService::CALCULO_SIMULADO], true);
        if ($ano >= 2027 && $crt !== RegrasNfe::CRT_SIMPLES && !$tributado) {
            throw new NfeInvalidaException('A partir de 2027 a nota exige o IBS/CBS calculado: resolva a tributação pendente da venda em Fiscal.');
        }
        $objetos = [];
        if ($tributado && !empty($doc->resposta_json)) {
            foreach (json_decode($doc->resposta_json, true)['objetos'] ?? [] as $o) {
                $objetos[(int) $o['nObj']] = $o['tribCalc']['IBSCBS'] ?? null;
            }
        }

        $listaItens = [];
        $vCbs = 0.0;
        $vIbs = 0.0;
        foreach (array_values($itens) as $i => $it) {
            $ibscbs = $objetos[$i + 1] ?? null;
            $vCbs += (float) ($ibscbs['gIBSCBS']['gCBS']['vCBS'] ?? 0);
            $vIbs += (float) ($ibscbs['gIBSCBS']['vIBS'] ?? 0);
            $listaItens[] = [
                'codigo'          => $it->codigo_interno ?: (string) $it->id_produto,
                'gtin'            => RegrasNfe::gtin($it->produto_codigo ?? null),
                'nome'            => $it->produto_nome,
                'ncm'             => $it->ncm,
                'cfop'            => $it->cfop,
                'unidade'         => $it->unidade ?: 'UN',
                'quantidade'      => (float) $it->quantidade,
                'preco'           => (float) $it->preco,
                'valor_bruto'     => round((float) $it->valor + (float) $it->desconto, 2),
                'desconto'        => (float) $it->desconto,
                'origem'          => (int) $it->origem,
                'cst_icms'        => $it->cst_icms,
                'aliquota_icms'   => (float) $it->aliquota_icms,
                'reducao_bc_icms' => (float) $it->reducao_bc_icms,
                'cbenef'          => $it->cbenef,
                'cst_pis_cofins'  => $it->cst_pis_cofins,
                'ibscbs'          => $ibscbs,
            ];
        }
        $total = round(array_sum(array_map(fn($x) => $x['valor_bruto'] - $x['desconto'], $listaItens)), 2);

        // Pagamento: a venda tem um meio só.
        $meios = new MeioPagamento();
        $idMeio = (int) $itens[0]->id_meio_pagamento;
        $meio = $meios->find($idMeio);
        $aPrazo = $idMeio === $meios->idCrediario();
        $troco = max(0.0, round((float) ($itens[0]->troco ?? 0), 2));
        $tPag = RegrasNfe::tPag((string) ($meio->legenda ?? ''), $aPrazo);
        if ($tPag !== '01') {
            $troco = 0.0;
        }
        $pagamentos = [['tPag' => $tPag, 'valor' => round($total + $troco, 2), 'a_prazo' => $aPrazo, 'xPag' => $meio->legenda ?? null]];

        $parcelas = [];
        if ($aPrazo) {
            foreach ((new CrediarioTitulo())->daVenda($idEmpresa, $codigo) as $t) {
                if ($t->status !== CrediarioTitulo::CANCELADO && (float) $t->valor > 0) {
                    $parcelas[] = ['numero' => (int) $t->numero_parcela, 'vencimento' => $t->vencimento, 'valor' => (float) $t->valor];
                }
            }
        }

        $destinatario = null;
        if ($cliente) {
            $destinatario = [
                'documento' => $cliente->cnpj ?: $cliente->cpf,
                'nome'      => $cliente->nome,
                'ie'        => $cliente->inscricao_estadual ?? null,
                'email'     => $cliente->email ?? null,
            ];
            $end = (new ClienteEndereco())->principalDoCliente($idEmpresa, (int) $cliente->id);
            if ($end) {
                if ($modelo === RegrasNfe::MODELO_NFE && empty($end->codigo_municipio)) {
                    throw new NfeInvalidaException("Endereço de \"{$cliente->nome}\" sem código IBGE do município: busque o CEP no cadastro do endereço.");
                }
                $destinatario['endereco'] = [
                    'xLgr' => $end->endereco, 'nro' => (string) ($end->numero ?: 'SN'), 'xCpl' => $end->complemento ? mb_substr($end->complemento, 0, 60) : null,
                    'xBairro' => $end->bairro, 'cMun' => (int) $end->codigo_municipio, 'xMun' => (string) $end->cidade,
                    'uf' => strtoupper((string) $end->estado), 'cep' => $end->cep,
                ];
                if ($modelo === RegrasNfe::MODELO_NFCE) {
                    unset($destinatario['endereco']); // NFC-e: identificação do consumidor basta
                }
            }
        } elseif ($modelo === RegrasNfe::MODELO_NFE) {
            throw new NfeInvalidaException('NF-e exige cliente identificado na venda.');
        }

        $info = [];
        if ($vCbs > 0 || $vIbs > 0) {
            $info[] = sprintf('CBS R$ %s e IBS R$ %s calculados pela calculadora oficial da Receita (RTC).',
                number_format($vCbs, 2, ',', '.'), number_format($vIbs, 2, ',', '.'));
        }
        if ($parcelas) {
            $info[] = 'Venda a prazo em ' . count($parcelas) . ' parcela(s).';
        }
        $info[] = 'Venda ' . $codigo . '.';

        return [
            'modelo'       => $modelo,
            'dhEmi'        => $dh,
            'tpAmb'        => (int) $cfg->ambiente,
            'tpEmis'       => 1,
            'emitente'     => [
                'cnpj' => $empresa->cnpj, 'xNome' => $cfg->razao_social, 'xFant' => $cfg->nome_fantasia ?: null,
                'ie' => $cfg->ie, 'crt' => $crt, 'uf' => $empresa->uf, 'cMun' => (int) $empresa->codigo_municipio,
                'xMun' => $cfg->municipio, 'xLgr' => $cfg->logradouro, 'nro' => $cfg->numero, 'xCpl' => $cfg->complemento ?: null,
                'xBairro' => $cfg->bairro, 'cep' => $cfg->cep, 'fone' => $cfg->telefone,
            ],
            'destinatario' => $destinatario,
            'itens'        => $listaItens,
            'pagamentos'   => $pagamentos,
            'troco'        => $troco,
            'parcelas'     => $modelo === RegrasNfe::MODELO_NFE ? $parcelas : [],
            'aliquota_pis' => (float) $cfg->aliquota_pis,
            'aliquota_cofins' => (float) $cfg->aliquota_cofins,
            'infCpl'       => implode(' ', $info),
            'respTec'      => [
                'cnpj' => envConfig('NFE_RESP_TEC_CNPJ'), 'contato' => envConfig('NFE_RESP_TEC_CONTATO', 'Suporte'),
                'email' => envConfig('NFE_RESP_TEC_EMAIL'), 'fone' => envConfig('NFE_RESP_TEC_FONE'),
            ],
        ];
    }
}
