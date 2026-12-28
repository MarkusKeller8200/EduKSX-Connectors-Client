<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use LogicException;
use SensitiveParameter;

/**
 * Sitzung einer Person am öffentlichen Service. Das Token gibt Zugriff auf alle Daten, die ihr Konto sieht: Es gehört
 * nur in die eigene Sitzung dieser Person, nie in Datenbank, Warteschlange oder Protokoll. Darum lässt sich das Objekt
 * nicht serialisieren; `token()` gibt den Wert nur ausdrücklich heraus.
 *
 * Schreibende Aufrufe sind in der Vorgabe ein Probelauf; echtes Schreiben verlangt `dryRun: false`.
 */
final class ServiceSession
{
    public const AUTHENTICATED = 'angemeldet';

    public const TWO_FACTOR = '2fa_erforderlich';

    private const CURRENT = '/api/v1/sessions/current';

    /**
     * @internal entsteht mit `PublicService::login()` oder `PublicService::resume()`
     *
     * @param  array<string, mixed>  $state
     */
    public function __construct(
        private readonly PublicService $service,
        #[SensitiveParameter] private string $token,
        private array $state,
    ) {}

    public static function validToken(#[SensitiveParameter] string $token): bool
    {
        return preg_match('/^eks_[A-Za-z0-9_-]{20,90}$/D', $token) === 1;
    }

    // ---------------------------------------------------------------------------------------------- Zustand

    public function token(): string
    {
        return $this->token;
    }

    public function connector(): string
    {
        return is_string($this->state['connector'] ?? null) ? $this->state['connector'] : '';
    }

    public function status(): string
    {
        return is_string($this->state['status'] ?? null) ? $this->state['status'] : '';
    }

    public function authenticated(): bool
    {
        return $this->status() === self::AUTHENTICATED;
    }

    public function needsTwoFactor(): bool
    {
        return $this->status() === self::TWO_FACTOR;
    }

    /** @return array<string, mixed> letzter bekannter Zustand, wie ihn der Service meldet (ohne Token) */
    public function state(): array
    {
        return $this->state;
    }

    /** Sekunden bis zum Ende ohne weiteren Aufruf, Stand der letzten Abfrage (`refresh()`). */
    public function idleSeconds(): int
    {
        return is_int($this->state['ohne_anfrage_in'] ?? null) ? $this->state['ohne_anfrage_in'] : 0;
    }

    /** Sekunden bis zum spätesten Ende, Stand der letzten Abfrage (`refresh()`). */
    public function remainingSeconds(): int
    {
        return is_int($this->state['spaetestens_in'] ?? null) ? $this->state['spaetestens_in'] : 0;
    }

    /** Fragt den Zustand ab. Der Aufruf verlängert die Sitzung wie jeder andere. */
    public function refresh(): self
    {
        return $this->update('session', 'GET', self::CURRENT);
    }

    /** Schaltet den erweiterten Modus für `call()` ein oder aus. */
    public function advanced(bool $on = true): self
    {
        return $this->update('mode', 'PATCH', self::CURRENT, ['modus' => $on ? 'erweitert' : 'normal']);
    }

    /** @param list<string> $rights kleinere Auswahl der bisherigen Rechte */
    public function keepRights(array $rights): self
    {
        return $this->update('rights', 'PATCH', self::CURRENT, ['rechte' => $rights]);
    }

    /** Meldet ab. Eine schon beendete Sitzung ist kein Fehler. */
    public function logout(): void
    {
        try {
            $this->request('logout', 'DELETE', self::CURRENT);
        } catch (ConnectorException $e) {
            if ($e->errorCode !== ConnectorException::SESSION_EXPIRED) {
                throw $e;
            }
        }
        $this->token = '';
        $this->state = ['connector' => $this->connector(), 'status' => 'abgemeldet'];
    }

    // ---------------------------------------------------------------------------------------------- Zweiter Schritt

    public function twoFactor(#[SensitiveParameter] string $code): self
    {
        return $this->update('two_factor', 'POST', self::CURRENT.'/2fa', ['code' => $code]);
    }

    /** @return list<array<string, mixed>> wählbare Methoden mit `id` und Bezeichnung */
    public function twoFactorMethods(): array
    {
        $methods = $this->state['methoden'] ?? [];

        /** @var list<array<string, mixed>> */
        return is_array($methods) ? array_values(array_filter($methods, is_array(...))) : [];
    }

    public function chooseTwoFactorMethod(string $method): self
    {
        return $this->update('two_factor_method', 'POST', self::CURRENT.'/2fa/method', ['methode' => $method]);
    }

    public function resendCode(): self
    {
        return $this->update('two_factor_resend', 'POST', self::CURRENT.'/2fa/resend');
    }

    /** Verlangt die Bestätigung in der App des Fremdsystems; danach `appConfirmed()` alle paar Sekunden abfragen. */
    public function requestAppConfirmation(): self
    {
        return $this->update('two_factor_app', 'POST', self::CURRENT.'/2fa/app');
    }

    public function appConfirmed(): bool
    {
        return $this->update('two_factor_app', 'GET', self::CURRENT.'/2fa/app')->authenticated();
    }

    // ---------------------------------------------------------------------------------------------- Basisdienste

    /** @return list<array<string, mixed>> Basisdienste des Systems mit den nötigen Rechten */
    public function services(): array
    {
        return PublicService::rows($this->request('services', 'GET', '/api/v1/services'), 'services', 'dienste');
    }

    /** @return array<string, mixed> `personen`, dazu `anzahl` und `gekuerzt` */
    public function users(?string $search = null, ?string $type = null, ?int $limit = null, ?string $organisation = null): array
    {
        return $this->listing('users', ['q' => $search, 'art' => $type, 'limit' => $limit, 'organisation' => $organisation], 'personen');
    }

    /**
     * @param  array<string, scalar|null>  $person  zum Beispiel `vorname`, `nachname`, `email`
     * @return array<string, mixed>
     */
    public function createUser(#[SensitiveParameter] array $person, bool $dryRun = true): array
    {
        $result = $this->ready('users_create')->request('users_create', 'POST', '/api/v1/services/users', ['probelauf' => $dryRun], $person);

        return $this->written($result, 'users_create', $dryRun);
    }

    /** @return array<string, mixed> `gruppen`, dazu `anzahl` und `gekuerzt` */
    public function groups(?string $search = null, ?int $limit = null, ?string $organisation = null): array
    {
        return $this->listing('groups', ['q' => $search, 'limit' => $limit, 'organisation' => $organisation], 'gruppen');
    }

    /** @return array<string, mixed> `personen`, dazu `anzahl` und `gekuerzt` */
    public function groupMembers(string $group, ?int $limit = null): array
    {
        return $this->listing('groups/'.self::segment($group, 'group_members').'/members', ['limit' => $limit], 'personen');
    }

    /** @return array<string, mixed> `dokumente`, `unterordner`, dazu `anzahl` und `gekuerzt` */
    public function documents(?string $person = null, ?string $folder = null, ?int $limit = null): array
    {
        return $this->listing('documents', ['person' => $person, 'ordner' => $folder, 'limit' => $limit], 'dokumente');
    }

    /** Inhalt eines Dokuments in `body`, Art in der Kopfzeile `content-type`. */
    public function document(string $document, ?string $person = null): CallResult
    {
        return $this->ready('document')->request(
            'document', 'GET', '/api/v1/services/documents/'.self::segment($document, 'document').'/content', ['person' => $person],
        );
    }

    /** @return array<string, mixed> */
    public function uploadDocument(
        string $filename,
        string $contents,
        ?string $person = null,
        ?string $folder = null,
        ?string $title = null,
        bool $dryRun = true,
        string $contentType = 'application/octet-stream',
    ): array {
        if ($contents === '' || $filename === '' || strlen($filename) > 255 || preg_match('#[/\\\\\x00-\x1f"]#', $filename) === 1
            || preg_match('#^[\w.+-]+/[\w.+-]+$#D', $contentType) !== 1) {
            throw PublicService::error(ConnectorException::INVALID_REQUEST, 'documents_upload');
        }
        $result = $this->ready('documents_upload')->request(
            'documents_upload', 'POST', '/api/v1/services/documents',
            ['person' => $person, 'ordner' => $folder, 'titel' => $title, 'probelauf' => $dryRun],
            multipart: [['name' => 'datei', 'contents' => $contents, 'filename' => $filename, 'headers' => ['Content-Type' => $contentType]]],
        );

        return $this->written($result, 'documents_upload', $dryRun);
    }

    /** @return array<string, mixed> `geraete`, dazu `anzahl` und `gekuerzt` */
    public function devices(?string $search = null, ?int $limit = null): array
    {
        return $this->listing('devices', ['q' => $search, 'limit' => $limit], 'geraete');
    }

    /**
     * Öffentliche Daten: `connections` (SBB), `holidays` (Schulferien), `addresses` (GeoAdmin), `terms` (Glossary).
     *
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function lookup(string $service, array $query = []): array
    {
        $field = ['connections' => 'verbindungen', 'holidays' => 'termine', 'addresses' => 'adressen', 'terms' => 'begriffe'][$service]
            ?? throw PublicService::error(ConnectorException::INVALID_REQUEST, 'lookup');

        return $this->listing($service, $query, $field);
    }

    // ---------------------------------------------------------------------------------------------- Erweiterter Modus

    /**
     * Ruft einen Endpunkt des angemeldeten Systems auf, zum Beispiel `call('GET', '/api/v1/classes')`. Verlangt den
     * erweiterten Modus (`advanced()`). Alles ausser GET geht in der Vorgabe mit `probelauf=true` hinaus.
     *
     * @param  array<string, scalar|null>  $query
     * @param  array<array-key, mixed>|null  $json
     */
    public function call(string $method, string $path, array $query = [], #[SensitiveParameter] ?array $json = null, bool $dryRun = true): CallResult
    {
        $method = strtoupper($method);
        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || preg_match('#^/api/v1/[^?\#\\\\\x00-\x20]+$#D', $path) !== 1
            || preg_match('#(^|/)\.{1,2}(/|$)#', rawurldecode($path)) === 1
            || array_key_exists('probelauf', $query)) {
            throw PublicService::error(ConnectorException::INVALID_REQUEST, 'call');
        }
        if ($method !== 'GET') {
            $query['probelauf'] = $dryRun;
        }

        return $this->ready('call')->request('call', $method, '/'.$this->connector().$path, $query, $json);
    }

    // ---------------------------------------------------------------------------------------------- Schutz des Tokens

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['token' => $this->token === '' ? '' : '***', 'state' => $this->state];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Eine ServiceSession lässt sich nicht serialisieren: Das Token gehört nicht in Datenbank oder Warteschlange.');
    }

    private function __clone() {}

    // ---------------------------------------------------------------------------------------------- Aufruf

    /** @param array<array-key, mixed>|null $json */
    private function update(string $operation, string $method, string $path, #[SensitiveParameter] ?array $json = null): self
    {
        $result = $this->request($operation, $method, $path, json: $json);
        $data = PublicService::object($result, $operation);
        if (! is_string($data['status'] ?? null) || ($data['connector'] ?? null) !== $this->connector()) {
            throw PublicService::error(ConnectorException::INVALID_RESPONSE, $operation, $result);
        }
        $keep = $data['status'] === self::TWO_FACTOR ? array_intersect_key($this->state, ['methode' => 1, 'methoden' => 1]) : [];
        $this->state = $data + $keep;

        return $this;
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array<array-key, mixed>|null  $json
     * @param  list<array{name: string, contents: string, filename?: string, headers?: array<string, string>}>  $multipart
     */
    private function request(
        string $operation,
        string $method,
        string $path,
        array $query = [],
        #[SensitiveParameter] ?array $json = null,
        array $multipart = [],
    ): CallResult {
        if ($this->token === '') {
            throw PublicService::error(ConnectorException::SESSION_EXPIRED, $operation);
        }

        return $this->service->request($operation, $method, $path, $query, $json, $multipart, $this->token);
    }

    private function ready(string $operation): self
    {
        if ($this->token !== '' && ! $this->authenticated()) {
            throw PublicService::error(ConnectorException::LOGIN_INCOMPLETE, $operation);
        }

        return $this;
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    private function listing(string $path, array $query, string $field): array
    {
        $operation = strtok($path, '/').(str_ends_with($path, '/members') ? '_members' : '');
        $result = $this->ready($operation)->request($operation, 'GET', '/api/v1/services/'.$path, $query);
        PublicService::rows($result, $operation, $field);

        return PublicService::object($result, $operation);
    }

    /** @return array<string, mixed> */
    private function written(CallResult $result, string $operation, bool $dryRun): array
    {
        // 201 = geschrieben, 200 = Probelauf. Passt das nicht zum Auftrag, darf niemand dem Ergebnis trauen.
        if ($result->status !== ($dryRun ? 200 : 201)) {
            throw PublicService::error(ConnectorException::INVALID_RESPONSE, $operation, $result);
        }

        return PublicService::object($result, $operation);
    }

    private static function segment(string $value, string $operation): string
    {
        if ($value === '' || $value === '.' || $value === '..') {
            throw PublicService::error(ConnectorException::INVALID_REQUEST, $operation);
        }

        return rawurlencode($value);
    }
}
