<?php
// ================================================================
// PDV MASTER — Definição de Rotas
// ================================================================

// ---- Login -------------------------------------------------------
$route->get('/',            'LoginController@index');
$route->get('login',        'LoginController@index');
$route->post('login/caixasPorEmail', 'LoginController@caixasPorEmail');
$route->post('login/logar', 'LoginController@logar');
$route->get('login/logout', 'LoginController@logout');

$route->get('login/senha',                        'Login\SenhaController@index');
$route->post('login/senha',                       'Login\SenhaController@recuperar');
$route->get('login/senha/recuperacao/{any}',      'Login\SenhaController@recuperacao');
$route->post('login/senha/recuperacao/{any}',     'Login\SenhaController@update');

// ---- Home / Dashboard --------------------------------------------
$route->get('home', 'HomeController@index');

// ---- Caixas ------------------------------------------------------
$route->post('caixa/save', 'CaixaController@save');
$route->post('caixa/abrir', 'CaixaController@abrir');
$route->post('caixa/fechar', 'CaixaController@fechar');
$route->get('caixa/ping', 'CaixaController@ping');
$route->get('caixa/fechamento/{idSessao}', 'CaixaController@fechamento');
$route->get('caixa/fechamentos', 'CaixaController@fechamentos');
$route->post('caixa/movimento', 'CaixaController@movimento');
$route->get('caixa/comprovanteMovimento/{id}', 'CaixaController@comprovanteMovimento');

// ---- Usuários ----------------------------------------------------
$route->get('usuario',                                         'UsuarioController@index');
$route->post('usuario/save',                                   'UsuarioController@save');
$route->get('usuario/modalFormulario/{idUsuario?}',            'UsuarioController@modalFormulario');
$route->post('usuario/update',                                 'UsuarioController@update');
$route->get('usuario/verificaSeEmailExiste/{email}/{idUsuario?}', 'UsuarioController@verificaSeEmailExiste');
$route->get('usuario/desativarUsuario/{idUsuario}',            'UsuarioController@desativarUsuario');
$route->get('usuario/ativarUsuario/{idUsuario}',               'UsuarioController@ativarUsuario');

// ---- PDV Padrão --------------------------------------------------
$route->get('pdvPadrao',        'PdvPadraoController@index');
$route->post('pdvPadrao/save',  'PdvPadraoController@save');
$route->get('pdvPadrao/colocarProdutosNaMesa/{idProduto}', 'PdvPadraoController@colocarProdutosNaMesa');
$route->get('pdvPadrao/obterProdutosDaMesa/{posicaoProduto?}', 'PdvPadraoController@obterProdutosDaMesa');
$route->get('pdvPadrao/alterarAquantidadeDeUmProdutoNaMesa/{idProduto}/{quantidade}',
    'PdvPadraoController@alterarAquantidadeDeUmProdutoNaMesa');
$route->get('pdvPadrao/retirarProdutoDaMesa/{idProduto}', 'PdvPadraoController@retirarProdutoDaMesa');
$route->get('pdvPadrao/obterValorTotalDosProdutosNaMesa', 'PdvPadraoController@obterValorTotalDosProdutosNaMesa');
$route->get('pdvPadrao/calcularTroco/{valorRecebido}', 'PdvPadraoController@calcularTroco');
$route->post('pdvPadrao/adicionarPorCodigo', 'PdvPadraoController@adicionarPorCodigo');
$route->post('pdvPadrao/aplicarDesconto', 'PdvPadraoController@aplicarDesconto');
$route->get('pdvPadrao/creditoCliente/{idCliente}', 'PdvPadraoController@creditoCliente');
$route->get('pdvPadrao/preVendasPendentes', 'PdvPadraoController@preVendasPendentes');
$route->post('pdvPadrao/importarPreVenda',  'PdvPadraoController@importarPreVenda');
$route->post('pdvPadrao/desfazerPreVenda',  'PdvPadraoController@desfazerPreVenda');

