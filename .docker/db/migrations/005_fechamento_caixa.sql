-- ================================================================
-- 005 - Fechamento de caixa com conferência
--   * Dinheiro esperado na gaveta (abertura + vendas e recebimentos
--     do crediário em dinheiro), diferença contada e o resumo por
--     forma de pagamento gravado no fechamento.
--
-- O sistema também aplica estas alterações automaticamente
-- (App\Models\Caixa::ensureSchema) na primeira requisição.
-- Rode este script só se o usuário do banco não tiver permissão de ALTER.
-- ================================================================

ALTER TABLE `caixa_sessoes`
  ADD COLUMN `valor_esperado` DECIMAL(12,2) DEFAULT NULL COMMENT 'Dinheiro esperado na gaveta (abertura + entradas em dinheiro)',
  ADD COLUMN `diferenca` DECIMAL(12,2) DEFAULT NULL COMMENT 'Contado - esperado (negativo = falta)',
  ADD COLUMN `resumo_fechamento` TEXT DEFAULT NULL COMMENT 'JSON com as entradas por forma de pagamento no fechamento';
