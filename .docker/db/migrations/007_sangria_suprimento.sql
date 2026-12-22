-- ================================================================
-- 007 - Sangria e suprimento de caixa
--   * Retiradas (sangria) e reforços de troco (suprimento) por sessão
--     de caixa; entram no dinheiro esperado do fechamento.
--
-- O sistema também cria esta tabela automaticamente
-- (App\Models\Caixa::ensureSchema) na primeira requisição.
-- ================================================================

CREATE TABLE IF NOT EXISTS caixa_movimentos (
  id INT NOT NULL AUTO_INCREMENT,
  id_empresa INT NOT NULL,
  id_caixa_sessao INT NOT NULL,
  id_usuario INT NOT NULL COMMENT 'Quem registrou (operador ou gerente)',
  tipo VARCHAR(10) NOT NULL COMMENT 'sangria, suprimento',
  valor DECIMAL(12,2) NOT NULL,
  motivo VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_mov_sessao (id_empresa, id_caixa_sessao),
  CONSTRAINT fk_mov_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id),
  CONSTRAINT fk_mov_sessao FOREIGN KEY (id_caixa_sessao) REFERENCES caixa_sessoes (id),
  CONSTRAINT fk_mov_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
