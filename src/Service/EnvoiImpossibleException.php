<?php

namespace App\Service;

/** L'e-mail de rappel n'a pas pu partir (serveur absent, refus, réseau). */
final class EnvoiImpossibleException extends \RuntimeException
{
}
