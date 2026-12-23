-- ================================================================
-- 006 - Emissão de NF-e (modelo 55) e NFC-e (modelo 65)
--   * Cadastro fiscal do produto para a nota (CFOP, origem, CST/CSOSN,
--     redução de base, cBenef, CST de PIS/COFINS)
--   * Código IBGE do município no endereço do cliente (NF-e)
--   * Numeração, chave, protocolo e XMLs no documento fiscal da venda
--   * Configuração de emissão por empresa (certificado A1 e CSC cifrados)
--
-- O sistema também aplica estas alterações automaticamente
-- (App\Models\Schema\FrenteCaixaSchema) na primeira requisição.
-- Rode este script só se o usuário do banco não tiver permissão de ALTER.
-- ================================================================

-- Os arquivos estão em UTF-8: sem isto o cliente mysql lê como latin1 e grava os acentos quebrados.
SET NAMES utf8mb4;

ALTER TABLE `produtos`
  ADD COLUMN `cfop` VARCHAR(4) DEFAULT NULL,
  ADD COLUMN `origem` TINYINT NOT NULL DEFAULT 0,
  ADD COLUMN `cst_icms` VARCHAR(3) DEFAULT NULL COMMENT 'CST (regime normal) ou CSOSN (Simples)',
  ADD COLUMN `reducao_bc_icms` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN `cbenef` VARCHAR(10) DEFAULT NULL,
  ADD COLUMN `cst_pis_cofins` CHAR(2) DEFAULT NULL;

ALTER TABLE `clientes_enderecos`
  ADD COLUMN `codigo_municipio` INT DEFAULT NULL;

ALTER TABLE `documentos_fiscais`
  ADD COLUMN `serie` INT DEFAULT NULL,
  ADD COLUMN `numero` INT DEFAULT NULL,
  ADD COLUMN `chave` CHAR(44) DEFAULT NULL,
  ADD COLUMN `protocolo` VARCHAR(20) DEFAULT NULL,
  ADD COLUMN `ambiente` TINYINT DEFAULT NULL,
  ADD COLUMN `tp_emis` TINYINT DEFAULT NULL,
  ADD COLUMN `c_stat` INT DEFAULT NULL,
  ADD COLUMN `x_motivo` VARCHAR(255) DEFAULT NULL,
  ADD COLUMN `xml_assinado` MEDIUMTEXT DEFAULT NULL,
  ADD COLUMN `xml_autorizado` MEDIUMTEXT DEFAULT NULL,
  ADD COLUMN `dh_autorizacao` DATETIME DEFAULT NULL,
  ADD COLUMN `xml_cancelamento` MEDIUMTEXT DEFAULT NULL,
  ADD COLUMN `justificativa_cancelamento` VARCHAR(255) DEFAULT NULL,
  ADD UNIQUE KEY `uq_doc_numero` (`id_empresa`, `modelo`, `serie`, `numero`),
  ADD KEY `idx_doc_chave` (`chave`);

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
