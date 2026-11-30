<?php

namespace App\Exception;

/** L'adhérent a posé trop de questions à l'assistant en peu de temps. Le message est affiché à l'utilisateur. */
class LimiteAssistantException extends \DomainException
{
}
