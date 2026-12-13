[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-rest-api-fuer-modular-alarm-plattform-5000-map-5000/145109)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMAP5000%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# MAP5000 Bereich <!-- omit in toc -->

Ein Bereich der Zentrale: scharf/unscharf schalten, Testmodi, Gong-Modus und die Vorfälle (Alarme, Störungen) des Bereichs.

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

- Zeigt den Zustand eines Bereichs (auch des Zentralenbereichs): scharf, Übergangszustand (Ein-/Austrittsverzögerung), Scharf-/Unscharfschaltbereitschaft, Anzahl abgeschalteter Geräte, Gehtest, Bewegungsmeldertest, Gong-Modus.
- Fasst alles in einem logischen `Zustand` zusammen (Unscharf, Unscharf/nicht bereit, Austrittsverzögerung, Scharf, Eintrittsverzögerung, Störung, Alarm).
- Ordnet die Vorfälle der Zentrale dem Bereich zu: `Alarm`, `Störung`, Anzahl offener Vorfälle und letzter Vorfall mit Zeit.
- Schaltet scharf (auch zwangsscharf mit Übergehen gestörter Melder und mit Austrittsverzögerung) und unscharf, wählt den Testmodus (Gehtest, Bewegungsmeldertest), schaltet den Gong-Modus, startet den Signalgebertest.
- Liefert die Gründe, warum der Bereich nicht scharf- oder unscharfschaltbereit ist, als Rohdaten und als Klartext mit den Gerätenamen aus der Zentrale (auf Anforderung oder automatisch bei jeder Änderung der Schaltbereitschaft).
- Quittiert alle Vorfälle des Bereichs und schaltet ihre Signalgeber stumm.
- Eigene Kachel für die Kachel-Visualisierung mit Zustand, Schaltflächen, Vorfällen und Gründen (siehe [Visualisierung](#6-visualisierung)).

> [!IMPORTANT]
> Die Zentrale bestätigt Kommandos nur mit „angenommen“. Ob z. B. das Scharfschalten gelungen ist, zeigt erst die Variable `Scharf`, die die Zentrale per Ereignis nachliefert. Steht die REST-API in RPS auf „Monitoring Mode“, lehnt die Zentrale alle Kommandos ab.

## 2. Voraussetzungen

- IP-Symcon ab Version 9.0
- Eine verbundene Instanz [MAP5000 IO](../MAP5000%20IO/README.md).

## 3. Software-Installation

Dieses Modul ist Bestandteil der [MAP5000 Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

> [!TIP]
> Die Instanz am besten über den [MAP5000 Konfigurator](../MAP5000%20Configurator/README.md) anlegen.

Unter „Instanz hinzufügen“ ist das Modul „MAP5000 Area“ unter dem Hersteller „Bosch“ oder über den Schnellfilter zu finden. Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen).

![Konfiguration](imgs/config.png)

__Konfigurationsseite__:

| Eigenschaft        | Name | Typ    | Standardwert | Beschreibung                                                     |
| :----------------- | :--- | :----- | :----------- | :--------------------------------------------------------------- |
| SIID des Bereichs  | SIID | string |              | Kennung des Bereichs in der Zentrale, z. B. `1.1.Area.2.1` oder `1.1.ControlPanelArea.1.1` |
| Einzelne Statusvariablen anlegen (Alarm, Störung) | DetailVariables | boolean | false | Legt zusätzlich zum Status die Variablen `Alarm` und `Störung` an, z. B. für Skripte oder Ereignisse, die einen einzelnen Wert brauchen. Beim Abwählen werden diese Variablen entfernt. |
| Gründe automatisch abfragen, wenn der Bereich nicht scharf- oder unscharfschaltbereit ist | AutoArmingInfo | boolean | false | Bei jeder Änderung der Schaltbereitschaft wird die Variable `Gründe nicht schaltbereit` über eine Anfrage an die Zentrale aktualisiert. Für Bereiche, deren Bereitschaft sich häufig ändert (Türkontakte im unscharfen Bereich), ausgeschaltet lassen. |

> Beobachtet mit Firmware 1.4.0295: Ist in RPS für den Bereich „Zwangsweise Schärfung mit Alarm“ **nicht** erlaubt (oder steht ein nicht übergehbares Hindernis wie eine Sabotage an), beantwortet die Zentrale `ARMINGINFO` nicht (Zeitüberschreitung) und meldet danach für diesen Bereich dauerhaft „Another Query Is in Process“ (503), bis zum nächsten Neustart der Zentrale. **Zwangsscharf** (`ArmEx` mit `$BypassOffNormalDevices` = `true`) bleibt dann ebenfalls ohne Antwort und blockiert danach **jedes** Scharfschalten dieses Bereichs über die REST-API („Another arm query is in progress“, 503) bis zum Neustart der Zentrale; einmal war die Zentrale danach außerdem einige Minuten nicht mehr im Netz erreichbar. Alle anderen Kommandos des Bereichs (Scharf, Unscharf, Gehtest, Signalgebertest, Gong) funktionieren weiter. Mit erlaubter Zwangsschärfung antworten beide Kommandos: Der Bereich bleibt dann auch mit aktiven Meldern schaltbereit, Zwangsscharf schaltet sofort scharf und die aktiven Melder lösen Alarm aus („mit Alarm“, es wird nichts abgeschaltet). Zwangsscharf daher nur in Bereichen verwenden, in denen RPS die zwangsweise Schärfung erlaubt; sonst die betroffenen Geräte abschalten (`MAP5000_SetMode`) und normal scharf schalten. Bleibt die Antwort aus, ermittelt das Modul die Gründe ersatzweise aus den Gerätezuständen im Zwischenspeicher: gestörte Geräte des Bereichs (abschaltbar / nicht abschaltbar), Melder nicht im Ruhezustand, gestörte Geräte des Zentralenbereichs (systemweit) und offene Vorfälle. Der Text beginnt dann mit „Aus den Gerätezuständen ermittelt“.

Schaltflächen: „Zustand lesen“, „Vorfälle quittieren“, „Vorfälle stummschalten“, „Signalgebertest“ (mit Bestätigung) und „Gründe abfragen“ (aktualisiert die Variable `Gründe nicht schaltbereit` und zeigt den Text). Darunter das Testcenter mit den Statusvariablen der Instanz.

## 5. Statusvariablen

| Ident                    | Name                            | Typ     | Beschreibung                                                                                          |
| :----------------------- | :------------------------------ | :------ | :---------------------------------------------------------------------------------------------------- |
| State                    | Status                          | integer | 0 Unscharf, 1 Unscharf/nicht scharfschaltbereit, 2 Austrittsverzögerung, 3 Scharf, 4 Eintrittsverzögerung, 5 Störung, 6 Alarm |
| armed                    | Scharf                          | boolean | Bereich ist scharf, bedienbar (scharf ohne Verzögerung / unscharf)                                   |
| transitionalState        | Übergangszustand                | integer | 0 keiner, 1 Austrittsverzögerung, 2 Eintrittsverzögerung                                              |
| readyToArm               | Scharfschaltbereit              | boolean |                                                                                                       |
| readyToDisarm            | Unscharfschaltbereit            | boolean |                                                                                                       |
| oiiArmable               | Über REST-API schaltbar         | boolean | `false`, wenn der Bereich nur über Blockschloss oder als abhängiger Bereich geschaltet werden darf   |
| numberOfBypassedDevices  | Anzahl abgeschalteter Geräte      | integer |                                                                                                       |
| TestMode                 | Testmodus                       | integer | bedienbar: 0 keiner, 1 Gehtest (alle Melder), 2 Bewegungsmeldertest; ein laufender anderer Test wird vorher beendet |
| chimeModeActive          | Gong-Modus aktiv                | boolean | bedienbar, nicht für den Zentralenbereich                                                             |
| ArmingInfo               | Gründe nicht schaltbereit       | string  | Klartext mit Gerätenamen, z. B. „Überbrückbare gestörte Geräte: Fenster Küche; Offene Vorfälle im Bereich“. Leer, wenn der Bereich schaltbereit ist. Wird per Schaltfläche, `MAP5000_UpdateArmingInfo` oder automatisch (Eigenschaft) gefüllt. |
| Alarm                    | Alarm                           | boolean | Nur mit `DetailVariables`: Mindestens ein offener Vorfall vom Typ Alarm betrifft den Bereich (im Zustand enthalten) |
| Trouble                  | Störung                         | boolean | Nur mit `DetailVariables`: Mindestens ein offener Vorfall vom Typ Störung betrifft den Bereich (im Zustand enthalten) |
| IncidentCount            | Offene Vorfälle                 | integer |                                                                                                       |
| LastIncident             | Letzter Vorfall                 | string  | Typ, Kategorie, Unterkategorie und Zeit des jüngsten offenen Vorfalls; interne Vorfälle (z. B. Alarm eines intern scharfen Internprogramms, API `extInc` false) mit Zusatz „(intern)“ |

Vorfälle verschwinden, wenn die Zentrale sie löscht (nach dem Quittieren bzw. wenn die Ursache behoben ist).

## 6. Visualisierung

### Kachel Visualisierung

Der Bereich bringt eine eigene Kachel mit (in der Visualisierung je Kachel zwischen „Liste“ und der Kachel des Moduls wählbar). Sie zeigt den logischen Zustand groß in der Farbe der Darstellung, Alarm/Störung (Alarm und Sabotage in der Fehlerfarbe der Visualisierung, Störung in Orange; mit eingeschalteten Detail-Variablen gilt die Farbe ihrer Darstellung) und die Anzahl abgeschalteter Geräte, Schaltflächen Scharf und Unscharf, die nur anwählbar sind, wenn die Zentrale das Kommando ausführen würde, sowie Zwangsscharf (mit Rückfrage), das nur erscheint, wenn die letzte Scharfschalt-Info `readyToForceArm` meldet (nach „Aktualisieren“ oder mit eingeschalteter automatischer Abfrage), ab mittlerer Größe die offenen Vorfälle mit Gerätename, Zeit und Schaltflächen Quittieren/Stumm je Vorfall sowie „Alle quittieren“/„Alle stumm“ im Kopf der Liste, dazu die Gründe fehlender Schaltbereitschaft (mit Aktualisieren), maximiert zusätzlich die Testmodi (Gehtest, Bewegungsmeldertest, Gong).

![Kachel 1x1](imgs/tile_instance_1x1.png)
![Kachel 3x2](imgs/tile_instance_3x2.png)
![Kachel 7x4](imgs/tile_instance_7x4.png)

Darstellung „Liste“:

![Kachel](imgs/tile_list.png)

### WebFront Visualisierung

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

```php
bool MAP5000_RequestState(integer $InstanzID);
```

Liest den Zustand neu. Liefert `true`, wenn die Abfrage erfolgreich war.

```php
bool MAP5000_Arm(integer $InstanzID);
```

Schaltet den Bereich ohne Austrittsverzögerung scharf, ohne gestörte Melder zu übergehen. Entspricht `MAP5000_ArmEx($InstanzID, false, 'ZERO')`.

```php
bool MAP5000_ArmEx(integer $InstanzID, bool $BypassOffNormalDevices, string $ExitDelay);
```

Schaltet den Bereich scharf. `$BypassOffNormalDevices` `true` übergeht vorher alle Melder, die nicht im Ruhezustand sind (Zwangsscharf, Bosch „Übergehen“). `$ExitDelay` ist `ZERO` (ohne Verzögerung), `USERDEFAULT` (Standard des Benutzers) oder `EXTENDED` (verlängerte Austrittszeit des Bereichs). Liefert `true`, wenn die Zentrale das Kommando angenommen hat; sonst wird der Grund ausgegeben (z. B. „Bereich nicht scharfschaltbereit“).

```php
bool MAP5000_Disarm(integer $InstanzID);
```

Schaltet den Bereich unscharf.

```php
bool MAP5000_SetTestMode(integer $InstanzID, integer $Mode);
```

Stellt den Testmodus ein: `0` keiner, `1` Gehtest aller Melder, `2` Bewegungsmeldertest. Ein laufender anderer Test wird vorher beendet.

```php
string|false MAP5000_StartWalktest(integer $InstanzID, bool $SeismicOnly);
bool MAP5000_StopWalktest(integer $InstanzID);
```

Startet den Gehtest für alle Melder bzw. nur für seismische Melder (`$SeismicOnly` `true`) und liefert die URL des Gehtests (z. B. `/walktest/1`), `false` bei Fehler. `StopWalktest` beendet ihn.

```php
bool MAP5000_StartMotionDetectorTest(integer $InstanzID);
bool MAP5000_StopMotionDetectorTest(integer $InstanzID);
bool MAP5000_StartChimeMode(integer $InstanzID);
bool MAP5000_StopChimeMode(integer $InstanzID);
bool MAP5000_BellTest(integer $InstanzID);
```

Startet bzw. beendet den Bewegungsmeldertest und den Gong-Modus; `BellTest` steuert alle für den Signalgebertest konfigurierten Signalgeber für die in RPS eingestellte Zeit an (kann nicht abgebrochen werden).

```php
array|false MAP5000_GetArmingInfo(integer $InstanzID);
```

Liefert die Struktur `ArmingInfo` der Zentrale: `armed`, `readyToArm`, `readyToForceArm`, `readyToDisarm` sowie `whyNotReadyToArm`, `whyNotReadyToForceArm` und `whyNotReadyToDisarm` mit Listen der Geräte- und Bereichs-URLs, die das Schalten verhindern.

Beispiel:

```php
$Info = MAP5000_GetArmingInfo(12345);
if (!$Info['readyToArm']) {
    print_r($Info['whyNotReadyToArm']['bypassableFaultedDevices']);
}
```

```php
string|false MAP5000_UpdateArmingInfo(integer $InstanzID);
```

Fragt die Gründe ab, löst die Geräte- und Bereichs-URLs über die Konfiguration der Zentrale in Namen auf und schreibt den Klartext in die Variable `Gründe nicht schaltbereit`. Liefert den Text (leer, wenn der Bereich schaltbereit ist) oder `false` bei Fehler.

Beispiel:

```php
echo MAP5000_UpdateArmingInfo(12345);
// Überbrückbare gestörte Geräte: Fenster Küche, Terrassentür; Offene Vorfälle im Bereich
```

```php
bool MAP5000_HandleIncidents(integer $InstanzID);
bool MAP5000_SilenceIncidents(integer $InstanzID);
```

Quittiert alle offenen Vorfälle des Bereichs bzw. schaltet deren Signalgeber stumm. Quittieren ist in der Regel nur im unscharfen Bereich möglich und erst, wenn die Ursache nicht mehr ansteht (z. B. Deckel geschlossen).

```php
bool MAP5000_HandleIncident(integer $InstanzID, string $URL);
bool MAP5000_SilenceIncident(integer $InstanzID, string $URL);
```

Dasselbe für einen einzelnen Vorfall. `$URL` ist die Vorfall-URL der Zentrale (`/inc/<Bereich>/<ID>`), wie sie die Kachel je Zeile verwendet; Vorfälle anderer Bereiche werden abgelehnt.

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
