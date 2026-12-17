<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use RuntimeException;

/**
 * Fehler eines Aufrufs mit festem Code nach Profil (zum Beispiel `not_found`, `rate_limited`, `session_expired`).
 * Die Meldung enthält nie den Rumpf der Antwort, nie Schlüssel und nie Personendaten.
 */
final class ConnectorException extends RuntimeException
{
    public const UNREACHABLE = 'unreachable';

    public const NOT_CONFIGURED = 'not_configured';

    public const INVALID_REQUEST = 'invalid_request';

    public const INVALID_RESPONSE = 'invalid_response';

    public const HASH_MISMATCH = 'hash_mismatch';

    public function __construct(
        public readonly string $errorCode,
        public readonly string $operation = '',
        public readonly ?int $status = null,
        public readonly ?string $requestId = null,
    ) {
        $text = 'Connector'.($operation !== '' ? ' '.$operation : '').': '.$errorCode;
        if ($status !== null) {
            $text .= ' (HTTP '.$status.')';
        }
        parent::__construct($text);
    }
}
