<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use SensitiveParameter;

/**
 * Adresse und Schlüssel einer Connector-API. Der Schlüssel erscheint nie in Fehlermeldungen oder Ausgaben.
 */
final readonly class Connection
{
    public string $baseUrl;

    private string $apiKey;

    public function __construct(
        string $baseUrl,
        #[SensitiveParameter] string $apiKey,
        public float $timeout = 60.0,
        public float $connectTimeout = 10.0,
    ) {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->apiKey = trim($apiKey);
    }

    public function configured(): bool
    {
        return $this->baseUrl !== '' && $this->apiKey !== '';
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    /** @return array{baseUrl: string, apiKey: string} */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'apiKey' => $this->apiKey === '' ? '' : '***'];
    }
}
