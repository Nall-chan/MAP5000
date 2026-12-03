<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/../libs/MAP5000Class.php';

use PHPUnit\Framework\TestCase;

/**
 * Prüft die Darstellungen aller Variablendefinitionen gegen die Parameter, die Symcon je Darstellung
 * und Variablentyp kennt (tests/presentations.json aus IPS_GetPresentation, Symcon 9.1), und ob
 * jede Beschriftung im jeweiligen Modul übersetzt ist.
 */
class PresentationTest extends TestCase
{
    /** Felder eines Intervalls der Wertanzeige laut IPS_GetPresentation (Symcon 9.1) */
    private const IntervalFields = ['ColorActive', 'ColorValue', 'ConstantActive', 'ConstantValue', 'ContentColorActive', 'ContentColorValue', 'ConversionFactor', 'DigitsActive', 'DigitsValue', 'IconActive', 'IconValue', 'IntervalMaxValue', 'IntervalMinValue', 'PrefixActive', 'PrefixValue', 'SuffixActive', 'SuffixValue'];

    public function testAllPresentationsUseKnownParameters(): void
    {
        $Reference = json_decode((string) file_get_contents(__DIR__ . '/presentations.json'), true);
        $ById = array_column($Reference, null, 'id');
        $Errors = [];
        foreach (self::definitions() as $Module => $Definitions) {
            foreach ($Definitions as $Ident => $Definition) {
                $Name = $Module . '.' . $Ident;
                $Presentation = $Definition[\MAP5000\Definition::Presentation];
                $VarType = $Definition[\MAP5000\Definition::Type];
                $Known = $ById[$Presentation['PRESENTATION'] ?? ''] ?? null;
                if ($Known === null) {
                    $Errors[] = $Name . ': unknown presentation';
                    continue;
                }
                if (($Known['restrict'] !== null) && !in_array($VarType, $Known['restrict'], true)) {
                    $Errors[] = $Name . ': variable type ' . $VarType . ' not allowed';
                }
                $Allowed = array_merge($Known['top'], ['PRESENTATION']);
                $OptionFields = [];
                foreach ($Known['groups'] as $Group) {
                    if (in_array($VarType, $Group['types'], true)) {
                        $Allowed = array_merge($Allowed, $Group['params']);
                        $OptionFields = $Group['options'] ?? [];
                        break;
                    }
                }
                foreach (array_keys($Presentation) as $Parameter) {
                    if (!in_array($Parameter, $Allowed, true)) {
                        $Errors[] = $Name . ': parameter ' . $Parameter;
                    }
                }
                foreach ($Presentation['OPTIONS'] ?? [] as $Option) {
                    foreach (array_keys($Option) as $Field) {
                        if (!in_array($Field, $OptionFields, true)) {
                            $Errors[] = $Name . ': option field ' . $Field;
                        }
                    }
                }
                foreach ($Presentation['INTERVALS'] ?? [] as $Interval) {
                    foreach (array_keys($Interval) as $Field) {
                        if (!in_array($Field, self::IntervalFields, true)) {
                            $Errors[] = $Name . ': interval field ' . $Field;
                        }
                    }
                }
                if (isset($Presentation['INTERVALS']) && !in_array($VarType, [VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT], true)) {
                    $Errors[] = $Name . ': intervals only for numeric variables';
                }
                if (isset($Presentation['OPTIONS']) && ($Presentation['PRESENTATION'] == VARIABLE_PRESENTATION_VALUE_PRESENTATION) && !in_array($VarType, [VARIABLETYPE_BOOLEAN, VARIABLETYPE_STRING], true)) {
                    $Errors[] = $Name . ': value presentation knows OPTIONS only for boolean and string';
                }
                if (($Presentation['PRESENTATION'] == VARIABLE_PRESENTATION_ENUMERATION) && empty($Definition[\MAP5000\Definition::Action])) {
                    $Errors[] = $Name . ': enumeration needs an action';
                }
            }
        }
        $this->assertSame([], $Errors);
    }