// ---- Venda balcão (pré-venda) ------------------------------------
$route->get('preVenda',                                   'PreVendaController@index');
$route->get('preVenda/nova',                              'PreVendaController@nova');
$route->post('preVenda/salvar',                           'PreVendaController@salvar');
$route->get('preVenda/comprovante/{idPreVenda}',          'PreVendaController@comprovante');
$route->post('preVenda/cancelar',                         'PreVendaController@cancelar');
$route->post('preVenda/liberar',                          'PreVendaController@liberar');
$route->get('preVenda/colocarProdutosNaMesa/{idProduto}', 'PreVendaController@colocarProdutosNaMesa');
$route->post('preVenda/adicionarPorCodigo',               'PreVendaController@adicionarPorCodigo');
$route->get('preVenda/obterProdutosDaMesa/{posicaoProduto?}', 'PreVendaController@obterProdutosDaMesa');
$route->get('preVenda/alterarAquantidadeDeUmProdutoNaMesa/{idProduto}/{quantidade}', 'PreVendaController@alterarAquantidadeDeUmProdutoNaMesa');
$route->get('preVenda/retirarProdutoDaMesa/{idProduto}',  'PreVendaController@retirarProdutoDaMesa');
$route->get('preVenda/obterValorTotalDosProdutosNaMesa',  'PreVendaController@obterValorTotalDosProdutosNaMesa');
$route->post('preVenda/aplicarDesconto',                  'PreVendaController@aplicarDesconto');
$route->get('desativarVenda/{idVenda}', 'PdvPadraoController@desativarVenda');

// ---- PDV Diferencial ---------------------------------------------
$route->get('pdvDiferencial',  'PdvDiferencialController@index');
$route->get('pdvDiferencial/colocarProdutosNaMesa/{idProduto}',  'PdvDiferencialController@colocarProdutosNaMesa');
$route->get('pdvDiferencial/obterProdutosDaMesa/{posicaoProduto?}', 'PdvDiferencialController@obterProdutosDaMesa');
$route->get('pesquisarProdutoPorNome/{nome?}',   'PdvDiferencialController@pesquisarProdutoPorNome');
$route->get('pesquisarProdutoPorCodigoDeBarra/{codigo?}', 'PdvDiferencialController@pesquisarProdutoPorCodeDeBarra');
$route->get('pdvDiferencial/alterarAquantidadeDeUmProdutoNaMesa/{idProduto}/{quantidade}',
    'PdvDiferencialController@alterarAquantidadeDeUmProdutoNaMesa');
$route->get('pdvDiferencial/retirarProdutoDaMesa/{idProduto}', 'PdvDiferencialController@retirarProdutoDaMesa');
$route->post('pdvDiferencial/saveVendasViaSession', 'PdvDiferencialController@saveVendasViaSession');
$route->get('pdvDiferencial/obterValorTotalDosProdutosNaMesa', 'PdvDiferencialController@obterValorTotalDosProdutosNaMesa');
$route->get('pdvDiferencial/calcularTroco/{valorRecebido}', 'PdvDiferencialController@calcularTroco');
$route->post('pdvDiferencial/adicionarPorCodigo', 'PdvDiferencialController@adicionarPorCodigo');
$route->post('pdvDiferencial/aplicarDesconto', 'PdvDiferencialController@aplicarDesconto');
$route->get('pdvDiferencial/creditoCliente/{idCliente}', 'PdvDiferencialController@creditoCliente');
$route->get('pdvDiferencial/preVendasPendentes', 'PdvDiferencialController@preVendasPendentes');
$route->post('pdvDiferencial/importarPreVenda', 'PdvDiferencialController@importarPreVenda');
$route->post('pdvDiferencial/desfazerPreVenda', 'PdvDiferencialController@desfazerPreVenda');

// ---- Produtos ----------------------------------------------------
$route->get('produto',                                              'ProdutoController@index');
$route->get('produto/modalFormulario/{idProduto?}',                 'ProdutoController@modalFormulario');
$route->post('produto/save',                                        'ProdutoController@save');
$route->post('produto/update',                                      'ProdutoController@update');
$route->get('produto/pesquisarProdutoPorNome/{nome?}',              'ProdutoController@pesquisarProdutoPorNome');
$route->get('produto/pesquisarProdutoPorCodigoDeBarras/{codigo?}',  'ProdutoController@pesquisarProdutoPorCodigoDeBarras');
$route->get('produto/excluirProduto/{idProduto}',                   'ProdutoController@excluirProduto');

