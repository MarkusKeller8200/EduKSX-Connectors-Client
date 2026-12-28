# Changelog – EduKSX-Connectors-Client

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Neu

- Anmeldung mit dem eigenen Konto am öffentlichen Service der Connectors (#8): `PublicService` und `ServiceSession` mit zweitem
  Schritt, Restzeit, Abmelden, Basisdiensten und erweitertem Modus. Schreiben ist in der Vorgabe ein Probelauf, das Token steht nie in
  Meldungen und lässt sich nicht mit dem Objekt speichern. `ConnectorException` kennt neu `retryAfter`.
- Erste Fassung des Clients (EduKSX-Connectors #243): `ConnectorClient` (Aufruf, Schlüssel, `X-Request-Id`),
  `Profile` (Operationen und Fehlercodes aus den Profilen der Architektur), Abläufe `EscolaDossier` und
  `DeepsignSignature` mit Probelauf als Vorgabe, Prüfung der Webhook-Signatur.
