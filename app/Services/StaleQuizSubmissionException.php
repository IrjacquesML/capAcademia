<?php

namespace App\Services;

use RuntimeException;

/**
 * Le questionnaire soumis n'est plus celui de la série en cours : déjà soumis (double clic,
 * deuxième onglet, renvoi du formulaire) ou une soumission identique est encore en traitement.
 * Rien n'est enregistré : l'étudiant reçoit la nouvelle série.
 */
class StaleQuizSubmissionException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ce questionnaire a déjà été soumis (double envoi ou autre onglet). Voici une nouvelle série de questions.');
    }
}
