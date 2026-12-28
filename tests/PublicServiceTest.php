<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\Connection;
use EduKSX\ConnectorsClient\ConnectorClient;
use EduKSX\ConnectorsClient\ConnectorException;
use EduKSX\ConnectorsClient\PublicService;
use EduKSX\ConnectorsClient\ServiceSession;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

final class PublicServiceTest extends Fall
{
    private const TOKEN = 'eks_erfundenes-Token_0123456789abcdef';

    private const PASSWORT = 'erfundenes-Passwort';

    private function dienst(Response|\Throwable ...$antworten): PublicService
    {
        $this->verlauf = [];
        $stack = HandlerStack::create(new MockHandler(array_values($antworten)));
        $stack->push(Middleware::history($this->verlauf));

        return new PublicService(new ConnectorClient(Connection::withoutKey('https://dienst.example/'), new Client(['handler' => $stack])));
    }

    /** @param array<string, mixed> $mehr */
    private static function zustand(string $status = 'angemeldet', array $mehr = [], int $http = 200): Response
    {
        return self::json($http, $mehr + ['connector' => 'escola', 'art' => 'web', 'status' => $status, 'modus' => 'normal', 'rechte' => [],
            'ohne_anfrage_in' => 1800, 'spaetestens_in' => 28800]);
    }

    private static function neu(string $status = 'angemeldet', array $mehr = []): Response
    {
        return self::zustand($status, ['token' => self::TOKEN] + $mehr, 201);
    }

    private function sitzung(Response|\Throwable ...$antworten): ServiceSession
    {
        return $this->dienst(self::neu(), ...$antworten)->login('escola', ['benutzer' => 'lea', 'passwort' => self::PASSWORT]);
    }

    private static function erwartet(string $code, callable $aufruf): ConnectorException
    {
        try {
            $aufruf();
        } catch (ConnectorException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertStringNotContainsString(self::TOKEN, (string) $e);
            self::assertStringNotContainsString(self::PASSWORT, (string) $e);

            return $e;
        }
        self::fail('Ausnahme erwartet: '.$code);
    }

    public function test_anmelden_ohne_zweiten_schritt(): void
    {
        $s = $this->sitzung();
        $a = $this->anfrage();
        self::assertSame('https://dienst.example/api/v1/sessions', (string) $a->getUri());
        self::assertFalse($a->hasHeader('X-API-Key'));
        self::assertFalse($a->hasHeader('Authorization'));
        self::assertSame(['connector' => 'escola', 'art' => null, 'zugang' => ['benutzer' => 'lea', 'passwort' => self::PASSWORT], 'rechte' => [], 'modus' => 'normal'],
            json_decode((string) $a->getBody(), true));
        self::assertTrue($s->authenticated());
        self::assertSame([1800, 28800, 'escola', self::TOKEN], [$s->idleSeconds(), $s->remainingSeconds(), $s->connector(), $s->token()]);
        self::assertArrayNotHasKey('token', $s->state());
    }

    public function test_leerer_zugang_ist_ein_json_objekt(): void
    {
        $this->dienst(self::neu())->login('sbb');
        self::assertStringContainsString('"zugang":{}', (string) $this->anfrage()->getBody());
    }