// ---- Clientes ----------------------------------------------------
$route->get('cliente',                              'ClienteController@index');
$route->get('cliente/modalFormulario/{idCliente?}', 'ClienteController@modalFormulario');
$route->post('cliente/save',                        'ClienteController@save');
$route->post('cliente/update',                      'ClienteController@update');
$route->get('cliente/desativarCliente/{idCliente}', 'ClienteController@desativarCliente');
$route->get('cliente/ativarCliente/{idCliente}',    'ClienteController@ativarCliente');
$route->get('cliente/verificaSeEmailExiste/{email}/{idCliente?}', 'ClienteController@verificaSeEmailExiste');
$route->get('cliente/verificaSeCnpjExiste/{cnpj}/{idCliente?}',   'ClienteController@verificaSeCnpjExiste');
$route->get('cliente/verificaSeCpfExiste/{cpf}/{idCliente?}',     'ClienteController@verificaSeCpfExiste');

// ---- Endereços do Cliente ----------------------------------------
$route->post('clienteEndereco/save',   'ClienteEnderecoController@save');
$route->post('clienteEndereco/update', 'ClienteEnderecoController@update');
$route->get('clienteEndereco/modalFormulario/{idCliente}/{idEnderecoCliente?}', 'ClienteEnderecoController@modalFormulario');
$route->get('clienteEndereco/buscarEnderecoViaCep/{cep?}', 'ClienteEnderecoController@buscarEnderecoViaCep');
$route->get('clienteEndereco/modalVisualizarEnderecos/{idCliente}', 'ClienteEnderecoController@modalVisualizarEnderecos');

// ---- Catálogo / Consulta de preços -------------------------------
$route->get('catalogo',                              'CatalogoController@index');
$route->get('catalogo/buscar',                       'CatalogoController@buscar');
$route->get('catalogo/ficha/{id}',                   'CatalogoController@ficha');
$route->post('catalogo/simular',                     'CatalogoController@simular');
$route->get('catalogo/gerenciar',                    'CatalogoController@gerenciar');
$route->get('catalogo/formulario/{idProduto?}',      'CatalogoController@formulario');
$route->post('catalogo/salvar',                      'CatalogoController@salvar');
$route->post('catalogo/excluir',                     'CatalogoController@excluir');
$route->get('catalogo/historico/{idProduto?}',       'CatalogoController@historico');
$route->get('catalogo/permissao',                    'CatalogoController@permissao');
$route->post('catalogo/conceder',                    'CatalogoController@conceder');
$route->post('catalogo/revogar',                     'CatalogoController@revogar');

// ---- Crediário (venda a prazo) -----------------------------------
$route->get('crediario',                       'CrediarioController@index');
$route->get('crediario/cliente/{idCliente}',   'CrediarioController@cliente');
$route->post('crediario/receber',              'CrediarioController@receber');
$route->post('crediario/limite',               'CrediarioController@limite');

// ---- Fiscal (CBS/IBS - Calculadora RTC) ---------------------------
$route->get('fiscal',                          'FiscalController@index');
$route->post('fiscal/reprocessar',             'FiscalController@reprocessar');
$route->post('fiscal/dadosEmpresa',            'FiscalController@dadosEmpresa');
$route->get('fiscal/xml/{codigoVenda}',        'FiscalController@xml');

// ---- NF-e / NFC-e -------------------------------------------------
$route->post('fiscal/configNfe',               'FiscalController@configNfe');
$route->post('fiscal/transmitirPendentes',     'FiscalController@transmitirPendentes');
$route->post('fiscal/transmitir/{codigoVenda}', 'FiscalController@transmitir');
$route->post('fiscal/cancelarNota/{codigoVenda}', 'FiscalController@cancelarNota');
$route->get('fiscal/xmlNota/{codigoVenda}',    'FiscalController@xmlNota');
$route->get('fiscal/danfe/{codigoVenda}',      'NotaFiscalController@danfe');

