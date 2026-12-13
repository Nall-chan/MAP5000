[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# MAP5000 <!-- omit in toc -->

Anbindung der Bosch Einbruchmeldezentrale MAP5000 (Modular Alarm Platform 5000) über ihre REST-API (ehemals OII, Open Intrusion Interface) an Symcon.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Library](#zur-library)
  - [Zur Integration der Zentrale](#zur-integration-der-zentrale)
  - [Hilfe und Fehlerberichte](#hilfe-und-fehlerberichte)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)
- [7. Rechtliche Hinweise](#7-rechtliche-hinweise)

## 1. Funktionsumfang

- Verbindet sich per HTTPS mit der REST-API der Zentrale und empfängt alle Änderungen als Ereignis (Long Poll), ohne zyklische Abfrage.
- Bildet Bereiche (scharf/unscharf, Verzögerungen, Testmodi, Gong), Internprogramme, die Zentrale selbst und alle Geräte ab: Melder, Ausgänge, Bedienteile, Netzteile, Batterien, LSN-Komponenten, Blockschlösser, Smartkeys, Drucker, Übertragungsgeräte, überwachte Verbindungen.
- Ordnet Alarme und Störungen der Zentrale den betroffenen Bereichen und auslösenden Geräten zu.
- Fasst je Bereich und Gerät alle Einzelzustände in einem logischen Zustand zusammen (z. B. Scharf, Eintrittsverzögerung, Alarm bzw. Ruhe, Abgeschaltet, Störung).
- Schaltet Bereiche scharf und unscharf (auch zwangsscharf), startet Geh-, Bewegungsmelder- und Signalgebertest, schaltet Ausgänge, schaltet Melder ab oder sperrt sie, aktiviert Bedienteile und Internprogramme, quittiert Vorfälle und startet die Zentrale neu.
- Bereiche haben eine eigene Kachel für die Kachel-Visualisierung: Zustand, Scharf/Zwangsscharf/Unscharf, offene Vorfälle mit Quittieren, Gründe fehlender Schaltbereitschaft im Klartext.
- Ein Konfigurator legt alle Instanzen nach der Konfiguration der Zentrale an.

> [!WARNING]
> Die Library befindet sich in der Testphase. Nicht alle Funktionen sind mit einer Zentrale live geprüft; Hinweise dazu stehen in den Modul-Dokumentationen.

## Vorbemerkungen

### Zur Library

- Die REST-API läuft lokal auf der Zentrale (HTTPS im eigenen Netz, keine Cloud). Bosch teilt sie in zwei Teile: REST-API_basic ist ohne Zusatzlizenz in der Zentrale enthalten (Firmware ab 1.4) und wird von dieser Library umgesetzt. Die Benutzerverwaltung der lizenzpflichtigen Erweiterung REST-API_MUM, die Historie, Netzwerkeinstellungen und die Zeitsynchronisation sind nicht enthalten.
- Die Zentrale bestätigt Kommandos nur mit „angenommen“ und führt sie danach aus. Ob ein Kommando wirkte, zeigen erst die Statusvariablen, die die Zentrale per Ereignis nachliefert.
- Die Zentrale verarbeitet nur eine Anfrage nach der anderen und verlangt mindestens eine Sekunde Abstand. Die Library hält das ein; viele gleichzeitige Befehle aus Skripten werden deshalb nacheinander gesendet.

### Zur Integration der Zentrale

> [!IMPORTANT]
> In RPS for MAP muss die REST-API aktiviert sein (Hardware Manager, Eigenschaften der Zentrale, „Setup: REST-API (OII)“, „Enable REST-API“). Außerdem wird ein Benutzer mit maximalen Rechten benötigt, bei dem „Enable as REST-API User“ gesetzt ist; dessen REST-API-Benutzername und -Passwort kommen in die IO-Instanz. Ist „REST-API in Monitoring Mode“ aktiv, erlaubt die Zentrale keine Steuerung über die REST-API: Symcon kann nur lesen, jedes Kommando wird mit 403 abgelehnt. Das ist die richtige Einstellung, wenn die REST-API nur zur Anzeige dient, z. B. bei Anlagen nach VdS-Richtlinie.

> [!IMPORTANT]
> Mehrere Fehlanmeldungen sperren den REST-API-Benutzer vorübergehend (User Passcode Tamper) und lösen einen Vorfall an der Zentrale aus. Zugangsdaten daher vor dem Aktivieren der IO-Instanz prüfen.

### Hilfe und Fehlerberichte

Fragen und Fehler bitte im Forum melden: [Modul: REST-API für Modular Alarm Plattform 5000 (MAP 5000)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109).
Damit ein Fehler nachvollziehbar ist, werden folgende Angaben benötigt:

1. **Versionen**: Symcon-Version und Plattform, Version der Library (Modulverwaltung bzw. `library.json`), Firmware der Zentrale (Variable `Firmware-Version` der Zentrale-Instanz oder RPS) und ob die Zentrale eine MAP5000 oder MAP5000-S ist.
2. **Was wurde getan, was passierte, was wurde erwartet**: z. B. „Scharf geschaltet über die Kachel, Meldung X, Bereich blieb unscharf“. Bei Kommandos auch die Meldung, die der Aufrufer bekommt (Formular, Skript, Kachel).
3. **Status der Instanzen**: Status der IO-Instanz (z. B. 102, 202, 203) und der betroffenen Instanz, sowie die Zusammenfassung des Konfigurators (Zeilenfarbe der betroffenen Geräte).
4. **Debug-Ausgabe**: In der Konsole bei der IO-Instanz und bei der betroffenen Instanz (Bereich, Gerät) „Debug“ öffnen, den Fehler nachstellen und die Ausgabe als Datei speichern. Die IO-Ausgabe enthält jede Anfrage an die Zentrale (`Request`), die Antwort (`Response`) mit HTTP-Code und die empfangenen Ereignisse (`Events`); Zugangsdaten erscheinen darin nicht. Bei Verbindungsproblemen zusätzlich die Zeilen `Connect` und `Subscribe`.
5. **Meldungen**: Einträge im Symcon-Meldungsfenster (Log) zum Zeitpunkt des Fehlers, gefiltert auf die Instanz.
6. **Konfiguration der Zentrale**, soweit relevant: Ist die REST-API aktiv, läuft sie im Monitoring Mode (nur Lesen), hat der REST-API-Benutzer maximale Rechte, ist „Zwangsweise Schärfung“ im Bereich erlaubt, ist das Gerät in RPS „abschaltbar“?

Seriennummer, IP-Adressen und Benutzernamen dürfen im Beitrag unkenntlich gemacht werden; das Debug enthält die SIIDs der Geräte (z. B. `1.1.Point.21001.9`), die werden für die Zuordnung gebraucht.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Bosch MAP5000 (MAP5000, MAP5000-S, MAP5000-COM, MAP5000-SC) mit aktivierter REST-API, Firmware 1.4 oder neuer empfohlen.
- Die Zentrale muss vom Symcon-Rechner aus über Port 443 (HTTPS) erreichbar sein. Die Zentrale nutzt ein selbstsigniertes Zertifikat und TLS 1.3.

## 3. Software-Installation

Über den Module Store in Symcon die Library „MAP5000“ hinzufügen.

![Module Store](imgs/install.png)

> [!TIP]
> Die Einrichtung mit dem [MAP5000 Konfigurator](MAP5000%20Configurator/README.md) beginnen. Symcon legt dazu die IO-Instanz an, in der Host und Zugangsdaten eingetragen werden. Danach legt der Konfigurator Zentrale, Bereiche, Internprogramme und Geräte an.

## 4. Enthaltene Module

- __MAP5000 IO__ ([Dokumentation](MAP5000%20IO/README.md))  
    Verbindung zur Zentrale, empfängt die Ereignisse und verteilt sie.

- __MAP5000 Konfigurator__ ([Dokumentation](MAP5000%20Configurator/README.md))  
    Listet Zentrale, Bereiche, Internprogramme und Geräte und legt die Instanzen an.

- __MAP5000 Zentrale__ ([Dokumentation](MAP5000%20Panel/README.md))  
    Zustand der Zentrale (Failsafe, Errichtermodus, Konfigurationsstand, Firmware), Neustart.

- __MAP5000 Bereich__ ([Dokumentation](MAP5000%20Area/README.md))  
    Ein Bereich: scharf/unscharf, Verzögerungen, Testmodi, Gong, Alarme und Störungen.

- __MAP5000 Internprogramm__ ([Dokumentation](MAP5000%20Internal%20Program/README.md))  
    Ein Internprogramm aktivieren und deaktivieren.

- __MAP5000 Gerät__ ([Dokumentation](MAP5000%20Device/README.md))  
    Ein Gerät der Zentrale: Melder, Ausgang, Bedienteil, Netzteil, Batterie, LSN-Komponente, Schloss, Drucker usw.

## 5. Anhang

### 1. GUID der Module

| Modul                   |     Typ      | Prefix  | GUID                                   |
| :---------------------- | :----------: | :-----: | :------------------------------------- |
| MAP5000 IO              |      IO      | MAP5000 | {637553AD-FCCA-459F-B55B-69389AD1FA2D} |
| MAP5000 Konfigurator    | Konfigurator | MAP5000 | {3F8A39D2-557A-463D-AF22-01B802653463} |
| MAP5000 Zentrale        |    Gerät     | MAP5000 | {E9A40199-1E68-4C50-80E4-F85FB9F28C7C} |
| MAP5000 Bereich         |    Gerät     | MAP5000 | {5A0F5407-F219-47E1-A481-0843626122F3} |
| MAP5000 Internprogramm  |    Gerät     | MAP5000 | {C698BDEA-3087-4FC4-988F-ED5D0C1114BA} |
| MAP5000 Gerät           |    Gerät     | MAP5000 | {498DBE00-2607-40D9-9C6C-F3EB3AFA3B0D} |

### 2. Changelog

__Version 2.1:__  

- Kachel des Bereichs: Zustandsfarben nach Bedeutung. Alarm und Sabotage erscheinen in der Fehlerfarbe der Visualisierung, Störungen in Orange statt in der Akzentfarbe. Eine Farbe aus der Darstellung der Statusvariable hat Vorrang.
- Kachel des Bereichs: Gesperrte Schaltflächen sind grau statt blass in der Akzentfarbe; in der kleinsten Kachel werden lange Zustandstexte nicht mehr abgeschnitten.

__Version 2.0:__  

- Erstes Release. Die interne Testversion 1.0 (Module „OII …“, Präfix `OII_`) wird nicht weitergeführt; vorhandene Testinstanzen über den Konfigurator neu anlegen.

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 6. Lizenz

  IPS-Modul:  
  [Custom NC-SA](LICENSE)  

## 7. Rechtliche Hinweise

Diese Library ist ein privates, unabhängiges Projekt. Es besteht keine Verbindung zur Bosch Sicherheitssysteme GmbH, zur Bosch Security Systems B.V., zu Bosch Building Technologies oder zur Robert Bosch GmbH. Die Library wird von diesen Unternehmen weder unterstützt noch geprüft oder freigegeben.

Die Kenntnisse über die REST-API stammen aus der REST-API-Dokumentation, die Bosch im [MAP-Partnerbereich](https://www.boschbuildingtechnologies.com/lifesafetysystems/en/extranet/map-partners/) seiner Website bereitstellt. Diese Dokumente sind nicht Bestandteil der Library.

Bosch ist eine eingetragene Marke der Robert Bosch GmbH; MAP5000 ist eine Marke bzw. Produktbezeichnung ihres jeweiligen Inhabers. Sie werden hier nur verwendet, um die kompatiblen Geräte zu bezeichnen.