    public function test_zweiter_schritt(): void
    {
        $methoden = ['methode' => 'totp', 'methoden' => [['id' => 'totp', 'label' => 'App'], ['id' => 'sms', 'label' => 'SMS']]];
        $s = $this->dienst(
            self::neu('2fa_erforderlich', $methoden), self::fehler(401), self::zustand('2fa_erforderlich', ['methode' => 'sms']),
            self::zustand('2fa_erforderlich'), self::zustand('2fa_erforderlich'), self::zustand('2fa_erforderlich'), self::zustand(),
        )->login('escola', ['benutzer' => 'lea']);

        self::assertTrue($s->needsTwoFactor());
        self::assertSame(['totp', 'sms'], array_column($s->twoFactorMethods(), 'id'));
        self::erwartet(ConnectorException::LOGIN_INCOMPLETE, fn () => $s->users());
        self::erwartet(ConnectorException::CODE_INVALID, fn () => $s->twoFactor('000000'));
        self::assertSame('sms', $s->chooseTwoFactorMethod('sms')->state()['methode']);
        self::assertCount(2, $s->twoFactorMethods());  // bleiben bekannt
        $s->resendCode()->requestAppConfirmation();
        self::assertFalse($s->appConfirmed());
        self::assertTrue($s->twoFactor('123456')->authenticated());
        self::assertSame([], $s->twoFactorMethods());

        $wege = array_map(fn (array $v): string => $v['request']->getMethod().' '.$v['request']->getUri()->getPath(), $this->verlauf);
        $z = '/api/v1/sessions/current/2fa';
        self::assertSame(['POST /api/v1/sessions', "POST $z", "POST $z/method", "POST $z/resend", "POST $z/app", "GET $z/app", "POST $z"], $wege);
        self::assertSame('Bearer '.self::TOKEN, $this->anfrage(6)->getHeaderLine('Authorization'));
    }

    public function test_microsoft_konto_geht_nur_im_browser(): void
    {
        $d = $this->dienst(self::neu('weiterleitung_erforderlich', ['weiterleitung' => 'https://login.example/']), new Response(204));
        self::erwartet(ConnectorException::LOGIN_NOT_POSSIBLE, fn () => $d->login('entra', way: 'microsoft'));
        self::assertSame('DELETE', $this->anfrage(1)->getMethod());
    }

    /** @return array<string, array{Response, string}> */
    public static function anmeldefehler(): array
    {
        return [
            'falsches Passwort' => [self::fehler(401), 'login_failed'],
            'Angaben fehlen' => [self::fehler(400), 'invalid_request'],
            'Schule nicht freigegeben' => [self::fehler(403), 'forbidden'],
            'System unbekannt' => [self::fehler(404), 'not_found'],
            'gebremst' => [self::fehler(429), 'rate_limited'],
            'Fremdsystem weg' => [self::fehler(502), 'provider_error'],
            'ohne Token' => [self::zustand(http: 201), 'invalid_response'],
            'Token mit Zeilenumbruch' => [self::zustand('angemeldet', ['token' => self::TOKEN."\n"], 201), 'invalid_response'],
            'fremder Connector-Name' => [self::json(201, ['token' => self::TOKEN, 'status' => 'angemeldet', 'connector' => '../x']), 'invalid_response'],
            'kein JSON' => [new Response(201, [], 'x'), 'invalid_response'],
        ];
    }

    #[DataProvider('anmeldefehler')]
    public function test_fehler_bei_der_anmeldung(Response $antwort, string $code): void
    {
        $d = $this->dienst($antwort);
        self::erwartet($code, fn () => $d->login('escola', ['passwort' => self::PASSWORT]));
    }

    public function test_wartezeit(): void
    {
        $d = $this->dienst(self::json(429, [], ['Retry-After' => '840']));
        self::assertSame(840, self::erwartet('rate_limited', fn () => $d->login('escola'))->retryAfter);
    }

    public function test_abgelaufene_sitzung_und_401_des_fremdsystems(): void
    {
        $s = $this->sitzung(self::fehler(401), self::json(401, [], ['WWW-Authenticate' => 'Bearer']));
        self::erwartet('unauthorized', fn () => $s->users());
        self::erwartet(ConnectorException::SESSION_EXPIRED, fn () => $s->users());
    }

    public function test_abmelden_verwirft_das_token(): void
    {
        $s = $this->sitzung(new Response(204));
        $s->logout();
        self::assertSame(['', false], [$s->token(), $s->authenticated()]);
        self::erwartet(ConnectorException::SESSION_EXPIRED, fn () => $s->users());
        self::erwartet(ConnectorException::SESSION_EXPIRED, fn () => $s->refresh());
        self::assertCount(2, $this->verlauf);  // ohne Token geht nichts mehr hinaus

        $s = $this->sitzung(self::json(401, [], ['WWW-Authenticate' => 'Bearer']));
        $s->logout();
        self::assertSame('', $s->token());
    }

