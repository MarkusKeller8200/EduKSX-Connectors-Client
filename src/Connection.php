<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use SensitiveParameter;

/**
 * Adresse und Schlüssel einer Connector-API. Der Schlüssel erscheint nie in Fehlermeldungen oder Ausgaben. Der
 * öffentliche Service kennt keinen Schlüssel, dort gilt das Token der Person (`withoutKey`, siehe `PublicService`).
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
        public bool $keyless = false,
    ) {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->apiKey = $keyless ? '' : trim($apiKey);
    }

    public static function withoutKey(string $baseUrl, float $timeout = 60.0, float $connectTimeout = 10.0): self
    {
        return new self($baseUrl, '', $timeout, $connectTimeout, true);
    }

    public function configured(): bool
    {
        return $this->baseUrl !== '' && ($this->keyless || $this->apiKey !== '');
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
