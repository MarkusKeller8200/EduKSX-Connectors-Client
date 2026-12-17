<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use SensitiveParameter;

/**
 * Ablauf «PDF zur Unterschrift geben» (Profil `deepsign-signature`). Schreibende Aufrufe sind in der Vorgabe ein
 * Probelauf; echtes Schreiben verlangt `dryRun: false`. Titel und Referenz bleiben neutral (keine Namen).
 */
final class DeepsignSignature extends ProfileCalls
{
    private const ID = '/^[A-Za-z0-9-]{1,64}$/';

    public function __construct(ConnectorClient $client, ?Profile $profile = null)
    {
        parent::__construct($client, $profile ?? Profile::load('deepsign-signature'));
    }

    /**
     * @param  array<string, mixed>  $order  Baustein `order`
     * @return array<array-key, mixed> Baustein `create_result`, im Probelauf `dry_run_result`
     */
    public function create(array $order, string $pdf, bool $dryRun = true): array
    {
        if ($pdf === '' || ! is_string($order['titel'] ?? null) || ! is_array($order['unterzeichnende'] ?? null) || $order['unterzeichnende'] === []) {
            throw $this->invalid('create', null, ConnectorException::INVALID_REQUEST);
        }
        $result = $this->call('create', query: ['probelauf' => $dryRun ? true : null], multipart: [
            ['name' => 'datei', 'contents' => $pdf, 'filename' => 'dokument.pdf', 'headers' => ['Content-Type' => 'application/pdf']],
            ['name' => 'auftrag', 'contents' => json_encode($order, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ]);
        $data = $this->object($result, 'create');
        if ($dryRun) {
            return ($data['probelauf'] ?? null) === true ? $data : throw $this->invalid('create', $result);
        }
        if (($data['probelauf'] ?? null) !== false || ($data['vollstaendig'] ?? null) !== true
            || preg_match(self::ID, (string) ($data['dokument_id'] ?? '')) !== 1 || ! is_array($data['unterzeichnende'] ?? null)) {
            throw $this->invalid('create', $result);
        }

        return $data;
    }

    /** @return array<array-key, mixed> Baustein `status_result` */
    public function status(string $documentId): array
    {
        $result = $this->call('status', $this->id($documentId, 'status'));
        $data = $this->object($result, 'status');
        if (! is_string($data['status'] ?? null) || ! is_array($data['unterzeichnende'] ?? null)) {
            throw $this->invalid('status', $result);
        }

        return $data;
    }

    /** Unterschriebenes PDF; die Prüfsumme aus `X-Sha256` wird mit dem Rumpf verglichen. */
    public function signed(string $documentId): string
    {
        $result = $this->call('signed', $this->id($documentId, 'signed'), headers: ['Accept' => 'application/pdf']);
        if (! str_starts_with($result->body, '%PDF-')) {
            throw $this->invalid('signed', $result);
        }
        if (! hash_equals(strtolower((string) $result->header('x-sha256')), hash('sha256', $result->body))) {
            throw $this->invalid('signed', $result, ConnectorException::HASH_MISMATCH);
        }

        return $result->body;
    }

    /** @return array<array-key, mixed> */
    public function withdraw(string $documentId, bool $dryRun = true): array
    {
        return $this->call('withdraw', $this->id($documentId, 'withdraw'), ['probelauf' => $dryRun ? true : null])->json() ?? [];
    }

    /** @return array<array-key, mixed> */
    public function delete(string $documentId, bool $dryRun = true): array
    {
        return $this->call('delete', $this->id($documentId, 'delete'), ['probelauf' => $dryRun ? true : null])->json() ?? [];
    }

    /**
     * Prüft die Signatur eines Webhooks (`X-DeepSign-Signature-256`, HMAC-SHA256 über den rohen Rumpf) in konstanter Zeit.
     */
    public static function verifyWebhook(string $rawBody, string $signature, #[SensitiveParameter] string $secret): bool
    {
        $signature = strtolower(trim($signature));
        if (str_starts_with($signature, 'sha256=')) {
            $signature = substr($signature, 7);
        }
        if ($secret === '' || preg_match('/^[a-f0-9]{64}$/', $signature) !== 1) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /** @return array{document_id: string} */
    private function id(string $documentId, string $operation): array
    {
        if (preg_match(self::ID, $documentId) !== 1) {
            throw $this->invalid($operation, null, ConnectorException::INVALID_REQUEST);
        }

        return ['document_id' => $documentId];
    }
}
