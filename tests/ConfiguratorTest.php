<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Baumliste des Konfigurators aus dem /config-Beispiel sowie der Konfigurations-Zwischenspeicher des IO.
 */
class ConfiguratorTest extends TestCase
{
    private int $IO = 0;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
        $this->IO = IPS_CreateInstance(\MAP5000\GUID::IO);
        IPS_SetConfiguration($this->IO, json_encode(['Open' => false, 'Host' => '192.0.2.1']));
        IPS_ApplyChanges($this->IO);
    }

    public function testBuildValuesTree(): void
    {
        $Configurator = IPS_CreateInstance(\MAP5000\GUID::Configurator);
        IPS_ConnectInstance($Configurator, $this->IO);
        IPS_ApplyChanges($Configurator);
        $Point = $this->createChild(\MAP5000\GUID::Device, '1.1.Point.21001.9');
        IPS_SetName($Point, 'Mein Melder');
        $Orphan = $this->createChild(\MAP5000\GUID::Device, '1.1.Point.99.9');
        $Panel = $this->createChild(\MAP5000\GUID::Panel, '');
        // Instanz an einem anderen IO darf nicht zugeordnet werden
        $OtherIO = IPS_CreateInstance(\MAP5000\GUID::IO);
        $Foreign = IPS_CreateInstance(\MAP5000\GUID::Area);
        IPS_SetConfiguration($Foreign, json_encode(['SIID' => '1.1.Area.2.3']));
        IPS_ConnectInstance($Foreign, $OtherIO);
        IPS_ApplyChanges($Foreign);

        $Intf = IPS\InstanceManager::getInstanceInterface($Configurator);
        $Values = (new ReflectionMethod($Intf, 'BuildValues'))->invoke($Intf, self::fixture('config_example.json'));
        $BySIID = array_column($Values, null, 'SIID');

        // Zentrale: vorhandene Instanz, kein create
        $this->assertSame($Panel, $BySIID['panel']['instanceID']);
        // create auch bei vorhandenen Instanzen (weiß = Konfiguration passt); ohne create wäre die Zeile rot (verwaist)
        $this->assertSame(\MAP5000\GUID::Panel, $BySIID['panel']['create']['moduleID']);

        // Bereiche oben, Geräte darunter
        $Area = $BySIID['1.1.Area.2.3'];
        $this->assertArrayNotHasKey('parent', $Area);
        $this->assertSame(0, $Area['instanceID']);
        $this->assertSame(\MAP5000\GUID::Area, $Area['create']['moduleID']);
        $this->assertSame('GAA & Technikraum', $Area['create']['name']);
        $this->assertSame(['SIID' => '1.1.Area.2.3'], $Area['create']['configuration']);
        $this->assertSame($Intf->Translate('Area'), $Area['type']);
        $this->assertSame($Intf->Translate('Control panel area'), $BySIID['1.1.ControlPanelArea.1.1']['type']);

        $Melder = $BySIID['1.1.Point.21001.9'];
        $this->assertSame($Area['id'], $Melder['parent']);
        $this->assertSame($Point, $Melder['instanceID']);
        $this->assertSame('Mein Melder', $Melder['name']);
        $this->assertSame(['SIID' => '1.1.Point.21001.9'], $Melder['create']['configuration']);
        $this->assertSame($Intf->Translate('Point') . ' (' . $Intf->Translate('motion detector') . ')', $Melder['type']);

        $Output = $BySIID['1.1.Output.21001.1'];
        $this->assertSame($Area['id'], $Output['parent']);
        $this->assertSame(\MAP5000\GUID::Device, $Output['create']['moduleID']);

        // Internprogramm und Geräte ohne Bereich oben
        $this->assertSame(\MAP5000\GUID::InternalProgram, $BySIID['internalprogram/1']['create']['moduleID']);
        $this->assertArrayNotHasKey('parent', $BySIID['1.1.PowerSupply.1.1']);
        $this->assertSame($Intf->Translate('Power supply'), $BySIID['1.1.PowerSupply.1.1']['type']);
        // Subtyp OII hat keine Beschriftung und bleibt roh
        $this->assertSame($Intf->Translate('Supervised connection') . ' (OII)', $BySIID['1.1.Superv.1.1']['type']);

        // Verwaiste Instanz erscheint mit Typ Unbekannt
        $this->assertSame($Orphan, $BySIID['1.1.Point.99.9']['instanceID']);
        $this->assertSame($Intf->Translate('Unknown'), $BySIID['1.1.Point.99.9']['type']);

        // IDs eindeutig
        $Ids = array_column($Values, 'id');
        $this->assertSame(count($Ids), count(array_unique($Ids)));
        // Zentrale, 2 Bereiche, 3 Geräte in Bereichen, Internprogramm, 2 Geräte ohne Bereich, verwaiste Instanz
        $this->assertCount(10, $Values);
    }

    public function testIOConfigCache(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->IO);
        $Request = json_encode(['DataID' => \MAP5000\GUID::SendToIO, 'Method' => 'LocalConfig', 'URI' => '/config', 'Payload' => '']);
        $Result = unserialize($Intf->ForwardData($Request));
        $this->assertSame(0, $Result['HttpCode']);
        $this->assertSame([], $Result['Config']);

        (new ReflectionMethod($Intf, 'StoreConfig'))->invoke($Intf, self::fixture('config_example.json'));
        $Result = unserialize($Intf->ForwardData($Request));
        $this->assertSame(200, $Result['HttpCode']);
        $this->assertSame('[Melder 1]', $Result['Config']['1.1.Point.21001.9']['name']);

        // Änderung der Konfiguration an der Zentrale (lastCfgUpdt) fordert /config neu an
        $Distribute = new ReflectionMethod($Intf, 'Distribute');
        $Distribute->invoke($Intf, 'STATE', ['@self' => '/panel', 'lastCfgUpdt' => '2026-01-01T00:00:00Z']);
        $this->assertFalse($Intf->__get('ConfigPending'));
        $Distribute->invoke($Intf, 'CHANGED', ['@self' => '/panel', 'lastCfgUpdt' => '2026-01-02T00:00:00Z']);
        $this->assertTrue($Intf->__get('ConfigPending'));
    }

    private static function fixture(string $Name): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $Name), true);
    }

    private function createChild(string $ModuleID, string $SIID): int
    {
        $Id = IPS_CreateInstance($ModuleID);
        if ($SIID != '') {
            IPS_SetConfiguration($Id, json_encode(['SIID' => $SIID]));
        }
        IPS_ConnectInstance($Id, $this->IO);
        IPS_ApplyChanges($Id);
        return $Id;
    }
}
