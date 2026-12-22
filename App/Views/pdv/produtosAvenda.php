<style>
    .estoque_esgotado {
        opacity:0.80;
    }
    .estoque_esgotado img {
        filter: grayscale(100%);
    }
</style>
<div class="row div-inter-produtos">
    <?php if (count($produtos) > 0):?>
        <?php foreach ($produtos as $key => $produto): ?>
            <?php
               $seProdutoEsgotado = false;
               if ($produto->ativar_quantidade && (float) $produto->quantidade <= 0) {
                $seProdutoEsgotado = 'esgotado';
               }
            ?>
            <div class="col-lg-2 card-produtos <?php echo $seProdutoEsgotado == 'esgotado' ? 'estoque_esgotado' : false;?>">
                <?php if (!is_null($produto->imagem) && $produto->imagem != ''): ?>
                    <img src="<?php echo BASEURL . '/' . $produto->imagem; ?>" title="Adicionar!"
                        onclick="colocarProdutosNaMesa('<?php echo $produto->id; ?>', this, '<?php echo $seProdutoEsgotado;?>')">
                        <?php else: ?>
                    <i class="fas fa-box-open icone-produtos" style="font-size:50px"
                    onclick="colocarProdutosNaMesa('<?php echo $produto->id; ?>', this, '<?php echo $seProdutoEsgotado;?>')" title="Adicionar!"></i>
                <?php endif; ?>

                <center>
                    <span class="produto-titulo"><?php echo e(mb_strtoupper(normalizaTexto($produto->nome), 'UTF-8')); ?></span>
                </center>
                <center><span class="produto-valor">R$ <?php echo real($produto->preco); ?>/<?php echo e($produto->unidade ?? 'UN'); ?></span></center>
                <?php if ((float) ($produto->preco_atacado ?? 0) > 0 && (float) ($produto->qtd_minima_atacado ?? 0) > 0): ?>
                    <center><small style="color:#2e7d32">Atacado R$ <?php echo real($produto->preco_atacado); ?> (≥ <?php echo formataQuantidade($produto->qtd_minima_atacado); ?>)</small></center>
                <?php endif; ?>

                <?php if ($produto->ativar_quantidade):?>
                    <center>
                        <small style="opacity:0.60">
                            <?php if ((float) $produto->quantidade <= 0):?>
                                <span style="color:#990000">Esgotado</span>
                            <?php else:?>
                                Estoque: <?php echo formataQuantidade($produto->quantidade) . ' ' . e($produto->unidade ?? 'UN'); ?>
                            <?php endif;?>
                        </small>
                    </center>
                <?php endif;?>
            </div>
        <?php endforeach; ?>
    <?php else:?>
        <h6 style="display:block;margin:0 auto;margin-top:100px">
            <center><i class="fas fa-sad-tear" style="font-size:40px;opacity:0.70;text-align:center"></i></center>
            <br>
            Nenhum Produto encontrado!
        </h6>
    <?php endif;?>
</div><!--div-inter-produtos-->
