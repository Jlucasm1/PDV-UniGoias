<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CrediarioTitulo;
use App\Models\DocumentoFiscal;
use App\Models\Empresa;
use App\Models\MeioPagamento;
use App\Models\Produto;
use App\Models\Schema\FrenteCaixaSchema;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Crediario\CrediarioService;
use App\Services\Fiscal\CalculadoraRtcClient;
use App\Services\Fiscal\TributacaoRtcService;
use App\Services\Pdv\FinalizarVendaService;
use App\Services\Pdv\VendaInvalidaException;
use PDO;
use PHPUnit\Framework\TestCase;
use System\Database\Native;

/**
 * Crediário do produtor e tributação CBS/IBS com MySQL real (empresas 9401/9402, removidas ao final).
 * Os testes de tributação chamam a calculadora oficial da Receita quando CALCULADORA_RTC_URL está definida.
 */
class CrediarioFiscalFeatureTest extends TestCase
{
    private const EMP     = 9401;
    private const EMP_B   = 9402;
    private const USU     = 9411;
    private const CLI     = 9421;
    private const CLI_SEM = 9422;
    private const CLI_B   = 9423;

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        self::$pdo = Native::connect();
        FrenteCaixaSchema::reiniciar();
        new Produto(); // aplica o schema guard antes dos INSERTs
        self::limpar();

