<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use SensitiveParameter;

/**
 * Ablauf «Dokument ins Escola-Dossier legen» (Profil `escola-dossier`). Schreibende Aufrufe sind in der Vorgabe ein
 * Probelauf; echtes Schreiben verlangt `dryRun: false`. Das Token der Sitzung gehört nie in Protokolle.
 */
final class EscolaDossier extends ProfileCalls
{
    private const SESSION = '/^[A-Za-z0-9_-]{8,200}$/';

    public function __construct(ConnectorClient $client, ?Profile $profile = null)
    {
        parent::__construct($client, $profile ?? Profile::load('escola-dossier'));
    }

    /** @return array<array-key, mixed> Baustein `login_result` */
    public function login(string $username, #[SensitiveParameter] string $password): array
    {
        $body = json_encode(['benutzername' => $username, 'passwort' => $password], JSON_THROW_ON_ERROR);

        return $this->loginResult($this->call('login', headers: ['Content-Type' => 'application/json'], body: $body), 'login');
    }

    /** @return array<array-key, mixed> Baustein `login_result` */
    public function twoFactor(#[SensitiveParameter] string $session, #[SensitiveParameter] string $code): array
    {
        $body = json_encode(['code' => $code], JSON_THROW_ON_ERROR);
        $headers = $this->session($session, 'two_factor') + ['Content-Type' => 'application/json'];

        return $this->loginResult($this->call('two_factor', headers: $headers, body: $body), 'two_factor');
    }

    public function logout(#[SensitiveParameter] string $session): void
    {
        $this->call('logout', headers: $this->session($session, 'logout'));
    }

    /**
     * @param  list<string>  $sections  Abschnitte, zum Beispiel `name`, `personalien`
     * @return array<array-key, mixed>
     */
    public function student(#[SensitiveParameter] string $session, int $personId, array $sections = []): array
    {
        $query = $sections === [] ? [] : ['abschnitte' => implode(',', $sections)];

        return $this->object($this->call('student', ['pid' => $personId], $query, $this->session($session, 'student')), 'student');
    }

    /** @return array<array-key, mixed> Baustein `folder`; ohne `$folderId` der Wurzelordner */
    public function folder(#[SensitiveParameter] string $session, int $personId, ?int $folderId = null): array
    {
        $result = $this->call('folder', ['pid' => $personId], ['ordner_id' => $folderId], $this->session($session, 'folder'));
        $data = $this->object($result, 'folder');
        if (! is_int($data['id'] ?? null) || ! is_array($data['unterordner'] ?? null) || ! is_array($data['dateien'] ?? null)) {
            throw $this->invalid('folder', $result);
        }

        return $data;
    }

    /** @return array<array-key, mixed> Baustein `upload_result` */
    public function upload(
        #[SensitiveParameter] string $session,
        int $personId,
        int $folderId,
        string $filename,
        string $pdf,
        bool $dryRun = true,
        string $contentType = 'application/pdf',
    ): array {
        if ($filename === '' || strlen($filename) > 255 || preg_match('#[/\\\\]#', $filename) === 1 || $pdf === '') {
            throw $this->invalid('upload', null, ConnectorException::INVALID_REQUEST);
        }
        $result = $this->call(
            'upload', ['pid' => $personId, 'folder_id' => $folderId],
            ['dateiname' => $filename, 'probelauf' => $dryRun],
            $this->session($session, 'upload') + ['Content-Type' => $contentType], $pdf,
        );
        $data = $this->object($result, 'upload');
        $written = is_int($data['datei_id'] ?? null) && $data['datei_id'] >= 1;
        if (($data['probelauf'] ?? null) !== $dryRun || (! $dryRun && ! $written)) {
            throw $this->invalid('upload', $result);
        }

        return $data;
    }

    /** @return array<array-key, mixed> */
    public function delete(#[SensitiveParameter] string $session, int $personId, int $fileId, bool $dryRun = true): array
    {
        $result = $this->call(
            'delete', ['pid' => $personId, 'file_id' => $fileId], ['probelauf' => $dryRun], $this->session($session, 'delete'),
        );

        return $result->json() ?? [];
    }

    /** @return array<string, string> */
    private function session(#[SensitiveParameter] string $session, string $operation): array
    {
        if (preg_match(self::SESSION, $session) !== 1) {
            throw $this->invalid($operation, null, 'session_expired');
        }

        return [$this->profile->headers['session'] => $session];
    }

    /** @return array<array-key, mixed> */
    private function loginResult(CallResult $result, string $operation): array
    {
        $data = $this->object($result, $operation);
        $status = $data['status'] ?? null;
        $needsSession = in_array($status, ['angemeldet', '2fa_erforderlich'], true);
        if (! is_string($status) || ($needsSession && preg_match(self::SESSION, (string) ($data['session'] ?? '')) !== 1)) {
            throw $this->invalid($operation, $result);
        }

        return $data;
    }
}
