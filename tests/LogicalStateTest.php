<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Prüft die Hilfsklassen ohne Symcon: logische Zustände, Vorfälle, Typen.
 */
class LogicalStateTest extends TestCase
{
    public function testAreaStateFromRealEvent(): void
    {
        $Event = self::fixture('event_area_chime_2017.json')['evts'][0];
        $this->assertSame('CHANGED', $Event['type']);
        $this->assertSame(['chimeModeActive'], $Event['props']);
        $Area = $Event['evt'];
        // unscharf, readyToArm false -> nicht scharfschaltbereit
        $this->assertSame(\MAP5000\AreaState::DisarmedNotReady, \MAP5000\LogicalState::Area($Area, false, false));
        $this->assertSame(\MAP5000\AreaState::Alarm, \MAP5000\LogicalState::Area($Area, true, false));
        $this->assertSame(\MAP5000\AreaState::Trouble, \MAP5000\LogicalState::Area($Area, false, true));
    }

    public function testAreaStates(): void
    {
        $Base = ['armed' => false, 'transitionalState' => '', 'readyToArm' => true];
        $this->assertSame(\MAP5000\AreaState::Disarmed, \MAP5000\LogicalState::Area($Base, false, false));
        $this->assertSame(\MAP5000\AreaState::ExitDelay, \MAP5000\LogicalState::Area(['armed' => false, 'transitionalState' => 'INEXITDELAY'], false, false));
        $this->assertSame(\MAP5000\AreaState::Armed, \MAP5000\LogicalState::Area(['armed' => true, 'transitionalState' => ''], false, false));
        $this->assertSame(\MAP5000\AreaState::EntryDelay, \MAP5000\LogicalState::Area(['armed' => true, 'transitionalState' => 'INENTRYDELAY'], false, false));
        // scharf mit Störung bleibt scharf, Alarm hat Vorrang
        $this->assertSame(\MAP5000\AreaState::Armed, \MAP5000\LogicalState::Area(['armed' => true], false, true));
        $this->assertSame(\MAP5000\AreaState::Alarm, \MAP5000\LogicalState::Area(['armed' => true], true, true));
    }

