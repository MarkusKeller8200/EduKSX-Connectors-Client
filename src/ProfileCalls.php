<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

/**
 * Gemeinsame Schicht der Abläufe: Pfad aus dem Profil, Aufruf, HTTP-Fehler als ConnectorException mit festem Code.
 */
abstract class ProfileCalls
{
    public function __construct(protected readonly ConnectorClient $client, protected readonly Profile $profile) {}

    /**
     * @param  array<string, int|string>  $params
     * @param  array<string, scalar|null>  $query
     * @param  array<string, string>  $headers
     * @param  list<array{name: string, contents: string, filename?: string, headers?: array<string, string>}>  $multipart
     */
    protected function call(
        string $operation,
        array $params = [],
        array $query = [],
        array $headers = [],
        ?string $body = null,
        array $multipart = [],
        ?string $requestId = null,
    ): CallResult {
        $name = $this->profile->name.'.'.$operation;
        $result = $this->client->send(
            $this->profile->method($operation), $this->profile->path($operation, $params),
            $query, $headers, $body, $multipart, $requestId, $name,
        );
        if (! $result->ok()) {
            throw new ConnectorException(
                $this->profile->errorCode($operation, $result->status), $name, $result->status, $result->requestId,
            );
        }

        return $result;
    }

    /** @return array<array-key, mixed> */
    protected function object(CallResult $result, string $operation): array
    {
        return $result->json() ?? throw $this->invalid($operation, $result);
    }

    protected function invalid(string $operation, ?CallResult $result = null, string $code = ConnectorException::INVALID_RESPONSE): ConnectorException
    {
        return new ConnectorException($code, $this->profile->name.'.'.$operation, $result?->status, $result?->requestId);
    }
}
