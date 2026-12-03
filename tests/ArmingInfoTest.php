<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Klartext der Scharfschalt-Gründe und Namensauflösung aus /config.
 */
class ArmingInfoTest extends TestCase
{
    public function testNamesFromConfig(): void
    {
        $Names = \MAP5000\ArmingInfoText::NamesFromConfig(self::fixture('config_example.json'));
        $this->assertSame('GAA & Technikraum', $Names['1.1.Area.2.3']['name']);
        $this->assertSame(\MAP5000\DeviceTypes::Area, $Names['1.1.Area.2.3']['type']);
        $this->assertSame('Internal program 01', $Names['internalprogram/1']['name']);
        $this->assertSame('[Melder 1]', $Names['1.1.Point.21001.9']['name']);
        $this->assertSame('POINT.PIR', $Names['1.1.Point.21001.9']['type']);
        $this->assertTrue($Names['1.1.Point.21001.9']['bypassable']);
        $this->assertSame(['1.1.Point.21001.9', '1.1.Output.21001.1'], $Names['1.1.Area.2.3']['devices']);
        $this->assertCount(8, $Names);
    }

    /**
     * Ersatz für ARMINGINFO: gestörter Melder im Bereich (abschaltbar), aktiver Melder, systemweit gestörtes Gerät im
     * Zentralenbereich, offene Vorfälle; gesperrte und abgeschaltete Geräte zählen nicht.
     */
    public function testLocalReasons(): void
    {
        $Names = \MAP5000\ArmingInfoText::NamesFromConfig(self::fixture('config_example.json'));
        $States = [
            '1.1.Point.21001.9'    => ['opState' => 'MALFUNCTION', 'enabled' => true, 'bypassed' => false, 'active' => false],
            '1.1.Output.21001.1'   => ['opState' => 'OK', 'enabled' => true, 'on' => true],
            '1.1.Module.21001.001' => ['opState' => 'OK', 'enabled' => true, 'incs' => ['/inc/1.1.ControlPanelArea.1.1/1'], 'active' => true]
        ];
        $State = function (string $SIID) use (&$States): ?array
        {
            return $States[$SIID] ?? null;
        };
        $Text = \MAP5000\ArmingInfoText::LocalReasons('1.1.Area.2.3', $Names, $State, ['/inc/1.1.Area.2.3/1' => []], fn ($T) => $T);
        $this->assertSame(
            \MAP5000\ArmingInfoText::LocalPrefix . ': Bypassable faulted devices: [Melder 1]; System wide devices faulted: Onboard I/O; Pending incidents in area',
            $Text
        );
        // Melder nur aktiv, Deckelkontakt gesperrt
        $States['1.1.Point.21001.9'] = ['opState' => 'OK', 'enabled' => true, 'bypassed' => false, 'active' => true];
        $States['1.1.Module.21001.001']['enabled'] = false;
        $Text = \MAP5000\ArmingInfoText::LocalReasons('1.1.Area.2.3', $Names, $State, [], fn ($T) => $T);
        $this->assertSame(\MAP5000\ArmingInfoText::LocalPrefix . ': Devices not in normal state: [Melder 1]', $Text);
        // abgeschalteter Melder zählt nicht, nichts gefunden
        $States['1.1.Point.21001.9']['bypassed'] = true;
        $Text = \MAP5000\ArmingInfoText::LocalReasons('1.1.Area.2.3', $Names, $State, [], fn ($T) => $T);
        $this->assertSame(\MAP5000\ArmingInfoText::LocalPrefix . ': ' . \MAP5000\ArmingInfoText::LocalUnknown, $Text);
    }

    public function testBuildFromSpecExample(): void
    {
        // Beispiel aus dem Resource Model, Kap. 15.11 (SIIDs dort in Kleinschreibung)
        $Info = self::fixture('arminginfo_example.json');
        $Names = [
            '1.1.Point.1.1' => ['name' => 'Fenster Küche', 'type' => 'POINT.CONTACT'],
            '1.1.Point.2.3' => ['name' => 'Sabotage Zentrale', 'type' => 'POINT.TAMPER'],
            '1.1.Area.2.2'  => ['name' => 'Lager', 'type' => 'AREA']
        ];
        $Text = \MAP5000\ArmingInfoText::Build($Info, $Names, fn (string $T): string => '<' . $T . '>');
        $Parts = explode('; ', $Text);
        $this->assertSame('<Bypassable faulted devices>: Fenster Küche, <Unknown device>', $Parts[0]); // unbekannte SIID ohne Namen, keine SIID in der Anzeige
        $this->assertSame('<Non-bypassable faulted devices>: Sabotage Zentrale, <Unknown device>', $Parts[1]);
        $this->assertContains('<Related areas not ready to arm>: Lager', $Parts);
        $this->assertContains('<Pending incidents in area>', $Parts);
        $this->assertContains('<Area in walktest>', $Parts);
        $this->assertContains('<Virtual outputs off prevent disarming>: <Unknown device>', $Parts);
        // false-Flags und leere Listen erscheinen nicht
        $this->assertStringNotContainsString('Too many bypassed devices', $Text);
        $this->assertStringNotContainsString('Active blocking time', $Text);
    }

    public function testSystemResourceNames(): void
    {
        $this->assertSame('<Panel CPU>', \MAP5000\ArmingInfoText::ResolveName([], '1.1.MapCPU.31001.1', fn ($T) => '<' . $T . '>'));
        // keine SIIDs in der Anzeige
        $this->assertSame('<Unknown device>', \MAP5000\ArmingInfoText::ResolveName([], '1.1.Point.9.9', fn ($T) => '<' . $T . '>'));
        $this->assertSame('Panel CPU', \MAP5000\ArmingInfoText::ResolveName([], '1.1.MapCPU.31001.1'));
        $this->assertSame('Unknown device', \MAP5000\ArmingInfoText::ResolveName([], '1.1.Point.1.1'));
        $Translation = json_decode((string) file_get_contents(__DIR__ . '/../MAP5000 Area/locale.json'), true)['translations']['de'];
        foreach (\MAP5000\ArmingInfoText::SystemNames as $Label) {
            $this->assertArrayHasKey($Label, $Translation);
        }
    }

    public function testBuildEmptyAndInternalProgram(): void
    {
        $this->assertSame('', \MAP5000\ArmingInfoText::Build(['armed' => false, 'readyToArm' => true, 'whyNotReadyToArm' => []], [], fn ($T) => $T));
        $Text = \MAP5000\ArmingInfoText::Build(['activated' => false, 'canBeActivated' => false, 'deviceList' => ['/1.1.Point.21001.9']], \MAP5000\ArmingInfoText::NamesFromConfig(self::fixture('config_example.json')), fn ($T) => $T);
        $this->assertSame('Devices preventing activation: [Melder 1]', $Text);
    }

    public function testAllReasonLabelsAreTranslatedInArea(): void
    {
        $Translation = json_decode((string) file_get_contents(__DIR__ . '/../MAP5000 Area/locale.json'), true)['translations']['de'];
        $Missing = [];
        foreach (array_merge(\MAP5000\ArmingInfoText::ListReasons, \MAP5000\ArmingInfoText::FlagReasons, \MAP5000\ArmingInfoText::LocalLabels) as $Label) {
            if (!isset($Translation[$Label])) {
                $Missing[] = $Label;
            }
        }
        $this->assertSame([], $Missing);
    }
    private static function fixture(string $Name): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $Name), true);
    }
}
