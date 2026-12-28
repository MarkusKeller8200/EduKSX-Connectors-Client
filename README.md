# EduKSX-Connectors-Client
PHP-Client für die [EduKSX-Connectors](https://github.com/MarkusKeller8200/EduKSX-Connectors). Er deckt Aufruf,
Schlüssel, Probelauf, Fehlercodes und Nachverfolgung ab und kennt die zwei Abläufe, die ein Modul heute braucht:

- **Escola-Dossier:** ein Dokument ins Dossier einer Schülerin oder eines Schülers legen.
- **Deepsign-Unterschrift:** ein PDF zur digitalen Unterschrift geben.

Grundlage sind die Profile aus EduKSX-Architektur (`spec/v1/connector-profile-*.schema.json`, Festlegung SP10) zum
Vertrag 2.x der Connectors. Die Profile liegen unverändert unter `resources/spec`.

Stand: erste Fassung, auf Packagist als `dev-main` abrufbar, noch ohne Version; am echten System nicht geprüft.

## Einbinden

```bash
composer require eduksx/connectors-client
```

Verlangt PHP 8.3 oder neuer und Guzzle 7. Das Paket braucht kein Laravel.

## Verwenden

```php
use EduKSX\ConnectorsClient\Connection;
use EduKSX\ConnectorsClient\ConnectorClient;
use EduKSX\ConnectorsClient\ConnectorException;
use EduKSX\ConnectorsClient\EscolaDossier;

$escola = new EscolaDossier(new ConnectorClient(new Connection($adresse, $schluessel)));

try {
    $anmeldung = $escola->login($konto, $passwort);          // danach bei Bedarf twoFactor()
    $ordner = $escola->folder($anmeldung['session'], $personId);
    // Vorgabe ist der Probelauf: Es wird nichts geschrieben.
    $escola->upload($anmeldung['session'], $personId, $ordner['id'], 'formular-ref-3f2a.pdf', $pdf);
    // Echtes Schreiben nur ausdrücklich:
    $escola->upload($anmeldung['session'], $personId, $ordner['id'], 'formular-ref-3f2a.pdf', $pdf, dryRun: false);
} catch (ConnectorException $e) {
    // $e->errorCode, $e->status, $e->requestId, $e->operation
}
```

`DeepsignSignature` bietet `create`, `status`, `signed`, `withdraw`, `delete` und `verifyWebhook`.

## Öffentlicher Service: Anmeldung mit dem eigenen Konto

`PublicService` spricht mit dem öffentlichen Service der Connectors
([Anleitung](https://github.com/MarkusKeller8200/EduKSX-Connectors/blob/main/docs/OEFFENTLICHER-SERVICE.md)). Eine Person meldet
sich mit ihrem Konto am Fremdsystem an und erhält ein Sitzungstoken; ein Schlüssel ist nicht nötig. Das ist für eigene
Programme gedacht: Module von EduKSX verwenden weiterhin den internen Connector-Server (EduKSX-Architektur, `KONZEPT-PLATTFORM.md`).

```php
use EduKSX\ConnectorsClient\PublicService;

$service = new PublicService('http://localhost:8096');      // sonst nur https
$sitzung = $service->login('escola', ['base_url' => $adresse, 'benutzer' => $konto, 'passwort' => $passwort], ['dokumente']);
if ($sitzung->needsTwoFactor()) {
    $sitzung->twoFactor($code);                             // oder requestAppConfirmation() und appConfirmed()
}
$personen = $sitzung->users('Muster')['personen'];
$pdf = $sitzung->document($dokumentId, $personId)->body;

$sitzung->advanced();                                       // erweiterter Modus: jeder Endpunkt des Systems
$klassen = $sitzung->call('GET', '/api/v1/classes')->json();
$sitzung->logout();
```

- **Rechte:** Ohne Angabe darf die Sitzung nur lesen. `dokumente`, `schreiben`, `loeschen`, `versand` und `schuetzenswert` wählt
  man bei der Anmeldung; später lassen sie sich mit `keepRights()` nur noch abgeben.
- **Schreiben** ist in der Vorgabe ein Probelauf, auch bei `call()`. Echt schreibt erst `dryRun: false`.
- **Token:** `token()` gehört nur in die eigene Sitzung der angemeldeten Person, nie in Datenbank, Warteschlange oder
  Protokoll. `resume($token)` setzt sie fort. Das Objekt selbst lässt sich nicht serialisieren.
- **Dauer:** 30 Minuten ohne Aufruf, höchstens 8 Stunden (`idleSeconds()`, `remainingSeconds()`). Danach kommt `session_expired`.
- Die Anmeldung mit dem Microsoft-Konto geht nur im Browser und ergibt hier `login_not_possible`.

## Fehlercodes

Die Connectors liefern keinen eigenen Code. Der Client ordnet den HTTP-Status je Operation einem festen Code zu, so
wie es das Profil vorgibt.

| Code | Bedeutung |
| --- | --- |
| `invalid_request` | 400 oder 422, oder die Eingabe wurde schon im Client abgewiesen |
| `unauthorized` | 401, Schlüssel fehlt oder ist falsch |
| `forbidden` | 403, Schalter am Connector aus |
| `not_found` | 404 |
| `rate_limited` | 429; beim Service nennt `retryAfter` die Wartezeit in Sekunden |
| `session_expired` | Sitzung abgelaufen oder Token ungültig |
| `login_failed`, `login_not_possible`, `code_invalid` | Escola und Service: Anmeldung |
| `incomplete`, `conflict` | Deepsign: 409 beim Anlegen bzw. bei den übrigen Operationen |
| `not_configured` | Adresse oder Schlüssel fehlt, oder der Connector meldet 501 |
| `unreachable` | Connector nicht erreichbar |
| `invalid_response` | Antwort entspricht nicht dem Profil |
| `hash_mismatch` | Prüfsumme des unterschriebenen PDF stimmt nicht |
| `login_incomplete` | Service: zweiter Schritt fehlt noch |
| `not_supported` | Service: Diese Aufgabe gibt es für das System nicht (501) |
| `provider_error` | alles Übrige |

## Datenschutz

- Der Client speichert nichts und protokolliert nichts.
- Meldungen der Ausnahmen enthalten nie den Rumpf einer Antwort, nie den Schlüssel und nie das Token der Sitzung.
  Schlüssel, Passwort, Code und Token sind als `#[SensitiveParameter]` markiert und fehlen in Stacktraces.
- Zur Laufzeit gehen Personendaten durch die Aufrufe (PDF, Nummer der Person, E-Mail-Adressen der Unterzeichnenden).
  Das aufrufende Modul hält sie aus Protokollen heraus. Titel, Referenz und Dateiname bleiben neutral (keine Namen).
- Zur Nachverfolgung dient allein `requestId` (`X-Request-Id`).
- Tests und Beispiele verwenden nur erfundene Werte.

## Entwickeln

```bash
composer install
composer ci:check   # Pint, PHPStan (Stufe 8) und PHPUnit
```

## Offene Punkte

| Punkt | Status |
| --- | --- |
| Erste Fassung mit Tests gegen eine Attrappe | Im Test |
| GitHub-Blueprint 0.14.0 angewendet (Dateien, Labels, Meilensteine) | Erledigt |
| Standard-Branch `main`, Repository öffentlich (17.12.2026) | Erledigt |
| Übrige Einstellungen des Repositorys (Rulesets, Themen, Actions, Dependabot): Secret `BLUEPRINT_ADMIN_TOKEN` setzen und Workflow «Einstellungen anwenden» starten | Offen |
| Lizenz MIT wie `eduksx/core` (mit dem Steckbrief bestätigt) | Erledigt |
| Pint und PHPStan (Stufe 8) laufen im Prüfbefehl `composer ci:check` | Im Test |
| Anmeldung mit Sitzungstoken am öffentlichen Service (#8), gegen den echten Service mit nachgebauten Fremdsystemen geprüft | Im Test |
| Prüfung am echten System (EduKSX-Connectors #279, #280) | Offen |
| Auf Packagist eingereicht, wird automatisch nachgeführt (17.12.2026) | Erledigt |
| Erste Version 0.1.0 nach Release-Freigabe | Offen |
| Registry stellt auf den Client um (Schritt 9 im Plan, braucht zuerst EduKSX-Registry #371) | Offen |

## Mitmachen

Fehler, Verbesserungen und Ideen bitte über die Issue-Formulare melden. Wie Meldungen freigegeben und umgesetzt
werden, steht in [CONTRIBUTING.md](CONTRIBUTING.md) und [docs/GITHUB-ABLAUF.md](docs/GITHUB-ABLAUF.md).
Sicherheitslücken bitte nicht öffentlich melden, sondern wie in [SECURITY.md](SECURITY.md) beschrieben.

## Versionen

Änderungen stehen im [CHANGELOG.md](CHANGELOG.md). Releases entstehen nach Freigabe automatisch (`VERSION`,
Workflow `release.yml`).

## Unterstützen

[![GitHub Sponsors](docs/unterstuetzen-github-sponsors.svg)](https://github.com/sponsors/MarkusKeller8200)
[![Unterstützen auf Ko-fi](docs/unterstuetzen-ko-fi.svg)](https://ko-fi.com/markussxch)

Weitere Wege, auch ohne Geld: [docs/UNTERSTUETZEN.md](docs/UNTERSTUETZEN.md)
