<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class MeioPagamento extends Model
{
    protected string $table = 'meios_pagamentos';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public const LEGENDA_CREDIARIO = 'Crediário (a prazo)';

    private static ?int $idCrediario = null;

    /** Id do meio "Crediário (a prazo)", criado pela migração automática. */
    public function idCrediario(): int
    {
        if (self::$idCrediario === null) {
            $meio = $this->findBy('legenda', self::LEGENDA_CREDIARIO);
            self::$idCrediario = $meio ? (int) $meio->id : 0;
        }
        return self::$idCrediario;
    }

    /** Meios aceitos para receber parcelas do crediário (todos, menos o próprio crediário). */
    public function paraRecebimento(): array
    {
        return array_values(array_filter($this->all(), fn($m) => (int) $m->id !== $this->idCrediario()));
    }
}
