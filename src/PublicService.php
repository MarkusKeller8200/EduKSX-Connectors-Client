<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use SensitiveParameter;

/**
 * Öffentlicher Service der Connectors (`server/dienst`): Eine Person meldet sich mit dem eigenen Konto am Fremdsystem
 * an und erhält ein Sitzungstoken. Module von EduKSX verwenden weiterhin den internen Connector-Server.
 *
 * Verlangt HTTPS, weil Passwörter durch die Aufrufe gehen; `http` ist nur für den eigenen Rechner erlaubt.
 */
final class PublicService
{
    private readonly ConnectorClient $client;

    public function __construct(ConnectorClient|string $service)
    {
        $this->client = is_string($service) ? new ConnectorClient(Connection::withoutKey($service)) : $service;
    }

    /** @return list<array<string, mixed>> Systeme mit Anmeldewegen, Feldern, Rechten und Basisdiensten */
    public function connectors(): array
    {
        return self::rows($this->request('connectors', 'GET', '/api/v1/connectors'), 'connectors', 'connectors');
    }

    /**
     * Meldet eine Person an. Ohne `$rights` darf die Sitzung nur lesen, ohne Dokumente und besonders schützenswerte
     * Angaben; später lassen sich Rechte nur noch abgeben.
     *
     * @param  array<string, scalar|null>  $credentials  Felder des Anmeldewegs, zum Beispiel `benutzer` und `passwort`
     * @param  list<string>  $rights  `dokumente`, `schreiben`, `loeschen`, `versand`, `schuetzenswert`
     * @param  string|null  $way  Anmeldeweg; `null` = der erste des Systems
     */
    public function login(
        string $connector,
        #[SensitiveParameter] array $credentials = [],
        array $rights = [],
        ?string $way = null,
        bool $advanced = false,
    ): ServiceSession {
        $result = $this->request('login', 'POST', '/api/v1/sessions', json: [
            'connector' => $connector, 'art' => $way, 'zugang' => (object) $credentials, 'rechte' => $rights,
            'modus' => $advanced ? 'erweitert' : 'normal',
        ]);
        $data = self::object($result, 'login');
        $token = $data['token'] ?? null;
        unset($data['token']);
        if (! is_string($token) || ! ServiceSession::validToken($token)) {
            throw self::error(ConnectorException::INVALID_RESPONSE, 'login', $result);
        }
        $session = new ServiceSession($this, $token, self::state($data, 'login', $result));
        if ($session->status() !== ServiceSession::AUTHENTICATED && $session->status() !== ServiceSession::TWO_FACTOR) {
            // Anmeldung bei Microsoft: Sie lässt sich nur in dem Browser abschliessen, in dem sie begann.
            $session->logout();
            throw self::error(ConnectorException::LOGIN_NOT_POSSIBLE, 'login', $result);
        }

        return $session;
    }

    /** Setzt eine Sitzung mit ihrem Token fort und fragt dabei den Zustand ab. */
    public function resume(#[SensitiveParameter] string $token): ServiceSession
    {
        if (! ServiceSession::validToken($token)) {
            throw self::error(ConnectorException::SESSION_EXPIRED, 'session');
        }
        $result = $this->request('session', 'GET', '/api/v1/sessions/current', token: $token);

        return new ServiceSession($this, $token, self::state(self::object($result, 'session'), 'session', $result));
    }

    /**
     * Sendet einen Aufruf und macht aus HTTP-Fehlern Ausnahmen mit festem Code.
     *
     * @internal für `ServiceSession`
     *
     * @param  array<string, scalar|null>  $query
     * @param  array<array-key, mixed>|null  $json
     * @param  list<array{name: string, contents: string, filename?: string, headers?: array<string, string>}>  $multipart
     */
    public function request(
        string $operation,
        string $method,
        string $path,
        array $query = [],
        #[SensitiveParameter] ?array $json = null,
        array $multipart = [],
        #[SensitiveParameter] ?string $token = null,
    ): CallResult {
        $connection = $this->client->connection;
        if (! $connection->keyless || ! self::secure($connection->baseUrl)) {
            throw self::error(ConnectorException::NOT_CONFIGURED, $operation);
        }
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];
        $body = null;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($body === false) {
                throw self::error(ConnectorException::INVALID_REQUEST, $operation);
            }
        }
        $result = $this->client->send($method, $path, $query, $headers, $body, $multipart, operation: 'service.'.$operation);
        if (! $result->ok()) {
            throw self::error(self::code($operation, $result), $operation, $result);
        }

        return $result;
    }

    /**
     * @internal für `ServiceSession`
     *
     * @return array<string, mixed>
     */
    public static function object(CallResult $result, string $operation): array
    {
        $data = $result->json();
        if ($data === null || ($data !== [] && array_is_list($data))) {
            throw self::error(ConnectorException::INVALID_RESPONSE, $operation, $result);
        }
        $object = [];
        foreach ($data as $name => $value) {
            $object[(string) $name] = $value;
        }

        return $object;
    }

    /**
     * @internal für `ServiceSession`
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(CallResult $result, string $operation, string $field): array
    {
        $rows = self::object($result, $operation)[$field] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || array_filter($rows, is_array(...)) !== $rows) {
            throw self::error(ConnectorException::INVALID_RESPONSE, $operation, $result);
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /** @internal für `ServiceSession` */
    public static function error(string $code, string $operation, ?CallResult $result = null): ConnectorException
    {
        $wait = $result?->header('retry-after');

        return new ConnectorException(
            $code, 'service.'.$operation, $result?->status, $result?->requestId,
            $wait !== null && ctype_digit($wait) ? (int) $wait : null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function state(array $data, string $operation, CallResult $result): array
    {
        if (! is_string($data['status'] ?? null) || ! is_string($data['connector'] ?? null)
            || preg_match('/^[a-z0-9_-]{1,40}$/', $data['connector']) !== 1) {
            throw self::error(ConnectorException::INVALID_RESPONSE, $operation, $result);
        }

        return $data;
    }

    private static function code(string $operation, CallResult $result): string
    {
        // Fehlt die Sitzung, nennt der Service die Anmeldeart; ein 401 des Fremdsystems oder ein falscher Code hat sie nicht.
        if ($result->status === 401 && $result->header('www-authenticate') !== null) {
            return ConnectorException::SESSION_EXPIRED;
        }

        return match ($result->status) {
            400, 413, 422 => ConnectorException::INVALID_REQUEST,
            401 => match ($operation) {
                'login' => ConnectorException::LOGIN_FAILED,
                'two_factor' => ConnectorException::CODE_INVALID,
                default => 'unauthorized',
            },
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            429 => 'rate_limited',
            501 => 'not_supported',
            default => 'provider_error',
        };
    }

    private static function secure(string $baseUrl): bool
    {
        $parts = parse_url($baseUrl);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        return strtolower($parts['scheme']) === 'https'
            || (strtolower($parts['scheme']) === 'http' && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '[::1]'], true));
    }
}
