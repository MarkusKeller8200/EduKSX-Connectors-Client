<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\Connection;
use EduKSX\ConnectorsClient\ConnectorClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Grundlage der Tests: Attrappe statt Netz, Verlauf der gesendeten Aufrufe. Alle Werte sind erfunden.
 */
abstract class Fall extends TestCase
{
    protected const KEY = 'test-schluessel-erfunden';

    protected const SESSION = 'Zx81kQ0aB2cD3eF4';

    /** @var array<int, array{request: RequestInterface}> */
    protected array $verlauf = [];

    protected function client(Response|\Throwable ...$antworten): ConnectorClient
    {
        $this->verlauf = [];
        $stack = HandlerStack::create(new MockHandler(array_values($antworten)));
        $stack->push(Middleware::history($this->verlauf));

        return new ConnectorClient(new Connection('http://connectors.example:8090/', self::KEY), new Client(['handler' => $stack]));
    }

    /** @param array<array-key, mixed> $daten */
    protected static function json(int $status, array $daten, array $kopf = []): Response
    {
        return new Response($status, ['Content-Type' => $status >= 400 ? 'application/problem+json' : 'application/json', 'X-Request-Id' => 'antwort-kennung-1'] + $kopf, (string) json_encode($daten));
    }

    protected static function fehler(int $status, array $mehr = []): Response
    {
        return self::json($status, ['type' => 'about:blank', 'title' => 'Fehler', 'status' => $status, 'request_id' => 'antwort-kennung-1'] + $mehr);
    }

    protected function anfrage(int $nr = 0): RequestInterface
    {
        return $this->verlauf[$nr]['request'];
    }
}
