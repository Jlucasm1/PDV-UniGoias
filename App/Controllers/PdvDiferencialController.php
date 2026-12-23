<?php

namespace App\Controllers;

use App\Controllers\Concerns\OperacoesFrenteCaixa;
use App\Models\Cliente;
use App\Models\MeioPagamento;
use App\Models\Produto;
use App\Repositories\VendasEmSessaoRepository;
use App\Rules\AcessoAoTipoDePdv;
use App\Rules\CaixaAbertoRule;
use App\Rules\Logged;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

class PdvDiferencialController extends Controller
{
    use OperacoesFrenteCaixa;

    protected string                  $layout;
    protected int                     $idEmpresa;
    protected int                     $idUsuario;
    protected int                     $idPerfilUsuarioLogado;
    protected Post                    $post;
    protected Get                     $get;
    protected VendasEmSessaoRepository $vendasEmSessaoRepository;

    public function __construct()
    {
        parent::__construct();
        $this->layout                   = 'default';
        $this->post                     = new Post();
        $this->get                      = new Get();
        $this->idEmpresa                = (int) Session::get('idEmpresa');
        $this->idUsuario                = (int) Session::get('idUsuario');
        $this->idPerfilUsuarioLogado    = (int) Session::get('idPerfil');
        $this->vendasEmSessaoRepository = new VendasEmSessaoRepository();

        (new Logged())->isValid();
        (new AcessoAoTipoDePdv())->validate();
        (new CaixaAbertoRule())->validate();
    }

    public function index(): void
    {
        $meiosPagamentos = (new MeioPagamento())->all();
        $produtos        = (new Produto())->produtosNoPdv($this->idEmpresa);
        $clientes        = (new Cliente())->ativosParaVenda($this->idEmpresa);
        $idMeioCrediario = (new MeioPagamento())->idCrediario();
        $preVendaImportada = $this->preVendaDoCarrinho();

        $this->view('pdv/diferencial', $this->layout, compact(
            'meiosPagamentos', 'produtos', 'clientes', 'idMeioCrediario', 'preVendaImportada'
        ));
    }

    /**
     * Fecha a venda do carrinho (chamada via AJAX). Com uma pré-venda importada,
     * a venda fica no nome do vendedor que atendeu no balcão, não no do operador.
     */
    public function saveVendasViaSession(): void
    {
        $preVenda = $this->preVendaDoCarrinho();
        $idVendedor = $preVenda && (int) $preVenda['id_vendedor'] > 0 ? (int) $preVenda['id_vendedor'] : $this->idUsuario;

        $this->responderJson($this->finalizarVendaDoCarrinho($idVendedor));
    }

    public function pesquisarProdutoPorNome(?string $nome = null): void
    {
        $nomeDecoded = $nome ? out64($nome) : false;
        $produtos    = (new Produto())->produtosNoPdv($this->idEmpresa, $nomeDecoded);
        $this->view('pdv/produtosAvenda', null, compact('produtos'));
    }

    public function pesquisarProdutoPorCodeDeBarra(?string $codigo = null): void
    {
        $codigoDecoded = $codigo ? out64($codigo) : false;
        $produtos      = (new Produto())->produtosNoPdvFiltrarPorCodigoDeBarra($this->idEmpresa, $codigoDecoded);
        $this->view('pdv/produtosAvenda', null, compact('produtos'));
    }
}
