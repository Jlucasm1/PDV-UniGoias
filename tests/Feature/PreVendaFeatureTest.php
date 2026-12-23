<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PreVenda;
use App\Models\Produto;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Pdv\FinalizarVendaService;
use App\Services\PreVenda\PreVendaService;
use PDO;
use PHPUnit\Framework\TestCase;
use System\Database\Native;
use System\Session\Session;

/**
 * Venda balcão (pré-venda) com o MySQL (empresas de teste 9851/9852, removidas ao final).
 * Cobre: numeração por empresa, reserva de estoque, importação no caixa (um caixa por vez),
 * faturamento na mesma transação da venda, desfazer, validade, cancelamento e isolamento.
 */
class PreVendaFeatureTest extends TestCase
{
    private const EMP      = 9851;
    private const EMP_B    = 9852;
    private const VEND     = 9861;
    private const VEND_2   = 9862;
    private const GERENTE  = 9863;
    private const CLI      = 9871;
    private const CAIXA_1  = 98501;
    private const CAIXA_2  = 98502;

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        self::$pdo = Native::connect();
        new PreVenda(); // garante as tabelas
        self::limpar();

        self::$pdo->exec("INSERT INTO empresas (id, nome, email, id_segmento) VALUES
            (" . self::EMP . ", 'Agro Balcão', 'balcao@teste.local', 8), (" . self::EMP_B . ", 'Outra', 'outra9852@teste.local', 8)");
        self::$pdo->exec("INSERT INTO usuarios (id, id_empresa, nome, email, password, id_perfil, status) VALUES
            (" . self::VEND . ", " . self::EMP . ", 'Balconista Ana', 'ana9861@teste.local', 'x', 4, 1),
            (" . self::VEND_2 . ", " . self::EMP . ", 'Balconista Beto', 'beto9862@teste.local', 'x', 4, 1),
            (" . self::GERENTE . ", " . self::EMP . ", 'Gerente', 'ger9863@teste.local', 'x', 5, 1)");
        self::$pdo->exec("INSERT INTO clientes (id, id_empresa, id_cliente_tipo, nome, email, cpf) VALUES
            (" . self::CLI . ", " . self::EMP . ", 1, 'Produtor Zé', 'ze9871@teste.local', '111.222.333-44')");
    }

    public static function tearDownAfterClass(): void
    {
        self::limpar();
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST    = [];
        Session::set('idEmpresa', self::EMP);
        self::$pdo->exec('DELETE FROM pre_vendas WHERE id_empresa IN (' . self::EMP . ',' . self::EMP_B . ')');
    }

    private static function limpar(): void
    {
        $ids = self::EMP . ',' . self::EMP_B;
        self::$pdo->exec("DELETE FROM pre_vendas WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM separacoes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM vendas WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM produtos WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM clientes WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM usuarios WHERE id_empresa IN ($ids)");
        self::$pdo->exec("DELETE FROM empresas WHERE id IN ($ids)");
    }

    private function produto(array $dados = [], int $empresa = self::EMP): int
    {
        return (int) (new Produto())->save(array_merge([
            'id_empresa' => $empresa, 'nome' => 'Ração 25kg', 'preco' => 100, 'preco_minimo' => 80,
            'ativar_quantidade' => 1, 'quantidade' => 10, 'mostrar_em_vendas' => 1,
            'unidade' => 'SC', 'permite_fracionado' => 0,
        ], $dados));
    }

    private function balcao(): VendasEmSessaoRepository
    {
        return new VendasEmSessaoRepository(null, VendasEmSessaoRepository::CHAVE_BALCAO);
    }

    private function caixa(): VendasEmSessaoRepository
    {
        return new VendasEmSessaoRepository(null, VendasEmSessaoRepository::CHAVE_CAIXA);
    }

    /** Pré-venda com $qtd do produto, gravada pelo vendedor informado. */
    private function preVenda(int $idProduto, float $qtd, int $vendedor = self::VEND, float $desconto = 0, int $horas = 24): array
    {
        $carrinho = $this->balcao();
        $this->assertTrue(json_decode($carrinho->colocarProdutosNaMesa($idProduto, $qtd), true)['status']);
        if ($desconto > 0) {
            $this->assertTrue($carrinho->aplicarDesconto($desconto)['status']);
        }
        $r = (new PreVendaService())->criar(self::EMP, $vendedor, $carrinho, self::CLI, 'Retira na expedição', $horas);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        return $r;
    }

    private function estoque(int $idProduto): float
    {
        return (float) self::$pdo->query("SELECT quantidade FROM produtos WHERE id = {$idProduto}")->fetchColumn();
    }

    private function preVendaNoBanco(int $idPreVenda): object
    {
        return self::$pdo->query("SELECT * FROM pre_vendas WHERE id = {$idPreVenda}")->fetch(PDO::FETCH_OBJ);
    }

    private function finalizarNoCaixa(VendasEmSessaoRepository $carrinho, int $caixaSessao, int $vendedor): array
    {
        return (new FinalizarVendaService($carrinho))->finalizar([
            'id_empresa' => self::EMP, 'id_usuario' => $vendedor, 'id_operador' => self::GERENTE,
            'id_meio_pagamento' => 1, 'id_cliente' => self::CLI, 'id_caixa_sessao' => $caixaSessao,
            'id_pre_venda' => $carrinho->preVendaImportada(),
        ]);
    }

    public function testTabelasCriadasAutomaticamente(): void
    {
        $tabelas = self::$pdo->query("SHOW TABLES LIKE 'pre_venda%'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('pre_vendas', $tabelas);
        $this->assertContains('pre_vendas_itens', $tabelas);
    }

    public function testCriaComNumeroSequencialPorEmpresaEReservaOEstoque(): void
    {
        $id = $this->produto();

        $primeira = $this->preVenda($id, 3, self::VEND, 20);
        $segunda  = $this->preVenda($id, 2);

        $this->assertSame(1, $primeira['numero']);
        $this->assertSame(2, $segunda['numero']);
        $this->assertSame([], $this->balcao()->itens(), 'o carrinho do balcão é limpo ao gravar');

        $p = $this->preVendaNoBanco($primeira['id']);
        $this->assertSame('aberta', $p->status);
        $this->assertEqualsWithDelta(300.0, (float) $p->subtotal, 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $p->desconto, 0.001);
        $this->assertEqualsWithDelta(280.0, (float) $p->total, 0.001);
        $this->assertSame(self::CLI, (int) $p->id_cliente);

        // Estoque físico não muda; o reservado sai do disponível para o caixa e para o balcão.
        $this->assertEqualsWithDelta(10.0, $this->estoque($id), 0.001);
        $this->assertEqualsWithDelta(5.0, (new PreVenda())->quantidadeReservada(self::EMP, $id), 0.001);

        $caixa = $this->caixa();
        $this->assertTrue(json_decode($caixa->colocarProdutosNaMesa($id, 5), true)['status']);
        $resposta = json_decode($caixa->colocarProdutosNaMesa($id, 1), true);
        $this->assertFalse($resposta['status']);
        $this->assertStringContainsString('reservado em pré-venda', $resposta['message']);

        $balcao = $this->balcao();
        $this->assertFalse(json_decode($balcao->colocarProdutosNaMesa($id, 6), true)['status']);
    }

    public function testNaoGravaAlemDoDisponivel(): void
    {
        $id = $this->produto(['quantidade' => 4]);
        $this->preVenda($id, 3);

        // Carrinho montado antes da outra pré-venda reservar: a gravação reconfere o saldo.
        $_SESSION = [];
        Session::set('idEmpresa', self::EMP);
        Session::set('pre_venda', [$id => VendasEmSessaoRepository::montarItem((new Produto())->daEmpresa(self::EMP, $id), 2)]);
        $r = (new PreVendaService())->criar(self::EMP, self::VEND, $this->balcao());

        $this->assertFalse($r['status']);
        $this->assertStringContainsString('Estoque insuficiente', $r['message']);
        $this->assertSame(1, (int) self::$pdo->query('SELECT COUNT(*) FROM pre_vendas WHERE id_empresa = ' . self::EMP)->fetchColumn());
    }

    public function testCaixaImportaFaturaEVendaFicaComOVendedor(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 4, self::VEND_2, 10);

        $caixa = $this->caixa();
        $r = (new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $caixa);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        $this->assertSame([], $r['avisos']);
        $this->assertSame(self::VEND_2, $r['pre_venda']['id_vendedor']);
        $this->assertSame('no_caixa', $this->preVendaNoBanco($pv['id'])->status);
        $this->assertSame($pv['id'], $caixa->preVendaImportada());
        $this->assertEqualsWithDelta(390.0, $caixa->totais()['total'], 0.001);

        // A reserva da própria pré-venda não bloqueia o caixa que a importou.
        $this->assertEqualsWithDelta(10.0, $caixa->saldoDisponivel((new Produto())->daEmpresa(self::EMP, $id)), 0.001);

        $venda = $this->finalizarNoCaixa($caixa, self::CAIXA_1, self::VEND_2);
        $this->assertTrue($venda['status'], $venda['message'] ?? '');
        $this->assertSame($pv['numero'], $venda['pre_venda']);
        $this->assertEqualsWithDelta(390.0, $venda['total'], 0.001);

        $p = $this->preVendaNoBanco($pv['id']);
        $this->assertSame('faturada', $p->status);
        $this->assertSame($venda['codigo_venda'], $p->codigo_venda);
        $this->assertSame(self::GERENTE, (int) $p->id_usuario_faturamento);
        $this->assertNotNull($p->faturada_em);

        $this->assertEqualsWithDelta(6.0, $this->estoque($id), 0.001);
        $this->assertEqualsWithDelta(0.0, (new PreVenda())->quantidadeReservada(self::EMP, $id), 0.001);
        $this->assertNull($caixa->preVendaImportada(), 'o vínculo sai do carrinho junto com a venda');

        $usuarioVenda = (int) self::$pdo->query("SELECT id_usuario FROM vendas WHERE codigo_venda = '{$venda['codigo_venda']}' LIMIT 1")->fetchColumn();
        $this->assertSame(self::VEND_2, $usuarioVenda);
    }

    public function testGerenteSemSessaoDeCaixaImportaEFatura(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 1);
        $caixa = $this->caixa();

        $r = (new PreVendaService())->importar(self::EMP, $pv['numero'], null, self::GERENTE, $caixa);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        $this->assertNull($this->preVendaNoBanco($pv['id'])->id_caixa_sessao);

        // Outro operador sem caixa não pega a mesma pré-venda.
        $_SESSION = [];
        Session::set('idEmpresa', self::EMP);
        $outro = (new PreVendaService())->importar(self::EMP, $pv['numero'], null, self::VEND, $this->caixa());
        $this->assertFalse($outro['status']);

        // Volta para a aba do gerente (a sessão foi trocada acima para simular o outro operador).
        $_SESSION = [];
        Session::set('idEmpresa', self::EMP);
        $caixa = $this->caixa();
        $caixa->vincularPreVenda($pv['id']);
        $caixa->colocarProdutosNaMesa($id, 1);
        $venda = (new FinalizarVendaService($caixa))->finalizar([
            'id_empresa' => self::EMP, 'id_usuario' => self::VEND, 'id_operador' => self::GERENTE,
            'id_meio_pagamento' => 1, 'id_caixa_sessao' => null, 'id_pre_venda' => $caixa->preVendaImportada(),
        ]);
        $this->assertTrue($venda['status'], $venda['message'] ?? '');
        $this->assertSame('faturada', $this->preVendaNoBanco($pv['id'])->status);
    }

    public function testSoUmCaixaPorVezENaoImportaEmCarrinhoComItens(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 1);

        $this->assertTrue((new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $this->caixa())['status']);

        // Outro caixa (outra sessão de caixa, outra aba) tenta a mesma pré-venda.
        $_SESSION = [];
        Session::set('idEmpresa', self::EMP);
        $r = (new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_2, self::GERENTE, $this->caixa());
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('outro caixa', $r['message']);

        $outra = $this->preVenda($this->produto(['nome' => 'Sal mineral']), 1);
        $carrinho = $this->caixa();
        $carrinho->colocarProdutosNaMesa($this->produto(['nome' => 'Arame']), 1);
        $r = (new PreVendaService())->importar(self::EMP, $outra['numero'], self::CAIXA_2, self::GERENTE, $carrinho);
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('já tem itens', $r['message']);
    }

