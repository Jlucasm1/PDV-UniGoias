<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\Produto;
use App\Models\ProdutoHistorico;
use App\Rules\Logged;
use App\Rules\PerfilAcessoRule;
use App\Services\Fiscal\Nfe\RegrasNfe;
use App\Services\Pdv\PrecificacaoPdv;
use App\Services\UploadService\UploadFiles;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

class ProdutoController extends Controller
{
    protected string $layout;
    protected int    $idEmpresa;
    protected string $diretorioImagem;
    protected Post   $post;
    protected Get    $get;

    public function __construct()
    {
        parent::__construct();
        $this->layout          = 'default';
        $this->post            = new Post();
        $this->get             = new Get();
        $this->idEmpresa       = (int) Session::get('idEmpresa');
        $sharedHost            = filter_var($_ENV['SHARED_HOST'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
        $this->diretorioImagem = $sharedHost ? 'imagem/produtos/' : 'public/imagem/produtos/';
        (new Logged())->isValid();
        (new PerfilAcessoRule())->negaPerfis(
            [ConfigPerfil::vendedor()],
            'home',
            'Produtos não estão disponíveis para vendedores.'
        );
    }

    public function index(): void
    {
        $produto     = new Produto();
        $informacoes = $produto->informacaoesGeraisDosProdutos($this->idEmpresa);
        $produtos    = $produto->produtos($this->idEmpresa);
        $this->view('produto/index', $this->layout, compact('informacoes', 'produtos'));
    }

    public function save(): void
    {
        if (!$this->post->hasPost()) return;

        $produto = new Produto();
        $dados   = (array) $this->post->data();

        if ($this->idEmpresa <= 0) {
            $this->responderProduto(false, 'Empresa não identificada na sessão. Faça login novamente.');
            return;
        }

        if (empty(trim((string) ($dados['nome'] ?? '')))) {
            $this->responderProduto(false, 'Informe o nome do produto.');
            return;
        }

        // Somente colunas conhecidas: nomes de campo do POST nunca viram colunas no SQL.
        $dados = array_merge([
            'id_empresa' => $this->idEmpresa,
            'nome'       => trim((string) $dados['nome']),
            'codigo'     => trim((string) ($dados['codigo'] ?? '')) ?: null,
            'descricao'  => nl2br((string) ($dados['descricao'] ?? '')),
        ], $this->camposComerciais($_POST, null));

        if ($erro = $this->validarPrecos($dados)) {
            $this->responderProduto(false, $erro);
            return;
        }

        if (!empty($_FILES['imagem']['name'])) {
            $retorno = uploadImageHelper(new UploadFiles(), $this->diretorioImagem, $_FILES['imagem']);
            if (is_array($retorno)) {
                Session::flash('error', $retorno['error']);
                $this->responderProduto(false, $retorno['error']);
                return;
            }
            $sharedHost      = filter_var($_ENV['SHARED_HOST'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
            $dados['imagem'] = $sharedHost ? "public/{$retorno}" : $retorno;
        }

        try {
            $idProduto = $produto->save($dados);
            if (empty($dados['codigo'])) {
                $codigo = generateRandomCodigoDeBarras($idProduto);
                $produto->update(['codigo' => $codigo], (int)$idProduto);
            }
            $this->registrarHistorico((int) $idProduto, 'cadastro', null, $dados);
            $this->responderProduto(true, 'Produto cadastrado com sucesso.');
        } catch (\Exception $e) {
            $this->responderProduto(false, 'Não foi possível cadastrar o produto: ' . $e->getMessage());
        }
    }

    public function update(): void
    {
        if (!$this->post->hasPost()) return;

        $produto      = new Produto();
        $dadosProduto = $produto->daEmpresa($this->idEmpresa, (int) ($this->post->data()->id ?? 0));
        if (!$dadosProduto) {
            $this->responderProduto(false, 'Produto não encontrado.');
            return;
        }

        $dados = array_merge([
            'nome'      => $this->post->data()->nome ?? $dadosProduto->nome,
            'descricao' => nl2br($this->post->data()->descricao ?? ''),
            'codigo'    => $this->post->data()->codigo ?? $dadosProduto->codigo,
        ], $this->camposComerciais($_POST, $dadosProduto));

        if ($erro = $this->validarPrecos($dados)) {
            $this->responderProduto(false, $erro);
            return;
        }

        if (!empty($_FILES['imagem']['name'])) {
            if ($dadosProduto->imagem && file_exists($dadosProduto->imagem)) {
                unlink($dadosProduto->imagem);
            }
            $retorno = uploadImageHelper(new UploadFiles(), $this->diretorioImagem, $_FILES['imagem']);
            if (is_array($retorno)) {
                Session::flash('error', $retorno['error']);
                $this->responderProduto(false, $retorno['error']);
                return;
            }
            $sharedHost      = filter_var($_ENV['SHARED_HOST'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
            $dados['imagem'] = $sharedHost ? "public/{$retorno}" : $retorno;
        }

        try {
            $produto->update($dados, $dadosProduto->id);
            $this->registrarHistorico((int) $dadosProduto->id, 'edicao', $dadosProduto, $dados);
            $this->responderProduto(true, 'Produto atualizado com sucesso.');
        } catch (\Exception $e) {
            $this->responderProduto(false, 'Não foi possível atualizar o produto: ' . $e->getMessage());
        }
    }

    public function modalFormulario(?string $idProduto = null): void
    {
        $produto = $idProduto ? (new Produto())->daEmpresa($this->idEmpresa, (int) $idProduto) : null;
        $this->view('produto/formulario', null, compact('produto'));
    }

    public function pesquisarProdutoPorNome(?string $nome = null): void
    {
        $nomeDecoded = $nome ? out64($nome) : false;
        $produtos    = (new Produto())->produtos($this->idEmpresa, $nomeDecoded);
        $this->view('produto/produtos', null, compact('produtos', 'nomeDecoded'));
    }

    public function pesquisarProdutoPorCodigoDeBarras(?string $codigo = null): void
    {
        $codigoDecoded = $codigo ? out64($codigo) : false;
        $produtos      = (new Produto())->getBy($this->idEmpresa, 'codigo', $codigoDecoded);
        $this->view('produto/produtos', null, compact('produtos', 'codigoDecoded'));
    }

    public function excluirProduto(int $idProduto): void
    {
        try {
            $existente = (new Produto())->daEmpresa($this->idEmpresa, $idProduto);
            if (!$existente) {
                echo json_encode(['deletado' => false, 'error' => 'Produto não encontrado.']);
                return;
            }
            (new Produto())->update(['deleted_at' => timestamp()], $idProduto);
            if ($existente) {
                (new ProdutoHistorico())->registrar((int) $existente->id_empresa, $idProduto, (int) Session::get('idUsuario'), 'exclusao', null, $existente->nome, null);
            }
            echo json_encode(['deletado' => true]);
        } catch (\Exception $e) {
            echo json_encode(['deletado' => false, 'error' => $e->getMessage()]);
        }
    }

    private function registrarHistorico(int $idProduto, string $operacao, ?object $antes, array $novos): void
    {
        try {
            $historico = new ProdutoHistorico();
            $idUsuario = (int) Session::get('idUsuario');
            $empresa   = $antes ? (int) $antes->id_empresa : $this->idEmpresa;
            foreach (['nome', 'codigo', 'preco', 'preco_minimo'] as $campo) {
                $novo     = isset($novos[$campo]) ? (string) $novos[$campo] : null;
                $anterior = $antes ? (string) $antes->{$campo} : null;
                if ($campo === 'preco' || $campo === 'preco_minimo') {
                    $novo     = $novo === null ? null : number_format((float) $novo, 2, '.', '');
                    $anterior = $anterior === null ? null : number_format((float) $anterior, 2, '.', '');
                }
                if ($operacao === 'cadastro' && ($novo === null || $novo === '' || $novo === '0.00')) {
                    continue;
                }
                if ($operacao === 'edicao' && $novo === $anterior) {
                    continue;
                }
                $historico->registrar($empresa, $idProduto, $idUsuario, $operacao, $campo, $anterior, $novo);
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Campos de preço, estoque e unidade comuns ao cadastro e à edição.
     */
    private function camposComerciais(array $entrada, ?object $atual): array
    {
        $fracionado = isset($entrada['permite_fracionado']) ? 1 : 0;
        $quantidade = isset($entrada['quantidade'])
            ? (PrecificacaoPdv::parseQuantidade($entrada['quantidade']) ?? 0.0)
            : (float) ($atual->quantidade ?? 0);

        return [
            'preco'              => formataValorMoedaParaGravacao((string) ($entrada['preco'] ?? '0')),
            'preco_compra'       => formataValorMoedaParaGravacao((string) ($entrada['preco_compra'] ?? '0')) ?: '0',
            'preco_minimo'       => formataValorMoedaParaGravacao((string) ($entrada['preco_minimo'] ?? '0')) ?: '0',
            'preco_atacado'      => formataValorMoedaParaGravacao((string) ($entrada['preco_atacado'] ?? '0')) ?: '0',
            'qtd_minima_atacado' => PrecificacaoPdv::parseQuantidade($entrada['qtd_minima_atacado'] ?? '') ?? 0,
            'unidade'            => PrecificacaoPdv::unidadeValida($entrada['unidade'] ?? 'UN'),
            'permite_fracionado' => $fracionado,
            'quantidade'         => $fracionado ? $quantidade : floor($quantidade),
            'mostrar_em_vendas'  => isset($entrada['mostrar_em_vendas']) ? 1 : 0,
            'ativar_quantidade'  => isset($entrada['ativar_quantidade']) ? 1 : 0,
            'ncm'                => self::somenteDigitos($entrada['ncm'] ?? ($atual->ncm ?? '')),
            'cclasstrib'         => self::somenteDigitos($entrada['cclasstrib'] ?? ($atual->cclasstrib ?? '')),
            'aliquota_icms'      => round(max(0, min(100, (float) str_replace(',', '.', (string) ($entrada['aliquota_icms'] ?? ($atual->aliquota_icms ?? 0))))), 2),
            'cfop'               => self::somenteDigitos($entrada['cfop'] ?? ($atual->cfop ?? '')),
            'origem'             => max(0, min(8, (int) ($entrada['origem'] ?? ($atual->origem ?? 0)))),
            'cst_icms'           => self::somenteDigitos($entrada['cst_icms'] ?? ($atual->cst_icms ?? '')),
            'reducao_bc_icms'    => round(max(0, min(100, (float) str_replace(',', '.', (string) ($entrada['reducao_bc_icms'] ?? ($atual->reducao_bc_icms ?? 0))))), 2),
            'cbenef'             => self::codigoBeneficio($entrada['cbenef'] ?? ($atual->cbenef ?? '')),
            'cst_pis_cofins'     => self::somenteDigitos($entrada['cst_pis_cofins'] ?? ($atual->cst_pis_cofins ?? '')),
        ];
    }

    private static function codigoBeneficio($valor): ?string
    {
        $codigo = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $valor));
        return $codigo === '' ? null : $codigo;
    }

    private static function somenteDigitos($valor): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);
        return $digitos === '' ? null : $digitos;
    }

    private function validarPrecos(array $dados): ?string
    {
        $preco  = (float) $dados['preco'];
        $minimo = (float) $dados['preco_minimo'];
        $custo  = (float) $dados['preco_compra'];

        if ($preco <= 0) {
            return 'Informe o preço de venda.';
        }
        if ($minimo > $preco) {
            return 'O preço mínimo não pode ser maior que o preço de venda.';
        }
        if ($minimo > 0 && $custo > 0 && $minimo < $custo) {
            return 'Atenção: o preço mínimo está abaixo do custo. Ajuste para vender com margem.';
        }

        if (!empty($dados['ncm']) && strlen($dados['ncm']) !== 8) {
            return 'O NCM tem 8 dígitos (ex.: 3105.20.00).';
        }
        if (!empty($dados['cclasstrib']) && strlen($dados['cclasstrib']) !== 6) {
            return 'O cClassTrib tem 6 dígitos (ex.: 200038 para insumos agropecuários).';
        }
        if (!empty($dados['cfop']) && !preg_match('/^5\d{3}$/', $dados['cfop'])) {
            return 'Informe o CFOP de saída dentro do estado (5xxx, ex.: 5102). Para outro estado o sistema troca para 6xxx.';
        }
        $cstsAceitos = array_merge(RegrasNfe::CST_ICMS, RegrasNfe::CSOSN);
        if (!empty($dados['cst_icms']) && !in_array($dados['cst_icms'], $cstsAceitos, true)) {
            return 'CST/CSOSN de ICMS não suportado. Use: ' . implode(', ', $cstsAceitos) . '.';
        }
        if (in_array($dados['cst_icms'] ?? '', RegrasNfe::CST_EXIGE_CBENEF, true) && empty($dados['cbenef'])) {
            return 'CST ' . $dados['cst_icms'] . ' exige o código de benefício fiscal (cBenef) da tabela da SEFAZ do estado.';
        }
        if (!empty($dados['cbenef']) && !preg_match('/^[A-Z]{2}[0-9A-Z]{6}$/', $dados['cbenef'])) {
            return 'cBenef tem 8 caracteres: sigla da UF + 6 da tabela de benefícios do estado (ex.: GO + código).';
        }
        $cstsPis = array_merge(RegrasNfe::CST_PIS_COFINS_ALIQUOTA, RegrasNfe::CST_PIS_COFINS_NT, RegrasNfe::CST_PIS_COFINS_OUTRAS);
        if (!empty($dados['cst_pis_cofins']) && !in_array($dados['cst_pis_cofins'], $cstsPis, true)) {
            return 'CST de PIS/COFINS não suportado. Use: ' . implode(', ', $cstsPis) . '.';
        }

        $atacado   = (float) ($dados['preco_atacado'] ?? 0);
        $qtdMinima = (float) ($dados['qtd_minima_atacado'] ?? 0);
        if ($atacado > 0) {
            if ($atacado >= $preco) {
                return 'O preço de atacado deve ser menor que o preço de varejo.';
            }
            if ($minimo > 0 && $atacado < $minimo) {
                return 'O preço de atacado não pode ficar abaixo do preço mínimo.';
            }
            if ($qtdMinima <= 0) {
                return 'Informe a quantidade mínima para aplicar o preço de atacado.';
            }
        }
        return null;
    }

    private function responderProduto(bool $status, string $message): void
    {
        if ($this->isAjaxRequest()) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
            return;
        }

        Session::flash($status ? 'success' : 'error', $message);
        $this->get->redirectTo('produto');
    }

    private function isAjaxRequest(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    }
}
