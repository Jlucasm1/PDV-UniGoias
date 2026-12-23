<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Controllers\Concerns\OperacoesFrenteCaixa;
use App\Models\Cliente;
use App\Models\MeioPagamento;
use App\Models\Produto;
use App\Models\Usuario;
use App\Repositories\VendasEmSessaoRepository;
use App\Repositories\VendasDoDiaRepository;
use App\Rules\AcessoAoTipoDePdv;
use App\Services\Pdv\CancelamentoVendaService;
use App\Services\Pdv\VendaInvalidaException;
use App\Rules\CaixaAbertoRule;
use App\Rules\Logged;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

class PdvPadraoController extends Controller
{
    use OperacoesFrenteCaixa;

    protected string $layout;
    protected int    $idEmpresa;
    protected int    $idUsuario;
    protected int    $idPerfilUsuarioLogado;
    protected Post   $post;
    protected Get    $get;
    protected VendasEmSessaoRepository $vendasEmSessaoRepository;

    public function __construct()
    {
        parent::__construct();
        $this->layout                = 'default';
        $this->post                  = new Post();
        $this->get                   = new Get();
        $this->idEmpresa             = (int) Session::get('idEmpresa');
        $this->idUsuario             = (int) Session::get('idUsuario');
        $this->idPerfilUsuarioLogado = (int) Session::get('idPerfil');
        $this->vendasEmSessaoRepository = new VendasEmSessaoRepository();

        (new Logged())->isValid();
        (new AcessoAoTipoDePdv())->validate();
        (new CaixaAbertoRule())->validate();
    }

    public function index(): void
    {
        $vendasDoDiaRepo = new VendasDoDiaRepository();

        $vendasGeralDoDia                      = $vendasDoDiaRepo->vendasGeralDoDia($this->idEmpresa, 10);
        $totalVendasNoDia                      = $vendasDoDiaRepo->totalVendasNoDia($this->idEmpresa);
        $totalValorVendaPorMeioDePagamentoNoDia = $vendasDoDiaRepo->totalValorVendaPorMeioDePagamentoNoDia($this->idEmpresa);
        $totalVendaNoDiaAnterior               = $vendasDoDiaRepo->totalVendasNoDia($this->idEmpresa, decrementDaysFromDate(1));

        $meiosPagamentos = (new MeioPagamento())->all();
        $usuarios        = (new Usuario())->usuarios($this->idEmpresa, $this->idUsuario, $this->idPerfilUsuarioLogado);
        $produtos        = (new Produto())->produtosNoPdv($this->idEmpresa);
        $idMeioCrediario = (new MeioPagamento())->idCrediario();
        $clientes        = (new Cliente())->ativosParaVenda($this->idEmpresa);
        $preVendaImportada = $this->preVendaDoCarrinho();

        $this->view('pdv/padrao', $this->layout, compact(
            'vendasGeralDoDia', 'meiosPagamentos', 'usuarios', 'produtos', 'clientes', 'idMeioCrediario', 'preVendaImportada',
            'totalVendasNoDia', 'totalValorVendaPorMeioDePagamentoNoDia', 'totalVendaNoDiaAnterior'
        ));
    }

    public function save(): void
    {
        if (!$this->post->hasPost()) return;

        if ($this->vendasEmSessaoRepository->possuiItensNaVenda()) {
            $this->salvarVendaRapidaComProdutos();
            return;
        }

        Session::flash('error', 'Adicione ao menos um produto antes de finalizar a venda.');
        $this->get->redirectTo('pdvPadrao');
    }

    /**
     * Cancela um item de venda: escopo da empresa, estorno de estoque e registro de quem cancelou.
     * Vendedor não cancela venda.
     */
    public function desativarVenda(int $idVenda): void
    {
        if ($this->idPerfilUsuarioLogado === ConfigPerfil::vendedor()) {
            $this->responderJson(['status' => false, 'error' => 'Somente gerente ou administrador pode cancelar vendas.']);
            return;
        }

        try {
            (new CancelamentoVendaService())->cancelarItem($this->idEmpresa, $idVenda, $this->idUsuario);
            $this->responderJson(['status' => true]);
        } catch (VendaInvalidaException $e) {
            $this->responderJson(['status' => false, 'error' => $e->getMessage()]);
        }
    }

    private function salvarVendaRapidaComProdutos(): void
    {
        $idUsuarioVenda = (int) ($this->post->data()->id_usuario ?? $this->idUsuario);
        $vendedores     = array_map(
            fn($u) => (int) $u->id,
            (new Usuario())->usuarios($this->idEmpresa, $this->idUsuario, $this->idPerfilUsuarioLogado)
        );
        if (!in_array($idUsuarioVenda, $vendedores, true)) {
            $idUsuarioVenda = $this->idUsuario;
        }

        // Venda balcão: a venda fica no nome de quem atendeu o cliente no balcão (comissão).
        $preVenda = $this->preVendaDoCarrinho();
        if ($preVenda && $preVenda['id_vendedor'] > 0) {
            $idUsuarioVenda = $preVenda['id_vendedor'];
        }

        $resultado = $this->finalizarVendaDoCarrinho($idUsuarioVenda);

        if (!$resultado['status']) {
            Session::flash('error', $resultado['message']);
            $this->get->redirectTo('pdvPadrao');
            return;
        }

        Session::set('ultimo_comprovante', $resultado['nota_fiscal']);
        Session::flash('success', 'Venda registrada com sucesso.');
        $this->get->redirectTo('pdvPadrao');
    }
}

