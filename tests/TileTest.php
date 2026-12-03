<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Kachel des Bereichs (HTML-SDK): Daten, Nachladen, Übersetzungen.
 */
class TileTest extends TestCase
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

    public function testAreaTileDataAndHtml(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface($this->IO);
        (new ReflectionMethod($IO, 'StoreConfig'))->invoke($IO, self::fixture('config_example.json'));
        $Area = IPS_CreateInstance(\MAP5000\GUID::Area);
        IPS_SetConfiguration($Area, json_encode(['SIID' => '1.1.Area.2.4']));
        IPS_ConnectInstance($Area, $this->IO);
        IPS_ApplyChanges($Area); // holt die Namen aus dem IO
        $Distribute = new ReflectionMethod($IO, 'Distribute');
        $Distribute->invoke($IO, 'STATE', ['@type' => ['IN.area.1'], '@self' => '/1.1.Area.2.4', 'armed' => false, 'readyToArm' => true, 'readyToDisarm' => false, 'oiiArmable' => true, 'chimeModeActive' => false]);
        $Incident = self::fixture('incident_intrusion.json');
        $Incident['triggeredBy'] = '/1.1.Point.21001.9';
        $Distribute->invoke($IO, 'CREATED', $Incident);

        $Intf = IPS\InstanceManager::getInstanceInterface($Area);
        $Data = (new ReflectionMethod($Intf, 'GetTileData'))->invoke($Intf);
        $this->assertSame(\MAP5000\AreaState::Alarm, $Data['state']['value']);
        $this->assertSame(\MAP5000\Presentation::ColorRed, $Data['state']['color']);
        $this->assertSame('bell', $Data['state']['icon']);
        $this->assertTrue($Data['armed']['action']);
        $this->assertFalse($Data['armed']['value']);
        $this->assertTrue($Data['alarm']['value']); // aus den Vorfällen, ohne Variable
        $this->assertSame(\MAP5000\Presentation::ColorRed, $Data['alarm']['color']);
        $this->assertFalse($Data['trouble']['value']);
        $this->assertFalse(@IPS_GetObjectIDByIdent('Alarm', $Area));
        $this->assertNull($Data['testMode']); // Felder nicht geliefert, keine Variable
        $this->assertNull($Data['readyToForceArm']); // noch keine ARMINGINFO-Antwort
        $this->assertCount(1, $Data['incidents']);
        $this->assertSame('[Melder 1]', $Data['incidents'][0]['device']);
        $this->assertTrue($Data['incidents'][0]['alarm']);
        $this->assertFalse($Data['incidents'][0]['handled']);
        $this->assertStringContainsString($Intf->Translate('Intrusion'), $Data['incidents'][0]['text']);

        // Zwangsscharf laut letzter ARMINGINFO-Antwort
        $Intf->ReadyToForceArm = \MAP5000\ArmingInfoText::ForceArmYes;
        $Data = (new ReflectionMethod($Intf, 'GetTileData'))->invoke($Intf);
        $this->assertTrue($Data['readyToForceArm']);
        $Intf->ReadyToForceArm = \MAP5000\ArmingInfoText::ForceArmNo;
        $Data = (new ReflectionMethod($Intf, 'GetTileData'))->invoke($Intf);
        $this->assertFalse($Data['readyToForceArm']);

        $Html = $Intf->GetVisualizationTile();
        $this->assertStringContainsString('window.MT_CONFIG = {', $Html);
        $this->assertStringContainsString('"instance":' . $Area, $Html);
        $this->assertStringContainsString('MT.render = ', $Html);
        $this->assertStringNotContainsString('/*MODULE*/', $Html);
        $this->assertStringNotContainsString('/*STYLE*/', $Html);
        // eingebettetes JSON ist für <script> maskiert
        $this->assertStringNotContainsString('</script>"', $Html);

        // Nachladen der Kachel ist eine gültige Aktion
        $Intf->RequestAction('TileReload', true);
        $this->assertTrue(true);
    }

    public function testTileTextsAreTranslated(): void
    {
        $Area = IPS_CreateInstance(\MAP5000\GUID::Area);
        $Intf = IPS\InstanceManager::getInstanceInterface($Area);
        $Keys = (new ReflectionMethod($Intf, 'GetTileTextKeys'))->invoke($Intf);
        $Core = (new ReflectionProperty($Intf, 'TileCoreTexts'))->getValue();
        $Translation = json_decode((string) file_get_contents(__DIR__ . '/../MAP5000 Area/locale.json'), true)['translations']['de'];
        $Missing = [];
        foreach (array_merge($Core, $Keys) as $Text) {
            if (!isset($Translation[$Text])) {
                $Missing[] = $Text;
            }
        }
        $this->assertSame([], $Missing);
        // Alle T('…')-Aufrufe im Kachel-Skript sind als Schlüssel bekannt
        preg_match_all("/\\bT\\('((?:[^'\\\\]|\\\\.)*)'\\)/", (string) file_get_contents(__DIR__ . '/../MAP5000 Area/tile.js'), $Matches);
        $Unknown = array_diff(array_unique($Matches[1]), $Keys);
        $this->assertSame([], array_values($Unknown));
    }

    private static function fixture(string $Name): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $Name), true);
    }
}
