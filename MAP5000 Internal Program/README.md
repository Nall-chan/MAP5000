[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 Internprogramm <!-- omit in toc -->

Ein Internprogramm der Zentrale aktivieren und deaktivieren.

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

- Zeigt, ob ein Internprogramm (bis zu 14 je Zentrale) aktiv ist, und schaltet es.
- Liefert, ob das Internprogramm aktiviert werden kann und welche Geräte das verhindern.

> [!NOTE]
> Alarme eines Internprogramms meldet die Zentrale am Bereich, in dem der Melder liegt, nicht am Internprogramm. Vorfälle zeigt daher die Instanz [MAP5000 Bereich](../MAP5000%20Area/README.md).

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Eine verbundene Instanz [MAP5000 IO](../MAP5000%20IO/README.md).

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [MAP5000-Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

> [!TIP]
> Die Instanz am besten über den [MAP5000 Konfigurator](../MAP5000%20Configurator/README.md) anlegen.

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 Internal Program“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

![Konfiguration](imgs/config.png)

__Konfigurationsseite__:

| Eigenschaft              | Name | Typ    | Standardwert | Beschreibung                                                  |
| :----------------------- | :--- | :----- | :----------- | :------------------------------------------------------------ |
| SIID des Internprogramms | SIID | string |              | Kennung in der Zentrale, z. B. `internalprogram/1`            |

Schaltflächen: „Zustand lesen“ und „Aktivierungsinfo“ (zeigt, warum sich das Internprogramm nicht aktivieren lässt). Darunter das Testcenter mit den Statusvariablen der Instanz.

## 5. Statusvariablen

| Ident  | Name  | Typ     | Beschreibung                               |
| :----- | :---- | :------ | :----------------------------------------- |
| active | Aktiv | boolean | Internprogramm ist aktiv, bedienbar        |

## 6. Visualisierung

### Kachel Visualisierung

![Kachel](imgs/tile_list.png)

### WebFront Visualisierung

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

```php
bool MAP5000_RequestState(integer $InstanzID);
bool MAP5000_Activate(integer $InstanzID);
bool MAP5000_Deactivate(integer $InstanzID);
```

Liest den Zustand neu bzw. aktiviert oder deaktiviert das Internprogramm. Liefert `true`, wenn die Zentrale das Kommando angenommen hat; sonst wird der Grund ausgegeben (z. B. „Geräte nicht im Ruhezustand“).

```php
array|false MAP5000_GetArmingInfo(integer $InstanzID);
```

Liefert `activated`, `canBeActivated` und `deviceList` (URLs der Geräte, die das Aktivieren verhindern).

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
