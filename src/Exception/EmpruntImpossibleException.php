<?php

namespace App\Exception;

/** Levée quand une règle métier empêche un emprunt ou un retour. Le message est affiché à l'utilisateur. */
class EmpruntImpossibleException extends \DomainException
{
}
