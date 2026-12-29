<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * Connexion PDO qui accepte des transactions imbriquées, au moyen de points de sauvegarde.
 * Seule la transaction extérieure valide réellement les écritures.
 */
final class Connection extends PDO
{
    private int $depth = 0;

    public function beginTransaction(): bool
    {
        // MySQL peut avoir annulé toute la transaction (interblocage) : on repart alors de zéro.
        if ($this->depth === 0 || !$this->inTransaction()) {
            $this->depth = 0;
            $started = parent::beginTransaction();
        } else {
            $this->exec('SAVEPOINT niveau_' . $this->depth);
            $started = true;
        }
        $this->depth++;

        return $started;
    }

    public function commit(): bool
    {
        if ($this->depth > 1) {
            $this->exec('RELEASE SAVEPOINT niveau_' . ($this->depth - 1));
            $this->depth--;
            return true;
        }
        $this->depth = 0;

        return parent::commit();
    }

    public function rollBack(): bool
    {
        if ($this->depth > 1) {
            $this->depth--;
            try {
                $this->exec('ROLLBACK TO SAVEPOINT niveau_' . $this->depth);
            } catch (PDOException $exception) {
                // La transaction entière a déjà été annulée par MySQL : l'erreur d'origine suit son cours.
                error_log('[Connection] ' . $exception->getMessage());
            }
            return true;
        }
        $this->depth = 0;

        return $this->inTransaction() && parent::rollBack();
    }
}
