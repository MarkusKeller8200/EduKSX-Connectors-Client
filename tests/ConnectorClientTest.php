<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\Connection;
use EduKSX\ConnectorsClient\ConnectorClient;
use EduKSX\ConnectorsClient\ConnectorException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;

final class ConnectorClientTest extends Fall
{
    public function test_sendet_schluessel_kennung_und_abfrage(): void
    {
        $result = $this->client(self::json(200, ['ok' => true]))
            ->send('get', '/api/v1/x', ['a' => true, 'b' => null, 'c' => 3], ['X-API-Key' => 'fremd', 'X-Mehr' => '1'], requestId: 'meine-kennung-01');

        $anfrage = $this->anfrage();
        self::assertSame('GET', $anfrage->getMethod());
        self::assertSame('http://connectors.example:8090/api/v1/x?a=true&c=3', (string) $anfrage->getUri());
        self::assertSame(self::KEY, $anfrage->getHeaderLine('X-API-Key'));
        self::assertSame('meine-kennung-01', $anfrage->getHeaderLine('X-Request-Id'));
        self::assertSame('1', $anfrage->getHeaderLine('X-Mehr'));
        self::assertTrue($result->ok());
        self::assertSame(['ok' => true], $result->json());
        self::assertSame('antwort-kennung-1', $result->requestId);
    }

    public function test_erzeugt_kennung_wenn_keine_oder_eine_ungueltige_kommt(): void
    {
        $this->client(self::json(200, []))->send('GET', '/api/v1/x', requestId: 'zu kurz');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $this->anfrage()->getHeaderLine('X-Request-Id'));
    }

    public function test_http_fehler_wird_nicht_geworfen(): void
    {
        $result = $this->client(self::fehler(404))->send('GET', '/api/v1/x');
        self::assertFalse($result->ok());
        self::assertSame(404, $result->status);
    }

    public function test_nicht_erreichbar_ohne_schluessel_in_der_meldung(): void
    {
        $client = $this->client(new ConnectException('Verbindung zu '.self::KEY, new Request('GET', '/')));
        try {
            $client->send('GET', '/api/v1/x', operation: 'test.op');
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame(ConnectorException::UNREACHABLE, $e->errorCode);
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function test_nicht_eingerichtet(): void
    {
        $this->expectExceptionObject(new ConnectorException(ConnectorException::NOT_CONFIGURED));
        (new ConnectorClient(new Connection('', '')))->send('GET', '/api/v1/x');
    }

    public function test_schluessel_erscheint_nicht_in_der_ausgabe(): void
    {
        self::assertStringNotContainsString(self::KEY, print_r(new Connection('http://connectors.example', self::KEY), true));
    }
}
