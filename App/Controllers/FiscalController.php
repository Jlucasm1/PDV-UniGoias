<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\ConfigNfe;
use App\Models\DocumentoFiscal;
use App\Models\Empresa;
use App\Rules\Logged;
use App\Services\Fiscal\CalculadoraIndisponivelException;
use App\Services\Fiscal\CalculadoraRtcClient;
use App\Services\Fiscal\Nfe\Cofre;
use App\Services\Fiscal\Nfe\EmissorNfeService;
use App\Services\Fiscal\Nfe\RegrasNfe;
use App\Services\Fiscal\TributacaoRtcService;
use App\Services\Pdv\CancelamentoVendaService;
use App\Services\Pdv\VendaInvalidaException;
use NFePHP\Common\Certificate;
use System\Controller\Controller;
use System\Get\Get;
use System\Session\Session;
use System\Session\Token;

/**
 * Painel da tributação CBS/IBS (Reforma Tributária) calculada pela calculadora oficial da Receita.
 */
class FiscalController extends Controller
{
    public const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    protected string $layout = 'default';
    protected int $idEmpresa;
    protected Get $get;

    public function __construct()
    {
        parent::__construct();
        $this->get       = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');

        (new Logged())->isValid();

        $perfil = (int) Session::get('idPerfil');
        if (!in_array($perfil, [ConfigPerfil::superAdmin(), ConfigPerfil::adiministrador(), ConfigPerfil::gerente()], true)) {
            Session::flash('error', 'Acesso restrito a gerente ou administrador.');
            $this->get->redirectTo('home');
        }
    }

    public function index(): void
    {
        $docs = new DocumentoFiscal();
        $filtro = $_GET['status'] ?? null;
        $statusValidos = [
            TributacaoRtcService::CALCULADO, TributacaoRtcService::CALCULO_SIMULADO,
            TributacaoRtcService::NAO_APLICAVEL, TributacaoRtcService::PENDENTE, TributacaoRtcService::ERRO,
        ];
        $filtro = in_array($filtro, $statusValidos, true) ? $filtro : null;

        $resumo     = $docs->resumoPorStatus($this->idEmpresa);
        $documentos = $docs->listar($this->idEmpresa, $filtro);
        $empresa    = (new Empresa())->find($this->idEmpresa);
        $calculadora = $this->statusCalculadora();
        $aliquotas2027 = TributacaoRtcService::aliquotasNominaisConfiguradas();
        $ufs = self::UFS;
        $configNfe = (new ConfigNfe())->daEmpresa($this->idEmpresa);
        $resumoNotas = $docs->resumoTransmissao($this->idEmpresa);
        $bibliotecaNfe = class_exists(\NFePHP\NFe\Tools::class) && extension_loaded('soap') && extension_loaded('openssl');

        $this->view('fiscal/index', $this->layout, compact(
            'resumo', 'documentos', 'empresa', 'calculadora', 'filtro', 'aliquotas2027', 'ufs',
            'configNfe', 'resumoNotas', 'bibliotecaNfe'
        ));
    }

    public function reprocessar(): void
    {
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }

        $r = (new TributacaoRtcService())->reprocessarPendentes($this->idEmpresa, 200);
        if ($r['processadas'] === 0) {
            Session::flash('info', 'Não há vendas pendentes de tributação.');
        } else {
            Session::flash(
                $r['pendentes'] > 0 ? 'info' : 'success',
                "{$r['processadas']} venda(s) reprocessada(s): {$r['calculadas']} concluída(s), {$r['pendentes']} ainda pendente(s)."
            );
        }
        $this->get->redirectTo('fiscal');
    }

    public function dadosEmpresa(): void
    {
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }

        $cnpj   = preg_replace('/\D/', '', (string) ($_POST['cnpj'] ?? ''));
        $uf     = strtoupper(trim((string) ($_POST['uf'] ?? '')));
        $ibge   = preg_replace('/\D/', '', (string) ($_POST['codigo_municipio'] ?? ''));
        $regime = (int) ($_POST['regime_tributario'] ?? 0);

        $erros = [];
        if ($cnpj !== '' && !self::cnpjValido($cnpj)) {
            $erros[] = 'CNPJ inválido.';
        }
        if (!in_array($uf, self::UFS, true)) {
            $erros[] = 'Selecione a UF.';
        }
        if (strlen($ibge) !== 7) {
            $erros[] = 'O código do município (IBGE) tem 7 dígitos. Ex.: Goiânia = 5208707.';
        }
        if (!in_array($regime, [Empresa::REGIME_SIMPLES, Empresa::REGIME_SIMPLES_EXCESSO, Empresa::REGIME_NORMAL], true)) {
            $erros[] = 'Selecione o regime tributário.';
        }
        if ($erros) {
            Session::flash('error', implode(' ', $erros));
            $this->get->redirectTo('fiscal');
            return;
        }

        (new Empresa())->salvarDadosFiscais($this->idEmpresa, $cnpj !== '' ? $cnpj : null, $uf, (int) $ibge, $regime);
        Session::flash('success', 'Dados fiscais salvos. Use "Reprocessar pendentes" para calcular as vendas que aguardavam este cadastro.');
        $this->get->redirectTo('fiscal');
    }

    public function xml($codigoVenda): void
    {
        $codigoVenda = preg_replace('/[^0-9A-Za-z]/', '', (string) $codigoVenda);
        $doc = (new DocumentoFiscal())->daVenda($this->idEmpresa, $codigoVenda);
        if (!$doc || empty($doc->grupo_ibscbs_xml)) {
            Session::flash('error', 'XML do grupo IBS/CBS não disponível para esta venda.');
            $this->get->redirectTo('fiscal');
            return;
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="ibscbs-' . $codigoVenda . '.xml"');
        header('X-Content-Type-Options: nosniff');
        echo $doc->grupo_ibscbs_xml;
        exit;
    }

    // ------------------------------------------------------------------
    // NF-e / NFC-e
    // ------------------------------------------------------------------

    /** Configuração da emissão: emitente, séries, CSC e certificado A1 (gravados cifrados). */
    public function configNfe(): void
    {
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }

        $configs = new ConfigNfe();
        $atual   = $configs->daEmpresa($this->idEmpresa);
        $empresa = (new Empresa())->find($this->idEmpresa);
        $erros   = [];
        $dados   = [];

        foreach (ConfigNfe::CAMPOS_TEXTO as $campo) {
            $valor = trim((string) ($_POST[$campo] ?? ''));
            $dados[$campo] = $valor !== '' ? mb_substr($valor, 0, 120) : null;
        }
        $dados['ie']       = $dados['ie'] !== null ? (strtoupper($dados['ie']) === 'ISENTO' ? 'ISENTO' : RegrasNfe::somenteDigitos($dados['ie'])) : null;
        $dados['cep']      = $dados['cep'] !== null ? RegrasNfe::somenteDigitos($dados['cep']) : null;
        $dados['telefone'] = $dados['telefone'] !== null ? RegrasNfe::somenteDigitos($dados['telefone']) : null;
        $dados['csc_id']   = $dados['csc_id'] !== null ? RegrasNfe::somenteDigitos($dados['csc_id']) : null;

        $dados['ativo']    = !empty($_POST['ativo']) ? 1 : 0;
        $dados['ambiente'] = (int) ($_POST['ambiente'] ?? 2) === 1 ? 1 : 2;
        foreach (['serie_nfce', 'serie_nfe'] as $campo) {
            $dados[$campo] = (int) ($_POST[$campo] ?? 1);
            if ($dados[$campo] < 0 || $dados[$campo] > 889) {
                $erros[] = 'Série deve ficar entre 0 e 889.';
            }
        }
        foreach (['proximo_nfce' => RegrasNfe::MODELO_NFCE, 'proximo_nfe' => RegrasNfe::MODELO_NFE] as $campo => $modelo) {
            $numero = (int) ($_POST[$campo] ?? 1);
            $serie  = $modelo === RegrasNfe::MODELO_NFE ? $dados['serie_nfe'] : $dados['serie_nfce'];
            $usado  = (new DocumentoFiscal())->maiorNumero($this->idEmpresa, $modelo, $serie);
            if ($numero < 1 || $numero > 999999999) {
                $erros[] = 'Próximo número inválido.';
            } elseif ($numero <= $usado) {
                $erros[] = "O próximo número do modelo {$modelo} série {$serie} precisa ser maior que {$usado} (já usado).";
            }
            // Só grava quando alterado, para não voltar um número reservado por uma venda em andamento.
            if (!$atual || (int) $atual->{$campo} !== $numero || (int) $atual->{str_replace('proximo', 'serie', $campo)} !== $serie) {
                $dados[$campo] = $numero;
            }
        }
        foreach (['aliquota_pis', 'aliquota_cofins'] as $campo) {
            $dados[$campo] = round((float) str_replace(',', '.', (string) ($_POST[$campo] ?? '0')), 2);
            if ($dados[$campo] < 0 || $dados[$campo] > 30) {
                $erros[] = 'Alíquota de PIS/COFINS inválida.';
            }
        }
        if ($dados['ie'] !== null && $dados['ie'] !== 'ISENTO' && (strlen($dados['ie']) < 2 || strlen($dados['ie']) > 14)) {
            $erros[] = 'Inscrição estadual inválida.';
        }
        if ($dados['cep'] !== null && strlen($dados['cep']) !== 8) {
            $erros[] = 'CEP do emitente deve ter 8 dígitos.';
        }

        // CSC: só troca quando um novo é digitado (o atual nunca volta para a tela).
        $csc = trim((string) ($_POST['csc'] ?? ''));
        if ($csc !== '') {
            if (!preg_match('/^[0-9A-Za-z]{16,36}$/', $csc)) {
                $erros[] = 'CSC inválido (16 a 36 letras/números, conforme o portal da SEFAZ).';
            } else {
                $dados['csc_cifrado'] = Cofre::cifrar($csc);
            }
        }

        // Certificado A1: valida o .pfx com a senha antes de gravar.
        $arquivo = $_FILES['certificado'] ?? null;
        if ($arquivo && ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $cert = $this->lerCertificado($arquivo, (string) ($_POST['certificado_senha'] ?? ''), $empresa, $erros);
            if ($cert) {
                $dados = array_merge($dados, $cert);
            }
        }

        if ($dados['ativo'] === 1 && !$erros) {
            if (!class_exists(\NFePHP\NFe\Tools::class) || !extension_loaded('soap')) {
                $erros[] = 'O servidor não tem a biblioteca de NF-e (rode "composer install") ou a extensão PHP soap.';
            }
            $temCert = isset($dados['certificado_cifrado']) || !empty($atual->certificado_cifrado);
            if (!$temCert) {
                $erros[] = 'Para ligar a emissão envie o certificado A1.';
            }
            foreach (['razao_social' => 'razão social', 'ie' => 'inscrição estadual', 'logradouro' => 'logradouro',
                      'numero' => 'número', 'bairro' => 'bairro', 'municipio' => 'município', 'cep' => 'CEP'] as $campo => $rotulo) {
                if (empty($dados[$campo])) {
                    $erros[] = "Informe {$rotulo} do emitente.";
                }
            }
            if (empty($empresa->cnpj) || empty($empresa->uf) || empty($empresa->codigo_municipio)) {
                $erros[] = 'Salve antes CNPJ, UF e código IBGE em "Dados fiscais da empresa".';
            }
        }

        if ($erros) {
            Session::flash('error', implode(' ', array_unique($erros)));
            $this->get->redirectTo('fiscal');
            return;
        }

        $configs->salvar($this->idEmpresa, $dados);
        $msg = 'Configuração de NF-e/NFC-e salva.';
        if ($dados['ativo'] === 1 && $dados['ambiente'] === 1) {
            $msg .= ' Atenção: ambiente de PRODUÇÃO — as notas têm valor fiscal.';
        } elseif ($dados['ativo'] === 1) {
            $msg .= ' Ambiente de homologação: as notas não têm valor fiscal.';
        }
        Session::flash('success', $msg);
        $this->get->redirectTo('fiscal');
    }

    public function transmitirPendentes(): void
    {
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }
        $r = (new EmissorNfeService())->transmitirPendentes($this->idEmpresa, 50);
        if ($r['processadas'] === 0) {
            Session::flash('info', 'Nenhuma nota pendente de transmissão.');
        } else {
            Session::flash($r['outras'] > 0 ? 'info' : 'success',
                "{$r['processadas']} nota(s) processada(s): {$r['autorizadas']} autorizada(s), {$r['outras']} com pendência (veja a coluna Nota).");
        }
        $this->get->redirectTo('fiscal');
    }

    /** Emite ou retransmite a nota de uma venda. */
    public function transmitir($codigoVenda): void
    {
        $codigoVenda = self::codigo($codigoVenda);
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }
        $r = (new EmissorNfeService())->emitirVenda($this->idEmpresa, $codigoVenda, !empty($_POST['forcar_nfe']));
        $ok = in_array($r['status'], [DocumentoFiscal::TRANSMISSAO_AUTORIZADA, DocumentoFiscal::TRANSMISSAO_CONTINGENCIA], true);
        Session::flash($ok ? 'success' : 'error', "Venda {$codigoVenda}: " . ($r['mensagem'] ?? $r['status']));
        $this->get->redirectTo('fiscal');
    }

    /**
     * Cancela a nota na SEFAZ e, homologado o cancelamento, cancela a venda inteira
     * (estorno de estoque e das parcelas do crediário).
     */
    public function cancelarNota($codigoVenda): void
    {
        $codigoVenda = self::codigo($codigoVenda);
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('fiscal');
            return;
        }
        $cancelamento = new CancelamentoVendaService();
        try {
            $cancelamento->verificarCancelavel($this->idEmpresa, $codigoVenda);
        } catch (VendaInvalidaException $e) {
            Session::flash('error', $e->getMessage());
            $this->get->redirectTo('fiscal');
            return;
        }

        $r = (new EmissorNfeService())->cancelar($this->idEmpresa, $codigoVenda, (string) ($_POST['justificativa'] ?? ''));
        if (!$r['status']) {
            Session::flash('error', $r['mensagem']);
            $this->get->redirectTo('fiscal');
            return;
        }

        try {
            $itens = $cancelamento->cancelarVendaInteira($this->idEmpresa, $codigoVenda, (int) Session::get('idUsuario'));
            Session::flash('success', "Nota cancelada na SEFAZ e venda {$codigoVenda} cancelada ({$itens} item(ns) estornado(s)).");
        } catch (VendaInvalidaException $e) {
            Session::flash('error', 'A nota foi cancelada na SEFAZ, mas a venda não pôde ser cancelada no sistema: ' . $e->getMessage() . ' Cancele os itens no relatório de vendas.');
        }
        $this->get->redirectTo('fiscal');
    }

    /** XML autorizado (procNFe) ou de cancelamento, para o contador. */
    public function xmlNota($codigoVenda): void
    {
        $codigoVenda = self::codigo($codigoVenda);
        $doc = (new DocumentoFiscal())->daVenda($this->idEmpresa, $codigoVenda);
        $cancelamento = ($_GET['tipo'] ?? '') === 'cancelamento';
        $xml = null;
        if ($doc) {
            $xml = $cancelamento ? $doc->xml_cancelamento : ($doc->xml_autorizado ?: $doc->xml_assinado);
        }
        if (!$xml) {
            Session::flash('error', 'XML da nota não disponível para esta venda.');
            $this->get->redirectTo('fiscal');
            return;
        }
        $nome = ($doc->chave ?: $codigoVenda) . ($cancelamento ? '-canc' : '-nfe') . '.xml';
        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $nome . '"');
        header('X-Content-Type-Options: nosniff');
        echo $xml;
        exit;
    }

    /**
     * @param array<string, mixed> $arquivo entrada de $_FILES
     * @param string[] $erros
     * @return array<string, mixed>|null colunas cifradas para config_nfe
     */
    private function lerCertificado(array $arquivo, string $senha, ?object $empresa, array &$erros): ?array
    {
        if (($arquivo['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
            $erros[] = 'Falha no envio do certificado.';
            return null;
        }
        if (($arquivo['size'] ?? 0) > 100 * 1024) {
            $erros[] = 'Arquivo grande demais para um certificado A1 (.pfx).';
            return null;
        }
        if ($senha === '') {
            $erros[] = 'Informe a senha do certificado.';
            return null;
        }
        $conteudo = (string) file_get_contents($arquivo['tmp_name']);
        try {
            $cert = Certificate::readPfx($conteudo, $senha);
        } catch (\Throwable $e) {
            $erros[] = 'Não foi possível abrir o certificado: arquivo inválido ou senha incorreta.';
            return null;
        }
        if ($cert->isExpired()) {
            $erros[] = 'Certificado vencido em ' . $cert->getValidTo()->format('d/m/Y') . '.';
            return null;
        }
        $cnpjCert = RegrasNfe::somenteDigitos((string) $cert->getCnpj());
        $cnpjEmp  = RegrasNfe::somenteDigitos((string) ($empresa->cnpj ?? ''));
        if ($cnpjCert !== '' && $cnpjEmp !== '' && substr($cnpjCert, 0, 8) !== substr($cnpjEmp, 0, 8)) {
            $erros[] = 'O certificado é de outro CNPJ (' . $cnpjCert . ').';
            return null;
        }
        return [
            'certificado_cifrado'       => Cofre::cifrar(base64_encode($conteudo)),
            'certificado_senha_cifrada' => Cofre::cifrar($senha),
            'certificado_titular'       => mb_substr((string) $cert->getCompanyName(), 0, 150),
            'certificado_validade'      => $cert->getValidTo()->format('Y-m-d H:i:s'),
        ];
    }

    private static function codigo($codigoVenda): string
    {
        return preg_replace('/[^0-9A-Za-z]/', '', (string) $codigoVenda);
    }

    public static function cnpjValido(string $cnpj): bool
    {
        if (!preg_match('/^\d{14}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }
        foreach ([12, 13] as $tamanho) {
            $soma = 0;
            $peso = $tamanho - 7;
            for ($i = 0; $i < $tamanho; $i++) {
                $soma += (int) $cnpj[$i] * $peso--;
                if ($peso < 2) {
                    $peso = 9;
                }
            }
            $digito = $soma % 11 < 2 ? 0 : 11 - $soma % 11;
            if ((int) $cnpj[$tamanho] !== $digito) {
                return false;
            }
        }
        return true;
    }

    /** @return array{configurada: bool, online: bool, mensagem: string} */
    private function statusCalculadora(): array
    {
        $cliente = new CalculadoraRtcClient(null, 3);
        if (!$cliente->configurada()) {
            return ['configurada' => false, 'online' => false, 'mensagem' => 'CALCULADORA_RTC_URL não configurada no .env.'];
        }
        try {
            $r = $cliente->get('dados-abertos/ufs');
            $ok = $r['http'] === 200;
            $versao = trim(($r['cabecalhos']['x-calc-app-version'] ?? '') . ' ' . ($r['cabecalhos']['x-calc-db-version'] ?? ''));
            return [
                'configurada' => true,
                'online'      => $ok,
                'mensagem'    => $ok ? 'Calculadora oficial respondendo' . ($versao !== '' ? " (versão {$versao})" : '') . '.' : 'Calculadora respondeu HTTP ' . $r['http'] . '.',
            ];
        } catch (CalculadoraIndisponivelException $e) {
            return ['configurada' => true, 'online' => false, 'mensagem' => $e->getMessage()];
        }
    }

    private function postValido(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && is_string($_POST['_token'] ?? null)
            && Token::validate($_POST['_token']);
    }
}