// ---- Relatórios --------------------------------------------------
$route->get('relatorio',                           'RelatorioController@index');
$route->get('relatorio/vendasPorPeriodo',          'RelatorioController@vendasPorPeriodo');
$route->post('relatorio/vendasChamadaAjax',        'RelatorioController@vendasChamadaAjax');
$route->get('relatorio/gerarXls/{de}/{ate}/{opcao?}', 'RelatorioController@gerarXls');
$route->get('relatorio/gerarPDF/{de}/{ate}/{opcao?}', 'RelatorioController@gerarPDF');
$route->get('relatorio/itensDaVenda/{codigo}',     'RelatorioController@itensDaVendaChamadaAjax');
$route->get('relatorio/gerarPdfDeUmaVenda/{codigo}', 'RelatorioController@gerarPdfDeUmaVenda');
$route->get('relatorio/comissao',                  'RelatorioController@comissao');
$route->post('relatorio/comissaoChamadaAjax',      'RelatorioController@comissaoChamadaAjax');

// ---- Pedidos -----------------------------------------------------
$route->get('pedido',                                    'PedidoController@index');
$route->get('pedido/modalFormulario/{idPedido?}',        'PedidoController@modalFormulario');
$route->get('pedido/enderecoPorIdCliente/{idCliente?}',  'PedidoController@enderecoPorIdCliente');
$route->post('pedido/tabelaDepedidosChamadosViaAjax',    'PedidoController@tabelaDepedidosChamadosViaAjax');
$route->post('pedido/adicionarClienteEendereco',         'PedidoController@adicionarClienteEendereco');
$route->post('pedido/alterarClienteEndereco',            'PedidoController@alterarClienteEndereco');
$route->post('pedido/adicionarProduto',                  'PedidoController@adicionarProduto');
$route->post('pedido/excluirProdutoPedido',               'PedidoController@excluirProdutoPedido');
$route->post('pedido/alterarQuantidadeProdutoPedido',    'PedidoController@alterarQuantidadeProdutoPedido');
$route->get('pedido/produtosPorIdPedido/{idPedido}',     'PedidoController@produtosPorIdPedido');
$route->post('pedido/finalizarPedido',                   'PedidoController@finalizarPedido');
$route->get('pedido/obterValorTotalDosProdutos/{idPedido}', 'PedidoController@obterValorTotalDosProdutos');
$route->post('pedido/alterarSituacaoPedido',             'PedidoController@alterarSituacaoPedido');

// ---- Separação de estoque ----------------------------------------
$route->get('separacao',                  'SeparacaoController@index');
$route->get('separacao/itens/{id}',       'SeparacaoController@itens');
$route->post('separacao/concluir',        'SeparacaoController@concluir');

// ---- Configurações -----------------------------------------------
$route->get('configuracao',                   'ConfiguracaoController@index');
$route->post('configuracao/alterarConfigPdv', 'ConfiguracaoController@alterarConfigPdv');
$route->post('configuracao/alterarComissao',  'ConfiguracaoController@alterarComissao');

// ---- Empresa -----------------------------------------------------
$route->get('empresa',                                        'EmpresaController@index');
$route->post('empresa/save',                                  'EmpresaController@save');
$route->post('empresa/update',                                'EmpresaController@update');
$route->get('empresa/modalFormulario/{idEmpresa?}',           'EmpresaController@modalFormulario');
$route->get('empresa/verificaSeEmailExiste/{email}/{idEmpresa?}', 'EmpresaController@verificaSeEmailExiste');

// ---- Fluxo de Caixa ----------------------------------------------
$route->get('fluxoDeCaixa/index',                              'FluxoCaixa\FluxoCaixaController@index');
$route->get('fluxoDeCaixa/modalRegistrarMovimentacao/{idFluxo?}', 'FluxoCaixa\FluxoCaixaController@modalRegistrarMovimentacao');
$route->post('fluxoDeCaixa/save',                              'FluxoCaixa\FluxoCaixaController@save');
$route->post('fluxoDeCaixa/update',                            'FluxoCaixa\FluxoCaixaController@update');
$route->post('fluxoDeCaixa/tabelaFluxoDeCaixa',                'FluxoCaixa\FluxoCaixaController@tabelaFluxoDeCaixa');

// ---- Logs de Acesso ----------------------------------------------
$route->get('logs', 'LogAcessoController@index');

// ---- Registro Externo --------------------------------------------
$route->get('criarConta/index', 'CadastroExternoController@index');

// ---- Executar o roteador -----------------------------------------
$route->run();
