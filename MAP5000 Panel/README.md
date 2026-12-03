[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 Zentrale <!-- omit in toc -->

Zustand der Zentrale: Failsafe, Errichtermodus, Konfigurationsstand, Firmware, Neustart.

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

- Zeigt den Zustand der Zentrale (Ressource `/panel`): Failsafe, Errichtermodus, Konfigurationsstand, Auslastung, bevorstehender Neustart, Modell, Seriennummer, Firmware, Zeitpunkte der letzten Konfigurations- und Benutzerdatenbank-Änderung, Grund des letzten Neustarts.
- Startet die Zentrale neu.
- Änderungen meldet die Zentrale per Ereignis.

> [!NOTE]
> Je IO gibt es genau eine Zentrale; die Instanz braucht keine SIID.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Eine verbundene Instanz [MAP5000 IO](../MAP5000%20IO/README.md).

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [MAP5000-Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

> [!TIP]
> Die Instanz am besten über den [MAP5000 Konfigurator](../MAP5000%20Configurator/README.md) anlegen.

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 Panel“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

![Konfiguration](imgs/config.png)

Die Instanz hat keine Eigenschaften. Die Schaltfläche „Zustand lesen“ liest den Zustand neu, „Zentrale neu starten“ startet die Zentrale nach einer Bestätigung neu. Darunter das Testcenter mit den Statusvariablen der Instanz.

## 5. Statusvariablen

| Ident             | Name                                   | Typ     | Beschreibung                                                             |
| :---------------- | :------------------------------------- | :------ | :----------------------------------------------------------------------- |
| failsafe          | Failsafe                               | boolean | Zentrale läuft im Failsafe-Modus                                         |
| installerMode     | Errichtermodus                         | boolean | Zentrale ist im Errichtermodus                                           |
| cfgStatus         | Konfigurationsstand                    | integer | 0 Standardkonfiguration, 1 aktuelle Konfiguration, 2 letzte gültige Konfiguration |
| isPanelLoaded     | Zentrale ausgelastet                   | boolean | Antworten der Zentrale können verzögert sein                             |
| restartImminent   | Neustart steht bevor                   | boolean | Zentrale ist überlastet und wird neu starten                             |
| modelName         | Modell                                 | string  | z. B. MAP5000-COM                                                        |
| udn               | Seriennummer                           | string  | z. B. 81123.74325266505                                                  |
| firmwareVersion   | Firmware-Version                       | string  | z. B. 1.4.0295                                                           |
| lastCfgUpdt       | Letzte Konfigurationsänderung          | integer | Zeitstempel                                                              |
| lastUserDbUpdt    | Letzte Änderung der Benutzerdatenbank  | integer | Zeitstempel                                                              |
| lastRestartReason | Grund des letzten Neustarts            | string  | Beschreibung und Zeitpunkt                                               |

Welche Variablen entstehen, hängt von der Firmware der Zentrale ab; ältere Firmware liefert weniger Felder.

## 6. Visualisierung

### Kachel Visualisierung

![Kachel](imgs/tile_list.png)

### WebFront Visualisierung

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

```php
bool MAP5000_RequestState(integer $InstanzID);
```

Liest den Zustand neu. Liefert `true`, wenn die Abfrage erfolgreich war.

```php
bool MAP5000_Restart(integer $InstanzID, bool $PersistData);
```

Startet die Zentrale neu. `$PersistData` `true` behält die gespeicherten Daten, `false` löscht alle von der Zentrale persistierten Daten. Liefert `true`, wenn die Zentrale das Kommando angenommen hat.

> [!CAUTION]
> Während des Neustarts sind alle Bereiche und Geräte nicht verfügbar. Der IO verbindet sich danach selbst neu.

Beispiel:

```php
MAP5000_Restart(12345, true);
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine bedienbaren Statusvariablen.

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
