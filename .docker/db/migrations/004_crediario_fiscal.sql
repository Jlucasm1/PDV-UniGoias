-- ================================================================
-- 004 - Crediário (venda a prazo) e tributação CBS/IBS
--   * Limite de crédito e bloqueio por cliente/produtor
--   * Parcelas (crediario_titulos) e recebimentos
--   * Dados fiscais do emitente e do produto (NCM, cClassTrib, ICMS)
--   * Resultado da calculadora oficial da Receita por venda (documentos_fiscais)
--
-- O sistema também aplica estas alterações automaticamente
-- (App\Models\Schema\FrenteCaixaSchema) na primeira requisição.
-- Rode este script só se o usuário do banco não tiver permissão de ALTER.
-- ================================================================

-- Os arquivos estão em UTF-8: sem isto o cliente mysql lê como latin1 e grava os acentos quebrados.
SET NAMES utf8mb4;

ALTER TABLE `produtos`
  ADD COLUMN `ncm` VARCHAR(8) DEFAULT NULL,
  ADD COLUMN `cclasstrib` CHAR(6) DEFAULT NULL,
  ADD COLUMN `aliquota_icms` DECIMAL(5,2) NOT NULL DEFAULT 0.00;

ALTER TABLE `empresas`
  ADD COLUMN `cnpj` VARCHAR(18) DEFAULT NULL,
  ADD COLUMN `uf` CHAR(2) DEFAULT NULL,
  ADD COLUMN `codigo_municipio` INT DEFAULT NULL,
  ADD COLUMN `regime_tributario` TINYINT NOT NULL DEFAULT 3 COMMENT '1=Simples Nacional, 2=Simples excesso sublimite, 3=Regime normal';

ALTER TABLE `clientes`
  ADD COLUMN `limite_credito` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN `credito_bloqueado` TINYINT NOT NULL DEFAULT 0,
  ADD COLUMN `inscricao_estadual` VARCHAR(20) DEFAULT NULL;

ALTER TABLE `vendas`
  ADD COLUMN `cclasstrib` CHAR(6) DEFAULT NULL,
  ADD COLUMN `v_bc_ibscbs` DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN `v_cbs` DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN `v_ibs` DECIMAL(12,2) DEFAULT NULL;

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
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_doc_venda (id_empresa, codigo_venda),
  KEY idx_doc_status (id_empresa, status_tributacao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `meios_pagamentos` (`legenda`)
SELECT 'Crediário (a prazo)' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `meios_pagamentos` WHERE `legenda` = 'Crediário (a prazo)');