    public function test_fortsetzen(): void
    {
        $s = $this->dienst(self::zustand('angemeldet', ['spaetestens_in' => 60]))->resume(self::TOKEN);
        self::assertSame(60, $s->remainingSeconds());
        self::assertSame('Bearer '.self::TOKEN, $this->anfrage()->getHeaderLine('Authorization'));
        $d = $this->dienst();
        self::erwartet(ConnectorException::SESSION_EXPIRED, fn () => $d->resume("eks_x\r\nX-Fremd: 1"));
    }

    public function test_basisdienste_lesen(): void
    {
        $leer = fn (string $feld, array $zeilen = []): Response => self::json(200, ['connector' => 'escola', 'anzahl' => count($zeilen), 'gekuerzt' => false, $feld => $zeilen]);
        $s = $this->sitzung(
            $leer('personen', [['id' => '1', 'nachname' => 'Muster']]), $leer('gruppen'), $leer('personen'), $leer('dokumente'),
            new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4'), $leer('geraete'), $leer('dienste'), $leer('termine'),
        );
        self::assertSame('Muster', $s->users('Muster', 'schueler', 10)['personen'][0]['nachname']);
        $s->groups();
        $s->groupMembers('A 1/b');
        $s->documents('650', '7');
        self::assertSame('%PDF-1.4', $s->document('9', '650')->body);
        $s->devices('iPad');
        $s->services();
        $s->lookup('holidays', ['kanton' => 'ZH']);
        $b = '/api/v1/services';
        self::assertSame([
            "$b/users?q=Muster&art=schueler&limit=10", "$b/groups", "$b/groups/A%201%2Fb/members", "$b/documents?person=650&ordner=7",
            "$b/documents/9/content?person=650", "$b/devices?q=iPad", $b, "$b/holidays?kanton=ZH",
        ], array_map(fn (array $v): string => $v['request']->getRequestTarget(), array_slice($this->verlauf, 1)));
    }

    public function test_liste_ohne_das_feld_ist_ungueltig(): void
    {
        $s = $this->sitzung(self::json(200, ['connector' => 'escola']), self::json(200, ['personen' => ['x']]));
        self::erwartet('invalid_response', fn () => $s->users());
        self::erwartet('invalid_response', fn () => $s->users());
    }

    public function test_schreiben_ist_zuerst_ein_probelauf(): void
    {
        $s = $this->sitzung(self::json(200, ['angelegt' => false]), self::json(201, ['angelegt' => true]), self::json(200, ['abgelegt' => false]), self::json(201, ['abgelegt' => true]));
        $s->createUser(['vorname' => 'Lea', 'nachname' => 'Muster']);
        self::assertTrue($s->createUser(['vorname' => 'Lea', 'nachname' => 'Muster'], dryRun: false)['angelegt']);
        $s->uploadDocument('test.pdf', '%PDF', '650');
        $s->uploadDocument('test.pdf', '%PDF', '650', dryRun: false, contentType: 'application/pdf');
        self::assertSame(['probelauf=true', 'probelauf=false', 'person=650&probelauf=true', 'person=650&probelauf=false'],
            array_map(fn (array $v): string => $v['request']->getUri()->getQuery(), array_slice($this->verlauf, 1)));
        self::assertStringContainsString('filename="test.pdf"', (string) $this->anfrage(4)->getBody());
    }

    public function test_geschrieben_trotz_probelauf_faellt_auf(): void
    {
        $s = $this->sitzung(self::json(201, ['angelegt' => true]));
        self::erwartet('invalid_response', fn () => $s->createUser(['vorname' => 'Lea']));
    }

