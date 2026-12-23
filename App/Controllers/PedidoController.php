<?php

namespace App\Controllers;

use App\Models\Cliente;
use App\Models\ClienteEndereco;
use App\Models\MeioPagamento;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\ProdutoPedido;
use App\Models\SituacaoPedido;
use App\Models\Usuario;
use App\Rules\Logged;
use DateTime;
use Exception;
use stdClass;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

/**
 * Pedidos (encomenda com entrega): cliente e endereço, itens e fechamento com
 * pagamento, frete, desconto e previsão de entrega. Todas as ações conferem que o
 * pedido, o cliente e o produto pertencem à empresa logada.
 */
class PedidoController extends Controller
{
    protected $post;
    protected $get;
    protected $layout;

    protected $idEmpresa;
    protected $idUsuarioLogado;
    protected $idPerfilUsuarioLogado;

    public function __construct()
    {
        parent::__construct();
        $this->layout = 'default';

        $this->post = new Post();
        $this->get = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuarioLogado = (int) Session::get('idUsuario');
        $this->idPerfilUsuarioLogado = (int) Session::get('idPerfil');

        $logged = new Logged();
        $logged->isValid();
    }

    public function index()
    {
        $clientes = (new Cliente())->clientes($this->idEmpresa);

        $dates = [
            "today" => (new DateTime())->format("Y-m-d"),
            "start_of_month" => (new DateTime())->modify("first day of this month")->format("Y-m-d"),
        ];

        $situacoesPedidos = (new SituacaoPedido())->all();

        $this->view('pedido/index', $this->layout, compact('clientes', 'dates', 'situacoesPedidos'));
    }

    public function tabelaDepedidosChamadosViaAjax()
    {
        $pedidos = [];
        if ($this->post->hasPost()) {
            $dados = $this->post->data();
            $idCliente = ($dados->id_cliente ?? 'todos') !== 'todos' ? (int) $dados->id_cliente : 0;

            $pedidos = (new Pedido())->pedidos($this->idEmpresa, [
                'id_cliente'  => $idCliente,
                'id_situacao' => (int) ($dados->situacao_pedido ?? 0),
                'tipo_data'   => (string) ($dados->data_tipo ?? ''),
                'de'          => (string) ($dados->de ?? ''),
                'ate'         => (string) ($dados->ate ?? ''),
            ]);
        }

        $pedidos = $this->formataDataDeCompensacao($pedidos);
        $situacoesPedidos = (new SituacaoPedido())->all();

        $this->view('pedido/tabelaDePedidos', null, compact('pedidos', 'situacoesPedidos'));
    }

    /** 1º passo: cria o pedido (situação "Incompleto") com cliente e endereço. */
    public function adicionarClienteEendereco()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $erro = $this->validarClienteEndereco((int) ($dados->id_cliente ?? 0), (int) ($dados->id_cliente_endereco ?? 0));
        if ($erro) {
            $this->json(['status' => false, 'message' => $erro]);
            return;
        }

        $pedido = new Pedido();
        $idIncompleto = $pedido->idSituacaoIncompleto();

