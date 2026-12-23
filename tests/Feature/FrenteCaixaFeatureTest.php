<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Produto;
use App\Models\Venda;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Pdv\FinalizarVendaService;
use PDO;
use PHPUnit\Framework\TestCase;
use System\Database\Native;

/**
 * Integração da frente de caixa agro com o MySQL (empresas de teste 9301/9302, removidas ao final).
 * Cobre: migração automática, venda fracionada, atacado, desconto x preço mínimo,
 * baixa de estoque atômica, isolamento entre empresas e estorno no cancelamento.
 */
class FrenteCaixaFeatureTest extends TestCase
{
    private const EMP   = 9301;
    private const EMP_B = 9302;
    private const USU   = 9311;
    private const CLI_B = 9321;
    private const CLI   = 9322;

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        self::$pdo = Native::connect();
        self::limpar();

        self::$pdo->exec("INSERT INTO empresas (id, nome, email, id_segmento) VALUES
            (" . self::EMP . ", 'Agro Teste', 'agro@teste.local', 8), (" . self::EMP_B . ", 'Outra', 'outra@teste.local', 8)");
        self::$pdo->exec("INSERT INTO usuarios (id, id_empresa, nome, email, password, id_perfil, status)
            VALUES (" . self::USU . ", " . self::EMP . ", 'Caixa', 'caixa9311@teste.local', 'x', 4, 1)");
        self::$pdo->exec("INSERT INTO clientes (id, id_empresa, id_cliente_tipo, nome, email, cpf) VALUES
            (" . self::CLI . ", " . self::EMP . ", 1, 'Produtor João', 'p@teste.local', '123.456.789-00'),
            (" . self::CLI_B . ", " . self::EMP_B . ", 1, 'Cliente de outra empresa', 'o@teste.local', NULL)");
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
    }

    private static function limpar(): void
    {
        $ids = self::EMP . ',' . self::EMP_B;
        self::$pdo->exec("DELETE FROM separacoes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM vendas WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM produtos WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM clientes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM usuarios WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM empresas WHERE id IN ($ids)");
    }

    private function criarProduto(array $dados, int $empresa = self::EMP): int
    {
        return (int) (new Produto())->save(array_merge([
            'id_empresa' => $empresa, 'nome' => 'Produto', 'preco' => 10, 'preco_minimo' => 0,
            'ativar_quantidade' => 1, 'quantidade' => 100, 'mostrar_em_vendas' => 1,
            'unidade' => 'UN', 'permite_fracionado' => 0,
        ], $dados));
    }

    private function estoque(int $idProduto): float
    {
        return (float) self::$pdo->query("SELECT quantidade FROM produtos WHERE id = {$idProduto}")->fetchColumn();
    }

    private function finalizar(VendasEmSessaoRepository $carrinho, array $extra = []): array
    {
        return (new FinalizarVendaService($carrinho))->finalizar(array_merge([
            'id_empresa' => self::EMP, 'id_usuario' => self::USU, 'id_meio_pagamento' => 1,
        ], $extra));
    }

    public function testMigracaoAutomaticaCriaColunasEQuantidadeDecimal(): void
    {
        new Produto();
        new Venda();

        $colunas = fn(string $t) => array_column(self::$pdo->query("SHOW COLUMNS FROM {$t}")->fetchAll(PDO::FETCH_ASSOC), 'Type', 'Field');
        $produtos = $colunas('produtos');
        $vendas   = $colunas('vendas');

        foreach (['unidade', 'permite_fracionado', 'preco_atacado', 'qtd_minima_atacado'] as $c) {
            $this->assertArrayHasKey($c, $produtos);
        }
        foreach (['id_cliente', 'id_caixa_sessao', 'unidade', 'tipo_preco', 'desconto', 'id_usuario_cancelamento'] as $c) {
            $this->assertArrayHasKey($c, $vendas);
        }
        $this->assertStringStartsWith('decimal(12,3)', $produtos['quantidade']);
        $this->assertStringStartsWith('decimal(12,3)', $vendas['quantidade']);
    }

    public function testVendaFracionadaEmKgComTrocoCalculadoNoServidor(): void
    {
        $id = $this->criarProduto(['nome' => 'Milho a granel', 'preco' => 4.99, 'unidade' => 'KG', 'permite_fracionado' => 1, 'quantidade' => 10.5]);
        $carrinho = new VendasEmSessaoRepository();

        $this->assertTrue(json_decode($carrinho->colocarProdutosNaMesa($id, '2,345'), true)['status']);
        $r = $this->finalizar($carrinho, ['valor_recebido' => 20.0, 'id_cliente' => self::CLI]);

        $this->assertTrue($r['status'], $r['message'] ?? '');
        $this->assertSame(11.7, $r['total']);
        $this->assertSame(8.3, $r['troco']);
        $this->assertEqualsWithDelta(8.155, $this->estoque($id), 0.0001);

        $venda = self::$pdo->query("SELECT * FROM vendas WHERE codigo_venda = '{$r['codigo_venda']}'")->fetch(PDO::FETCH_OBJ);
        $this->assertSame('2.345', $venda->quantidade);
        $this->assertSame('KG', $venda->unidade);
        $this->assertSame(self::CLI, (int) $venda->id_cliente);
        $this->assertSame('8.30', $venda->troco);
        $this->assertFalse($carrinho->possuiItensNaVenda(), 'carrinho deve ser limpo após a venda');
    }

    public function testProdutoNaoFracionadoRecusaQuantidadeQuebrada(): void
    {
        $id = $this->criarProduto(['nome' => 'Ração 40kg', 'unidade' => 'SC']);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($id);

        $r = $carrinho->alterarAquantidadeDeUmProdutoNaMesa($id, '2,5');
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('inteira', $r['message']);
    }

    public function testPrecoDeAtacadoPorQuantidadeEBiparSomaQuantidade(): void
    {
        $id = $this->criarProduto(['nome' => 'Ração 40kg', 'unidade' => 'SC', 'preco' => 150, 'preco_atacado' => 138, 'qtd_minima_atacado' => 10]);
        $carrinho = new VendasEmSessaoRepository();

        $carrinho->colocarProdutosNaMesa($id, 9);
        $this->assertSame('varejo', $carrinho->itens()[0]['tipo_preco']);

        // Bipar o mesmo produto de novo soma 1 e passa para o atacado.
        $item = json_decode($carrinho->colocarProdutosNaMesa($id), true)['item'];
        $this->assertSame(10, (int) $item['quantidade']);
        $this->assertSame('atacado', $item['tipo_preco']);
        $this->assertSame(1380, (int) round($carrinho->totais()['total']));

        $r = $this->finalizar($carrinho);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        $this->assertSame('atacado', self::$pdo->query("SELECT tipo_preco FROM vendas WHERE codigo_venda = '{$r['codigo_venda']}'")->fetchColumn());
    }

    public function testDescontoLimitadoPeloPrecoMinimoERateadoNaGravacao(): void
    {
        $id = $this->criarProduto(['nome' => 'Sal mineral', 'preco' => 150, 'preco_minimo' => 130]);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($id, 2);

        $this->assertFalse($carrinho->aplicarDesconto(40.01)['status']);
        $this->assertTrue($carrinho->aplicarDesconto(40.00)['status']);
        $this->assertSame(260.0, $carrinho->totais()['total']);

        $r = $this->finalizar($carrinho);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        $venda = self::$pdo->query("SELECT valor, desconto FROM vendas WHERE codigo_venda = '{$r['codigo_venda']}'")->fetch(PDO::FETCH_OBJ);
        $this->assertSame('260.00', $venda->valor);
        $this->assertSame('40.00', $venda->desconto);
    }

    public function testEstoqueConsumidoPorOutroCaixaDesfazAVendaInteira(): void
    {
        $a = $this->criarProduto(['nome' => 'Vermífugo', 'quantidade' => 5]);
        $b = $this->criarProduto(['nome' => 'Arame', 'quantidade' => 3]);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($a, 2);
        $carrinho->colocarProdutosNaMesa($b, 3);

        // Outro caixa vendeu o arame antes do fechamento.
        self::$pdo->exec("UPDATE produtos SET quantidade = 1 WHERE id = {$b}");

        $r = $this->finalizar($carrinho);
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('Estoque insuficiente', $r['message']);
        $this->assertSame(5.0, $this->estoque($a), 'nada pode ser baixado se a venda falhar');
        $this->assertSame(0, (int) self::$pdo->query("SELECT COUNT(*) FROM vendas WHERE id_produto IN ({$a}, {$b})")->fetchColumn());
        $this->assertTrue($carrinho->possuiItensNaVenda(), 'carrinho é mantido para o operador corrigir');
    }

    public function testNaoVendeAcimaDoEstoque(): void
    {
        $id = $this->criarProduto(['nome' => 'Adubo', 'quantidade' => 3]);
        $carrinho = new VendasEmSessaoRepository();

        $this->assertTrue(json_decode($carrinho->colocarProdutosNaMesa($id, 3), true)['status']);
        $r = json_decode($carrinho->colocarProdutosNaMesa($id, 1), true);
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('disponível 3', $r['message']);
    }

    public function testIsolamentoEntreEmpresas(): void
    {
        $deOutraEmpresa = $this->criarProduto(['nome' => 'Produto alheio'], self::EMP_B);
        $carrinho = new VendasEmSessaoRepository();

        $this->assertFalse(json_decode($carrinho->colocarProdutosNaMesa($deOutraEmpresa), true)['status']);
        $this->assertNull((new Produto())->porCodigoExatoNoPdv(self::EMP, (string) $deOutraEmpresa));

        $meu = $this->criarProduto(['nome' => 'Meu']);
        $carrinho->colocarProdutosNaMesa($meu);
        $r = $this->finalizar($carrinho, ['id_cliente' => self::CLI_B]);
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('Cliente', $r['message']);
    }

    public function testBuscaPorCodigoInterno(): void
    {
        $id = $this->criarProduto(['nome' => 'Semente', 'codigo' => '7890000000017', 'codigo_interno' => 'SEM-01']);

        $this->assertSame($id, (int) (new Produto())->porCodigoExatoNoPdv(self::EMP, 'SEM-01')->id);
        $this->assertSame($id, (int) (new Produto())->porCodigoExatoNoPdv(self::EMP, '7890000000017')->id);
        $this->assertNull((new Produto())->porCodigoExatoNoPdv(self::EMP, '789000'));
    }

    public function testCancelamentoEstornaEstoque(): void
    {
        $id = $this->criarProduto(['nome' => 'Farelo', 'unidade' => 'KG', 'permite_fracionado' => 1, 'quantidade' => 50]);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($id, '12,5');
        $r = $this->finalizar($carrinho);
        $this->assertSame(37.5, $this->estoque($id));

        $idVenda = (int) self::$pdo->query("SELECT id FROM vendas WHERE codigo_venda = '{$r['codigo_venda']}'")->fetchColumn();
        $venda = new Venda();
        $this->assertNull($venda->itemAtivoDaEmpresa(self::EMP_B, $idVenda), 'outra empresa não enxerga a venda');

        $item = $venda->itemAtivoDaEmpresa(self::EMP, $idVenda);
        $venda->update(['deleted_at' => date('Y-m-d H:i:s')], $idVenda);
        (new Produto())->estornarEstoque(self::EMP, (int) $item->id_produto, (float) $item->quantidade);

        $this->assertSame(50.0, $this->estoque($id));
    }
}
