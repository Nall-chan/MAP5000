<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Prüft den Datenfluss IO -> Instanzen mit den Symcon-Stubs: Ressourcen, Vorfälle, logische Zustände,
 * Konfigurator und Migration des IO.
 */
class DataflowTest extends TestCase
{
    private int $IO = 0;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
        // IO geschlossen, damit kein Verbindungsaufbau versucht wird
        $this->IO = IPS_CreateInstance(\MAP5000\GUID::IO);
        IPS_SetConfiguration($this->IO, json_encode(['Open' => false, 'Host' => '192.0.2.1', 'Username' => 'u', 'Password' => 'p']));
        IPS_ApplyChanges($this->IO);
    }

    public function testAreaReceivesEventAndIncidents(): void
    {
        $Area = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.3');
        // feste Variablen existieren sofort
        $this->assertSame(\MAP5000\AreaState::Disarmed, $this->value($Area, 'State'));
        $this->assertFalse($this->value($Area, 'Alarm'));

        $Event = self::fixture('event_area_chime_2017.json')['evts'][0];
        $this->send($Area, '1.1.Area.2.3', $Event['type'], 'Resource', $Event['evt']);
        $this->assertFalse($this->value($Area, 'armed'));
        $this->assertTrue($this->value($Area, 'chimeModeActive'));
        $this->assertFalse($this->value($Area, 'readyToArm'));
        $this->assertTrue($this->value($Area, 'oiiArmable'));
        $this->assertSame(0, $this->value($Area, 'numberOfBypassedDevices'));
        $this->assertSame(\MAP5000\AreaTestMode::None, $this->value($Area, 'TestMode'));
        $this->assertFalse(@IPS_GetObjectIDByIdent('walktest', $Area)); // Rohfeld geht im Testmodus auf
        $this->assertSame(\MAP5000\AreaState::TransitionalNone, $this->value($Area, 'transitionalState'));
        $this->assertSame(\MAP5000\AreaState::DisarmedNotReady, $this->value($Area, 'State'));
        // incs ist Liste und bekommt keine Variable
        $this->assertFalse(@IPS_GetObjectIDByIdent('incs', $Area));

        // Alarm im Bereich
        $Incident = self::fixture('incident_intrusion.json');
        $Incident['relatesTo'] = ['/1.1.Area.2.3'];
        $this->send($Area, '1.1.Area.2.3', 'CREATED', 'Incident', $Incident);
        $this->assertTrue($this->value($Area, 'Alarm'));
        $this->assertFalse($this->value($Area, 'Trouble'));
        $this->assertSame(1, $this->value($Area, 'IncidentCount'));
        $this->assertStringContainsString('(20.07.2014', $this->value($Area, 'LastIncident'));
        $this->assertStringNotContainsString('(intern)', $this->value($Area, 'LastIncident'));
        $this->assertSame(\MAP5000\AreaState::Alarm, $this->value($Area, 'State'));
        // interner Vorfall (Internprogramm) wird gekennzeichnet
        $Internal = $Incident;
        $Internal['@self'] = '/inc/1.1.Area.2.3/INTERN';
        $Internal['extInc'] = false;
        $Internal['time'] = '2014-07-20T17:00:00.000+02:00';
        $this->send($Area, '1.1.Area.2.3', 'CREATED', 'Incident', $Internal);
        $this->assertStringContainsString('(' . IPS\InstanceManager::getInstanceInterface($Area)->Translate('internal') . ')', $this->value($Area, 'LastIncident'));
        $this->assertSame(2, $this->value($Area, 'IncidentCount'));
        // Einzelvorfall: nur eigene URLs
        $Intf = IPS\InstanceManager::getInstanceInterface($Area);
        ob_start();
        $this->assertFalse($Intf->HandleIncident('/inc/1.1.Area.2.5/FREMD'));
        $this->assertStringContainsString($Intf->Translate('The incident does not belong to this area.'), ob_get_clean());
        $this->send($Area, '1.1.Area.2.3', 'DELETED', 'Incident', $Internal);

        // Störung dazu, Alarm weg
        $Trouble = $Incident;
        $Trouble['@self'] = '/inc/1.1.Area.2.3/235';
        $Trouble['incType'] = 'Trouble.System.Battery Low';
        $Trouble['time'] = '2014-07-21T10:00:00+02:00';
        $this->send($Area, '1.1.Area.2.3', 'CREATED', 'Incident', $Trouble);
        $this->assertSame(2, $this->value($Area, 'IncidentCount'));
        $this->send($Area, '1.1.Area.2.3', 'DELETED', 'Incident', $Incident);
        $this->assertFalse($this->value($Area, 'Alarm'));
        $this->assertTrue($this->value($Area, 'Trouble'));
        $this->assertSame(1, $this->value($Area, 'IncidentCount'));
        $this->assertSame(\MAP5000\AreaState::Trouble, $this->value($Area, 'State'));

        // Scharf mit Eintrittsverzögerung
        $this->send($Area, '1.1.Area.2.3', 'CHANGED', 'Resource', ['@self' => '/1.1.Area.2.3', 'armed' => true, 'transitionalState' => 'INENTRYDELAY']);
        $this->assertSame(\MAP5000\AreaState::EntryDelay, $this->value($Area, 'State'));
        $this->assertSame(\MAP5000\AreaState::TransitionalEntryDelay, $this->value($Area, 'transitionalState'));
    }

    public function testDetailVariablesOnlyOnRequest(): void
    {
        // Standard: Alarm, Störung und Betriebszustand gehen im Zustand auf
        $Area = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.4', false);
        $Point = $this->createChild(\MAP5000\GUID::Device, '1.1.Point.5.23', false);
        $this->send($Point, '1.1.Point.5.23', 'STATE', 'Resource', ['@self' => '/1.1.Point.5.23', 'opState' => 'MALFUNCTION', 'enabled' => true, 'active' => false]);
        $Incident = self::fixture('incident_intrusion.json');
        $Incident['triggeredBy'] = '/1.1.Point.5.23';
        $this->send($Area, '1.1.Area.2.4', 'CREATED', 'Incident', $Incident);
        $this->send($Point, '1.1.Point.5.23', 'CREATED', 'Incident', $Incident);
        foreach ([$Area, $Point] as $Id) {
            $this->assertFalse(@IPS_GetObjectIDByIdent('Alarm', $Id));
            $this->assertFalse(@IPS_GetObjectIDByIdent('Trouble', $Id));
            $this->assertSame(1, $this->value($Id, 'IncidentCount'));
        }
        $this->assertFalse(@IPS_GetObjectIDByIdent('opState', $Point));
        $this->assertSame(\MAP5000\DeviceState::Alarm, $this->value($Point, 'State'));
        $this->assertSame(\MAP5000\AreaState::Alarm, $this->value($Area, 'State'));
        // Rohwert bleibt im Puffer, der Zustand kennt die Störung
        $this->assertSame('MALFUNCTION', IPS\InstanceManager::getInstanceInterface($Point)->Multi_Resource['opState']);

        // nachträglich eingeschaltet: Variablen entstehen mit dem nächsten Wert
        IPS_SetConfiguration($Point, json_encode(['SIID' => '1.1.Point.5.23', 'DetailVariables' => true]));
        IPS_ApplyChanges($Point);
        $this->send($Point, '1.1.Point.5.23', 'CREATED', 'Incident', $Incident);
        $this->assertTrue($this->value($Point, 'Alarm'));
        $this->assertFalse($this->value($Point, 'Trouble'));

        // wieder abgewählt: Variablen werden entfernt
        IPS_SetConfiguration($Point, json_encode(['SIID' => '1.1.Point.5.23', 'DetailVariables' => false]));
        IPS_ApplyChanges($Point);
        $this->assertFalse(@IPS_GetObjectIDByIdent('Alarm', $Point));
        $this->assertFalse(@IPS_GetObjectIDByIdent('Trouble', $Point));
        $this->assertFalse(@IPS_GetObjectIDByIdent('opState', $Point));
        $this->assertSame(1, $this->value($Point, 'IncidentCount'));
    }

    public function testDeviceVariablesByResource(): void
    {
        $Point = $this->createChild(\MAP5000\GUID::Device, '1.1.Point.21001.9');
        $this->send($Point, '1.1.Point.21001.9', 'STATE', 'Resource', [
            '@type' => ['IN.dev.1', 'IN.dsbl.1', 'IN.byp.1', 'IN.walkT.1', 'IN.point.1'],
            '@self' => '/1.1.Point.21001.9', 'opState' => 'OK', 'incs' => [], 'enabled' => true, 'bypassed' => false, 'walktest' => 'NONE', 'active' => true
        ]);
        $this->assertSame(0, $this->value($Point, 'opState'));
        $this->assertFalse(@IPS_GetObjectIDByIdent('enabled', $Point)); // Rohflags gehen in der Betriebsart auf
        $this->assertSame(\MAP5000\DeviceMode::Normal, $this->value($Point, 'Mode'));
        $this->assertSame(0, $this->value($Point, 'walktest'));
        $this->assertTrue($this->value($Point, 'active'));
        $this->assertSame(\MAP5000\DeviceState::Active, $this->value($Point, 'State'));
        // Variablen anderer Gerätetypen entstehen nicht
        $this->assertFalse(@IPS_GetObjectIDByIdent('on', $Point));
        $this->assertFalse(@IPS_GetObjectIDByIdent('userID', $Point));

        $this->send($Point, '1.1.Point.21001.9', 'CHANGED', 'Resource', ['@self' => '/1.1.Point.21001.9', 'opState' => 'MALFUNCTION', 'walktest' => 'STARTED']);
        $this->assertSame(3, $this->value($Point, 'opState'));
        $this->assertSame(1, $this->value($Point, 'walktest'));
        $this->assertSame(\MAP5000\DeviceState::Trouble, $this->value($Point, 'State'));
        $this->send($Point, '1.1.Point.21001.9', 'CHANGED', 'Resource', ['@self' => '/1.1.Point.21001.9', 'opState' => 'OK', 'walktest' => 'NONE', 'bypassed' => true]);
        $this->assertSame(\MAP5000\DeviceMode::Bypassed, $this->value($Point, 'Mode'));
        $this->assertSame(\MAP5000\DeviceState::Bypassed, $this->value($Point, 'State'));
        $this->send($Point, '1.1.Point.21001.9', 'CHANGED', 'Resource', ['@self' => '/1.1.Point.21001.9', 'enabled' => false]);
        $this->assertSame(\MAP5000\DeviceMode::Disabled, $this->value($Point, 'Mode'));
        // Betriebsart des Melders bietet Überbrückt an, die des Ausgangs nicht
        $PointOptions = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent('Mode', $Point))['VariablePresentation']['OPTIONS'], true);
        $this->assertSame([0, 1, 2], array_column($PointOptions, 'Value'));

        // Vorfall am auslösenden Gerät
        $this->send($Point, '1.1.Point.21001.9', 'CREATED', 'Incident', self::fixture('incident_intrusion.json'));
        $this->assertSame(\MAP5000\DeviceState::Alarm, $this->value($Point, 'State'));

        // Ausgang: Zustand 0/1 heißt Aus/Ein, andere Geräte Ruhe/Aktiv
        $Output = $this->createChild(\MAP5000\GUID::Device, '1.1.Output.21001.41');
        $this->assertFalse(@IPS_GetObjectIDByIdent('State', $Output)); // erst mit der ersten Ressource
        $this->send($Output, '1.1.Output.21001.41', 'STATE', 'Resource', ['@type' => ['IN.dsbl.1', 'IN.dev.1', 'IN.output.1'], '@self' => '/1.1.Output.21001.41', 'opState' => 'OK', 'enabled' => true, 'on' => true]);
        $this->assertSame(\MAP5000\DeviceState::Active, $this->value($Output, 'State'));
        $Intf = IPS\InstanceManager::getInstanceInterface($Output);
        $Intervals = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent('State', $Output))['VariablePresentation']['INTERVALS'], true);
        $this->assertSame($Intf->Translate('On'), $Intervals[1]['ConstantValue']);
        $PointIntervals = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent('State', $Point))['VariablePresentation']['INTERVALS'], true);
        $this->assertSame($Intf->Translate('Triggered'), $PointIntervals[1]['ConstantValue']);

        $Keypad = $this->createChild(\MAP5000\GUID::Device, '1.1.Keypad.1.1');
        $this->send($Keypad, '1.1.Keypad.1.1', 'STATE', 'Resource', ['@self' => '/1.1.Keypad.1.1', 'opState' => 'OK', 'enabled' => false, 'activated' => true, 'userID' => '005']);
        $this->assertSame('005', $this->value($Keypad, 'userID'));
        $this->assertSame(\MAP5000\DeviceMode::Disabled, $this->value($Keypad, 'Mode'));
        $this->assertSame(\MAP5000\DeviceState::Disabled, $this->value($Keypad, 'State'));
        $KeypadOptions = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent('Mode', $Keypad))['VariablePresentation']['OPTIONS'], true);
        $this->assertSame([0, 2, 3], array_column($KeypadOptions, 'Value'));
        $OutputOptions = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent('Mode', $Output))['VariablePresentation']['OPTIONS'], true);
        $this->assertSame([0, 2], array_column($OutputOptions, 'Value'));

        // Formular: Diagnose nur mit Gehtest-Interface, Firmware-Version nur bei Bedienteil/LSN-Gateway/DE-Modul/Netzteil
        $this->send($Keypad, '1.1.Keypad.1.1', 'STATE', 'Resource', ['@type' => ['IN.dev.1', 'IN.dsbl.1', 'IN.keypad.1'], '@self' => '/1.1.Keypad.1.1', 'opState' => 'OK']);
        $this->assertSame(['Handle incidents', 'Silence incidents', 'Diagnose'], $this->formButtons($Point));
        $this->assertSame(['Handle incidents', 'Silence incidents'], $this->formButtons($Output));
        $this->assertSame(['Handle incidents', 'Silence incidents', 'Firmware version'], $this->formButtons($Keypad));
    }

    public function testPanelAndInternalProgram(): void
    {
        $Panel = $this->createChild(\MAP5000\GUID::Panel, '');
        $this->send($Panel, 'panel', 'STATE', 'Resource', [
            '@type'             => ['IN.panel.1'], '@self' => '/panel', 'failsafe' => false, 'installerMode' => true, 'cfgStatus' => 'last-good',
            'lastCfgUpdt'       => '2021-10-12T15:21:26.000+02:00', 'firmwareVersion' => '1.4.0240', 'modelName' => 'MAP5000-COM', 'udn' => '12345.12345678901',
            'lastRestartReason' => ['value' => 11006, 'description' => 'Installer requested', 'time' => '2021-08-04T19:01:38.000+02:00'],
            'meminfo'           => ['MemTotal' => 1], 'cpuUsage' => ['current' => 1.2]
        ]);
        $this->assertFalse($this->value($Panel, 'failsafe'));
        $this->assertTrue($this->value($Panel, 'installerMode'));
        $this->assertSame(2, $this->value($Panel, 'cfgStatus'));
        $this->assertSame(1634044886, $this->value($Panel, 'lastCfgUpdt'));
        $this->assertSame('MAP5000-COM', $this->value($Panel, 'modelName'));
        $this->assertSame('12345.12345678901', $this->value($Panel, 'udn'));
        $this->assertStringStartsWith('Installer requested (', $this->value($Panel, 'lastRestartReason'));
        $this->assertFalse(@IPS_GetObjectIDByIdent('meminfo', $Panel));
        $this->assertFalse(@IPS_GetObjectIDByIdent('State', $Panel));

        $Program = $this->createChild(\MAP5000\GUID::InternalProgram, 'internalprogram/1');
        $this->send($Program, 'internalprogram/1', 'STATE', 'Resource', ['@type' => ['IN.internalProgram.1'], '@self' => '/internalprogram/1', 'active' => true]);
        $this->assertTrue($this->value($Program, 'active'));
        $this->assertFalse(@IPS_GetObjectIDByIdent('Alarm', $Program));
    }

    public function testReceiveFilterMatchesOnlyOwnSIID(): void
    {
        $Area = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.3');
        $Filter = IPS\InstanceManager::getInstanceInterface($Area)->GetReceiveDataFilter();
        $this->assertSame(1, preg_match('/' . $Filter . '/', '{"DataID":"x","SIID":"1.1.Area.2.3","Event":"CHANGED"}'));
        $this->assertSame(0, preg_match('/' . $Filter . '/', '{"DataID":"x","SIID":"1.1.Area.2.31","Event":"CHANGED"}'));
        $this->assertSame(0, preg_match('/' . $Filter . '/', '{"DataID":"x","SIID":"1.1xArea.2.3","Event":"CHANGED"}'));
        $Program = $this->createChild(\MAP5000\GUID::InternalProgram, 'internalprogram/1');
        $Filter = IPS\InstanceManager::getInstanceInterface($Program)->GetReceiveDataFilter();
        $this->assertSame(1, preg_match('/' . $Filter . '/', '{"DataID":"x","SIID":"internalprogram/1","Event":"CHANGED"}'));
        $this->assertSame(0, preg_match('/' . $Filter . '/', '{"DataID":"x","SIID":"internalprogram/11","Event":"CHANGED"}'));
    }

    /**
     * Der IO verteilt Ressourcen an die Instanz mit der SIID und Vorfälle an Bereich und auslösendes Gerät.
     */
    public function testIODistributesResourcesAndIncidents(): void
    {
        $Area = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.4');
        $OtherArea = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.5');
        $Point = $this->createChild(\MAP5000\GUID::Device, '1.1.Point.5.23');
        $Intf = IPS\InstanceManager::getInstanceInterface($this->IO);
        $Distribute = new ReflectionMethod($Intf, 'Distribute');

        $Distribute->invoke($Intf, 'STATE', ['@type' => ['IN.area.1'], '@self' => '/1.1.Area.2.4', 'armed' => true, 'transitionalState' => '', 'readyToArm' => false]);
        $this->assertTrue($this->value($Area, 'armed'));
        $this->assertSame(\MAP5000\AreaState::Armed, $this->value($Area, 'State'));
        $this->assertFalse(@IPS_GetObjectIDByIdent('armed', $OtherArea));

        $Incident = self::fixture('incident_intrusion.json');
        $Distribute->invoke($Intf, 'CREATED', $Incident);
        $this->assertTrue($this->value($Area, 'Alarm'));
        $this->assertSame(\MAP5000\AreaState::Alarm, $this->value($Area, 'State'));
        $this->assertTrue($this->value($Point, 'Alarm'));
        $this->assertSame(\MAP5000\DeviceState::Alarm, $this->value($Point, 'State'));
        $this->assertFalse($this->value($OtherArea, 'Alarm'));

        // Zwischenspeicher liefert Ressource und Vorfälle der SIID
        $Result = unserialize($Intf->ForwardData(json_encode(['DataID' => \MAP5000\GUID::SendToIO, 'Method' => 'LocalState', 'URI' => '/1.1.Area.2.4', 'Payload' => ''])));
        $this->assertSame(200, $Result['HttpCode']);
        $this->assertTrue($Result['Resource']['armed']);
        $this->assertArrayHasKey('/inc/1.1.Area.2.4/234', $Result['Incidents']);
        $Result = unserialize($Intf->ForwardData(json_encode(['DataID' => \MAP5000\GUID::SendToIO, 'Method' => 'LocalState', 'URI' => '/1.1.Area.2.5', 'Payload' => ''])));
        $this->assertSame([], $Result['Incidents']);

        $Distribute->invoke($Intf, 'DELETED', $Incident);
        $this->assertFalse($this->value($Area, 'Alarm'));
        $this->assertFalse($this->value($Point, 'Alarm'));
        $this->assertSame(\MAP5000\AreaState::Armed, $this->value($Area, 'State'));
    }

    public function testIOLocalStateWithoutCache(): void
    {
        $Area = $this->createChild(\MAP5000\GUID::Area, '1.1.Area.2.3');
        $Intf = IPS\InstanceManager::getInstanceInterface($this->IO);
        $Result = unserialize($Intf->ForwardData(json_encode(['DataID' => \MAP5000\GUID::SendToIO, 'Method' => 'LocalState', 'URI' => '/1.1.Area.2.3', 'Payload' => ''])));
        $this->assertSame(0, $Result['HttpCode']);
        $this->assertNull($Result['Resource']);
        // normale Anfrage ohne Verbindung: Fehler ohne HTTP-Code
        $Result = unserialize($Intf->ForwardData(json_encode(['DataID' => \MAP5000\GUID::SendToIO, 'Method' => 'GET', 'URI' => '/areas', 'Payload' => ''])));
        $this->assertSame(0, $Result['HttpCode']);
        $this->assertNotEmpty($Result['Error']);
    }

    /**
     * Nach 401/403 löst ein ApplyChanges (Event Control) keinen neuen Anmeldeversuch aus, solange die Zugangsdaten gleich bleiben.
     */
    public function testIOUnauthorizedGuard(): void
    {
        IPS_SetConfiguration($this->IO, json_encode(['Open' => true, 'Host' => '192.0.2.1', 'Username' => 'user', 'Password' => 'secret']));
        $Intf = IPS\InstanceManager::getInstanceInterface($this->IO);
        $Hash = md5(implode('|', ['192.0.2.1', 'user', 'secret']));
        $Write = new ReflectionMethod($Intf, 'WriteAttributeString');
        $Read = new ReflectionMethod($Intf, 'ReadAttributeString');
        $Write->invoke($Intf, 'AuthFailedHash', $Hash);
        IPS_ApplyChanges($this->IO);
        $this->assertSame(IS_EBASE + 2, IPS_GetInstance($this->IO)['InstanceStatus']);
        $this->assertSame($Hash, $Read->invoke($Intf, 'AuthFailedHash'));
        // geänderte Zugangsdaten heben die Sperre auf; ohne Verbindung endet der Verbindungsaufbau mit 201
        IPS_SetConfiguration($this->IO, json_encode(['Open' => true, 'Host' => '192.0.2.1', 'Username' => 'user', 'Password' => 'other']));
        IPS_ApplyChanges($this->IO);
        $this->assertSame('', $Read->invoke($Intf, 'AuthFailedHash'));
        $this->assertNotSame(IS_EBASE + 2, IPS_GetInstance($this->IO)['InstanceStatus']);
    }

    /**
     * Beschriftungen der Schaltflächen in RowLayouts des Formulars.
     *
     * @return string[]
     */
    private function formButtons(int $InstanceID): array
    {
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($InstanceID)->GetConfigurationForm(), true);
        $Buttons = [];
        foreach ($Form['actions'] as $Action) {
            foreach ($Action['items'] ?? [] as $Item) {
                if (($Item['type'] ?? '') == 'Button') {
                    $Buttons[] = $Item['caption'];
                }
            }
        }
        return $Buttons;
    }

    private static function fixture(string $Name): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $Name), true);
    }

    private function createChild(string $ModuleID, string $SIID, bool $Detail = true): int
    {
        $Id = IPS_CreateInstance($ModuleID);
        if ($SIID != '') {
            $Config = ['SIID' => $SIID];
            if (in_array($ModuleID, [\MAP5000\GUID::Area, \MAP5000\GUID::Device], true)) {
                $Config['DetailVariables'] = $Detail;
            }
            IPS_SetConfiguration($Id, json_encode($Config));
        }
        IPS_ConnectInstance($Id, $this->IO);
        IPS_ApplyChanges($Id);
        return $Id;
    }

    private function send(int $Id, string $SIID, string $Event, string $Key, array $Data): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($Id);
        $Intf->ReceiveData(json_encode([
            'DataID' => \MAP5000\GUID::SendToChildren,
            'SIID'   => $SIID,
            'Event'  => $Event,
            $Key     => $Data
        ], JSON_UNESCAPED_SLASHES));
    }

    private function value(int $Id, string $Ident): mixed
    {
        $VarID = IPS_GetObjectIDByIdent($Ident, $Id);
        return GetValue($VarID);
    }
}
