<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\ConnectorException;
use EduKSX\ConnectorsClient\DeepsignSignature;
use GuzzleHttp\Psr7\Response;

final class DeepsignSignatureTest extends Fall
{
    private const ORDER = [
        'titel' => 'Übertrittsformular – Ref. 3F2A', 'referenz' => '3f2a9c1e', 'starten' => true,
        'unterzeichnende' => [['email' => 'erste.unterschrift@schule.example', 'reihenfolge' => 1]],
    ];

    private const ID = '0b6e2f7a-1c3d-4e5f-8a9b-0c1d2e3f4a5b';

    private function deepsign(Response ...$antworten): DeepsignSignature
    {
        return new DeepsignSignature($this->client(...$antworten));
    }

    public function test_anlegen_im_probelauf(): void
    {
        $daten = $this->deepsign(self::json(200, ['probelauf' => true, 'bytes' => 17]))->create(self::ORDER, '%PDF-1.7 erfunden');

        self::assertTrue($daten['probelauf']);
        $anfrage = $this->anfrage();
        self::assertSame('/api/v1/documents', $anfrage->getUri()->getPath());
        self::assertSame('probelauf=true', $anfrage->getUri()->getQuery());
        self::assertStringStartsWith('multipart/form-data', $anfrage->getHeaderLine('Content-Type'));
        $rumpf = (string) $anfrage->getBody();
        self::assertStringContainsString('name="datei"; filename="dokument.pdf"', $rumpf);
        self::assertStringContainsString('name="auftrag"', $rumpf);
        self::assertStringContainsString('"titel":"Übertrittsformular – Ref. 3F2A"', $rumpf);
    }

    public function test_echtes_anlegen(): void
    {
        $antwort = ['probelauf' => false, 'dokument_id' => self::ID, 'vollstaendig' => true, 'unterzeichnende' => [['nr' => 1, 'signee_id' => 's-1001']]];
        $daten = $this->deepsign(self::json(201, $antwort))->create(self::ORDER, '%PDF-', false);
        self::assertSame(self::ID, $daten['dokument_id']);
        self::assertSame('', $this->anfrage()->getUri()->getQuery());
    }

    public function test_probelauf_antwort_bei_echtem_anlegen_ist_ungueltig(): void
    {
        $this->expectExceptionObject(new ConnectorException('invalid_response', 'deepsign-signature.create', 200, 'antwort-kennung-1'));
        $this->deepsign(self::json(200, ['probelauf' => true]))->create(self::ORDER, '%PDF-', false);
    }

    public function test_unvollstaendig_ist_409(): void
    {
        try {
            $this->deepsign(self::fehler(409, ['vollstaendig' => false]))->create(self::ORDER, '%PDF-', false);
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('incomplete', $e->errorCode);
        }
    }

    public function test_auftrag_ohne_unterzeichnende_wird_nicht_gesendet(): void
    {
        $deepsign = $this->deepsign();
        try {
            $deepsign->create(['titel' => 'Formular Ref. 7B1C', 'unterzeichnende' => []], '%PDF-');
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('invalid_request', $e->errorCode);
        }
        self::assertSame([], $this->verlauf);
    }

    public function test_stand(): void
    {
        $daten = $this->deepsign(self::json(200, ['dokument_id' => self::ID, 'status' => 'zur_unterschrift', 'unterzeichnende' => []]))->status(self::ID);
        self::assertSame('zur_unterschrift', $daten['status']);
        self::assertSame('/api/v1/documents/'.self::ID, $this->anfrage()->getUri()->getPath());
    }

    public function test_ungueltige_kennung_wird_nicht_gesendet(): void
    {
        $deepsign = $this->deepsign();
        try {
            $deepsign->status('../x');
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('invalid_request', $e->errorCode);
        }
        self::assertSame([], $this->verlauf);
    }

    public function test_unterschriebenes_pdf_mit_pruefsumme(): void
    {
        $pdf = '%PDF-1.7 unterschrieben, erfunden';
        $gut = new Response(200, ['Content-Type' => 'application/pdf', 'X-Sha256' => hash('sha256', $pdf)], $pdf);
        $falsch = new Response(200, ['Content-Type' => 'application/pdf', 'X-Sha256' => str_repeat('0', 64)], $pdf);
        $keinPdf = new Response(200, ['Content-Type' => 'application/pdf', 'X-Sha256' => hash('sha256', 'x')], 'x');
        $deepsign = $this->deepsign($gut, $falsch, $keinPdf);

        self::assertSame($pdf, $deepsign->signed(self::ID));
        self::assertSame('application/pdf', $this->anfrage()->getHeaderLine('Accept'));
        foreach (['hash_mismatch', 'invalid_response'] as $code) {
            try {
                $deepsign->signed(self::ID);
                self::fail('Ausnahme erwartet');
            } catch (ConnectorException $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_zurueckziehen_und_loeschen(): void
    {
        $deepsign = $this->deepsign(self::json(200, ['probelauf' => true]), self::json(200, ['probelauf' => false]), self::fehler(404));
        $deepsign->withdraw(self::ID);
        $deepsign->delete(self::ID, false);
        self::assertSame('POST', $this->anfrage(0)->getMethod());
        self::assertSame('/api/v1/documents/'.self::ID.'/withdraw', $this->anfrage(0)->getUri()->getPath());
        self::assertSame('probelauf=true', $this->anfrage(0)->getUri()->getQuery());
        self::assertSame('DELETE', $this->anfrage(1)->getMethod());
        self::assertSame('', $this->anfrage(1)->getUri()->getQuery());
        try {
            $deepsign->delete(self::ID, false);
            self::fail('Ausnahme erwartet');
        } catch (ConnectorException $e) {
            self::assertSame('not_found', $e->errorCode);
        }
    }

    public function test_webhook_signatur(): void
    {
        $rumpf = '{"event":"document-completed"}';
        $geheim = 'webhook-geheimnis-erfunden';
        $signatur = hash_hmac('sha256', $rumpf, $geheim);
        self::assertTrue(DeepsignSignature::verifyWebhook($rumpf, $signatur, $geheim));
        self::assertTrue(DeepsignSignature::verifyWebhook($rumpf, 'sha256='.strtoupper($signatur), $geheim));
        self::assertFalse(DeepsignSignature::verifyWebhook($rumpf.' ', $signatur, $geheim));
        self::assertFalse(DeepsignSignature::verifyWebhook($rumpf, $signatur, ''));
        self::assertFalse(DeepsignSignature::verifyWebhook($rumpf, 'kein-hex', $geheim));
    }
}
