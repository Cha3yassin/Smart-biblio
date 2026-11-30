<?php

namespace App\Exception;

/** Règle métier qui empêche une opération sur un adhérent. Le message est affiché à l'utilisateur. */
class AdherentException extends \DomainException
{
}
