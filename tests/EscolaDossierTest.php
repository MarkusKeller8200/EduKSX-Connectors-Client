<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\ConnectorException;
use EduKSX\ConnectorsClient\EscolaDossier;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

final class EscolaDossierTest extends Fall
{
    private function escola(Response ...$antworten): EscolaDossier
    {
        return new EscolaDossier($this->client(...$antworten));
    }

    public function test_login_und_zweiter_faktor(): void
    {
        $escola = $this->escola(
            self::json(200, ['status' => '2fa_erforderlich', 'session' => self::SESSION, 'methoden' => []]),
            self::json(200, ['status' => 'angemeldet', 'session' => self::SESSION]),
        );
        self::assertSame('2fa_erforderlich', $escola->login('konto-erfunden', 'geheim-erfunden')['status']);
        self::assertSame('angemeldet', $escola->twoFactor(self::SESSION, '123456')['status']);

        self::assertSame('/api/v1/auth/login', $this->anfrage(0)->getUri()->getPath());
        self::assertSame('', $this->anfrage(0)->getHeaderLine('X-Escola-Session'));
        self::assertSame(['benutzername' => 'konto-erfunden', 'passwort' => 'geheim-erfunden'], json_decode((string) $this->anfrage(0)->getBody(), true));
        self::assertSame(self::SESSION, $this->anfrage(1)->getHeaderLine('X-Escola-Session'));
        self::assertSame(['code' => '123456'], json_decode((string) $this->anfrage(1)->getBody(), true));
    }

    public function test_login_ohne_session_ist_ungueltige_antwort(): void
    {
        $this->expectExceptionObject(new ConnectorException('invalid_response', 'escola-dossier.login', 200, 'antwort-kennung-1'));
        $this->escola(self::json(200, ['status' => 'angemeldet']))->login('konto-erfunden', 'geheim-erfunden');
    }

    public function test_ordner_lesen(): void
    {
        $escola = $this->escola(
            self::json(200, ['id' => 4100, 'unterordner' => [['id' => 4101, 'name' => 'Übertritt']], 'dateien' => []]),
            self::json(200, ['id' => 4101, 'unterordner' => [], 'dateien' => []]),
        );
        self::assertSame(4101, $escola->folder(self::SESSION, 900001)['unterordner'][0]['id']);
        $escola->folder(self::SESSION, 900001, 4101);
        self::assertSame('', $this->anfrage(0)->getUri()->getQuery());
        self::assertSame('ordner_id=4101', $this->anfrage(1)->getUri()->getQuery());
        self::assertSame('/api/v1/students/900001/documents', $this->anfrage(1)->getUri()->getPath());
    }

    public function test_ablegen_ist_in_der_vorgabe_ein_probelauf(): void
    {
        $escola = $this->escola(self::json(200, ['person_id' => 900001, 'ordner_id' => 4101, 'probelauf' => true]));
        $daten = $escola->upload(self::SESSION, 900001, 4101, 'uebertritt-ref-3f2a.pdf', '%PDF-1.7 erfunden');

        self::assertTrue($daten['probelauf']);
        $anfrage = $this->anfrage();
        self::assertSame('POST', $anfrage->getMethod());
        self::assertSame('/api/v1/students/900001/documents/4101', $anfrage->getUri()->getPath());
        self::assertSame('dateiname=uebertritt-ref-3f2a.pdf&probelauf=true', $anfrage->getUri()->getQuery());
        self::assertSame('application/pdf', $anfrage->getHeaderLine('Content-Type'));
        self::assertSame('%PDF-1.7 erfunden', (string) $anfrage->getBody());
    }

    public function test_echtes_ablegen_verlangt_datei_id(): void
    {
        $escola = $this->escola(
            self::json(200, ['person_id' => 900001, 'ordner_id' => 4101, 'probelauf' => false, 'datei_id' => 77001]),
            self::json(200, ['person_id' => 900001, 'ordner_id' => 4101, 'probelauf' => false]),
            self::json(200, ['person_id' => 900001, 'ordner_id' => 4101, 'probelauf' => true]),
        );
        self::assertSame(77001, $escola->upload(self::SESSION, 900001, 4101, 'a.pdf', '%PDF-', false)['datei_id']);
        self::assertStringContainsString('probelauf=false', $this->anfrage(0)->getUri()->getQuery());
        foreach ([1, 2] as $_) {
            try {
                $escola->upload(self::SESSION, 900001, 4101, 'a.pdf', '%PDF-', false);
                self::fail('Ausnahme erwartet');
            } catch (ConnectorException $e) {
                self::assertSame('invalid_response', $e->errorCode);
            }
        }
    }

    public function test_dateiname_mit_pfad_wird_nicht_gesendet(): void
    {
        $escola = $this->escola();
        try {
            $escola->upload(self::SESSION, 900001, 4101, '../a.pdf', '%PDF-');
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('invalid_request', $e->errorCode);
        }
        self::assertSame([], $this->verlauf);
    }

    public function test_ungueltige_session_wird_nicht_gesendet(): void
    {
        $escola = $this->escola();
        try {
            $escola->folder("kurz\n", 900001);
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('session_expired', $e->errorCode);
        }
        self::assertSame([], $this->verlauf);
    }

    public function test_loeschen_mit_probelauf(): void
    {
        $this->escola(self::json(200, ['probelauf' => true]))->delete(self::SESSION, 900001, 77001);
        self::assertSame('DELETE', $this->anfrage()->getMethod());
        self::assertSame('/api/v1/students/900001/documents/77001', $this->anfrage()->getUri()->getPath());
        self::assertSame('probelauf=true', $this->anfrage()->getUri()->getQuery());
    }

    /** @return array<string, array{int, string}> */
    public static function fehlercodes(): array
    {
        return [
            '400' => [400, 'invalid_request'], '401' => [401, 'unauthorized'], '403' => [403, 'forbidden'],
            '404' => [404, 'not_found'], '422' => [422, 'invalid_request'], '429' => [429, 'rate_limited'],
            '503' => [503, 'session_expired'], '500' => [500, 'provider_error'],
        ];
    }

    #[DataProvider('fehlercodes')]
    public function test_fehlercode_je_status(int $status, string $code): void
    {
        try {
            $this->escola(self::fehler($status, ['detail' => 'Rumpf mit vertraulichem Inhalt']))->folder(self::SESSION, 900001);
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertSame($status, $e->status);
            self::assertSame('antwort-kennung-1', $e->requestId);
            self::assertSame('escola-dossier.folder', $e->operation);
            self::assertStringNotContainsString('vertraulich', $e->getMessage());
            self::assertStringNotContainsString(self::SESSION, $e->getMessage());
        }
    }

    public function test_login_fehler(): void
    {
        foreach ([401 => 'login_failed', 409 => 'login_not_possible'] as $status => $code) {
            try {
                $this->escola(self::fehler($status))->login('konto-erfunden', 'geheim-erfunden');
                self::fail('Ausnahme erwartet');
            } catch (ConnectorException $e) {
                self::assertSame($code, $e->errorCode);
                self::assertStringNotContainsString('geheim-erfunden', $e->getTraceAsString());
            }
        }
    }
}