    public function testDeviceStates(): void
    {
        $Point = ['opState' => 'OK', 'enabled' => true, 'bypassed' => false, 'walktest' => 'NONE', 'active' => false];
        $this->assertSame(\MAP5000\DeviceState::Normal, \MAP5000\LogicalState::Device($Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Active, \MAP5000\LogicalState::Device(['active' => true] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Active, \MAP5000\LogicalState::Device(['opState' => 'OK', 'enabled' => true, 'on' => true], false, false));
        $this->assertSame(\MAP5000\DeviceState::Walktest, \MAP5000\LogicalState::Device(['walktest' => 'STARTED'] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Walktest, \MAP5000\LogicalState::Device(['walktest' => 'SUCCESS', 'active' => true] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Bypassed, \MAP5000\LogicalState::Device(['bypassed' => true, 'active' => true] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Disabled, \MAP5000\LogicalState::Device(['enabled' => false, 'bypassed' => true] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Trouble, \MAP5000\LogicalState::Device(['opState' => 'MALFUNCTION'] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Trouble, \MAP5000\LogicalState::Device(['opState' => 'INIT'] + $Point, false, false));
        $this->assertSame(\MAP5000\DeviceState::Trouble, \MAP5000\LogicalState::Device($Point, false, true));
        $this->assertSame(\MAP5000\DeviceState::Alarm, \MAP5000\LogicalState::Device(['opState' => 'MALFUNCTION'] + $Point, true, true));
        // Gerät ohne enabled (z. B. psCanOp) ist nicht gesperrt
        $this->assertSame(\MAP5000\DeviceState::Normal, \MAP5000\LogicalState::Device(['opState' => 'OK'], false, false));
    }

    public function testDeviceModeAndCommands(): void
    {
        $Point = ['enabled' => true, 'bypassed' => false];
        $this->assertSame(\MAP5000\DeviceMode::Normal, \MAP5000\LogicalState::DeviceMode($Point));
        $this->assertSame(\MAP5000\DeviceMode::Bypassed, \MAP5000\LogicalState::DeviceMode(['enabled' => true, 'bypassed' => true]));
        // gesperrt (disabled) hat Vorrang vor abgeschaltet (bypassed)
        $this->assertSame(\MAP5000\DeviceMode::Disabled, \MAP5000\LogicalState::DeviceMode(['enabled' => false, 'bypassed' => true]));
        $this->assertSame(\MAP5000\DeviceMode::Deactivated, \MAP5000\LogicalState::DeviceMode(['enabled' => true, 'activated' => false]));
        $this->assertSame(\MAP5000\DeviceMode::Normal, \MAP5000\LogicalState::DeviceMode(['opState' => 'OK']));

        $this->assertSame(['BYPASS'], \MAP5000\LogicalState::DeviceModeCommands($Point, \MAP5000\DeviceMode::Bypassed));
        $this->assertSame(['DISABLE'], \MAP5000\LogicalState::DeviceModeCommands($Point, \MAP5000\DeviceMode::Disabled));
        $this->assertSame([], \MAP5000\LogicalState::DeviceModeCommands($Point, \MAP5000\DeviceMode::Normal));
        $this->assertSame(['UNBYPASS', 'DISABLE'], \MAP5000\LogicalState::DeviceModeCommands(['enabled' => true, 'bypassed' => true], \MAP5000\DeviceMode::Disabled));
        $this->assertSame(['ENABLE', 'BYPASS'], \MAP5000\LogicalState::DeviceModeCommands(['enabled' => false, 'bypassed' => false], \MAP5000\DeviceMode::Bypassed));
        $this->assertSame(['UNBYPASS', 'ENABLE'], \MAP5000\LogicalState::DeviceModeCommands(['enabled' => false, 'bypassed' => true], \MAP5000\DeviceMode::Normal));
        $this->assertSame(['ACTIVATE'], \MAP5000\LogicalState::DeviceModeCommands(['enabled' => true, 'activated' => false], \MAP5000\DeviceMode::Normal));
        $this->assertSame(['DEACTIVATE'], \MAP5000\LogicalState::DeviceModeCommands(['enabled' => true, 'activated' => true], \MAP5000\DeviceMode::Deactivated));

        $this->assertSame(\MAP5000\AreaTestMode::None, \MAP5000\LogicalState::AreaTestMode(['walktest' => '', 'motionDetectorTestActive' => false]));
        $this->assertSame(\MAP5000\AreaTestMode::Walktest, \MAP5000\LogicalState::AreaTestMode(['walktest' => '/walktest/1', 'motionDetectorTestActive' => false]));
        $this->assertSame(\MAP5000\AreaTestMode::MotionDetectorTest, \MAP5000\LogicalState::AreaTestMode(['walktest' => '', 'motionDetectorTestActive' => true]));
    }

    public function testIncidentHelpers(): void
    {
        $Incident = self::fixture('incident_intrusion.json');
        $this->assertTrue(\MAP5000\Incident::IsIncident($Incident));
        $this->assertTrue(\MAP5000\Incident::IsAlarm($Incident));
        $this->assertFalse(\MAP5000\Incident::IsTrouble($Incident));
        $this->assertSame(['1.1.Area.2.4', '1.1.Point.5.23'], \MAP5000\Incident::Targets($Incident));
        $this->assertSame(['Alarm', 'Intrusion', 'General'], \MAP5000\Incident::SplitType($Incident['incType']));
        $this->assertSame(['Trouble', 'System', 'Battery Low'], \MAP5000\Incident::SplitType('Trouble.System.Battery Low'));
        $this->assertFalse(\MAP5000\Incident::IsIncident(self::fixture('event_area_chime_2017.json')['evts'][0]['evt']));
        $this->assertTrue(\MAP5000\Incident::IsIncident(['@type' => ['IN.inc.1'], '@self' => '/x']));
        $this->assertSame('1.1.Area.2.4', \MAP5000\Incident::UrlToSIID('/1.1.Area.2.4'));
        $this->assertSame('internalprogram/1', \MAP5000\Incident::UrlToSIID('/internalprogram/1'));
    }

    public function testTimestamps(): void
    {
        $this->assertSame(0, \MAP5000\LogicalState::TimestampToUnix(''));
        $this->assertSame(1405865502, \MAP5000\LogicalState::TimestampToUnix('2014-07-20T14:11:42Z'));
        $this->assertSame(1405865502, \MAP5000\LogicalState::TimestampToUnix('2014-07-20T16:11:42+02:00'));
        $this->assertSame(1502309975, \MAP5000\LogicalState::TimestampToUnix('2017-08-09T22:19:35.161+02:00'));
    }

    public function testDeviceTypes(): void
    {
        $this->assertSame(['POINT', 'PIR'], \MAP5000\DeviceTypes::Split('POINT.PIR'));
        $this->assertSame(['BATTERY', ''], \MAP5000\DeviceTypes::Split('BATTERY'));
        $this->assertSame(['SUPERV', 'OII'], \MAP5000\DeviceTypes::Split('SUPERV.OII'));
        foreach (['POINT', 'FIREDETECTOR', 'OUTPUT', 'LSNBUS', 'KEYSWITCH', 'COMMUNICATOR', 'COUPLER', 'LSNAUX', 'GROUNDFAULT', 'BATTERYCHARGER', 'BATTERY', 'MAINS', 'PSCANOUTPUT', 'POWERDEVICE', 'PRINTER', 'BLOCKLOCK', 'SMARTKEY', 'DEMODULE', 'POWERSUPPLY', 'LSNGATEWAY', 'KEYPAD', 'OII', 'SUPERV'] as $Type) {
            $this->assertArrayHasKey($Type, \MAP5000\DeviceTypes::Types, $Type);
        }
    }

    public function testAllVariableMapsCoverEnumerations(): void
    {
        // Jeder Map-Wert hat eine Option in der Aufzählung
        foreach ([\MAP5000\Variables::Area(), \MAP5000\Variables::Device(), \MAP5000\Variables::Panel()] as $Definitions) {
            foreach ($Definitions as $Ident => $Definition) {
                if (!isset($Definition[\MAP5000\Definition::Map])) {
                    continue;
                }
                $Presentation = $Definition[\MAP5000\Definition::Presentation];
                $Values = isset($Presentation['INTERVALS']) ? array_column($Presentation['INTERVALS'], 'IntervalMinValue') : array_column($Presentation['OPTIONS'], 'Value');
                foreach ($Definition[\MAP5000\Definition::Map] as $Key => $Value) {
                    $this->assertContains($Value, $Values, $Ident . ': ' . $Key);
                }
            }
        }
    }
    private static function fixture(string $Name): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $Name), true);
    }
}
