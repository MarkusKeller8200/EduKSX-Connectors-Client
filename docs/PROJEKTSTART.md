# Projektstart – EduKSX-Connectors-Client

Stand: 2026-12-17 · Status: **OFFEN** – Grundgerüst erst nach Bestätigung durch Projektverantwortliche:r

Steckbrief aus der Start-Checkliste (`start.py --ziel …` im GitHub-Blueprint). Er ist die Grundlage für das Grundgerüst
und für die Konfiguration in `.github/blueprint.toml`. Änderungen hier festhalten und `start.py` erneut ausführen.

## Ziel

PHP-Client eduksx/connectors-client für die EduKSX-Connectors: Aufruf, Schlüssel, Probelauf, feste Fehlercodes und Nachverfolgung nach den Profilen «Escola-Dossier» und «Deepsign-Unterschrift» – für Entwickler:innen der Module.

**Nichtziele:**

- kein Dienst, keine eigene Datenhaltung und keine Oberfläche
- kein Fachcode einzelner Module
- keine Zugangsdaten und keine Personendaten im Repository

## Datenschutz

- Zielgruppe: nur intern
- Anwendbares Recht: DSG
- Daten: keine Personendaten · Schutzbedarf: **öffentlich**

Die Zuordnung ist eine Arbeitshilfe, keine Rechtsberatung; bei öffentlichen Organen die zuständige
Datenschutzstelle einbeziehen (z. B. Vorabkontrolle bzw. Datenschutz-Folgenabschätzung).

## Antworten

| Frage                                                                     | Antwort                                                                                                                                                                                                                             |
| ------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Wie heisst das Projekt (voller Name)?                                     | EduKSX-Connectors-Client                                                                                                                                                                                                            |
| Was soll das Projekt leisten, und für wen? (ein bis zwei Sätze)           | PHP-Client eduksx/connectors-client für die EduKSX-Connectors: Aufruf, Schlüssel, Probelauf, feste Fehlercodes und Nachverfolgung nach den Profilen «Escola-Dossier» und «Deepsign-Unterschrift» – für Entwickler:innen der Module. |
| Was gehört ausdrücklich nicht dazu (Nichtziele)?                          | kein Dienst, keine eigene Datenhaltung und keine Oberfläche, kein Fachcode einzelner Module, keine Zugangsdaten und keine Personendaten im Repository                                                                               |
| Welcher Kurzname soll in den Release-Titeln stehen?                       | EduKSX-Connectors-Client                                                                                                                                                                                                            |
| Ist es eine Web-Anwendung, eine Desktop-Anwendung oder beides?            | web                                                                                                                                                                                                                                 |
| Wer nutzt die Anwendung?                                                  | nur intern                                                                                                                                                                                                                          |
| Ist das Repository neu oder gibt es es schon?                             | neu                                                                                                                                                                                                                                 |
| Wer gibt Issues und Releases frei (Rolle genügt)?                         | Projektverantwortliche:r                                                                                                                                                                                                            |
| Arbeitest du allein oder im Team?                                         | allein                                                                                                                                                                                                                              |
| Ist das Repository öffentlich oder privat?                                | privat                                                                                                                                                                                                                              |
| Unter welcher Lizenz steht der Code?                                      | MIT                                                                                                                                                                                                                                 |
| Auf wen lautet die Lizenz?                                                | Markus Keller                                                                                                                                                                                                                       |
| Über welches Konto kann man das Projekt mit GitHub Sponsors unterstützen? | MarkusKeller8200                                                                                                                                                                                                                    |
| Und über welchen Namen bei Ko-fi?                                         | markussxch                                                                                                                                                                                                                          |
| In welchen Programmiersprachen wird entwickelt?                           | PHP                                                                                                                                                                                                                                 |
| Welcher Grundsatz gilt für Abhängigkeiten?                                | geprüfte Pakete                                                                                                                                                                                                                     |
| Wo läuft die Web-Anwendung?                                               | –                                                                                                                                                                                                                                   |
| Wie kommt die Anwendung zu den Nutzer:innen?                              | nur Quellcode                                                                                                                                                                                                                       |
| Welches Framework bzw. welche Grundlage?                                  | PHP 8.3+, Guzzle 7 (Paket, ohne Laravel)                                                                                                                                                                                            |
| Braucht es getrennte Umgebungen für Entwicklung, Test und Produktion?     | keine                                                                                                                                                                                                                               |
| Welche Daten verarbeitet die Anwendung?                                   | keine Personendaten                                                                                                                                                                                                                 |
| Welcher Schutzbedarf gilt für die Daten (Klassifizierung)?                | öffentlich                                                                                                                                                                                                                          |
| Welche Anmeldungen und Zugänge braucht es?                                | keine                                                                                                                                                                                                                               |
| Welche Topics (Schlagwörter) kommen zu «About»? Mindestens drei.          | eduksx, php, php-library, schule                                                                                                                                                                                                    |
| Welche Website steht bei «About»?                                         | automatisch                                                                                                                                                                                                                         |
| In welchen Sprachen wird die Oberfläche ausgeliefert?                     | de-CH                                                                                                                                                                                                                               |
| Gibt es Plugins oder Module mit eigener Version?                          | nein                                                                                                                                                                                                                                |
| Mit welchem Befehl laufen alle Prüfungen?                                 | composer ci:check                                                                                                                                                                                                                       |
| In welcher Datei steht die Versionsnummer?                                | VERSION                                                                                                                                                                                                                             |
| Mit welcher Version startet das Projekt?                                  | 0.1.0                                                                                                                                                                                                                               |
| Mit welchen KI-Agenten wird gearbeitet?                                   | Claude                                                                                                                                                                                                                              |
| Wie heisst der erste Meilenstein?                                         | 0.1.0 – Erste Fassung                                                                                                                                                                                                               |
| Übergabe und Projektstand auch als Kopie im Claude-Projekt führen?        | nein                                                                                                                                                                                                                                |
| Welche ersten Funktionen gehören in diesen Meilenstein?                   | ConnectorClient mit Schlüssel, X-Request-Id und festen Fehlercodes, Ablauf Escola-Dossier nach Profil, Ablauf Deepsign-Unterschrift nach Profil                                                                                     |

## Grundgerüst

Vorschlag für Aufbau, Ordner und erste Dateien – wird vor dem Anlegen mit Projektverantwortliche:r
abgestimmt (Status je Punkt: BESCHLOSSEN, EMPFOHLEN, OFFEN, ZU PRÜFEN):

| Punkt        | Vorschlag                                      | Status |
| ------------ | ---------------------------------------------- | ------ |
| Technik      | PHP · PHP 8.3+, Guzzle 7 (Paket, ohne Laravel) | OFFEN  |
| Ordner       | Quellcode, `tests/`, `docs/`                   | OFFEN  |
| Prüfungen    | `composer ci:check` (Workflow «pruefungen»)        | OFFEN  |
| Version      | `VERSION` mit 0.1.0                            | OFFEN  |
| Auslieferung | nur Quellcode                                  | OFFEN  |

## Erster Meilenstein: 0.1.0 – Erste Fassung

- [ ] ConnectorClient mit Schlüssel, X-Request-Id und festen Fehlercodes
- [ ] Ablauf Escola-Dossier nach Profil
- [ ] Ablauf Deepsign-Unterschrift nach Profil

Diese Punkte werden nach Bestätigung als Issues mit Testliste angelegt (vom Blueprint aus:
`python3 .github/blueprint/apply.py --ziel ../projekt --funktionen-anlegen`; bereits vorhandene Titel werden übersprungen).
