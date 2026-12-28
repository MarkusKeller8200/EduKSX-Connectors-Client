<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Sendet einen Aufruf an eine Connector-API: Schlüssel in `X-API-Key`, `X-Request-Id` zur Nachverfolgung, keine
 * Weiterleitungen. HTTP-Fehler werden nicht geworfen; das übernimmt die Schicht der Profile.
 */
class ConnectorClient
{
    private readonly ClientInterface $http;

    public function __construct(public readonly Connection $connection, ?ClientInterface $http = null)
    {
        $this->http = $http ?? new Client;
    }

    /**
     * @param  array<string, scalar|null>  $query  `null` wird weggelassen, Wahrheitswerte gehen als `true`/`false`
     * @param  array<string, string>  $headers
     * @param  list<array{name: string, contents: string, filename?: string, headers?: array<string, string>}>  $multipart
     */
    public function send(
        string $method,
        string $path,
        array $query = [],
        array $headers = [],
        ?string $body = null,
        array $multipart = [],
        ?string $requestId = null,
        string $operation = '',
    ): CallResult {
        if (! $this->connection->configured()) {
            throw new ConnectorException(ConnectorException::NOT_CONFIGURED, $operation);
        }
        $requestId = self::requestId($requestId);
        $options = [
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => $this->connection->timeout,
            'connect_timeout' => $this->connection->connectTimeout,
            'headers' => $headers + ['Accept' => 'application/json'],
            'query' => self::query($query),
        ];
        // Schlüssel und Nachverfolgung lassen sich nicht übersteuern.
        unset($options['headers']['X-API-Key']);
        if (! $this->connection->keyless) {
            $options['headers']['X-API-Key'] = $this->connection->apiKey();
        }
        $options['headers']['X-Request-Id'] = $requestId;
        if ($multipart !== []) {
            $options['multipart'] = $multipart;
        } elseif ($body !== null) {
            $options['body'] = $body;
        }
        $start = hrtime(true);
        try {
            $response = $this->http->request(strtoupper($method), $this->connection->baseUrl.$path, $options);
        } catch (GuzzleException) {
            throw new ConnectorException(ConnectorException::UNREACHABLE, $operation, null, $requestId);
        }
        $kopf = [];
        foreach ($response->getHeaders() as $name => $values) {
            $kopf[strtolower((string) $name)] = implode(', ', $values);
        }

        return new CallResult(
            $response->getStatusCode(),
            (string) $response->getBody(),
            $kopf,
            $kopf['x-request-id'] ?? $requestId,
            (int) ((hrtime(true) - $start) / 1_000_000),
        );
    }

    private static function requestId(?string $given): string
    {
        return $given !== null && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $given) === 1 ? $given : bin2hex(random_bytes(16));
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, string>
     */
    private static function query(array $query): array
    {
        $out = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            $out[$name] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $out;
    }
}
