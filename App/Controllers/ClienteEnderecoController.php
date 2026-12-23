<?php

namespace App\Controllers;

use App\Models\Cliente;
use App\Models\ClienteEndereco;
use App\Rules\Logged;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

class ClienteEnderecoController extends Controller
{
    protected $post;
    protected $get;
    protected $layout;
    protected $idEmpresa;
    protected $idUsuario;
    protected $idPerfilUsuarioLogado;

    public function __construct()
    {
        parent::__construct();
        $this->layout = 'default';

        $this->post = new Post();
        $this->get = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');
        $this->idPerfilUsuarioLogado = (int) Session::get('idPerfil');

        $logged = new Logged();
        $logged->isValid();
    }

    public function save()
    {
        if ($this->post->hasPost()) {
            $clienteEndereco = new ClienteEndereco();
            $dados = (array)$this->post->only([
                'id_cliente', 'cep', 'endereco', 'bairro',
                'cidade', 'estado', 'numero', 'complemento', 'codigo_municipio'
            ]);
            $dados['codigo_municipio'] = self::codigoIbge($dados['codigo_municipio'] ?? null);
            $dados['id_empresa'] = $this->idEmpresa;
            $dados['numero'] = isset($dados['numero']) ? preg_replace('/\D+/', '', (string) $dados['numero']) : null;

            # O cliente informado precisa pertencer à empresa logada (evita anexar endereço a cliente de outra empresa).
            $donoCliente = (new Cliente())->find((int) ($dados['id_cliente'] ?? 0));
            if (!$donoCliente || (int) $donoCliente->id_empresa !== $this->idEmpresa) {
                if ($this->isAjaxRequest()) {
                    echo json_encode(['status' => false, 'message' => 'Cliente inválido.']);
                    return;
                }
                return $this->get->redirectTo("cliente");
            }

            try {
                if (empty($dados['numero'])) {
                    throw new \InvalidArgumentException('O número do endereço deve conter apenas dígitos.');
                }

                $clienteEndereco->save($dados);
                if ($this->isAjaxRequest()) {
                    echo json_encode(['status' => true, 'id' => $clienteEndereco->lastId()]);
                    return;
                }
                return $this->get->redirectTo("cliente");

            } catch (\Exception $e) {
                if ($this->isAjaxRequest()) {
                    echo json_encode(['status' => false, 'message' => $e->getMessage()]);
                    return;
                }
                echo $e->getMessage();
            }
        }
    }

    public function update()
    {
        $clienteEndereco = new ClienteEndereco();
        $dadosClienteEndereco = $clienteEndereco->find((int) ($this->post->data()->id ?? 0));

        if (!$dadosClienteEndereco || (int) $dadosClienteEndereco->id_empresa !== $this->idEmpresa) {
            if ($this->isAjaxRequest()) {
                echo json_encode(['status' => false, 'message' => 'Endereço inválido.']);
                return;
            }
            return $this->get->redirectTo("cliente");
        }

        $dados = (array)$this->post->only([
            'cep', 'endereco', 'bairro', 'cidade',
            'estado', 'numero', 'complemento', 'codigo_municipio'
        ]);
        $dados['codigo_municipio'] = self::codigoIbge($dados['codigo_municipio'] ?? null);
        $dados['numero'] = isset($dados['numero']) ? preg_replace('/\D+/', '', (string) $dados['numero']) : null;

        try {
            if (empty($dados['numero'])) {
                throw new \InvalidArgumentException('O número do endereço deve conter apenas dígitos.');
            }

            $clienteEndereco->update($dados, $dadosClienteEndereco->id);
            if ($this->isAjaxRequest()) {
                echo json_encode(['status' => true, 'id' => $dadosClienteEndereco->id]);
                return;
            }
            return $this->get->redirectTo("cliente");

        } catch (\Exception $e) {
            if ($this->isAjaxRequest()) {
                echo json_encode(['status' => false, 'message' => $e->getMessage()]);
                return;
            }
            echo $e->getMessage();
        }
    }

    /** Código IBGE do município (7 dígitos) ou null. */
    private static function codigoIbge($valor): ?int
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);
        return strlen($digitos) === 7 ? (int) $digitos : null;
    }

    public function buscarEnderecoViaCep($cep)
    {
        $cep = out64($cep);
        $cep = str_replace('.', '', $cep);
        $cep = str_replace('-', '', $cep);

        $resposta = fileGet("https://viacep.com.br/ws/{$cep}/json/");

        if (!isset($resposta['erro'])) {
            echo json_encode(['status' => true, 'conteudo' => $resposta]);
        } else {
            echo json_encode(['status' => false, 'mensagem' => 'Cep não encontrado!']);
        }
    }

    public function modalFormulario($idCliente, $idEnderecoCliente = false)
    {
        $clienteEndereco = false;

        if ($idEnderecoCliente) {
            $clienteEndereco = new ClienteEndereco();
            $clienteEndereco = $clienteEndereco->find((int) $idEnderecoCliente);

            if (!$clienteEndereco || (int) $clienteEndereco->id_empresa !== $this->idEmpresa) {
                echo '<div class="alert alert-danger mb-0">Endereço não encontrado.</div>';
                return;
            }
        }

        $this->view('clienteEndereco/formulario', null,
            compact(
                'clienteEndereco',
                'idCliente'
            ));
    }

    public function modalVisualizarEnderecos($idCliente)
    {
        $cliente = new Cliente();
        $cliente = $cliente->find((int) out64($idCliente));

        if (!$cliente || (int) $cliente->id_empresa !== $this->idEmpresa) {
            echo '<div class="alert alert-danger mb-0">Cliente não encontrado.</div>';
            return;
        }

        $clienteEndereco = new ClienteEndereco();
        $clienteEnderecos = $clienteEndereco->enderecos($cliente->id);

        $this->view('clienteEndereco/lista_de_enderecos', null,
            compact(
                'clienteEnderecos',
                'cliente'
            ));
    }

    private function isAjaxRequest(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
}