        try {
            $pedido->save([
                'id_empresa'  => $this->idEmpresa,
                'id_cliente'  => (int) $dados->id_cliente,
                'id_endereco' => (int) $dados->id_cliente_endereco,
                'id_usuario'  => $this->idUsuarioLogado,
                'id_situacao' => $idIncompleto ?: 1,
            ]);
            $this->json(['status' => true, 'id_pedido' => (int) $pedido->lastId()]);
        } catch (Exception $e) {
            error_log('[PDV] pedido: ' . $e->getMessage());
            $this->json(['status' => false, 'message' => 'Não foi possível criar o pedido.']);
        }
    }

    public function alterarClienteEndereco()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $pedido = new Pedido();
        $idPedido = (int) ($dados->id_pedido ?? 0);
        if (!$pedido->daEmpresa($idPedido, $this->idEmpresa)) {
            $this->json(['status' => false, 'message' => 'Pedido não encontrado.']);
            return;
        }

        $erro = $this->validarClienteEndereco((int) ($dados->id_cliente ?? 0), (int) ($dados->id_cliente_endereco ?? 0));
        if ($erro) {
            $this->json(['status' => false, 'message' => $erro]);
            return;
        }

        try {
            $pedido->update(['id_cliente' => (int) $dados->id_cliente, 'id_endereco' => (int) $dados->id_cliente_endereco], $idPedido);
            $this->json(['status' => true]);
        } catch (Exception $e) {
            error_log('[PDV] pedido: ' . $e->getMessage());
            $this->json(['status' => false, 'message' => 'Não foi possível alterar o pedido.']);
        }
    }

    /** Inclui o produto no pedido; se ele já estiver lá, soma a quantidade. */
    public function adicionarProduto()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $idPedido = (int) ($dados->id_pedido ?? 0);
        if (!(new Pedido())->daEmpresa($idPedido, $this->idEmpresa)) {
            $this->json(['status' => false, 'message' => 'Pedido não encontrado.']);
            return;
        }

        $produto = (new Produto())->find((int) ($dados->id_produto ?? 0));
        if (!$produto || (int) $produto->id_empresa !== $this->idEmpresa || !empty($produto->deleted_at)) {
            $this->json(['status' => false, 'message' => 'Produto não encontrado.']);
            return;
        }

        $quantidade = self::quantidade($dados->quantidade ?? '');
        if ($quantidade === null) {
            $this->json(['status' => false, 'message' => 'Informe uma quantidade maior que zero.']);
            return;
        }

        $produtoPedido = new ProdutoPedido();
        try {
            $existente = $produtoPedido->itemDoProduto($idPedido, (int) $produto->id);
            if ($existente) {
                $produtoPedido->update(['quantidade' => (float) $existente->quantidade + $quantidade], (int) $existente->id);
            } else {
                $produtoPedido->save([
                    'id_pedido'  => $idPedido,
                    'id_produto' => (int) $produto->id,
                    'preco'      => $produto->preco,
                    'quantidade' => $quantidade,
                ]);
            }
            $this->json(['status' => true]);
        } catch (Exception $e) {
            error_log('[PDV] pedido: ' . $e->getMessage());
            $this->json(['status' => false, 'message' => 'Não foi possível incluir o produto.']);
        }
    }

    /** Último passo: pagamento, frete, desconto e entrega. */
    public function finalizarPedido()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $pedido = new Pedido();
        $idPedido = (int) ($dados->id_pedido ?? 0);
        $atual = $pedido->daEmpresa($idPedido, $this->idEmpresa);
        if (!$atual) {
            $this->json(['status' => false, 'message' => 'Pedido não encontrado.']);
            return;
        }

        if ((new ProdutoPedido())->quantidadeDeItens($idPedido) === 0) {
            $this->json(['status' => false, 'message' => 'Inclua ao menos um produto no pedido.']);
            return;
        }

        $idMeio = (int) ($dados->id_meio_pagamento ?? 0);
        if ($idMeio <= 0 || !(new MeioPagamento())->find($idMeio)) {
            $this->json(['status' => false, 'message' => 'Selecione a forma de pagamento.']);
            return;
        }

        $desconto = (float) formataValorMoedaParaGravacao((string) ($dados->valor_desconto ?? '0') ?: '0');
        $frete = (float) formataValorMoedaParaGravacao((string) ($dados->valor_frete ?? '0') ?: '0');
        if ($desconto < 0 || $frete < 0) {
            $this->json(['status' => false, 'message' => 'Frete e desconto não podem ser negativos.']);
            return;
        }

        $alteracao = [
            'id_meio_pagamento' => $idMeio,
            'valor_desconto'    => round($desconto, 2),
            'valor_frete'       => round($frete, 2),
            'previsao_entrega'  => self::data($dados->previsao_entrega ?? ''),
            'data_compensacao'  => self::data($dados->data_compensacao ?? ''),
        ];

        // Só o pedido recém-criado passa a "Aguardando"; editar não volta a situação.
        if ((int) $atual->id_situacao === $pedido->idSituacaoIncompleto()) {
            $alteracao['id_situacao'] = 1;
        }

        try {
            $pedido->update($alteracao, $idPedido);
            $this->json(['status' => true]);
        } catch (Exception $e) {
            error_log('[PDV] pedido: ' . $e->getMessage());
            $this->json(['status' => false, 'message' => 'Não foi possível salvar o pedido.']);
        }
    }

    public function excluirProdutoPedido()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $produtoPedido = new ProdutoPedido();
        $item = $produtoPedido->itemDaEmpresa((int) ($this->post->data()->idProdutoPedido ?? 0), $this->idEmpresa);
        if (!$item) {
            $this->json(['status' => false, 'message' => 'Item não encontrado.']);
            return;
        }

        $this->json(['status' => $produtoPedido->hardDelete((int) $item->id)]);
    }

    public function alterarQuantidadeProdutoPedido()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $produtoPedido = new ProdutoPedido();
        $item = $produtoPedido->itemDaEmpresa((int) ($dados->idProdutoPedido ?? 0), $this->idEmpresa);
        $quantidade = self::quantidade($dados->quantidade ?? '');
        if (!$item || $quantidade === null) {
            $this->json(['status' => false, 'message' => 'Quantidade inválida.']);
            return;
        }

        $this->json(['status' => $produtoPedido->update(['quantidade' => $quantidade], (int) $item->id)]);
    }

    public function produtosPorIdPedido($idPedido)
    {
        if (!(new Pedido())->daEmpresa((int) $idPedido, $this->idEmpresa)) {
            $this->json([]);
            return;
        }
        $this->json((new ProdutoPedido())->produtosPorIdPedido((int) $idPedido));
    }

    public function obterValorTotalDosProdutos($idPedido)
    {
        if (!(new Pedido())->daEmpresa((int) $idPedido, $this->idEmpresa)) {
            $this->json(['totalGeral' => 0]);
            return;
        }
        $this->json(['totalGeral' => (new ProdutoPedido())->valorTotalDoPedido((int) $idPedido)]);
    }

    public function alterarSituacaoPedido()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        $dados = $this->post->data();
        $pedido = new Pedido();
        $idPedido = (int) ($dados->id_pedido ?? 0);
        $idSituacao = (int) ($dados->id_situacao_pedido ?? 0);
        if (!$pedido->daEmpresa($idPedido, $this->idEmpresa) || !(new SituacaoPedido())->find($idSituacao)) {
            $this->json(['status' => false, 'message' => 'Pedido ou situação não encontrados.']);
            return;
        }

        try {
            $pedido->update(['id_situacao' => $idSituacao], $idPedido);
            $this->json(['status' => true]);
        } catch (Exception $e) {
            error_log('[PDV] pedido: ' . $e->getMessage());
            $this->json(['status' => false, 'message' => 'Não foi possível alterar a situação.']);
        }
    }

    public function modalFormulario($idPedido = false)
    {
        $idPedido = (int) $idPedido;
        $pedido = false;
        $clienteEnderecos = [];

        if ($idPedido) {
            $pedido = (new Pedido())->daEmpresa($idPedido, $this->idEmpresa);
            if (!$pedido) {
                echo '<p class="text-center" style="padding:20px">Pedido não encontrado.</p>';
                return;
            }
            $clienteEnderecos = (new ClienteEndereco())->enderecos((int) $pedido->id_cliente);
        }

        $usuario = (new Usuario())->find($this->idUsuarioLogado);
        $clientes = (new Cliente())->clientes($this->idEmpresa);
        $produtos = (new Produto())->produtos($this->idEmpresa);
        $meiosPagamentos = (new MeioPagamento())->all();

        $this->view('pedido/formulario', null, compact(
            'idPedido',
            'pedido',
            'usuario',
            'clientes',
            'produtos',
            'meiosPagamentos',
            'clienteEnderecos'
        ));
    }

    public function enderecoPorIdCliente($idCliente)
    {
        $cliente = (new Cliente())->find((int) $idCliente);
        if (!$cliente || (int) $cliente->id_empresa !== $this->idEmpresa) {
            $this->json([]);
            return;
        }
        $this->json((new ClienteEndereco())->enderecos((int) $cliente->id));
    }

    private function validarClienteEndereco(int $idCliente, int $idEndereco): ?string
    {
        $cliente = (new Cliente())->find($idCliente);
        if (!$cliente || (int) $cliente->id_empresa !== $this->idEmpresa) {
            return 'Selecione o cliente.';
        }

        $endereco = (new ClienteEndereco())->find($idEndereco);
        if (!$endereco || (int) $endereco->id_cliente !== $idCliente) {
            return 'Selecione o endereço de entrega.';
        }

        return null;
    }

    /** Quantidade positiva; aceita vírgula decimal (ex.: 2,5). */
    private static function quantidade($valor): ?float
    {
        $valor = str_replace(',', '.', trim((string) $valor));
        if (!is_numeric($valor) || (float) $valor <= 0) {
            return null;
        }
        return round((float) $valor, 3);
    }

    private static function data($valor): ?string
    {
        $valor = trim((string) $valor);
        $d = DateTime::createFromFormat('Y-m-d', $valor);
        return $d && $d->format('Y-m-d') === $valor ? $valor : null;
    }

    private function json($dados): void
    {
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param stdClass[] $pedidos
     * @return stdClass[]
     */
    private function formataDataDeCompensacao(array $pedidos): array
    {
        return array_map(static function (stdClass $pedido) {
            $data = $pedido->data_compensacao ? DateTime::createFromFormat('Y-m-d', $pedido->data_compensacao) : false;
            $pedido->data_compensacao = $data ? $data->format('d/m/Y') : '-';
            return $pedido;
        }, $pedidos);
    }
}