    /**
     * Variablennamen, Beschriftungen von Optionen und Suffixe sind je Modul übersetzt.
     */
    public function testAllCaptionsAreTranslated(): void
    {
        $Missing = [];
        foreach (self::definitions() as $Module => $Definitions) {
            $Translation = json_decode((string) file_get_contents(__DIR__ . '/../' . $Module . '/locale.json'), true)['translations']['de'];
            foreach ($Definitions as $Ident => $Definition) {
                $Texts = [$Definition[\MAP5000\Definition::Name]];
                $Presentation = $Definition[\MAP5000\Definition::Presentation];
                foreach ($Presentation['OPTIONS'] ?? [] as $Option) {
                    $Texts[] = $Option['Caption'];
                }
                foreach ($Presentation['INTERVALS'] ?? [] as $Interval) {
                    $Texts[] = $Interval['ConstantValue'];
                }
                foreach (['PREFIX', 'SUFFIX'] as $Key) {
                    if (!empty($Presentation[$Key])) {
                        $Texts[] = $Presentation[$Key];
                    }
                }
                foreach ($Texts as $Text) {
                    if (!isset($Translation[$Text])) {
                        $Missing[] = $Module . '.' . $Ident . ': ' . $Text;
                    }
                }
            }
        }
        $this->assertSame([], $Missing);
    }

    /**
     * Jeder Text aus Translate('...') im Modul und in der Basisklasse ist im locale.json des Moduls übersetzt.
     */
    public function testAllTranslateCallsAreTranslated(): void
    {
        $Base = (string) file_get_contents(__DIR__ . '/../libs/MAP5000DeviceBase.php');
        $Missing = [];
        foreach (glob(__DIR__ . '/../MAP5000 */module.php') as $File) {
            $Module = basename(dirname($File));
            $Translation = json_decode((string) file_get_contents(dirname($File) . '/locale.json'), true)['translations']['de'];
            $Source = (string) file_get_contents($File);
            if (strpos($Source, 'MAP5000DeviceBase') !== false) {
                $Source .= $Base;
            }
            preg_match_all("/Translate\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $Source, $Matches);
            foreach (array_unique($Matches[1]) as $Text) {
                $Text = str_replace("\\'", "'", $Text);
                if (!isset($Translation[$Text])) {
                    $Missing[] = $Module . ': ' . $Text;
                }
            }
        }
        $this->assertSame([], $Missing);
    }

    /**
     * Alle Texte der Formulare (caption, confirm) sind übersetzt.
     */
    public function testAllFormCaptionsAreTranslated(): void
    {
        $Missing = [];
        foreach (glob(__DIR__ . '/../MAP5000 */form.json') as $File) {
            $Module = basename(dirname($File));
            $Translation = json_decode((string) file_get_contents(dirname($File) . '/locale.json'), true)['translations']['de'];
            $Form = json_decode((string) file_get_contents($File), true);
            array_walk_recursive($Form, function ($Value, $Key) use (&$Missing, $Translation, $Module)
            {
                if (in_array($Key, ['caption', 'confirm'], true) && ($Value !== '') && !isset($Translation[$Value])) {
                    $Missing[] = $Module . ': ' . $Value;
                }
            });
        }
        $this->assertSame([], $Missing);
    }

    /**
     * Gerätetypen des Konfigurators sind übersetzt.
     */
    public function testDeviceTypesAreTranslated(): void
    {
        $Translation = json_decode((string) file_get_contents(__DIR__ . '/../MAP5000 Configurator/locale.json'), true)['translations']['de'];
        $Missing = [];
        foreach (array_merge(\MAP5000\DeviceTypes::Types, \MAP5000\DeviceTypes::SubTypes) as $Text) {
            if (!isset($Translation[$Text])) {
                $Missing[] = $Text;
            }
        }
        $this->assertSame([], $Missing);
    }
    /**
     * Der Modulname aus module.json ist in locale.json übersetzt (Symcon zeigt ihn sonst englisch).
     */
    public function testModuleNamesAreTranslated(): void
    {
        $Missing = [];
        foreach (glob(__DIR__ . '/../MAP5000 */module.json') as $File) {
            $Name = json_decode((string) file_get_contents($File), true)['name'];
            $Translation = json_decode((string) file_get_contents(dirname($File) . '/locale.json'), true)['translations']['de'];
            if (!isset($Translation[$Name])) {
                $Missing[] = $Name;
            }
        }
        $this->assertSame([], $Missing);
    }
    /**
     * Modul => Variablendefinitionen
     */
    private static function definitions(): array
    {
        return [
            'MAP5000 Area'             => \MAP5000\Variables::Area(),
            'MAP5000 Device'           => \MAP5000\Variables::Device() + [
                'StateOutput' => \MAP5000\Variables::DeviceStateDefinition(\MAP5000\Variables::KindOutput),
                'ModePlain'   => \MAP5000\Variables::DeviceModeDefinition(false, false),
                'ModeKeypad'  => \MAP5000\Variables::DeviceModeDefinition(false, true)
            ],
            'MAP5000 Internal Program' => \MAP5000\Variables::InternalProgram(),
            'MAP5000 Panel'            => \MAP5000\Variables::Panel()
        ];
    }
}
