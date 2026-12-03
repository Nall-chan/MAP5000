[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 Gerät <!-- omit in toc -->

Ein Gerät der Zentrale: Melder, Ausgänge, Bedienteile, Netzteile, Batterien, LSN-Komponenten, Schlösser, Drucker, Übertragungsgeräte und überwachte Verbindungen.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Bildet jedes Gerät der Zentrale ab. Welche Variablen entstehen, bestimmt das Gerät: Ein Melder hat `Aktiv`, ein Ausgang `Ein`, ein Bedienteil `Aktiviert` und `Angemeldeter Benutzer`, ein Smartkey `Verriegelt`, `Benutzbar` und `Aktualisierung der Benutzerdaten`, ein Drucker `Abdeckung offen` und `Papier knapp`.
- Fasst alles in einem logischen `Status` zusammen (Ruhe, Ausgelöst, Gesperrt, Abgeschaltet, Störung, Alarm, Gehtest).
- Ordnet die Vorfälle der Zentrale dem auslösenden Gerät zu: Anzahl offener Vorfälle und letzter Vorfall (auf Wunsch zusätzlich `Alarm` und `Störung` als eigene Variablen).
- Eine Steuervariable `Betriebsart` (Normal, Abgeschaltet, Gesperrt, Deaktiviert) statt einzelner Schalter; dazu `Ein` für Ausgänge.
- Liest Diagnosedaten (letzter Gehtest) und die Firmware-Version von Bedienteil, LSN-Gateway, Netzteil und DE-Modul.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Eine verbundene Instanz [MAP5000 IO](../MAP5000%20IO/README.md).

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [MAP5000-Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

> [!TIP]
> Die Instanz am besten über den [MAP5000 Konfigurator](../MAP5000%20Configurator/README.md) anlegen. Er kennt alle Geräte der Zentrale samt Typ und Bereich.

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 Device“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

![Konfiguration](imgs/config.png)

__Konfigurationsseite__:

| Eigenschaft     | Name | Typ    | Standardwert | Beschreibung                                                           |
| :-------------- | :--- | :----- | :----------- | :--------------------------------------------------------------------- |
| SIID des Geräts | SIID | string |              | Kennung des Geräts in der Zentrale, z. B. `1.1.Point.21001.9`          |
| Einzelne Statusvariablen anlegen (Alarm, Störung, Betriebszustand) | DetailVariables | boolean | false | Legt zusätzlich zum Status die Variablen `Alarm`, `Störung` und `Betriebszustand` an, z. B. für Skripte oder Ereignisse, die einen einzelnen Wert brauchen. Beim Abwählen werden diese Variablen entfernt. |

Schaltflächen: „Zustand lesen“, „Vorfälle quittieren“ und „Vorfälle stumm“ (nur die von diesem Gerät ausgelösten), dazu „Diagnose“ (nur bei gehtestfähigen Geräten) und „Firmware-Version“ (nur bei Bedienteil, LSN-Gateway, DE-Modul und Netzteil); sie zeigen die Antwort der Zentrale an. Darunter das Testcenter mit den Statusvariablen der Instanz.

## 5. Statusvariablen

Begriffe: Die REST-API spricht englisch von `bypass` und `disable`; in RPS for MAP und am Bedienteil heißen die Funktionen anders. Das Modul verwendet die deutschen Bosch-Begriffe:

| Bosch (RPS, Bedienteil) | REST-API                          | Bedeutung                                                                                                   |
| :---------------------- | :-------------------------------- | :---------------------------------------------------------------------------------------------------------- |
| Abschalten              | `BYPASS` / `UNBYPASS`, `bypassed` | Nur bei in RPS „abschaltbaren“ Geräten. Das Gerät meldet nur noch nicht abschaltbare Vorfälle (z. B. Sabotage), damit der Bereich trotz Störung scharfgeschaltet werden kann. |
| Sperren                 | `DISABLE` / `ENABLE`, `enabled`   | Die Zentrale ignoriert alle Zustandsänderungen des Geräts, z. B. bei Defekt. Ein gesperrter Ausgang wird ausgeschaltet, ein gesperrtes Bedienteil abgemeldet. |
| Übergehen               | `bypassOffNormalDevices` beim Scharfschalten | Kein eigener Gerätezustand: Beim Zwangsscharfschalten übergeht die Zentrale alle gestörten, abschaltbaren Geräte nur für diese Scharfschaltung. |

Variablen entstehen erst, wenn die Zentrale das Feld für das Gerät liefert.

| Ident         | Name                              | Typ     | Geräte                         | Beschreibung                                                                                   |
| :------------ | :-------------------------------- | :------ | :----------------------------- | :--------------------------------------------------------------------------------------------- |
| State         | Status                            | integer | alle                           | 0 Ruhe, 1 Ausgelöst, 2 Gesperrt, 3 Abgeschaltet, 4 Störung, 5 Alarm, 6 Gehtest               |
| opState       | Betriebszustand                   | integer | alle, nur mit `DetailVariables` | 0 OK, 1 Initialisierung, 2 Programmierung, 3 Störung (im Status als „Störung“ enthalten)      |
| Mode          | Betriebsart                       | integer | fast alle                      | bedienbar: 0 Normal, 1 Abgeschaltet (nur in RPS abschaltbare Geräte), 2 Gesperrt, 3 Deaktiviert (nur Bedienteile). Gesperrte Geräte werden von der Zentrale ignoriert, abgeschaltete melden nur noch nicht abschaltbare Vorfälle (siehe Begriffe unter Statusvariablen). Der Wechsel sendet die nötige Folge von Kommandos. |
| active        | Zustand                           | boolean | Melder, Schlüsselschalter      | Logischer Zustand wie in der RPS-Diagnose: Ruhe / Ausgelöst (Kontakt offen, Melder ausgelöst, Schlüsselschalter betätigt). Bleibt auch bei Alarm oder gesperrtem Gerät der reine Melderzustand. |
| on            | Ein                               | boolean | Ausgänge                       | bedienbar                                                                                      |
| walktest      | Gehtest                           | integer | gehtestfähige Melder           | 0 keiner, 1 gestartet, 2 erfolgreich getestet                                                  |
| userID        | Angemeldeter Benutzer             | string  | Bedienteile                    | Benutzer-ID, leer wenn niemand angemeldet ist                                                  |
| locked        | Verriegelt                        | boolean | Blockschloss, Smartkey         |                                                                                                |
| usable        | Benutzbar                         | boolean | Blockschloss, Smartkey         | Schaltgerät kann den Bereich schalten                                                          |
| update        | Aktualisierung der Benutzerdaten  | integer | Smartkey                       | 0 aktuell, 1 empfohlen, 2 erforderlich, 3 wird aktualisiert                                    |
| coverOpen     | Abdeckung offen                   | boolean | Drucker                        |                                                                                                |
| paperLow      | Papier knapp                      | boolean | Drucker                        |                                                                                                |
| Alarm         | Alarm                             | boolean | alle, nur mit `DetailVariables` | Offener Vorfall vom Typ Alarm, den dieses Gerät ausgelöst hat (im Status enthalten)           |
| Trouble       | Störung                           | boolean | alle, nur mit `DetailVariables` | Offener Vorfall vom Typ Störung, den dieses Gerät ausgelöst hat (im Status enthalten)         |
| IncidentCount | Offene Vorfälle                   | integer | alle                           |                                                                                                |
| LastIncident  | Letzter Vorfall                   | string  | alle                           | Typ, Kategorie, Unterkategorie und Zeit; interne Vorfälle (API `extInc` false) mit Zusatz „(intern)“ |

Der Status 4 „Störung“ wird gesetzt, wenn der Betriebszustand nicht OK ist oder ein Vorfall vom Typ Störung vorliegt; „Alarm“ hat Vorrang vor allen anderen Zuständen.

## 6. Visualisierung

### Kachel Visualisierung

Melder:

![Kachel](imgs/tile_list.png)

Ausgang:

![Kachel Ausgang](imgs/tile_list_output.png)

### WebFront Visualisierung

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

```php
bool MAP5000_RequestState(integer $InstanzID);
```

Liest den Zustand neu. Liefert `true`, wenn die Abfrage erfolgreich war.

```php
bool MAP5000_SetMode(integer $InstanzID, integer $Mode);
```

Stellt die Betriebsart ein: `0` Normal, `1` Abgeschaltet, `2` Gesperrt, `3` Deaktiviert (nur Bedienteil). Das Modul sendet die dafür nötige Folge von Kommandos (z. B. von Abgeschaltet nach Abgeschaltet erst UNBYPASS, dann DISABLE). Liefert `false`, wenn das Gerät die Betriebsart nicht kennt oder die Zentrale ein Kommando ablehnt.

```php
bool MAP5000_Enable(integer $InstanzID);
bool MAP5000_Disable(integer $InstanzID);
```

Schaltet das Gerät ein bzw. ab. Nicht möglich im scharfen Bereich („Bereich ist scharf“) oder bei Geräten ohne Bereich.

```php
bool MAP5000_Bypass(integer $InstanzID);
bool MAP5000_Unbypass(integer $InstanzID);
```

Schaltet das Gerät ab (Bosch „Abschalten“, API `BYPASS`) bzw. hebt das Abschalten auf. Nur bei Geräten, die in RPS als abschaltbar konfiguriert sind; im scharfen Bereich nur, wenn RPS das erlaubt.

```php
bool MAP5000_SwitchOutput(integer $InstanzID, bool $State);
```

Schaltet einen Ausgang ein (`true`, Muster laut RPS) oder aus (`false`). Ein Ausgang, der wegen eines Vorfalls eingeschaltet wurde und per `false` ausgeschaltet wird, schaltet bei einem weiteren Vorfall gleichen Typs nicht erneut ein.

```php
bool MAP5000_Activate(integer $InstanzID);
bool MAP5000_Deactivate(integer $InstanzID);
```

Aktiviert bzw. deaktiviert ein Bedienteil (deaktiviert: Anzeige und LEDs aus, keine Bedienung).

```php
array|false MAP5000_Diagnose(integer $InstanzID);
```

Liefert für gehtestfähige Geräte `daysSinceLastActivity`, `lastWalktestDate` und `walktestRecommended`.

```php
string|false MAP5000_GetFirmwareVersion(integer $InstanzID);
```

Liefert die Firmware-Version (`MAJOR.MINOR.MICRO`) von Bedienteil, LSN-Gateway, Netzteil oder DE-Modul.

```php
bool MAP5000_HandleIncidents(integer $InstanzID);
bool MAP5000_SilenceIncidents(integer $InstanzID);
```

Quittiert nur die offenen Vorfälle, die dieses Gerät ausgelöst hat, bzw. schaltet deren Signalgeber stumm; andere Vorfälle des Bereichs bleiben unberührt. Auch als Schaltflächen im Formular. Die Zentrale lehnt das Quittieren ab, solange die Ursache ansteht (z. B. Deckel offen).

Alle Funktionen liefern `false`, wenn die Zentrale das Kommando ablehnt; der Grund wird ausgegeben.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

  IPS-Modul:  
  [Custom NC-SA](../LICENSE)
