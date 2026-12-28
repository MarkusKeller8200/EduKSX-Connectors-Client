<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use RuntimeException;

/**
 * Fehler eines Aufrufs mit festem Code nach Profil (zum Beispiel `not_found`, `rate_limited`, `session_expired`).
 * `retryAfter` nennt bei `rate_limited` die Wartezeit in Sekunden, sofern der Connector sie meldet.
 * Die Meldung enthält nie den Rumpf der Antwort, nie Schlüssel und nie Personendaten.
 */
final class ConnectorException extends RuntimeException
{
    public const UNREACHABLE = 'unreachable';

    public const NOT_CONFIGURED = 'not_configured';

    public const INVALID_REQUEST = 'invalid_request';

    public const INVALID_RESPONSE = 'invalid_response';

    public const SESSION_EXPIRED = 'session_expired';

    public const LOGIN_FAILED = 'login_failed';

    public const LOGIN_NOT_POSSIBLE = 'login_not_possible';

    public const LOGIN_INCOMPLETE = 'login_incomplete';

    public const CODE_INVALID = 'code_invalid';

    public const HASH_MISMATCH = 'hash_mismatch';

    public function __construct(
        public readonly string $errorCode,
        public readonly string $operation = '',
        public readonly ?int $status = null,
        public readonly ?string $requestId = null,
        public readonly ?int $retryAfter = null,
    ) {
        $text = 'Connector'.($operation !== '' ? ' '.$operation : '').': '.$errorCode;
        if ($status !== null) {
            $text .= ' (HTTP '.$status.')';
        }
        parent::__construct($text);
    }
}
