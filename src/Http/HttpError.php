<?php
declare(strict_types=1);

namespace Advent\Http;

/** Fehler mit HTTP-Status und einer Meldung, die der Nutzer sehen darf. */
final class HttpError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }

    public static function notFound(string $msg = 'Nicht gefunden.'): self
    {
        return new self($msg, 404);
    }

    public static function forbidden(string $msg = 'Dafür fehlt dir die Berechtigung.'): self
    {
        return new self($msg, 403);
    }

    public static function invalid(string $msg): self
    {
        return new self($msg, 422);
    }
}