    public function test_ungueltige_datei_geht_nicht_hinaus(): void
    {
        $s = $this->sitzung();
        foreach ([['', 'x'], ['a.pdf', ''], ['../a.pdf', 'x'], ["a\r\n.pdf", 'x'], ['a".pdf', 'x']] as [$name, $inhalt]) {
            self::erwartet('invalid_request', fn () => $s->uploadDocument($name, $inhalt));
        }
        self::erwartet('invalid_request', fn () => $s->uploadDocument('a.pdf', 'x', contentType: "text/plain\r\nX: 1"));
        self::assertCount(1, $this->verlauf);
    }

    public function test_erweiterter_modus(): void
    {
        $s = $this->sitzung(self::zustand('angemeldet', ['modus' => 'erweitert']), self::json(200, []), self::json(200, []), self::json(200, []), self::fehler(403));
        $s->advanced()->call('get', '/api/v1/classes', ['aktiv' => true]);
        $s->call('POST', '/api/v1/classes', json: ['name' => 'A1a']);
        $s->call('DELETE', '/api/v1/classes/1', dryRun: false);
        self::assertSame(['PATCH /api/v1/sessions/current', 'GET /escola/api/v1/classes?aktiv=true', 'POST /escola/api/v1/classes?probelauf=true', 'DELETE /escola/api/v1/classes/1?probelauf=false'],
            array_map(fn (array $v): string => $v['request']->getMethod().' '.$v['request']->getRequestTarget(), array_slice($this->verlauf, 1)));
        self::erwartet('forbidden', fn () => $s->call('GET', '/api/v1/persons'));
    }

    public function test_fremde_pfade_und_probelauf_in_der_abfrage(): void
    {
        $s = $this->sitzung();
        foreach (['/cmi/api/v1/x', '/api/v1/../../cmi/api/v1/x', '/api/v1/%2e%2e/x', '/api/v1/x?probelauf=false', '/api/v1/x#y', '//evil.example/api/v1/x', "/api/v1/x\n"] as $pfad) {
            self::erwartet('invalid_request', fn () => $s->call('GET', $pfad));
        }
        self::erwartet('invalid_request', fn () => $s->call('POST', '/api/v1/x', ['probelauf' => false]));
        self::erwartet('invalid_request', fn () => $s->call('TRACE', '/api/v1/x'));
        self::erwartet('invalid_request', fn () => $s->lookup('users'));
        self::erwartet('invalid_request', fn () => $s->groupMembers('..'));
        self::assertCount(1, $this->verlauf);
    }

    public function test_token_nicht_in_ausgabe_oder_ablage(): void
    {
        $s = $this->sitzung();
        self::assertStringNotContainsString(self::TOKEN, print_r($s, true));
        $this->expectException(LogicException::class);
        serialize($s);
    }

    /** @return array<string, array{string, bool}> */
    public static function adressen(): array
    {
        return [
            'https' => ['https://dienst.example', true], 'eigener Rechner' => ['http://localhost:8096', true],
            'http' => ['http://dienst.example', false], 'leer' => ['', false], 'ohne Schema' => ['dienst.example', false],
            'mit Konto' => ['https://a:b@dienst.example', false], 'getarnt' => ['http://localhost.example', false],
        ];
    }

    #[DataProvider('adressen')]
    public function test_nur_verschluesselt_oder_lokal(string $adresse, bool $erlaubt): void
    {
        $http = new Client(['handler' => new MockHandler([self::json(200, ['connectors' => []])])]);
        $d = new PublicService(new ConnectorClient(Connection::withoutKey($adresse), $http));
        if ($erlaubt) {
            self::assertSame([], $d->connectors());
        } else {
            self::erwartet(ConnectorException::NOT_CONFIGURED, fn () => $d->connectors());
        }
    }

    public function test_schluessel_des_connector_servers_geht_nie_an_den_service(): void
    {
        $d = new PublicService(new ConnectorClient(new Connection('https://dienst.example', self::KEY)));
        self::erwartet(ConnectorException::NOT_CONFIGURED, fn () => $d->connectors());
    }
}