        self::$pdo->exec("INSERT INTO empresas (id, nome, email, id_segmento, uf, codigo_municipio, regime_tributario) VALUES
            (" . self::EMP . ", 'Agro Prazo', 'prazo@teste.local', 8, 'GO', 5208707, 3),
            (" . self::EMP_B . ", 'Outra', 'outra94@teste.local', 8, NULL, NULL, 3)");
        self::$pdo->exec("INSERT INTO usuarios (id, id_empresa, nome, email, password, id_perfil, status)
            VALUES (" . self::USU . ", " . self::EMP . ", 'Caixa', 'caixa9411@teste.local', 'x', 4, 1)");
        self::$pdo->exec("INSERT INTO clientes (id, id_empresa, id_cliente_tipo, nome, email, cpf, limite_credito) VALUES
            (" . self::CLI . ", " . self::EMP . ", 1, 'Produtor Zé', 'ze@teste.local', '111', 1000.00),
            (" . self::CLI_SEM . ", " . self::EMP . ", 1, 'Sem limite', 'sem@teste.local', '222', 0),
            (" . self::CLI_B . ", " . self::EMP_B . ", 1, 'De outra empresa', 'b@teste.local', '333', 5000)");
    }

    public static function tearDownAfterClass(): void
    {
        self::limpar();
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST    = [];
        \System\Session\Session::set('idEmpresa', self::EMP);
        foreach (['RTC_ALIQUOTA_CBS', 'RTC_ALIQUOTA_IBS_UF', 'RTC_ALIQUOTA_IBS_MUN'] as $k) {
            unset($_ENV[$k]);
            putenv($k);
        }
    }

    private static function limpar(): void
    {
        $ids = self::EMP . ',' . self::EMP_B;
        self::$pdo->exec("DELETE FROM crediario_recebimentos WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM crediario_titulos WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM documentos_fiscais WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM separacoes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM vendas WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM produtos WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM clientes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM usuarios WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM empresas WHERE id IN ($ids)");
    }

    private function produto(array $dados = []): int
    {
        return (int) (new Produto())->save(array_merge([
            'id_empresa' => self::EMP, 'nome' => 'Ração 40kg', 'preco' => 150, 'preco_minimo' => 0,
            'ativar_quantidade' => 1, 'quantidade' => 100, 'mostrar_em_vendas' => 1, 'unidade' => 'SC',
            'permite_fracionado' => 0, 'ncm' => '23099010', 'cclasstrib' => '200038', 'aliquota_icms' => 0,
        ], $dados));
    }

    private function vendaAPrazo(int $idProduto, string $qtd, ?int $cliente, array $plano = []): array
    {
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($idProduto, $qtd);
        return (new FinalizarVendaService($carrinho))->finalizar([
            'id_empresa' => self::EMP, 'id_usuario' => self::USU,
            'id_meio_pagamento' => (new MeioPagamento())->idCrediario(),
            'id_cliente' => $cliente,
            'crediario' => $plano + ['parcelas' => 1, 'primeiro_vencimento' => date('Y-m-d', strtotime('+30 days')), 'intervalo_dias' => 30],
        ]);
    }

    private function estoque(int $id): float
    {
        return (float) self::$pdo->query("SELECT quantidade FROM produtos WHERE id = {$id}")->fetchColumn();
    }

    private function calculadora(): string
    {
        $url = (string) envConfig('CALCULADORA_RTC_URL', '');
        if ($url === '') {
            $this->markTestSkipped('CALCULADORA_RTC_URL não definida: teste da calculadora oficial ignorado.');
        }
        return $url;
    }

    public function testMeioCrediarioETabelasSaoCriados(): void
    {
        $this->assertGreaterThan(0, (new MeioPagamento())->idCrediario());
        foreach (['crediario_titulos', 'crediario_recebimentos', 'documentos_fiscais'] as $t) {
            $this->assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$t}'")->fetchColumn());
        }
    }

    public function testVendaAPrazoExigeClienteComLimite(): void
    {
        $id = $this->produto();

        $semCliente = $this->vendaAPrazo($id, '1', null);
        $this->assertFalse($semCliente['status']);
        $this->assertStringContainsString('cliente', $semCliente['message']);

        $semLimite = $this->vendaAPrazo($id, '1', self::CLI_SEM);
        $this->assertFalse($semLimite['status']);
        $this->assertStringContainsString('limite', $semLimite['message']);

        $outraEmpresa = $this->vendaAPrazo($id, '1', self::CLI_B);
        $this->assertFalse($outraEmpresa['status']);

        $this->assertSame(100.0, $this->estoque($id), 'nenhuma venda recusada pode baixar estoque');
    }

    public function testVendaParceladaGeraTitulosEEstouroDeLimiteDesfazTudo(): void
    {
        $id = $this->produto();
        $venc = date('Y-m-d', strtotime('+15 days'));

        $r = $this->vendaAPrazo($id, '2', self::CLI, ['parcelas' => 3, 'primeiro_vencimento' => $venc, 'intervalo_dias' => 30]);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        $this->assertCount(3, $r['parcelas']);
        $this->assertSame([100.0, 100.0, 100.0], array_column($r['parcelas'], 'valor'));

        $titulos = (new CrediarioTitulo())->daVenda(self::EMP, $r['codigo_venda']);
        $this->assertCount(3, $titulos);
        $this->assertSame($venc, $titulos[0]->vencimento);
        $this->assertSame(300.0, (new CrediarioTitulo())->saldoDevedor(self::EMP, self::CLI));

        // Limite 1000, devendo 300: 5 sacos (750) estouram.
        $estoqueAntes = $this->estoque($id);
        $estouro = $this->vendaAPrazo($id, '5', self::CLI);
        $this->assertFalse($estouro['status']);
        $this->assertStringContainsString('Disponível: R$ 700,00', $estouro['message']);
        $this->assertSame($estoqueAntes, $this->estoque($id));
        $this->assertSame(300.0, (new CrediarioTitulo())->saldoDevedor(self::EMP, self::CLI));

        $s = (new CrediarioService())->situacao(self::EMP, self::CLI);
        $this->assertSame(700.0, $s['disponivel']);
        $this->assertFalse($s['bloqueado']);
    }

    public function testPlanoInvalidoERecusado(): void
    {
        $id = $this->produto();
        $r = $this->vendaAPrazo($id, '1', self::CLI, ['primeiro_vencimento' => date('Y-m-d')]);
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('posterior a hoje', $r['message']);

        $r = $this->vendaAPrazo($id, '1', self::CLI, ['parcelas' => 99]);
        $this->assertFalse($r['status']);
    }

    /** @depends testVendaParceladaGeraTitulosEEstouroDeLimiteDesfazTudo */
    public function testParcelaVencidaBloqueiaERecebimentoComEncargosLibera(): void
    {
        // Faz a 1ª parcela (100,00) vencer há 30 dias.
        self::$pdo->exec("UPDATE crediario_titulos SET vencimento = DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                          WHERE id_empresa = " . self::EMP . " AND id_cliente = " . self::CLI . " AND numero_parcela = 1");

        $s = (new CrediarioService())->situacao(self::EMP, self::CLI);
        $this->assertTrue($s['bloqueado']);
        $this->assertStringContainsString('vencida', $s['motivo']);
        $bloqueada = $this->vendaAPrazo($this->produto(), '1', self::CLI);
        $this->assertFalse($bloqueada['status']);

        $servico = new CrediarioService();
        $this->assertFalse($servico->receber(self::EMP, self::CLI, 10, (new MeioPagamento())->idCrediario(), self::USU, null)['status'],
            'não se recebe crediário com o próprio meio crediário');
        $this->assertFalse($servico->receber(self::EMP, self::CLI, 9999, 1, self::USU, null)['status'], 'valor acima do devido');

        // Devido na parcela vencida: 100 + multa 2,00 + juros 1,00 (1% a.m., 30 dias).
        $r = $servico->receber(self::EMP, self::CLI, 103.00, 5, self::USU, null);
        $this->assertTrue($r['status'], $r['message'] ?? '');

        $rec = self::$pdo->query("SELECT SUM(valor_principal) p, SUM(valor_multa) m, SUM(valor_juros) j, SUM(valor_total) t
                                  FROM crediario_recebimentos WHERE codigo_recebimento = '{$r['codigo']}'")->fetch(PDO::FETCH_OBJ);
        $this->assertSame(['100.00', '2.00', '1.00', '103.00'], [$rec->p, $rec->m, $rec->j, $rec->t]);

        $primeira = self::$pdo->query("SELECT * FROM crediario_titulos WHERE id_empresa = " . self::EMP . " AND id_cliente = " . self::CLI . " AND numero_parcela = 1")->fetch(PDO::FETCH_OBJ);
        $this->assertSame(CrediarioTitulo::PAGO, $primeira->status);
        $this->assertSame('0.00', $primeira->encargos_pendentes);

        $this->assertFalse((new CrediarioService())->situacao(self::EMP, self::CLI)['bloqueado']);
        $this->assertSame(200.0, (new CrediarioTitulo())->saldoDevedor(self::EMP, self::CLI));
    }

    public function testCancelamentoAbateParcelasMasNaoDepoisDeRecebimento(): void
    {
        $id = $this->produto(['nome' => 'Adubo']);
        $r = $this->vendaAPrazo($id, '2', self::CLI, ['parcelas' => 2]);
        $this->assertTrue($r['status'], $r['message'] ?? '');

        $servico = new CrediarioService();
        $model = new CrediarioTitulo();
        $model->beginTransaction();
        $servico->abaterCancelamento(self::EMP, $r['codigo_venda'], 150.0);
        $model->commit();

        $titulos = $model->daVenda(self::EMP, $r['codigo_venda']);
        $this->assertSame(['150.00', '0.00'], array_column(array_map(fn($t) => (array) $t, $titulos), 'valor'));
        $this->assertSame([CrediarioTitulo::ABERTO, CrediarioTitulo::CANCELADO], array_column(array_map(fn($t) => (array) $t, $titulos), 'status'));

        // Com recebimento, o cancelamento é recusado.
        self::$pdo->exec("INSERT INTO crediario_recebimentos (id_empresa, id_cliente, id_titulo, codigo_recebimento, valor_principal, valor_total, id_meio_pagamento, id_usuario)
                          VALUES (" . self::EMP . ", " . self::CLI . ", {$titulos[0]->id}, 'RECTESTE', 10, 10, 1, " . self::USU . ")");
        $this->expectException(VendaInvalidaException::class);
        $servico->abaterCancelamento(self::EMP, $r['codigo_venda'], 10.0);
    }

    public function testTributacaoFicaPendenteSemCalculadoraEAVendaContinua(): void
    {
        $id = $this->produto(['nome' => 'Sal mineral']);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($id, '1');
        $venda = (new FinalizarVendaService($carrinho))->finalizar(['id_empresa' => self::EMP, 'id_usuario' => self::USU, 'id_meio_pagamento' => 5]);
        $this->assertTrue($venda['status']);

        $offline = new TributacaoRtcService(new CalculadoraRtcClient('http://127.0.0.1:9/api/calculadora', 2));
        $r = $offline->calcularVenda(self::EMP, $venda['codigo_venda']);
        $this->assertSame(TributacaoRtcService::PENDENTE, $r['status']);

        $doc = (new DocumentoFiscal())->daVenda(self::EMP, $venda['codigo_venda']);
        $this->assertSame('pendente', $doc->status_tributacao);
        $this->assertSame('nao_transmitido', $doc->status_transmissao);
        $this->assertSame(1, (int) $doc->tentativas);
    }

    public function testCalculadoraOficialCalculaCbsIbsComReducaoAgro(): void
    {
        $url = $this->calculadora();
        $racao = $this->produto(['nome' => 'Ração bovina', 'preco' => 150]);
        $arame = $this->produto(['nome' => 'Arame farpado', 'preco' => 420, 'unidade' => 'RL', 'ncm' => '73130000', 'cclasstrib' => '000001', 'aliquota_icms' => 12]);

        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($racao, '2');
        $carrinho->colocarProdutosNaMesa($arame, '1');
        $carrinho->aplicarDesconto(10.0);
        $venda = (new FinalizarVendaService($carrinho))->finalizar(['id_empresa' => self::EMP, 'id_usuario' => self::USU, 'id_meio_pagamento' => 5]);
        $this->assertTrue($venda['status'], $venda['message'] ?? '');

        $servico = new TributacaoRtcService(new CalculadoraRtcClient($url));
        $r = $servico->calcularVenda(self::EMP, $venda['codigo_venda']);

        $this->assertSame(TributacaoRtcService::CALCULADO, $r['status'], (string) $r['mensagem']);
        $this->assertCount(2, $r['itens']);
        $this->assertSame(60.0, $r['itens'][0]['reducao'], 'insumo agropecuário do Anexo IX tem redução de 60%');
        $this->assertSame(0.0, $r['itens'][1]['reducao']);
        $this->assertGreaterThan(0, $r['totais']['v_cbs']);

        $doc = (new DocumentoFiscal())->daVenda(self::EMP, $venda['codigo_venda']);
        $this->assertSame('calculado', $doc->status_tributacao);
        $this->assertNotEmpty($doc->versao_calculadora);
        $this->assertStringContainsString('IBSCBS', (string) $doc->grupo_ibscbs_xml);

        $itens = self::$pdo->query("SELECT cclasstrib, v_cbs FROM vendas WHERE codigo_venda = '{$venda['codigo_venda']}' ORDER BY id")->fetchAll(PDO::FETCH_OBJ);
        $this->assertSame('200038', $itens[0]->cclasstrib);
        $this->assertNotNull($itens[0]->v_cbs);
    }

    public function testEmpresaSemCadastroFicaPendenteEReprocessaDepois(): void
    {
        $url = $this->calculadora();
        \System\Session\Session::set('idEmpresa', self::EMP_B);
        $id = $this->produto(['id_empresa' => self::EMP_B, 'nome' => 'Semente']);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($id, '1');
        $venda = (new FinalizarVendaService($carrinho))->finalizar(['id_empresa' => self::EMP_B, 'id_usuario' => self::USU, 'id_meio_pagamento' => 5]);
        $this->assertTrue($venda['status'], $venda['message'] ?? '');

        $servico = new TributacaoRtcService(new CalculadoraRtcClient($url));
        $this->assertSame(TributacaoRtcService::PENDENTE, $servico->calcularVenda(self::EMP_B, $venda['codigo_venda'])['status']);

        (new Empresa())->salvarDadosFiscais(self::EMP_B, null, 'GO', 5208707, Empresa::REGIME_NORMAL);
        $r = $servico->reprocessarPendentes(self::EMP_B);
        $this->assertSame(['processadas' => 1, 'calculadas' => 1, 'pendentes' => 0], $r);
        $this->assertSame('calculado', (new DocumentoFiscal())->daVenda(self::EMP_B, $venda['codigo_venda'])->status_tributacao);
    }

    public function testEm2027SemAliquotasFicaPendenteEComAliquotasEhSimulado(): void
    {
        $url = $this->calculadora();
        $empresa = (new Empresa())->find(self::EMP);
        $itens = [(object) ['id' => 1, 'id_produto' => 1, 'produto_nome' => 'Ração', 'ncm' => '23099010', 'cclasstrib' => '200038',
            'quantidade' => 1, 'unidade' => 'SC', 'valor' => 150, 'desconto' => 0, 'aliquota_icms' => 0]];
        $servico = new TributacaoRtcService(new CalculadoraRtcClient($url));
        $fato = new \DateTimeImmutable('2027-01-15 10:00:00');

        $sem = $servico->calcular($empresa, $itens, $fato, 'teste2027');
        $this->assertSame(TributacaoRtcService::PENDENTE, $sem['status']);
        $this->assertStringContainsString('RTC_ALIQUOTA_CBS', $sem['mensagem']);

        $_ENV['RTC_ALIQUOTA_CBS'] = '8.8';
        $_ENV['RTC_ALIQUOTA_IBS_UF'] = '0.1';
        $_ENV['RTC_ALIQUOTA_IBS_MUN'] = '0';
        $com = $servico->calcular($empresa, $itens, $fato, 'teste2027');
        $this->assertSame(TributacaoRtcService::CALCULO_SIMULADO, $com['status'], (string) $com['mensagem']);
        $this->assertEqualsWithDelta(150 * 0.088 * 0.4, $com['totais']['v_cbs'], 0.011, 'CBS 8,8% com redução de 60%');
    }
}
