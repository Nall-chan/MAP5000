[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 IO <!-- omit in toc -->

Verbindung zur REST-API (ehemals OII) einer Bosch MAP5000 Einbruchmeldezentrale.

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

- Verbindet Symcon per HTTPS (TLS 1.3, Digest-Authentifizierung) mit der REST-API der Zentrale.
- Abonniert alle Ereignisse der Zentrale (Bereiche, Geräte, Internprogramme, Vorfälle, Zentrale) und empfängt sie per Long Poll. Es gibt keine zyklische Abfrage.
- Liest nach dem Verbinden alle Zustände und verteilt sie an die Instanzen von Zentrale, Bereichen, Internprogrammen und Geräten.
- Hält alle Anfragen der Instanzen in einer Warteschlange und sendet sie nacheinander mit mindestens einer Sekunde Abstand, wie es Bosch für die Zentrale vorschreibt.
- Verbindet sich nach einem Verbindungsverlust selbst neu (nach 60 Sekunden, ohne Antwort der Zentrale nach 5 Minuten).
- Erkennt verlorene Ereignisse (Pufferüberlauf in der Zentrale) und liest dann alle Zustände neu.

> [!WARNING]
> Die Library befindet sich in der Testphase. Das Verhalten mit einer Zentrale ist noch nicht vollständig live geprüft.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Bosch MAP5000 mit aktivierter REST-API (OII) und einem REST-API-Benutzer, siehe [Vorbemerkungen der Library](../README.md#zur-integration-der-zentrale).
- Die Zentrale muss vom Symcon-Rechner aus über Port 443 (HTTPS) erreichbar sein.

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [MAP5000-Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 IO“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

> [!TIP]
> Wird zuerst der [MAP5000 Konfigurator](../MAP5000%20Configurator/README.md) angelegt, erzeugt Symcon die IO-Instanz automatisch dazu.

![Konfiguration](imgs/config.png)

__Konfigurationsseite__:

| Eigenschaft                     | Name              | Typ     | Standardwert | Beschreibung                                                                                            |
| :------------------------------ | :---------------- | :------ | :----------- | :------------------------------------------------------------------------------------------------------ |
| Aktiv                           | Open              | boolean | false        | Verbindung zur Zentrale aufbauen                                                                        |
| Host                            | Host              | string  |              | IP-Adresse oder Hostname der Zentrale, optional mit Port (`host:port`). Ohne Angabe wird Port 443 genutzt. |
| REST-API-Benutzername           | Username          | string  |              | Benutzername aus RPS for MAP (Benutzer mit „Enable as REST-API User“)                                   |
| REST-API-Passwort               | Password          | string  |              | Passwort des REST-API-Benutzers                                                                         |
| Seriennummer der Zentrale (optional) | PanelSerialNumber | string |         | Wenn ausgefüllt, verbindet sich der IO nur mit der Zentrale mit dieser Seriennummer (Format `81123.74325266505`) |

> [!IMPORTANT]
> Falsche Zugangsdaten sperren den REST-API-Benutzer vorübergehend (User Passcode Tamper in RPS) und erzeugen einen Vorfall an der Zentrale. Der IO versucht es nach einer abgelehnten Anmeldung deshalb nicht automatisch erneut, auch nicht über die Neuverbindungsstrategie von Symcon, solange Host, Benutzername und Passwort unverändert sind. Nach dem Korrigieren der Zugangsdaten „Übernehmen“ klicken oder „Verbindung prüfen“ erfolgreich ausführen.

Die Schaltfläche „Verbindung prüfen“ zeigt Modell, Name, Firmware-Version und Seriennummer der Zentrale an.

Beispiel per Skript:

```php
IPS_SetProperty(12345, 'Host', '192.168.1.20');
IPS_SetProperty(12345, 'Username', 'symcon');
IPS_SetProperty(12345, 'Password', 'geheim');
IPS_SetProperty(12345, 'Open', true);
IPS_ApplyChanges(12345);
```

__Instanzstatus__:

| Status | Bedeutung                                                                                      |
| :----: | :--------------------------------------------------------------------------------------------- |
|  102   | Verbunden, Ereignisse werden empfangen                                                         |
|  104   | Schnittstelle geschlossen (Aktiv nicht gesetzt oder Host fehlt)                                |
|  201   | Keine Verbindung zur Zentrale                                                                  |
|  202   | Anmeldung abgelehnt (Benutzername/Passwort, kein automatischer neuer Versuch)                  |
|  203   | Verbindung verloren                                                                            |
|  204   | Zentrale im Failsafe-Modus                                                                     |
|  205   | Seriennummer der Zentrale stimmt nicht mit der Konfiguration überein                           |

Bei den Fehlerzuständen 201, 203 und 204 verbindet Symcon die Instanz nach der in der Instanz „Event Control“ eingestellten Neuverbindungsstrategie neu (Standard: langsam verdoppelnd, 1 bis 32 Minuten; je Instanz änderbar). Der IO hat keinen eigenen Wiederholungstimer.

## 5. Statusvariablen

Der IO hat keine Statusvariablen. Die Zustände der Zentrale zeigt die Instanz [MAP5000 Zentrale](../MAP5000%20Panel/README.md).

## 6. Visualisierung

Der IO hat keine Visualisierung.

## 7. PHP-Befehlsreferenz

```php
string MAP5000_TestConnection(integer $InstanzID);
```

Prüft die Verbindung mit den eingestellten Zugangsdaten und liefert Modell, Name, Firmware-Version und Seriennummer der Zentrale als mehrzeiligen Text. Bei einem Fehler wird die Meldung ausgegeben und ein leerer String geliefert.

Beispiel:

```php
echo MAP5000_TestConnection(12345);
```

## 8. Aktionen

Der IO hat keine Aktionen.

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
