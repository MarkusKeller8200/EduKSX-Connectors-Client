<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

/**
 * Antwort eines Aufrufs. `requestId` ist der Wert von `X-Request-Id` und dient der Nachverfolgung.
 */
final readonly class CallResult
{
    /** @param array<string, string> $headers Kopfzeilen, Namen klein geschrieben */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers,
        public string $requestId,
        public int $durationMs = 0,
    ) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @return array<array-key, mixed>|null */
    public function json(): ?array
    {
        if (! str_contains(strtolower($this->header('content-type') ?? ''), 'json')) {
            return null;
        }
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : null;
    }
}
