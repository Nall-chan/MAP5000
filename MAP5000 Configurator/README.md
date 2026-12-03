[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 Konfigurator <!-- omit in toc -->

Legt die Instanzen für Zentrale, Bereiche, Internprogramme und Geräte einer MAP5000 an.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Liest die Konfiguration der Zentrale (Bereiche, Internprogramme, Geräte und ihre Zuordnung).
- Zeigt sie als Baum: die Zentrale, jeder Bereich mit seinen Geräten, die Internprogramme sowie Geräte ohne Bereich (Netzteile, Batterien, LSN-Komponenten, überwachte Verbindungen).
- Legt die passende Instanz je Eintrag an und übernimmt den Namen aus RPS for MAP.
- Zeigt vorhandene Instanzen, auch solche, die die Zentrale nicht mehr kennt oder die mit einem falschen Modul angelegt wurden.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Eine verbundene Instanz [MAP5000 IO](../MAP5000%20IO/README.md).

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [MAP5000-Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 Konfigurator“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

![Instanz hinzufügen](../imgs/create.png)

Symcon legt dabei die IO-Instanz an, in der Host und Zugangsdaten eingetragen werden. Der Konfigurator hat keine eigenen Eigenschaften.

![Konfigurator](imgs/config.png)

| Spalte | Beschreibung                                                                    |
| :----- | :------------------------------------------------------------------------------ |
| Name   | Name aus RPS for MAP bzw. der vorhandenen Instanz                               |
| Typ    | Zentrale, Zentralenbereich, Bereich, Internprogramm oder Gerätetyp (z. B. Melder (Bewegungsmelder)) |
| SIID   | Kennung der Ressource in der Zentrale, z. B. `1.1.Area.2.1`                    |

## 5. Statusvariablen

Der Konfigurator hat keine Statusvariablen.

## 6. Visualisierung

Der Konfigurator hat keine Visualisierung.

## 7. PHP-Befehlsreferenz

Der Konfigurator hat keine Instanz-Funktionen.

## 8. Aktionen

Der Konfigurator hat keine Aktionen.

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
