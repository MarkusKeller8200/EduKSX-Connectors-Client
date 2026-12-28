# Übergabe an einen neuen Chat – EduKSX-Connectors-Client

Stand: **2026-12-17 (22:45)** – Blueprint 0.14.0 angewendet, erste Fassung des Clients auf `main` (EduKSX-Connectors #243), Repository öffentlich und auf Packagist (`dev-main`), noch kein Release; Meilenstein «0.1.0 – Erste Fassung».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen, spätestens wenn in einem Chat oder Thread alles erledigt ist –
danach wird er geschlossen.

## Start nächster Chat (Übergabe JJJJ-MM-TT, hh:mm)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → passende `KONZEPT-*.md`.

**Stand Code und CI**

- `main` = `abc1234` (kurz, was der letzte Commit war). Arbeitsbaum sauber? CI auf `main` grün?
- Letztes Release **v0.1.0** (Datum). Release in Arbeit? Nächstes nur auf ausdrückliche Freigabe.
- Prüfen: `composer ci:check` (Anzahl Tests, Dauer); weitere Prüfungen mit Befehl.

**Offene Issues und ihr Status**

| Issue | Meilenstein   | Status         | Inhalt / Testliste                                               |
| ----- | ------------- | -------------- | ---------------------------------------------------------------- |
| #1    | 0.2.0 – Thema | `_3 Beta-Test` | was zu testen ist                                                |
| #2    | Funktionen    | `_1 bereit`    | **nicht umgesetzt** – erst auf Wort von Projektverantwortliche:r |

Schliessen erst nach «getestet ok» bzw. abgehakter Testliste.

**Hinweise für die Arbeit**

- Werkzeuge, Testdaten, Stolpersteine (z. B. Cache, Zugänge, was nur von Hand geht).

**Arbeitsregeln** (siehe AGENTS.md)

- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-28 (01:10–) – Anmeldung am öffentlichen Service (#8)

- `PublicService` und `ServiceSession` umgesetzt, gegen den echten Service (`server/dienst`) mit nachgebautem Escola und Entra
  durchgespielt. Status: Im Test.
- Mit echten Konten nicht geprüft. Status: Offen.
- Module von EduKSX verwenden den Service nicht, nur den internen Connector-Server (EduKSX-Architektur #419). Status: Erledigt.
- Weiterhin offen: fehlende Aufrufe für die Registry (#10, `triage`), erste Version 0.1.0. Status: Offen.

### Sitzung JJJJ-MM-TT (hh:mm–) – Thema

- …

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.
