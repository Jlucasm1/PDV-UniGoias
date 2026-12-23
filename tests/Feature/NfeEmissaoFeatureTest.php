<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CaixaSessao;
use App\Models\ConfigNfe;
use App\Models\DocumentoFiscal;
use App\Models\MeioPagamento;
use App\Models\Produto;
use App\Models\Schema\FrenteCaixaSchema;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Crediario\CrediarioService;
use App\Services\Fiscal\Nfe\Cofre;
use App\Services\Fiscal\Nfe\EmissorNfeService;
use App\Services\Fiscal\TributacaoRtcService;
use App\Services\Pdv\CancelamentoVendaService;
use App\Services\Pdv\FinalizarVendaService;
use App\Services\Pdv\VendaInvalidaException;
use NFePHP\Common\Exception\SoapException;
use NFePHP\Common\Soap\SoapFake;
use PDO;
use PHPUnit\Framework\TestCase;
use System\Database\Native;

/**
 * Emissão NFC-e/NF-e de ponta a ponta com MySQL real e uma SEFAZ simulada (SoapInterface falso):
 * numeração, assinatura, validação XSD, autorização, rejeição, contingência offline e cancelamento.
 * Também cobre o fechamento de caixa com recebimento do crediário. Empresa 9601 (removida ao final).
 */
class NfeEmissaoFeatureTest extends TestCase
{
    private const EMP  = 9601;
    private const USU  = 9611;
    private const CONS = 9621; // consumidor sem IE
    private const PROD = 9622; // produtor rural com IE
    private const CX   = 9631;
    private const CNPJ = '11222333000181';

    private static PDO $pdo;
    private static string $pfx;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        $_ENV['NFE_CHAVE_CRIPTO'] = 'chave-de-teste-feature-nfe-123456';
        self::$pdo = Native::connect();
        FrenteCaixaSchema::reiniciar();
        new Produto();
        new CaixaSessao();
        self::limpar();

