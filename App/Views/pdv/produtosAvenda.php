<div class="pdv-grade-produtos div-inter-produtos" role="list" aria-label="Produtos à venda">
    <?php if (count($produtos) > 0): ?>
        <?php foreach ($produtos as $produto): ?>
            <?php
                $esgotado = $produto->ativar_quantidade && (float) $produto->quantidade <= 0;
                $unidade = $produto->unidade ?? 'UN';
                $temAtacado = (float) ($produto->preco_atacado ?? 0) > 0 && (float) ($produto->qtd_minima_atacado ?? 0) > 0;
            ?>
            <div role="listitem">
                <button type="button" class="pdv-produto card-produtos <?php echo $esgotado ? 'esgotado estoque_esgotado' : ''; ?>"
                        onclick="colocarProdutosNaMesa('<?php echo (int) $produto->id; ?>', this, '<?php echo $esgotado ? 'esgotado' : ''; ?>')"
                        aria-label="Adicionar <?php echo e($produto->nome); ?>, R$ <?php echo real($produto->preco); ?> por <?php echo e($unidade); ?><?php echo $esgotado ? ' (esgotado)' : ''; ?>">
                    <?php if (!empty($produto->imagem)): ?>
                        <img class="pdv-produto-img" src="<?php echo BASEURL . '/' . e($produto->imagem); ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="pdv-produto-img" aria-hidden="true"><i class="fas fa-box"></i></span>
                    <?php endif; ?>
                    <span class="pdv-produto-nome"><?php echo e($produto->nome); ?></span>
                    <span class="pdv-produto-preco">R$ <?php echo real($produto->preco); ?><small>/<?php echo e($unidade); ?></small></span>
                    <?php if ($temAtacado): ?>
                        <span class="pdv-produto-extra atacado">Atacado R$ <?php echo real($produto->preco_atacado); ?> (≥ <?php echo formataQuantidade($produto->qtd_minima_atacado); ?>)</span>
                    <?php endif; ?>
                    <?php if ($produto->ativar_quantidade): ?>
                        <span class="pdv-produto-extra">
                            <?php echo $esgotado ? 'Esgotado' : 'Estoque: ' . formataQuantidade($produto->quantidade) . ' ' . e($unidade); ?>
                        </span>
                    <?php endif; ?>
                </button>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="pdv-vazio">
            <i class="fas fa-search" aria-hidden="true"></i>
            Nenhum produto encontrado.
        </div>
    <?php endif; ?>
</div>
