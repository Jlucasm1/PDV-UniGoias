-- ================================================================
-- 010 - Venda balcão (pré-venda)
--   * O vendedor monta a pré-venda no balcão, sem caixa aberto, e o
--     cliente leva o número ao caixa.
--   * O caixa importa a pré-venda no PDV, recebe e emite a NFC-e/NF-e.
--   * Enquanto aberta e dentro da validade, a pré-venda reserva o
--     estoque dos itens (como o "balcão reserva" dos ERPs de atacado).
--
-- O sistema também cria estas tabelas automaticamente
-- (App\Models\Schema\FrenteCaixaSchema) na primeira requisição.
-- ================================================================

SET NAMES utf8mb4;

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