    public function testVendaFalhaSeAPreVendaSaiuDoCaixaEDesfazerDevolveParaAFila(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 2);
        $caixa = $this->caixa();
        (new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $caixa);

        // Gerente libera a pré-venda presa no caixa; o caixa não consegue mais faturar.
        $this->assertTrue((new PreVendaService())->liberar(self::EMP, $pv['id'], 5)['status']);
        $vendasAntes = (int) self::$pdo->query('SELECT COUNT(*) FROM vendas WHERE id_empresa = ' . self::EMP)->fetchColumn();
        $venda = $this->finalizarNoCaixa($caixa, self::CAIXA_1, self::VEND);
        $this->assertFalse($venda['status']);
        $this->assertStringContainsString('não está mais neste caixa', $venda['message']);
        $this->assertEqualsWithDelta(10.0, $this->estoque($id), 0.001, 'nada foi baixado');
        $this->assertSame($vendasAntes, (int) self::$pdo->query('SELECT COUNT(*) FROM vendas WHERE id_empresa = ' . self::EMP)->fetchColumn());

        // Reimporta e desfaz: volta para a fila e o carrinho fica vazio.
        $_SESSION = [];
        Session::set('idEmpresa', self::EMP);
        $caixa = $this->caixa();
        $this->assertTrue((new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_2, self::GERENTE, $caixa)['status']);
        (new PreVendaService())->desfazerImportacao(self::EMP, self::CAIXA_2, self::GERENTE, $caixa);
        $this->assertSame('aberta', $this->preVendaNoBanco($pv['id'])->status);
        $this->assertNull($this->preVendaNoBanco($pv['id'])->id_caixa_sessao);
        $this->assertSame([], $caixa->itens());
        $this->assertNull($caixa->preVendaImportada());
    }

    public function testExpiradaNaoReservaNemImporta(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 4);
        self::$pdo->exec("UPDATE pre_vendas SET validade = '" . date('Y-m-d H:i:s', time() - 60) . "' WHERE id = {$pv['id']}");

        $this->assertEqualsWithDelta(0.0, (new PreVenda())->quantidadeReservada(self::EMP, $id), 0.001);
        $this->assertSame(PreVenda::EXPIRADA, PreVenda::situacao((new PreVenda())->daEmpresa(self::EMP, $pv['id'])));

        $r = (new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $this->caixa());
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('validade', $r['message']);
    }

    public function testCancelamentoRespeitaVendedorEStatus(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 2, self::VEND);
        $servico = new PreVendaService();

        $outro = $servico->cancelar(self::EMP, $pv['id'], self::VEND_2, 4, 'teste');
        $this->assertFalse($outro['status'], 'vendedor não cancela pré-venda de outro');

        $servico->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $this->caixa());
        $noCaixa = $servico->cancelar(self::EMP, $pv['id'], self::GERENTE, 5, 'teste');
        $this->assertFalse($noCaixa['status']);
        $this->assertStringContainsString('no caixa', $noCaixa['message']);

        $servico->liberar(self::EMP, $pv['id'], 5);
        $this->assertTrue($servico->cancelar(self::EMP, $pv['id'], self::VEND, 4, 'Cliente desistiu')['status']);
        $p = $this->preVendaNoBanco($pv['id']);
        $this->assertSame('cancelada', $p->status);
        $this->assertSame('Cliente desistiu', $p->motivo_cancelamento);
        $this->assertEqualsWithDelta(0.0, (new PreVenda())->quantidadeReservada(self::EMP, $id), 0.001);

        $this->assertFalse($servico->liberar(self::EMP, $pv['id'], 4)['status'], 'vendedor não libera');
    }

    public function testIsolamentoEntreEmpresasEAvisoDePrecoAlterado(): void
    {
        $id = $this->produto();
        $pv = $this->preVenda($id, 2);

        $r = (new PreVendaService())->importar(self::EMP_B, $pv['numero'], self::CAIXA_1, self::GERENTE, $this->caixa());
        $this->assertFalse($r['status'], 'outra empresa não enxerga a pré-venda');

        self::$pdo->exec("UPDATE produtos SET preco = 110 WHERE id = {$id}");
        $caixa = $this->caixa();
        $r = (new PreVendaService())->importar(self::EMP, $pv['numero'], self::CAIXA_1, self::GERENTE, $caixa);
        $this->assertTrue($r['status']);
        $this->assertCount(1, $r['avisos']);
        $this->assertStringContainsString('Os preços mudaram', $r['avisos'][0]);
        $this->assertEqualsWithDelta(220.0, $caixa->totais()['total'], 0.001);
    }
}
