<?php

namespace App\Models;

use System\Model\Model;

class RecuperacaoDeSenha extends Model
{
    protected string $table = 'recuperacao_de_senha';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Retorna o registro apenas se o token ainda estiver dentro da validade.
     * A janela é avaliada pelo próprio MySQL (NOW()), evitando divergência de fuso com o PHP.
     */
    public function porHashValido(string $hash, int $minutos): ?object
    {
        $minutos = (int) $minutos; // constante confiável, inlined para evitar placeholder em INTERVAL
        return $this->prepareGetOne(
            "SELECT * FROM recuperacao_de_senha
             WHERE hash = ? AND created_at >= (NOW() - INTERVAL {$minutos} MINUTE)
             LIMIT 1",
            [$hash]
        );
    }

    /** Remove qualquer registro com o hash informado (ex.: token expirado ou já usado). */
    public function apagarPorHash(string $hash): void
    {
        $this->prepare("DELETE FROM recuperacao_de_senha WHERE hash = ?", [$hash]);
    }
}
