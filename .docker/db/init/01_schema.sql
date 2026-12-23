-- ================================================================
-- PDV MASTER — Schema do Banco de Dados
-- Charset: utf8mb4 | Engine: InnoDB
-- ================================================================

-- Os arquivos estão em UTF-8: sem isto o cliente mysql lê como latin1 e grava os acentos quebrados.
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `pdvmaster`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `pdvmaster`;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------
-- clientes_segmentos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clientes_segmentos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- clientes_tipos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clientes_tipos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- empresas
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `empresas` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `telefone` VARCHAR(20) DEFAULT NULL,
  `celular` VARCHAR(20) DEFAULT NULL,
  `id_segmento` INT NOT NULL,
  `cnpj` VARCHAR(18) DEFAULT NULL,
  `uf` CHAR(2) DEFAULT NULL,
  `codigo_municipio` INT DEFAULT NULL COMMENT 'Código IBGE (7 dígitos)',
  `regime_tributario` TINYINT NOT NULL DEFAULT 3 COMMENT '1=Simples Nacional, 2=Simples excesso sublimite, 3=Regime normal',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_empresa_segmento` (`id_segmento`),
  CONSTRAINT `fk_empresa_segmento`
    FOREIGN KEY (`id_segmento`) REFERENCES `clientes_segmentos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- perfis
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `perfis` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- sexos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sexos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- usuarios
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL DEFAULT 1,
  `nome` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `remember_token` VARCHAR(60) DEFAULT NULL,
  `remember_expire_date` TIMESTAMP NULL DEFAULT NULL,
  `id_sexo` INT DEFAULT NULL,
  `id_perfil` INT DEFAULT NULL,
  `imagem` TEXT DEFAULT NULL,
  `status` TINYINT DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_email` (`email`),
  KEY `fk_usuario_empresa` (`id_empresa`),
  KEY `fk_usuario_sexo` (`id_sexo`),
  KEY `fk_usuario_perfil` (`id_perfil`),
  CONSTRAINT `fk_usuario_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_usuario_sexo`
    FOREIGN KEY (`id_sexo`) REFERENCES `sexos` (`id`),
  CONSTRAINT `fk_usuario_perfil`
    FOREIGN KEY (`id_perfil`) REFERENCES `perfis` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- produtos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `produtos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `nome` VARCHAR(100) NOT NULL,
  `codigo` VARCHAR(100) DEFAULT NULL,
  `codigo_interno` VARCHAR(50) DEFAULT NULL,
  `unidade` VARCHAR(6) NOT NULL DEFAULT 'UN' COMMENT 'UN, KG, SC, L, CX, FD, MT...',
  `permite_fracionado` TINYINT NOT NULL DEFAULT 0 COMMENT '1 = aceita quantidade decimal (ex.: 2,5 KG)',
  `preco` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `preco_compra` DECIMAL(10,2) DEFAULT 0.00,
  `preco_minimo` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Menor preço de venda permitido (0 = sem limite)',
  `preco_atacado` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Preço unitário de atacado (0 = sem atacado)',
  `qtd_minima_atacado` DECIMAL(12,3) NOT NULL DEFAULT 0.000 COMMENT 'Quantidade a partir da qual vale o atacado',
  `descricao` TEXT DEFAULT NULL,
  `imagem` TEXT DEFAULT NULL,
  `ativar_quantidade` TINYINT NOT NULL DEFAULT 0 COMMENT '1=Sim, 0=Não',
  `quantidade` DECIMAL(12,3) DEFAULT 0,
  `mostrar_em_vendas` TINYINT DEFAULT 1 COMMENT '1=Sim, 0=Não',
  `ncm` VARCHAR(8) DEFAULT NULL,
  `cclasstrib` CHAR(6) DEFAULT NULL COMMENT 'Classificação tributária IBS/CBS; CST = 3 primeiros dígitos',
  `aliquota_icms` DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Alíquota de ICMS (%), excluído da base IBS/CBS',
  `cfop` VARCHAR(4) DEFAULT NULL,
  `origem` TINYINT NOT NULL DEFAULT 0,
  `cst_icms` VARCHAR(3) DEFAULT NULL COMMENT 'CST (regime normal) ou CSOSN (Simples)',
  `reducao_bc_icms` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `cbenef` VARCHAR(10) DEFAULT NULL,
  `cst_pis_cofins` CHAR(2) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_produto_empresa` (`id_empresa`),
  KEY `idx_produto_nome` (`nome`),
  KEY `idx_produto_codigo` (`codigo`),
  KEY `idx_produto_empresa_codigo_interno` (`id_empresa`, `codigo_interno`),
  CONSTRAINT `fk_produto_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- catalogo_permissoes / produtos_historico
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `catalogo_permissoes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_usuario` INT NOT NULL,
  `permissao` VARCHAR(60) NOT NULL DEFAULT 'gerenciar_catalogo_produtos',
  `concedido_por` INT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_catalogo_permissao_empresa` (`id_empresa`, `permissao`),
  KEY `idx_catalogo_permissao_usuario` (`id_usuario`),
  CONSTRAINT `fk_catalogo_permissao_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `produtos_historico` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_produto` INT NOT NULL,
  `id_usuario` INT NOT NULL,
  `operacao` VARCHAR(20) NOT NULL,
  `campo` VARCHAR(40) DEFAULT NULL,
  `valor_anterior` TEXT DEFAULT NULL,
  `valor_novo` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hist_empresa_produto` (`id_empresa`, `id_produto`),
  KEY `idx_hist_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- meios_pagamentos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meios_pagamentos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `legenda` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- vendas
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vendas` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_usuario` INT NOT NULL,
  `id_meio_pagamento` INT NOT NULL,
  `id_empresa` INT NOT NULL,
  `id_cliente` INT DEFAULT NULL,
  `id_caixa_sessao` INT DEFAULT NULL,
  `id_produto` INT DEFAULT NULL,
  `preco` DECIMAL(10,2) DEFAULT 0.00,
  `quantidade` DECIMAL(12,3) DEFAULT NULL,
  `unidade` VARCHAR(6) DEFAULT NULL,
  `tipo_preco` VARCHAR(10) DEFAULT NULL COMMENT 'varejo | atacado',
  `valor` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Valor líquido do item (após desconto)',
  `desconto` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `valor_recebido` DECIMAL(10,2) DEFAULT NULL,
  `troco` DECIMAL(10,2) DEFAULT NULL,
  `data_compensacao` DATE DEFAULT NULL,
  `codigo_venda` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `id_usuario_cancelamento` INT DEFAULT NULL,
  `cclasstrib` CHAR(6) DEFAULT NULL,
  `v_bc_ibscbs` DECIMAL(12,2) DEFAULT NULL,
  `v_cbs` DECIMAL(12,2) DEFAULT NULL,
  `v_ibs` DECIMAL(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_venda_usuario` (`id_usuario`),
  KEY `idx_venda_cliente` (`id_cliente`),
  KEY `idx_venda_codigo` (`id_empresa`, `codigo_venda`),
  KEY `fk_venda_pagamento` (`id_meio_pagamento`),
  KEY `fk_venda_empresa` (`id_empresa`),
  CONSTRAINT `fk_venda_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_venda_pagamento`
    FOREIGN KEY (`id_meio_pagamento`) REFERENCES `meios_pagamentos` (`id`),
  CONSTRAINT `fk_venda_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- clientes
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clientes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_cliente_tipo` INT NOT NULL,
  `id_cliente_segmento` INT DEFAULT NULL,
  `nome` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `cnpj` VARCHAR(20) DEFAULT NULL,
  `cpf` VARCHAR(15) DEFAULT NULL,
  `telefone` VARCHAR(20) DEFAULT NULL,
  `celular` VARCHAR(20) DEFAULT NULL,
  `limite_credito` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `credito_bloqueado` TINYINT NOT NULL DEFAULT 0,
  `inscricao_estadual` VARCHAR(20) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_cliente_empresa` (`id_empresa`),
  KEY `fk_cliente_tipo` (`id_cliente_tipo`),
  KEY `fk_cliente_segmento` (`id_cliente_segmento`),
  CONSTRAINT `fk_cliente_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_cliente_tipo`
    FOREIGN KEY (`id_cliente_tipo`) REFERENCES `clientes_tipos` (`id`),
  CONSTRAINT `fk_cliente_segmento`
    FOREIGN KEY (`id_cliente_segmento`) REFERENCES `clientes_segmentos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- clientes_enderecos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clientes_enderecos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_cliente` INT NOT NULL,
  `cep` VARCHAR(10) DEFAULT NULL,
  `endereco` VARCHAR(100) NOT NULL,
  `bairro` VARCHAR(60) NOT NULL,
  `cidade` VARCHAR(60) DEFAULT NULL,
  `estado` VARCHAR(2) DEFAULT NULL,
  `numero` INT DEFAULT NULL,
  `complemento` TEXT DEFAULT NULL,
  `codigo_municipio` INT DEFAULT NULL COMMENT 'Código IBGE (NF-e)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_end_empresa` (`id_empresa`),
  KEY `fk_end_cliente` (`id_cliente`),
  CONSTRAINT `fk_end_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_end_cliente`
    FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- tipos_pdv
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tipos_pdv` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- config_pdv
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `config_pdv` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_tipo_pdv` INT NOT NULL DEFAULT 2,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_config_empresa` (`id_empresa`),
  KEY `fk_config_tipo_pdv` (`id_tipo_pdv`),
  CONSTRAINT `fk_config_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_config_tipo_pdv`
    FOREIGN KEY (`id_tipo_pdv`) REFERENCES `tipos_pdv` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- log_acessos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `log_acessos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_usuario` INT NOT NULL,
  `id_empresa` INT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_log_usuario` (`id_usuario`),
  KEY `fk_log_empresa` (`id_empresa`),
  CONSTRAINT `fk_log_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_log_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- recuperacao_de_senha
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `recuperacao_de_senha` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `hash` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- situacoes_pedidos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `situacoes_pedidos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- pedidos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pedidos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_cliente` INT DEFAULT NULL,
  `id_usuario` INT DEFAULT NULL,
  `id_endereco` INT DEFAULT NULL,
  `id_situacao` INT DEFAULT 1,
  `observacao` TEXT DEFAULT NULL,
  `previsao_entrega` DATE DEFAULT NULL,
  `valor_frete` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `valor_desconto` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `id_meio_pagamento` INT DEFAULT NULL,
  `data_compensacao` DATE DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_pedido_empresa` (`id_empresa`),
  KEY `fk_pedido_situacao` (`id_situacao`),
  CONSTRAINT `fk_pedido_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_pedido_situacao`
    FOREIGN KEY (`id_situacao`) REFERENCES `situacoes_pedidos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- produtos_pedidos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `produtos_pedidos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_pedido` INT NOT NULL,
  `id_produto` INT NOT NULL,
  `quantidade` DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  `preco` DECIMAL(10,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_pp_pedido` (`id_pedido`),
  KEY `fk_pp_produto` (`id_produto`),
  CONSTRAINT `fk_pp_pedido`
    FOREIGN KEY (`id_pedido`) REFERENCES `pedidos` (`id`),
  CONSTRAINT `fk_pp_produto`
    FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- categoria_fluxo_caixa
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categoria_fluxo_caixa` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(60) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- fluxo_caixa
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fluxo_caixa` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `id_categoria` INT DEFAULT NULL,
  `descricao` VARCHAR(100) DEFAULT NULL,
  `data` DATE DEFAULT NULL,
  `valor` DECIMAL(10,2) DEFAULT NULL,
  `tipo_movimento` TINYINT DEFAULT NULL COMMENT '0=Saída, 1=Entrada',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_fc_empresa` (`id_empresa`),
  KEY `fk_fc_categoria` (`id_categoria`),
  CONSTRAINT `fk_fc_empresa`
    FOREIGN KEY (`id_empresa`) REFERENCES `empresas` (`id`),
  CONSTRAINT `fk_fc_categoria`
    FOREIGN KEY (`id_categoria`) REFERENCES `categoria_fluxo_caixa` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- modulos
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `modulos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `descricao` VARCHAR(60) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- produtos_categorias
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `produtos_categorias` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `id_empresa` INT NOT NULL,
  `descricao` VARCHAR(60) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- crediário e documentos fiscais (migração 004)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS crediario_titulos (
  id INT NOT NULL AUTO_INCREMENT,
  id_empresa INT NOT NULL,
  id_cliente INT NOT NULL,
  codigo_venda VARCHAR(100) NOT NULL,
  numero_parcela INT NOT NULL,
  total_parcelas INT NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  valor_pago_principal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_pago_encargos DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  vencimento DATE NOT NULL,
  juros_calculado_ate DATE DEFAULT NULL,
  multa_cobrada TINYINT NOT NULL DEFAULT 0,
  encargos_pendentes DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Multa/juros apurados e ainda não pagos',
  status VARCHAR(10) NOT NULL DEFAULT 'aberto' COMMENT 'aberto, pago, cancelado',
  pago_em TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_titulo_cliente (id_empresa, id_cliente, status, vencimento),
  KEY idx_titulo_venda (id_empresa, codigo_venda),
  CONSTRAINT fk_titulo_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id),
  CONSTRAINT fk_titulo_cliente FOREIGN KEY (id_cliente) REFERENCES clientes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crediario_recebimentos (
  id INT NOT NULL AUTO_INCREMENT,
  id_empresa INT NOT NULL,
  id_cliente INT NOT NULL,
  id_titulo INT NOT NULL,
  codigo_recebimento VARCHAR(40) NOT NULL,
  valor_principal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_juros DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_multa DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  id_meio_pagamento INT NOT NULL,
  id_usuario INT NOT NULL,
  id_caixa_sessao INT DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_receb_cliente (id_empresa, id_cliente),
  KEY idx_receb_titulo (id_titulo),
  KEY idx_receb_codigo (codigo_recebimento),
  CONSTRAINT fk_receb_titulo FOREIGN KEY (id_titulo) REFERENCES crediario_titulos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS documentos_fiscais (
  id INT NOT NULL AUTO_INCREMENT,
  id_empresa INT NOT NULL,
  codigo_venda VARCHAR(100) NOT NULL,
  modelo SMALLINT NOT NULL DEFAULT 65,
  status_tributacao VARCHAR(20) NOT NULL COMMENT 'calculado, calculo_simulado, nao_aplicavel, pendente, erro',
  status_transmissao VARCHAR(20) NOT NULL DEFAULT 'nao_transmitido',
  mensagem TEXT DEFAULT NULL,
  dh_fato_gerador DATETIME NOT NULL,
  v_bc_ibscbs DECIMAL(12,2) DEFAULT NULL,
  v_cbs DECIMAL(12,2) DEFAULT NULL,
  v_ibs_uf DECIMAL(12,2) DEFAULT NULL,
  v_ibs_mun DECIMAL(12,2) DEFAULT NULL,
  v_ibs DECIMAL(12,2) DEFAULT NULL,
  versao_calculadora VARCHAR(40) DEFAULT NULL,
  requisicao_json MEDIUMTEXT DEFAULT NULL,
  resposta_json MEDIUMTEXT DEFAULT NULL,
  grupo_ibscbs_xml MEDIUMTEXT DEFAULT NULL,
  tentativas INT NOT NULL DEFAULT 0,
  serie INT DEFAULT NULL,
  numero INT DEFAULT NULL,
  chave CHAR(44) DEFAULT NULL,
  protocolo VARCHAR(20) DEFAULT NULL,
  ambiente TINYINT DEFAULT NULL,
  tp_emis TINYINT DEFAULT NULL,
  c_stat INT DEFAULT NULL,
  x_motivo VARCHAR(255) DEFAULT NULL,
  xml_assinado MEDIUMTEXT DEFAULT NULL,
  xml_autorizado MEDIUMTEXT DEFAULT NULL,
  dh_autorizacao DATETIME DEFAULT NULL,
  xml_cancelamento MEDIUMTEXT DEFAULT NULL,
  justificativa_cancelamento VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_doc_venda (id_empresa, codigo_venda),
  UNIQUE KEY uq_doc_numero (id_empresa, modelo, serie, numero),
  KEY idx_doc_status (id_empresa, status_tributacao),
  KEY idx_doc_chave (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS config_nfe (
  id_empresa INT NOT NULL,
  ativo TINYINT NOT NULL DEFAULT 0,
  ambiente TINYINT NOT NULL DEFAULT 2 COMMENT '1=produção, 2=homologação',
  razao_social VARCHAR(60) DEFAULT NULL,
  nome_fantasia VARCHAR(60) DEFAULT NULL,
  ie VARCHAR(14) DEFAULT NULL,
  logradouro VARCHAR(60) DEFAULT NULL,
  numero VARCHAR(60) DEFAULT NULL,
  complemento VARCHAR(60) DEFAULT NULL,
  bairro VARCHAR(60) DEFAULT NULL,
  municipio VARCHAR(60) DEFAULT NULL,
  cep CHAR(8) DEFAULT NULL,
  telefone VARCHAR(14) DEFAULT NULL,
  serie_nfce INT NOT NULL DEFAULT 1,
  proximo_nfce INT NOT NULL DEFAULT 1,
  serie_nfe INT NOT NULL DEFAULT 1,
  proximo_nfe INT NOT NULL DEFAULT 1,
  csc_id VARCHAR(6) DEFAULT NULL,
  csc_cifrado TEXT DEFAULT NULL,
  certificado_cifrado MEDIUMTEXT DEFAULT NULL,
  certificado_senha_cifrada TEXT DEFAULT NULL,
  certificado_titular VARCHAR(150) DEFAULT NULL,
  certificado_validade DATETIME DEFAULT NULL,
  aliquota_pis DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  aliquota_cofins DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id_empresa),
  CONSTRAINT fk_config_nfe_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------
-- Venda balcão (pré-venda) - migração 010
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pre_vendas` (
  id INT NOT NULL AUTO_INCREMENT,
  id_empresa INT NOT NULL,
  numero INT NOT NULL COMMENT 'Sequencial por empresa, informado no caixa',
  id_vendedor INT NOT NULL,
  id_cliente INT DEFAULT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'aberta' COMMENT 'aberta, no_caixa, faturada, cancelada',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  desconto DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  observacao VARCHAR(255) DEFAULT NULL,
  validade DATETIME NOT NULL COMMENT 'Depois disso não reserva estoque nem pode ser importada',
  id_caixa_sessao INT DEFAULT NULL COMMENT 'Sessão de caixa que importou (vendedor com caixa aberto)',
  id_usuario_caixa INT DEFAULT NULL COMMENT 'Operador que importou no PDV',
  importada_em DATETIME DEFAULT NULL,
  codigo_venda VARCHAR(100) DEFAULT NULL,
  faturada_em DATETIME DEFAULT NULL,
  id_usuario_faturamento INT DEFAULT NULL,
  cancelada_em DATETIME DEFAULT NULL,
  id_usuario_cancelamento INT DEFAULT NULL,
  motivo_cancelamento VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pre_venda_numero (id_empresa, numero),
  KEY idx_pre_venda_status (id_empresa, status, validade),
  KEY idx_pre_venda_venda (id_empresa, codigo_venda),
  CONSTRAINT fk_pre_venda_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pre_vendas_itens` (
  id INT NOT NULL AUTO_INCREMENT,
  id_pre_venda INT NOT NULL,
  id_empresa INT NOT NULL,
  id_produto INT NOT NULL,
  produto VARCHAR(255) NOT NULL COMMENT 'Nome no momento da pré-venda',
  unidade VARCHAR(6) NOT NULL DEFAULT 'UN',
  quantidade DECIMAL(12,3) NOT NULL,
  preco DECIMAL(10,2) NOT NULL,
  tipo_preco VARCHAR(10) DEFAULT NULL,
  total DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pre_item_pre_venda (id_pre_venda),
  KEY idx_pre_item_produto (id_empresa, id_produto),
  CONSTRAINT fk_pre_item_pre_venda FOREIGN KEY (id_pre_venda) REFERENCES pre_vendas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