        // Certificado de teste com o CNPJ no OID 2.16.76.1.3.3, como nos certificados ICP-Brasil.
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nsubjectAltName=otherName:2.16.76.1.3.3;OCTETSTRING:" . self::CNPJ . "\n");
        $args = ['config' => $conf, 'x509_extensions' => 'ext', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($args);
        $csr = openssl_csr_new(['commonName' => 'AGRO TESTE LTDA:' . self::CNPJ, 'countryName' => 'BR'], $key, $args);
        $crt = openssl_csr_sign($csr, null, $key, 365, $args);
        openssl_pkcs12_export($crt, $pfx, $key, 'senha');
        unlink($conf);
        self::$pfx = $pfx;

        self::$pdo->exec("INSERT INTO empresas (id, nome, email, id_segmento, cnpj, uf, codigo_municipio, regime_tributario)
            VALUES (" . self::EMP . ", 'Agro NFe', 'nfe96@teste.local', 8, '" . self::CNPJ . "', 'GO', 5208707, 3)");
        self::$pdo->exec("INSERT INTO usuarios (id, id_empresa, nome, email, password, id_perfil, status)
            VALUES (" . self::USU . ", " . self::EMP . ", 'Caixa', 'caixa9611@teste.local', 'x', 4, 1)");
        self::$pdo->exec("INSERT INTO clientes (id, id_empresa, id_cliente_tipo, nome, email, cpf, limite_credito, inscricao_estadual) VALUES
            (" . self::CONS . ", " . self::EMP . ", 1, 'Consumidor Final', 'c96@teste.local', '52998224725', 0, NULL),
            (" . self::PROD . ", " . self::EMP . ", 1, 'Produtor Zé', 'p96@teste.local', '52998224725', 5000, '109876543')");
        self::$pdo->exec("INSERT INTO clientes_enderecos (id_empresa, id_cliente, cep, endereco, bairro, cidade, estado, numero, codigo_municipio)
            VALUES (" . self::EMP . ", " . self::PROD . ", '75000000', 'Fazenda Boa Vista', 'Zona Rural', 'Anapolis', 'GO', NULL, 5201108)");
        self::$pdo->exec("INSERT INTO caixas (id, id_empresa, nome, status) VALUES (" . self::CX . ", " . self::EMP . ", 'Caixa 1', 1)");
    }

    public static function tearDownAfterClass(): void
    {
        self::limpar();
        unset($_ENV['NFE_CHAVE_CRIPTO']);
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST    = [];
        \System\Session\Session::set('idEmpresa', self::EMP);
        if ((string) envConfig('CALCULADORA_RTC_URL', '') === '') {
            $this->markTestSkipped('CALCULADORA_RTC_URL não definida: a nota leva o IBS/CBS calculado pela calculadora oficial.');
        }
        self::$pdo->exec("DELETE FROM crediario_recebimentos WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM crediario_titulos WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM documentos_fiscais WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM separacoes WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM vendas WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM caixa_sessoes WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM config_nfe WHERE id_empresa = " . self::EMP);
        self::$pdo->exec("DELETE FROM produtos WHERE id_empresa = " . self::EMP);
        $this->configurar();
    }

    private static function limpar(): void
    {
        $e = self::EMP;
        foreach (['crediario_recebimentos', 'crediario_titulos', 'documentos_fiscais', 'separacoes', 'vendas', 'caixa_movimentos', 'caixa_sessoes', 'caixas',
                  'config_nfe', 'produtos', 'clientes_enderecos', 'clientes', 'usuarios'] as $t) {
            self::$pdo->exec("DELETE FROM {$t} WHERE id_empresa = {$e}");
        }
        self::$pdo->exec("DELETE FROM empresas WHERE id = {$e}");
    }

    private function configurar(array $extra = []): void
    {
        (new ConfigNfe())->salvar(self::EMP, array_merge([
            'ativo' => 1, 'ambiente' => 2, 'razao_social' => 'AGRO TESTE LTDA', 'ie' => '101234567',
            'logradouro' => 'Rua 1', 'numero' => '10', 'bairro' => 'Centro', 'municipio' => 'Goiania', 'cep' => '74000000',
            'serie_nfce' => 1, 'proximo_nfce' => 1, 'serie_nfe' => 1, 'proximo_nfe' => 1,
            'csc_id' => '000001', 'csc_cifrado' => Cofre::cifrar('GPB0JBWLUR6HWFTVEAS6RJ69GPCROFPBBB8G'),
            'certificado_cifrado' => Cofre::cifrar(base64_encode(self::$pfx)), 'certificado_senha_cifrada' => Cofre::cifrar('senha'),
            'aliquota_pis' => 1.65, 'aliquota_cofins' => 7.6,
        ], $extra));
    }

    private function produto(): int
    {
        return (int) (new Produto())->save([
            'id_empresa' => self::EMP, 'nome' => 'Ração bovina 40kg', 'preco' => 150, 'preco_minimo' => 0,
            'ativar_quantidade' => 1, 'quantidade' => 100, 'mostrar_em_vendas' => 1, 'unidade' => 'SC', 'permite_fracionado' => 0,
            'ncm' => '23099010', 'cclasstrib' => '200038', 'aliquota_icms' => 0,
            'cfop' => '5102', 'origem' => 0, 'cst_icms' => '40', 'cbenef' => 'GO811001', 'cst_pis_cofins' => '06',
        ]);
    }

    private function vender(int $idProduto, int $idMeio, ?int $cliente = null, ?float $recebido = null): string
    {
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($idProduto, '2');
        $r = (new FinalizarVendaService($carrinho))->finalizar([
            'id_empresa' => self::EMP, 'id_usuario' => self::USU, 'id_meio_pagamento' => $idMeio, 'id_cliente' => $cliente,
            'valor_recebido' => $recebido,
            'id_caixa_sessao' => ($s = (new CaixaSessao())->sessaoAbertaDoUsuario(self::EMP, self::USU)) ? (int) $s->id : null,
            'crediario' => ['parcelas' => 2, 'primeiro_vencimento' => date('Y-m-d', strtotime('+30 days')), 'intervalo_dias' => 30],
        ]);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        (new TributacaoRtcService())->calcularVenda(self::EMP, $r['codigo_venda']);
        return $r['codigo_venda'];
    }

    /**
     * SEFAZ simulada. $modo: autorizar | rejeitar | cair | nao_consta.
     */
    private function sefaz(string &$modo, array &$chamadas = []): SoapFake
    {
        return new class ($modo, $chamadas) extends SoapFake {
            public function __construct(private string &$modo, private array &$chamadas)
            {
                parent::__construct();
            }

            public function send($url, $operation = '', $action = '', $soapver = SOAP_1_2, $parameters = [], $namespaces = [], $request = '', $soapheader = null)
            {
                $tipo = str_contains($request, '<consSitNFe') ? 'Consulta' : (str_contains($request, '<envEvento') ? 'Evento' : 'Autorizacao');
                $this->chamadas[] = $tipo;
                if ($this->modo === 'cair') {
                    throw SoapException::unableToLoadCurl('SEFAZ fora do ar (simulado)');
                }
                preg_match('/Id="NFe(\d{44})"/', $request, $c);
                preg_match('/<DigestValue>([^<]+)<\/DigestValue>/', $request, $d);
                preg_match('/<chNFe>(\d{44})<\/chNFe>/', $request, $ch);
                preg_match('/<idLote>(\d+)<\/idLote>/', $request, $lote);
                $chave = $c[1] ?? $ch[1] ?? str_repeat('0', 44);
                $prot = '<protNFe versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>GO-SIM</verAplic><chNFe>' . $chave . '</chNFe>'
                    . '<dhRecbto>2026-12-22T10:00:05-03:00</dhRecbto><nProt>152260000000001</nProt><digVal>' . ($d[1] ?? '') . '</digVal>'
                    . '<cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe>';

                if ($tipo === 'Consulta') {
                    if ($this->modo === 'nao_consta' || $this->modo === 'rejeitar') {
                        return '<retConsSitNFe versao="4.00"><tpAmb>2</tpAmb><cStat>217</cStat><xMotivo>NF-e nao consta na base de dados da SEFAZ</xMotivo></retConsSitNFe>';
                    }
                    return '<retConsSitNFe versao="4.00"><tpAmb>2</tpAmb><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo><chNFe>' . $chave . '</chNFe>' . $prot . '</retConsSitNFe>';
                }
                if ($tipo === 'Evento') {
                    return '<retEnvEvento versao="1.00"><idLote>' . ($lote[1] ?? '1') . '</idLote><tpAmb>2</tpAmb><cOrgao>52</cOrgao><cStat>128</cStat><xMotivo>Lote de evento processado</xMotivo>'
                        . '<retEvento versao="1.00"><infEvento><tpAmb>2</tpAmb><cOrgao>52</cOrgao><cStat>135</cStat>'
                        . '<xMotivo>Evento registrado e vinculado a NF-e</xMotivo><chNFe>' . $chave . '</chNFe><tpEvento>110111</tpEvento>'
                        . '<nSeqEvento>1</nSeqEvento><dhRegEvento>2026-12-22T10:05:00-03:00</dhRegEvento><nProt>152260000000002</nProt></infEvento></retEvento></retEnvEvento>';
                }
                if ($this->modo === 'nao_consta') {
                    $this->modo = 'autorizar';
                }
                if ($this->modo === 'rejeitar') {
                    return '<retEnviNFe versao="4.00"><tpAmb>2</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo>'
                        . '<protNFe versao="4.00"><infProt><tpAmb>2</tpAmb><chNFe>' . $chave . '</chNFe><dhRecbto>2026-12-22T10:00:05-03:00</dhRecbto>'
                        . '<cStat>778</cStat><xMotivo>Rejeicao: Informado NCM inexistente</xMotivo></infProt></protNFe></retEnviNFe>';
                }
                return '<retEnviNFe versao="4.00"><tpAmb>2</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo>' . $prot . '</retEnviNFe>';
            }
        };
    }

    private function doc(string $codigo): object
    {
        return (new DocumentoFiscal())->daVenda(self::EMP, $codigo);
    }

    public function testNfceAutorizadaComIbsCbsTrocoEDanfce(): void
    {
        $modo = 'autorizar';
        $codigo = $this->vender($this->produto(), 1, null, 350.0);

        $r = (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo);

        $this->assertSame('autorizada', $r['status'], (string) $r['mensagem']);
        $this->assertSame(65, $r['modelo']);
        $this->assertSame(1, $r['numero']);
        $this->assertSame(44, strlen($r['chave']));
        $this->assertStringStartsWith('52', $r['chave']);
        $this->assertNotEmpty($r['qrcode']);
        $doc = $this->doc($codigo);
        $this->assertStringContainsString('<nfeProc', $doc->xml_autorizado);
        $this->assertStringContainsString('<IBSCBS>', $doc->xml_autorizado);
        $this->assertStringContainsString('<vTroco>50.00</vTroco>', $doc->xml_autorizado);
        $this->assertStringContainsString(\App\Services\Fiscal\Nfe\RegrasNfe::TEXTO_HOMOLOGACAO_NFCE, $doc->xml_autorizado);
        $this->assertSame('152260000000001', $doc->protocolo);
        $this->assertSame(2, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfce);

        $pdf = (new EmissorNfeService())->danfe(self::EMP, $codigo);
        $this->assertStringStartsWith('%PDF', (string) $pdf);

        // Já autorizada: não emite de novo nem consome número.
        $this->assertSame('autorizada', (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo)['status']);
        $this->assertSame(2, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfce);
    }

    public function testNfeParaProdutorComInscricaoNoCrediario(): void
    {
        $modo = 'autorizar';
        $codigo = $this->vender($this->produto(), (new MeioPagamento())->idCrediario(), self::PROD);

        $r = (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo);

        $this->assertSame('autorizada', $r['status'], (string) $r['mensagem']);
        $this->assertSame(55, $r['modelo']);
        $xml = $this->doc($codigo)->xml_autorizado;
        $this->assertStringContainsString('<indIEDest>1</indIEDest>', $xml);
        $this->assertStringContainsString('<cMun>5201108</cMun>', $xml);
        $this->assertSame(2, substr_count($xml, '<dup>'), 'duas parcelas do crediário na cobrança');
        $this->assertStringContainsString('<tPag>05</tPag>', $xml);
        $this->assertSame(2, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfe);
        $this->assertSame(1, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfce);
    }

    public function testRejeicaoMantemONumeroNaRetransmissao(): void
    {
        $modo = 'rejeitar';
        $codigo = $this->vender($this->produto(), 5);

        $r = (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo);
        $this->assertSame('rejeitada', $r['status']);
        $this->assertStringContainsString('778', (string) $this->doc($codigo)->x_motivo);
        $this->assertSame(1, (int) $this->doc($codigo)->numero);

        $modo = 'autorizar';
        $r = (new EmissorNfeService($this->sefaz($modo)))->transmitirPendentes(self::EMP);
        $this->assertSame(['processadas' => 1, 'autorizadas' => 1, 'outras' => 0], $r);
        $this->assertSame(1, (int) $this->doc($codigo)->numero, 'mesmo número após corrigir e retransmitir');
        $this->assertSame(2, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfce);
        $this->assertStringContainsString('<tpIntegra>2</tpIntegra>', $this->doc($codigo)->xml_autorizado, 'PIX com grupo card');
    }

    public function testSefazForaDoArNfceEntraEmContingenciaETransmiteDepois(): void
    {
        $modo = 'cair';
        $chamadas = [];
        $codigo = $this->vender($this->produto(), 1, null, 300.0);

        $r = (new EmissorNfeService($this->sefaz($modo, $chamadas)))->emitirVenda(self::EMP, $codigo);
        $this->assertSame('contingencia', $r['status'], (string) $r['mensagem']);
        $this->assertTrue($r['contingencia']);
        $doc = $this->doc($codigo);
        $this->assertSame(9, (int) $doc->tp_emis);
        $this->assertStringContainsString('<tpEmis>9</tpEmis>', $doc->xml_assinado);
        $this->assertSame('9', substr($doc->chave, 34, 1), 'tpEmis faz parte da chave');
        $this->assertStringStartsWith('%PDF', (string) (new EmissorNfeService())->danfe(self::EMP, $codigo), 'DANFCE de contingência sai na hora');

        $modo = 'nao_consta';
        $chamadas = [];
        $r = (new EmissorNfeService($this->sefaz($modo, $chamadas)))->emitirVenda(self::EMP, $codigo);
        $this->assertSame('autorizada', $r['status'], (string) $r['mensagem']);
        $this->assertSame($doc->chave, $r['chave'], 'retransmite o mesmo XML de contingência');
        $this->assertStringContainsString('Consulta', $chamadas[0], 'consulta a chave antes de reenviar');
    }

    public function testCancelamentoDaNotaCancelaAVendaEEstornaEstoque(): void
    {
        $modo = 'autorizar';
        $idProduto = $this->produto();
        $codigo = $this->vender($idProduto, 1, null, 300.0);
        (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo);
        $this->assertSame(98.0, (float) self::$pdo->query("SELECT quantidade FROM produtos WHERE id = {$idProduto}")->fetchColumn());

        $idItem = (int) self::$pdo->query("SELECT id FROM vendas WHERE codigo_venda = '{$codigo}'")->fetchColumn();
        try {
            (new CancelamentoVendaService())->cancelarItem(self::EMP, $idItem, self::USU);
            $this->fail('item de venda com nota autorizada não pode ser cancelado avulso');
        } catch (VendaInvalidaException $e) {
            $this->assertStringContainsString('Cancele a nota', $e->getMessage());
        }

        $curta = (new EmissorNfeService($this->sefaz($modo)))->cancelar(self::EMP, $codigo, 'curta');
        $this->assertFalse($curta['status']);

        $r = (new EmissorNfeService($this->sefaz($modo)))->cancelar(self::EMP, $codigo, 'Cliente desistiu da compra no caixa');
        $this->assertTrue($r['status'], $r['mensagem']);
        $doc = $this->doc($codigo);
        $this->assertSame('cancelada', $doc->status_transmissao);
        $this->assertStringContainsString('procEventoNFe', (string) $doc->xml_cancelamento);

        $this->assertSame(1, (new CancelamentoVendaService())->cancelarVendaInteira(self::EMP, $codigo, self::USU));
        $this->assertSame(100.0, (float) self::$pdo->query("SELECT quantidade FROM produtos WHERE id = {$idProduto}")->fetchColumn());
    }

    public function testEmissaoDesligadaNaoMexeNaVenda(): void
    {
        $this->configurar(['ativo' => 0]);
        $codigo = $this->vender($this->produto(), 1, null, 300.0);
        $this->assertSame('nao_configurado', (new EmissorNfeService())->emitirVenda(self::EMP, $codigo)['status']);
        $this->assertSame('nao_transmitido', $this->doc($codigo)->status_transmissao);
    }

    public function testCadastroIncompletoRejeitaSemConsumirNumero(): void
    {
        $modo = 'autorizar';
        $idProduto = $this->produto();
        self::$pdo->exec("UPDATE produtos SET cst_icms = NULL WHERE id = {$idProduto}");
        $codigo = $this->vender($idProduto, 1, null, 300.0);

        $r = (new EmissorNfeService($this->sefaz($modo)))->emitirVenda(self::EMP, $codigo);
        $this->assertSame('rejeitada', $r['status']);
        $this->assertStringContainsString('sem CST de ICMS', $r['mensagem']);
        $this->assertNull($this->doc($codigo)->numero);
        $this->assertSame(1, (int) (new ConfigNfe())->daEmpresa(self::EMP)->proximo_nfce);
    }

    public function testFechamentoDeCaixaSomaRecebimentosDoCrediario(): void
    {
        $this->configurar(['ativo' => 0]);
        $idProduto = $this->produto();
        $codigoPrazo = $this->vender($idProduto, (new MeioPagamento())->idCrediario(), self::PROD); // antes de abrir: R$ 300 a prazo
        sleep(1);

        $sessao = (new CaixaSessao())->abrir(self::EMP, self::USU, self::CX, 100.0);
        $this->assertTrue($sessao->status);
        $this->vender($idProduto, 1, null, 300.0);                              // R$ 300 em dinheiro
        $receb = (new CrediarioService())->receber(self::EMP, self::PROD, 120.0, 1, self::USU, (int) $sessao->sessao->id);
        $this->assertTrue($receb['status'], $receb['message'] ?? '');
        $this->assertNotSame('', $codigoPrazo);

        $r = (new CaixaSessao())->fecharPorUsuario(self::EMP, self::USU, 515.0);
        $this->assertTrue($r->status);
        $this->assertSame(520.0, $r->resumo['dinheiro_esperado'], '100 abertura + 300 venda + 120 recebimento');
        $this->assertSame(-5.0, $r->diferenca);
        $this->assertSame(120.0, $r->resumo['totais']['recebimentos_crediario']);
        $this->assertSame(0.0, $r->resumo['a_prazo']['total'], 'venda a prazo de antes da abertura não entra');

        $gravada = (new CaixaSessao())->daEmpresa(self::EMP, $r->id_sessao);
        $this->assertSame(-5.0, (float) $gravada->diferenca);
        $this->assertSame(520.0, (float) $gravada->valor_esperado);
        $this->assertEquals(420.0, json_decode($gravada->resumo_fechamento, true)['totais']['entradas']);
    }
}
