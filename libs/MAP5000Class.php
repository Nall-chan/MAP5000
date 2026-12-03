<?php

declare(strict_types=1);

namespace MAP5000;

/**
 * Gemeinsame Konstanten und Hilfsklassen der MAP5000-Library.
 *
 * @package       MAP5000
 * @author        Michael Tröger <micha@nall-chan.net>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 */

/**
 * GUIDs der Module und des Datenflusses.
 */
class GUID
{
    public const Library = '{57CC2654-6F36-44D7-8BF2-00B322757C25}';
    public const IO = '{637553AD-FCCA-459F-B55B-69389AD1FA2D}';
    public const Configurator = '{3F8A39D2-557A-463D-AF22-01B802653463}';
    public const Device = '{498DBE00-2607-40D9-9C6C-F3EB3AFA3B0D}';
    public const Panel = '{E9A40199-1E68-4C50-80E4-F85FB9F28C7C}';
    public const Area = '{5A0F5407-F219-47E1-A481-0843626122F3}';
    public const InternalProgram = '{C698BDEA-3087-4FC4-988F-ED5D0C1114BA}';

    /** Datenfluss Kind → IO */
    public const SendToIO = '{1150236A-FEB0-4AFD-BDDF-16FE4654F1A9}';
    /** Datenfluss IO → Kinder */
    public const SendToChildren = '{0D5310E8-B920-46AC-991B-EE4A57339FD0}';

    /** Alle Module unterhalb des IO (für den Konfigurator). */
    public const ChildModules = [self::Device, self::Panel, self::Area, self::InternalProgram];
}

/**
 * Schlüssel der Nachrichten vom Kind an den IO (ForwardData).
 */
class FlowToParent
{
    public const DataID = 'DataID';
    public const Method = 'Method';
    public const URI = 'URI';
    public const Payload = 'Payload';

    /** Pseudo-Methode: zwischengespeicherte Ressource und Vorfälle aus dem IO lesen, ohne die Zentrale zu fragen. */
    public const LocalState = 'LocalState';
    /** Pseudo-Methode: zwischengespeicherte Konfiguration (SIID => Name, Typ) aus dem IO lesen. */
    public const LocalConfig = 'LocalConfig';
}

/**
 * Schlüssel der Nachrichten vom IO an die Kinder (ReceiveData).
 */
class FlowToChildren
{
    public const DataID = 'DataID';
    /** SIID des Empfängers ohne führenden Schrägstrich, auch Filterkriterium der Kinder. */
    public const SIID = 'SIID';
    /** Ereignistyp (CHANGED, CREATED, DELETED) oder STATE für eine Zustandsabfrage. */
    public const Event = 'Event';
    /** Ressource des Empfängers (Area, Device, Panel, Internal Program). */
    public const Resource = 'Resource';
    /** Vorfall (Alarm/Störung), der den Empfänger betrifft. */
    public const Incident = 'Incident';

    public const EventState = 'STATE';
    public const EventChanged = 'CHANGED';
    public const EventCreated = 'CREATED';
    public const EventDeleted = 'DELETED';
}

/**
 * Antwort des IO auf ForwardData (serialisiertes Array).
 */
class IOResult
{
    /** HTTP-Statuscode, 0 bei Transportfehler (keine Verbindung, Zeitüberschreitung, IO nicht aktiv). */
    public const HttpCode = 'HttpCode';
    /** Antworttext (JSON oder bei 409 der Klartext-Grund). */
    public const Body = 'Body';
    /** Fehlertext des IO (übersetzt) bei Transportfehlern. */
    public const Error = 'Error';
    /** Bei LocalState: zwischengespeicherte Ressource oder null. */
    public const Resource = 'Resource';
    /** Bei LocalState: zwischengespeicherte Vorfälle (URL => Vorfall). */
    public const Incidents = 'Incidents';
    /** Bei LocalConfig: Konfiguration (SIID => [name, type]). */
    public const Config = 'Config';
}

/**
 * HTTP-Methoden.
 */
class HTTP
{
    public const GET = 'GET';
    public const POST = 'POST';
    public const DELETE = 'DELETE';
}

/**
 * Ressourcen-URLs der REST-API (Resource Model 1.0, REST-API 1.4).
 */
class Resource
{
    public const Description = '/desc';
    public const Panel = '/panel';
    public const Config = '/config';
    public const Subscriptions = '/sub';
    public const Areas = '/areas';
    public const Devices = '/devices';
    public const InternalPrograms = '/internalprograms';
    public const Incidents = '/inc';
    public const Walktests = '/walktests';
    public const SupervisedConnections = '/supervisedConns';
    public const OII = '/1.1.system.15.1';
    public const Time = '/time';

    /** SIID der Zentrale als Kind-Instanz (ohne führenden Schrägstrich). */
    public const PanelSIID = 'panel';

    /** URLs für eine Subscription auf alle relevanten Ressourcen (Resource Model Kap. 4). */
    public const SubscribeAll = [
        '/devices',
        '/areas',
        '/inc/*',
        '/1.1.system.15.1',
        '/supervisedConns',
        '/internalPrograms',
        '/panel',
        '/walktest/*'
    ];

    /** Schlüssel in jeder Ressource */
    public const Type = '@type';
    public const Self = '@self';
    public const Cmd = '@cmd';

    /** Ressourcentypen (Präfix ohne Versionsnummer) */
    public const TypeArea = 'IN.area';
    public const TypeIncident = 'IN.inc';
    public const TypeInternalProgram = 'IN.internalProgram';
    public const TypePanel = 'IN.panel';
    public const TypeKeypad = 'IN.keypad';
    public const TypePoint = 'IN.point';
    public const TypeOutput = 'IN.output';
    /** Interface für Gehtest und DIAGNOSE */
    public const TypeWalktest = 'IN.walkT';
    /** Gerätetypen mit Kommando FWVERSION (Spec 1.4: Keypad, LSN-Gateway, DE-Modul, Netzteil) */
    public const TypesWithFirmware = [self::TypeKeypad, 'IN.lsnGateway', 'IN.deModule', 'IN.powerSupply'];
    /** Vollständige Typen für die Zuordnung in /desc.mainResources */
    public const TypeOII = 'IN.oii.1';
    public const TypeInternalProgramList = 'IN.internalProgramList.1';
}

/**
 * Kommandos (@cmd) der REST-API.
 */
class Command
{
    public const Subscribe = 'SUBSCRIBE';
    public const FetchEvents = 'FETCHEVENTS';
    public const Arm = 'ARM';
    public const Disarm = 'DISARM';
    public const StartWalktest = 'STARTWALKTEST';
    public const StopWalktest = 'STOPWALKTEST';
    public const StartMotionDetectorTest = 'STARTMDTEST';
    public const StopMotionDetectorTest = 'STOPMDTEST';
    public const StartChimeMode = 'STARTCHIMEMODE';
    public const StopChimeMode = 'STOPCHIMEMODE';
    public const BellTest = 'BELLTEST';
    public const ArmingInfo = 'ARMINGINFO';
    public const IPArmingInfo = 'IPARMINGINFO';
    public const Enable = 'ENABLE';
    public const Disable = 'DISABLE';
    public const Bypass = 'BYPASS';
    public const Unbypass = 'UNBYPASS';
    public const On = 'ON';
    public const Off = 'OFF';
    public const Activate = 'ACTIVATE';
    public const Deactivate = 'DEACTIVATE';
    public const Diagnose = 'DIAGNOSE';
    public const FirmwareVersion = 'FWVERSION';
    public const Handle = 'HANDLE';
    public const Silence = 'SILENCE';
    public const Restart = 'RESTART';

    /** Parameter von ARM */
    public const ArmBypassOffNormalDevices = 'bypassOffNormalDevices';
    public const ArmExitDelay = 'exitDelay';
    public const ExitDelayZero = 'ZERO';
    public const ExitDelayUserDefault = 'USERDEFAULT';
    public const ExitDelayExtended = 'EXTENDED';
    public const ExitDelays = [self::ExitDelayZero, self::ExitDelayUserDefault, self::ExitDelayExtended];

    /** Parameter von STARTWALKTEST */
    public const WalktestIncludedPoints = 'includedPoints';
    public const WalktestAll = 'ALL';
    public const WalktestSeismicOnly = 'SEISMICONLY';

    /** Parameter von RESTART */
    public const RestartPersistData = 'persistData';
}

/**
 * Eigenschaften (Properties) der Module.
 */
class Property
{
    public const IO_Open = 'Open';
    public const IO_Host = 'Host';
    public const IO_SerialNumber = 'PanelSerialNumber';
    public const IO_Username = 'Username';
    public const IO_Password = 'Password';

    public const SIID = 'SIID';

    /** Bereich: Gründe automatisch abfragen, wenn der Bereich nicht schaltbereit ist. */
    public const Area_AutoArmingInfo = 'AutoArmingInfo';

    /** Bereich und Gerät: Einzelne Statusvariablen (Alarm, Störung, Betriebszustand) zusätzlich zum Zustand anlegen. */
    public const DetailVariables = 'DetailVariables';
}

/**
 * Attribute der Module.
 */
class Attribute
{
    /** URL der aktiven Subscription, damit sie nach Neustart oder beim Löschen abgemeldet werden kann. */
    public const IO_SubscriptionURL = 'SubscriptionURL';
    /** Hash der Zugangsdaten, mit denen die Zentrale zuletzt 401/403 geliefert hat (kein automatischer neuer Versuch, Passcode-Tamper-Sperre). */
    public const IO_AuthFailedHash = 'AuthFailedHash';
}

/**
 * Timer der Module.
 */
class Timer
{
    public const IO_Connect = 'Connect';
    public const IO_Reconnect = 'Reconnect';
    public const IO_LongPoll = 'LongPoll';
    public const IO_LongPollTimeout = 'LongPollTimeout';
    public const Area_ArmingInfo = 'ArmingInfo';
    /** Bereich: Gerätenamen aus dem IO nachladen, wenn sie beim Aktivwerden noch fehlten. */
    public const Area_Names = 'Names';
}

/**
 * Idents für RequestAction (interne Aktionen der Timer und Formulare).
 */
class Action
{
    public const IO_Connect = 'Connect';
    public const IO_Reconnect = 'Reconnect';
    public const IO_PollLong = 'PollLong';
    public const IO_Resubscribe = 'Resubscribe';
    public const IO_TestConnection = 'TestConnection';

    public const IOChangeState = 'IOChangeState';
    public const Area_UpdateArmingInfo = 'UpdateArmingInfo';
    public const Area_RefreshNames = 'RefreshNames';
}

/**
 * Bezeichner der Semaphoren.
 */
class Locks
{
    public const IO_PollLong = 'PollLong';
    public const IO_Connect = 'Connect';
    public const IO_SendRequest = 'SendRequest';
    public const IO_Cache = 'Cache';
    public const Incidents = 'Incidents';
}

/**
 * Logische Zustände eines Bereichs (Variable State).
 */
class AreaState
{
    public const Disarmed = 0;
    public const DisarmedNotReady = 1;
    public const ExitDelay = 2;
    public const Armed = 3;
    public const EntryDelay = 4;
    public const Trouble = 5;
    public const Alarm = 6;

    public const TransitionalNone = 0;
    public const TransitionalExitDelay = 1;
    public const TransitionalEntryDelay = 2;

    public const TransitionalStates = [
        ''             => self::TransitionalNone,
        'INEXITDELAY'  => self::TransitionalExitDelay,
        'INENTRYDELAY' => self::TransitionalEntryDelay
    ];
}

/**
 * Logische Zustände eines Geräts (Variable State).
 */
class DeviceState
{
    public const Normal = 0;
    public const Active = 1;
    public const Disabled = 2;
    public const Bypassed = 3;
    public const Trouble = 4;
    public const Alarm = 5;
    public const Walktest = 6;

    public const OpStates = ['OK' => 0, 'INIT' => 1, 'PROGRAMMING' => 2, 'MALFUNCTION' => 3];
    public const WalktestStates = ['NONE' => 0, 'STARTED' => 1, 'SUCCESS' => 2];
    public const UpdateStates = ['NONE' => 0, 'RECOMMENDED' => 1, 'REQUIRED' => 2, 'UPDATING' => 3];
}

/**
 * Betriebsart eines Geräts (Steuervariable Mode).
 */
class DeviceMode
{
    public const Normal = 0;
    public const Bypassed = 1;
    public const Disabled = 2;
    public const Deactivated = 3;
}

/**
 * Testmodus eines Bereichs (Steuervariable TestMode).
 */
class AreaTestMode
{
    public const None = 0;
    public const Walktest = 1;
    public const MotionDetectorTest = 2;
}

/**
 * Zustände der Zentrale.
 */
class PanelState
{
    public const CfgStates = ['default' => 0, 'latest' => 1, 'last-good' => 2];
}

/**
 * Schlüssel der Variablendefinitionen (siehe Variables).
 */
class Definition
{
    public const Name = 'Name';
    public const Type = 'Type';
    public const Presentation = 'Presentation';
    public const Action = 'Action';
    /** Zuordnung String → Integer für Aufzählungen aus Strings (z. B. opState). */
    public const Map = 'Map';
    /** Rohwert wird vor dem Schreiben gewandelt: 'bool_not_empty' (String → true wenn nicht leer), 'datetime' (ISO-8601 → Unix-Zeit). */
    public const Convert = 'Convert';
    public const Position = 'Position';

    public const ConvertNotEmpty = 'bool_not_empty';
    public const ConvertDateTime = 'datetime';
}

/**
 * Vorgefertigte Darstellungen.
 *
 * Nur Parameter, die Symcon 9.1 für die jeweilige Darstellung und den Variablentyp kennt
 * (tests/presentations.json). Beschriftungen werden im Modul übersetzt.
 */
class Presentation
{
    public const ColorRed = 0xFF0000;
    public const ColorGreen = 0x00A000;
    public const ColorOrange = 0xFFA000;
    public const ColorBlue = 0x0000FF;
    public const ColorGrey = 0x808080;
    public const ColorNone = -1;

    public static function Switch(): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH
        ];
    }

    /**
     * Ja/Nein-Anzeige ohne Bedienung.
     *
     * @param string $CaptionFalse Beschriftung für false.
     * @param string $CaptionTrue Beschriftung für true.
     * @param int $ColorTrue Farbe für true (-1 = keine).
     * @param string $IconTrue Symbol für true ('' = keines).
     */
    public static function BooleanValue(string $CaptionFalse = 'No', string $CaptionTrue = 'Yes', int $ColorTrue = self::ColorNone, string $IconTrue = '', int $ColorFalse = self::ColorNone, string $Icon = ''): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => $Icon,
            'OPTIONS'      => [
                [
                    'Value'       => false,
                    'Caption'     => $CaptionFalse,
                    'IconActive'  => false,
                    'IconValue'   => '',
                    'ColorActive' => $ColorFalse != self::ColorNone,
                    'ColorValue'  => $ColorFalse
                ],
                [
                    'Value'       => true,
                    'Caption'     => $CaptionTrue,
                    'IconActive'  => $IconTrue != '',
                    'IconValue'   => $IconTrue,
                    'ColorActive' => $ColorTrue != self::ColorNone,
                    'ColorValue'  => $ColorTrue
                ]
            ]
        ];
    }

    /**
     * Aufzählung ohne Bedienung für Integer-Variablen.
     *
     * Die Darstellung „Aufzählung“ gibt es nur für Variablen mit Aktion, und die Wertanzeige kennt OPTIONS nur für
     * Boolean und String (live geprüft, Symcon 9.1). Für Integer ohne Aktion daher Wertanzeige mit einem Intervall
     * je Wert (Konstante als Text, Farbe, Symbol).
     *
     * @param array $Options Wert => [Beschriftung, Farbe, Symbol] oder Wert => Beschriftung.
     */
    public static function Enumeration(array $Options, string $Icon = ''): array
    {
        $Intervals = [];
        foreach ($Options as $Value => $Option) {
            if (!is_array($Option)) {
                $Option = [$Option];
            }
            $Color = $Option[1] ?? self::ColorNone;
            $IconValue = $Option[2] ?? '';
            $Intervals[] = [
                'IntervalMinValue' => $Value,
                'IntervalMaxValue' => $Value,
                'ConstantActive'   => true,
                'ConstantValue'    => $Option[0],
                'ColorActive'      => $Color != self::ColorNone,
                'ColorValue'       => $Color,
                'IconActive'       => $IconValue != '',
                'IconValue'        => $IconValue
            ];
        }
        return [
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'             => $Icon,
            'DIGITS'           => 0,
            'INTERVALS_ACTIVE' => true,
            'INTERVALS'        => $Intervals
        ];
    }

    /**
     * Aufzählung mit Bedienung (Darstellung „Aufzählung“, nur für Variablen mit Aktion).
     *
     * @param array $Options Wert => [Beschriftung, Farbe, Symbol].
     */
    public static function EnumerationAction(array $Options, string $Icon = ''): array
    {
        $List = [];
        foreach ($Options as $Value => $Option) {
            $List[] = [
                'Value'      => $Value,
                'Caption'    => $Option[0],
                'Color'      => $Option[1] ?? self::ColorNone,
                'IconActive' => isset($Option[2]) && ($Option[2] != ''),
                'IconValue'  => $Option[2] ?? ''
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'ICON'         => $Icon,
            'OPTIONS'      => $List
        ];
    }

    public static function Integer(string $Icon = '', string $Suffix = ''): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => $Icon,
            'SUFFIX'       => $Suffix,
            'DIGITS'       => 0
        ];
    }

    public static function Text(string $Icon = ''): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => $Icon
        ];
    }

    /**
     * Datum und Uhrzeit. DATE: 0 keine, 1 Jahr/Monat/Tag, 2 Monat/Tag, 3 Jahr/Monat; TIME: 0 keine, 1 Stunden/Minuten, 2 mit Sekunden
     * (Integer, kein Wahrheitswert; live geprüft, Symcon 9.1).
     */
    public static function DateTime(): array
    {
        return [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'TIME'            => 2,
            'DAY_OF_THE_WEEK' => false,
            'MONTH_TEXT'      => false
        ];
    }
}

/**
 * Variablendefinitionen aller Module. Ident = Schlüssel der REST-API-Ressource, sofern vorhanden.
 */
class Variables
{
    /** Eigene Idents (nicht aus der REST-API) */
    public const State = 'State';
    public const Alarm = 'Alarm';
    public const Trouble = 'Trouble';
    public const IncidentCount = 'IncidentCount';
    public const LastIncident = 'LastIncident';
    public const ArmingInfo = 'ArmingInfo';
    public const Mode = 'Mode';
    public const TestMode = 'TestMode';

    /** Idents aus der REST-API (Bereich) */
    public const Armed = 'armed';
    public const TransitionalState = 'transitionalState';
    public const OiiArmable = 'oiiArmable';
    public const ReadyToArm = 'readyToArm';
    public const ReadyToDisarm = 'readyToDisarm';
    public const NumberOfBypassedDevices = 'numberOfBypassedDevices';
    public const Walktest = 'walktest';
    public const MotionDetectorTestActive = 'motionDetectorTestActive';
    public const ChimeModeActive = 'chimeModeActive';
    public const Incs = 'incs';

    /** Idents aus der REST-API (Gerät) */
    public const OpState = 'opState';
    public const Enabled = 'enabled';
    public const Bypassed = 'bypassed';
    public const Active = 'active';
    public const On = 'on';
    public const Activated = 'activated';
    public const UserID = 'userID';
    public const Locked = 'locked';
    public const Usable = 'usable';
    public const Update = 'update';
    public const CoverOpen = 'coverOpen';
    public const PaperLow = 'paperLow';

    /** Idents aus der REST-API (Zentrale) */
    public const Failsafe = 'failsafe';
    public const InstallerMode = 'installerMode';
    public const CfgStatus = 'cfgStatus';
    public const LastCfgUpdate = 'lastCfgUpdt';
    public const LastUserDbUpdate = 'lastUserDbUpdt';
    public const IsPanelLoaded = 'isPanelLoaded';
    public const RestartImminent = 'restartImminent';
    public const FirmwareVersion = 'firmwareVersion';
    public const ModelName = 'modelName';
    public const SerialNumber = 'udn';
    public const LastRestartReason = 'lastRestartReason';

    /** Gerätearten mit eigener Beschriftung des Zustands */
    public const KindDevice = '';
    public const KindOutput = 'output';

    /** Einzelne Statusvariablen, die nur mit der Eigenschaft DetailVariables entstehen (im Zustand enthalten). */
    public const DetailIdents = [self::Alarm, self::Trouble, self::OpState];

    /**
     * Gemeinsame Variablen für Vorfälle (Bereich und Gerät).
     */
    public static function Incidents(int $StartPosition): array
    {
        return [
            self::Alarm => [
                Definition::Name         => 'Alarm',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No alarm', 'Alarm', Presentation::ColorRed, 'bell', Presentation::ColorNone, 'bell'),
                Definition::Position     => $StartPosition
            ],
            self::Trouble => [
                Definition::Name         => 'Trouble',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No trouble', 'Trouble', Presentation::ColorOrange, 'triangle-exclamation', Presentation::ColorNone, 'triangle-exclamation'),
                Definition::Position     => $StartPosition + 1
            ],
            self::IncidentCount => [
                Definition::Name         => 'Open incidents',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Integer('list'),
                Definition::Position     => $StartPosition + 2
            ],
            self::LastIncident => [
                Definition::Name         => 'Last incident',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('clock-rotate-left'),
                Definition::Position     => $StartPosition + 3
            ]
        ];
    }

    public static function Area(): array
    {
        return [
            self::State => [
                Definition::Name         => 'State',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    AreaState::Disarmed         => ['Disarmed', Presentation::ColorGreen, 'lock-open'],
                    AreaState::DisarmedNotReady => ['Disarmed, not ready to arm', Presentation::ColorOrange, 'lock-open'],
                    AreaState::ExitDelay        => ['Exit delay', Presentation::ColorBlue, 'hourglass-half'],
                    AreaState::Armed            => ['Armed', Presentation::ColorRed, 'lock'],
                    AreaState::EntryDelay       => ['Entry delay', Presentation::ColorBlue, 'hourglass-half'],
                    AreaState::Trouble          => ['Trouble', Presentation::ColorOrange, 'triangle-exclamation'],
                    AreaState::Alarm            => ['Alarm', Presentation::ColorRed, 'bell']
                ], 'shield-halved'),
                Definition::Position => 1
            ],
            self::Armed => [
                Definition::Name         => 'Armed',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::Switch(),
                Definition::Action       => true,
                Definition::Position     => 2
            ],
            self::TransitionalState => [
                Definition::Name         => 'Transitional state',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    AreaState::TransitionalNone       => ['None', Presentation::ColorNone, ''],
                    AreaState::TransitionalExitDelay  => ['Exit delay', Presentation::ColorBlue, 'hourglass-half'],
                    AreaState::TransitionalEntryDelay => ['Entry delay', Presentation::ColorBlue, 'hourglass-half']
                ]),
                Definition::Map      => AreaState::TransitionalStates,
                Definition::Position => 3
            ],
            self::ReadyToArm => [
                Definition::Name         => 'Ready to arm',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorGreen),
                Definition::Position     => 4
            ],
            self::ReadyToDisarm => [
                Definition::Name         => 'Ready to disarm',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorGreen),
                Definition::Position     => 5
            ],
            self::OiiArmable => [
                Definition::Name         => 'Armable via REST-API',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes'),
                Definition::Position     => 6
            ],
            self::NumberOfBypassedDevices => [
                Definition::Name         => 'Number of bypassed devices',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Integer('ban'),
                Definition::Position     => 7
            ],
            self::TestMode => [
                Definition::Name         => 'Test mode',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::EnumerationAction([
                    AreaTestMode::None               => ['None', Presentation::ColorNone, ''],
                    AreaTestMode::Walktest           => ['Walktest', Presentation::ColorBlue, 'person-walking'],
                    AreaTestMode::MotionDetectorTest => ['Motion detector test', Presentation::ColorBlue, 'person-rays']
                ], 'vial'),
                Definition::Action   => true,
                Definition::Position => 8
            ],
            self::ChimeModeActive => [
                Definition::Name         => 'Chime mode active',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::Switch(),
                Definition::Action       => true,
                Definition::Position     => 10
            ],
            self::ArmingInfo => [
                Definition::Name         => 'Reasons not ready to arm or disarm',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('circle-info'),
                Definition::Position     => 11
            ]
        ] + self::Incidents(20);
    }

    /**
     * Definition des logischen Zustands eines Geräts; Ausgänge zeigen Aus/Ein statt Ruhe/Aktiv.
     *
     * @param string $Kind KindDevice oder KindOutput.
     */
    public static function DeviceStateDefinition(string $Kind = self::KindDevice): array
    {
        $Output = $Kind == self::KindOutput;
        return [
            Definition::Name         => 'State',
            Definition::Type         => VARIABLETYPE_INTEGER,
            Definition::Presentation => Presentation::Enumeration([
                DeviceState::Normal   => [$Output ? 'Off' : 'Normal', $Output ? Presentation::ColorGrey : Presentation::ColorGreen, $Output ? 'power-off' : 'circle-check'],
                DeviceState::Active   => [$Output ? 'On' : 'Triggered', $Output ? Presentation::ColorGreen : Presentation::ColorBlue, $Output ? 'power' : 'circle-dot'],
                DeviceState::Disabled => ['Disabled', Presentation::ColorGrey, 'ban'],
                DeviceState::Bypassed => ['Bypassed', Presentation::ColorGrey, 'ban'],
                DeviceState::Trouble  => ['Trouble', Presentation::ColorOrange, 'triangle-exclamation'],
                DeviceState::Alarm    => ['Alarm', Presentation::ColorRed, 'bell'],
                DeviceState::Walktest => ['Walktest', Presentation::ColorBlue, 'person-walking']
            ], $Output ? 'toggle-on' : 'microchip'),
            Definition::Position => 1
        ];
    }

    /**
     * Definition der Betriebsart: Normal, Abgeschaltet = BYPASS (nur abschaltbare Geräte), Gesperrt = DISABLE, Deaktiviert (nur Bedienteile). Deutsche Begriffe nach Bosch RPS: „Sperren“ = DISABLE, „Abschalten“ = BYPASS, „Übergehen“ = bypassOffNormalDevices beim Scharfschalten.
     */
    public static function DeviceModeDefinition(bool $Bypassable, bool $Keypad): array
    {
        $Options = [DeviceMode::Normal => ['Normal operation', Presentation::ColorGreen, 'circle-check']];
        if ($Bypassable) {
            $Options[DeviceMode::Bypassed] = ['Bypassed', Presentation::ColorOrange, 'ban'];
        }
        $Options[DeviceMode::Disabled] = ['Disabled', Presentation::ColorGrey, 'power-off'];
        if ($Keypad) {
            $Options[DeviceMode::Deactivated] = ['Deactivated', Presentation::ColorGrey, 'display-slash'];
        }
        return [
            Definition::Name         => 'Operating mode',
            Definition::Type         => VARIABLETYPE_INTEGER,
            Definition::Presentation => Presentation::EnumerationAction($Options, 'sliders'),
            Definition::Action       => true,
            Definition::Position     => 2
        ];
    }

    public static function Device(): array
    {
        return [
            self::State   => self::DeviceStateDefinition(),
            self::OpState => [
                Definition::Name         => 'Operational state',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    0 => ['OK', Presentation::ColorGreen, 'circle-check'],
                    1 => ['Initializing', Presentation::ColorBlue, 'hourglass-half'],
                    2 => ['Programming', Presentation::ColorBlue, 'download'],
                    3 => ['Malfunction', Presentation::ColorRed, 'triangle-exclamation']
                ]),
                Definition::Map      => DeviceState::OpStates,
                Definition::Position => 3
            ],
            self::Mode   => self::DeviceModeDefinition(true, true),
            self::Active => [
                Definition::Name         => 'Point state', // deutsch „Zustand“: logischer Zustand des Melders wie in der RPS-Diagnose
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('Normal', 'Triggered', Presentation::ColorBlue, 'circle-dot', Presentation::ColorNone, 'circle-dot'),
                Definition::Position     => 5
            ],
            self::On => [
                Definition::Name         => 'On',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::Switch(),
                Definition::Action       => true,
                Definition::Position     => 6
            ],
            self::Walktest => [
                Definition::Name         => 'Walktest',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    0 => ['None', Presentation::ColorNone, ''],
                    1 => ['Started', Presentation::ColorBlue, 'person-walking'],
                    2 => ['Successful', Presentation::ColorGreen, 'circle-check']
                ]),
                Definition::Map      => DeviceState::WalktestStates,
                Definition::Position => 7
            ],
            self::UserID => [
                Definition::Name         => 'Logged in user',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('user'),
                Definition::Position     => 9
            ],
            self::Locked => [
                Definition::Name         => 'Locked',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('Unlocked', 'Locked', Presentation::ColorNone, 'lock'),
                Definition::Position     => 10
            ],
            self::Usable => [
                Definition::Name         => 'Usable',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorGreen),
                Definition::Position     => 11
            ],
            self::Update => [
                Definition::Name         => 'User data update',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    0 => ['Up to date', Presentation::ColorGreen, ''],
                    1 => ['Recommended', Presentation::ColorOrange, ''],
                    2 => ['Required', Presentation::ColorRed, ''],
                    3 => ['Updating', Presentation::ColorBlue, '']
                ]),
                Definition::Map      => DeviceState::UpdateStates,
                Definition::Position => 12
            ],
            self::CoverOpen => [
                Definition::Name         => 'Cover open',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('Closed', 'Open', Presentation::ColorOrange),
                Definition::Position     => 13
            ],
            self::PaperLow => [
                Definition::Name         => 'Paper low',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('OK', 'Paper low', Presentation::ColorOrange),
                Definition::Position     => 14
            ]
        ] + self::Incidents(20);
    }

    public static function InternalProgram(): array
    {
        return [
            self::Active => [
                Definition::Name         => 'Active',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::Switch(),
                Definition::Action       => true,
                Definition::Position     => 1
            ]
        ];
    }

    public static function Panel(): array
    {
        return [
            self::Failsafe => [
                Definition::Name         => 'Failsafe',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Failsafe', Presentation::ColorRed, 'triangle-exclamation'),
                Definition::Position     => 1
            ],
            self::InstallerMode => [
                Definition::Name         => 'Installer mode',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorOrange, 'screwdriver-wrench'),
                Definition::Position     => 2
            ],
            self::CfgStatus => [
                Definition::Name         => 'Configuration status',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::Enumeration([
                    0 => ['Default configuration', Presentation::ColorOrange, ''],
                    1 => ['Latest configuration', Presentation::ColorGreen, ''],
                    2 => ['Last good configuration', Presentation::ColorOrange, '']
                ]),
                Definition::Map      => PanelState::CfgStates,
                Definition::Position => 3
            ],
            self::IsPanelLoaded => [
                Definition::Name         => 'Panel busy',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorOrange),
                Definition::Position     => 4
            ],
            self::RestartImminent => [
                Definition::Name         => 'Restart imminent',
                Definition::Type         => VARIABLETYPE_BOOLEAN,
                Definition::Presentation => Presentation::BooleanValue('No', 'Yes', Presentation::ColorRed),
                Definition::Position     => 5
            ],
            self::ModelName => [
                Definition::Name         => 'Model',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('server'),
                Definition::Position     => 6
            ],
            self::SerialNumber => [
                Definition::Name         => 'Serial number',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('barcode'),
                Definition::Position     => 7
            ],
            self::FirmwareVersion => [
                Definition::Name         => 'Firmware version',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('microchip'),
                Definition::Position     => 8
            ],
            self::LastCfgUpdate => [
                Definition::Name         => 'Last configuration update',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::DateTime(),
                Definition::Convert      => Definition::ConvertDateTime,
                Definition::Position     => 9
            ],
            self::LastUserDbUpdate => [
                Definition::Name         => 'Last user database update',
                Definition::Type         => VARIABLETYPE_INTEGER,
                Definition::Presentation => Presentation::DateTime(),
                Definition::Convert      => Definition::ConvertDateTime,
                Definition::Position     => 10
            ],
            self::LastRestartReason => [
                Definition::Name         => 'Last restart reason',
                Definition::Type         => VARIABLETYPE_STRING,
                Definition::Presentation => Presentation::Text('rotate-right'),
                Definition::Position     => 11
            ]
        ];
    }
}

/**
 * Gerätetypen aus /config (deviceConfiguration.type = TYP.SUBTYP) mit englischer Beschriftung.
 */
class DeviceTypes
{
    public const Types = [
        'POINT'          => 'Point',
        'FIREDETECTOR'   => 'Fire detector',
        'OUTPUT'         => 'Output',
        'LSNBUS'         => 'LSN bus',
        'KEYSWITCH'      => 'Keyswitch',
        'COMMUNICATOR'   => 'Communicator',
        'COUPLER'        => 'Coupler',
        'LSNAUX'         => 'LSN auxiliary power',
        'GROUNDFAULT'    => 'Ground fault',
        'BATTERYCHARGER' => 'Battery charger',
        'BATTERY'        => 'Battery',
        'MAINS'          => 'AC mains',
        'PSCANOUTPUT'    => 'Power supply CAN output',
        'POWERDEVICE'    => 'Power device',
        'PRINTER'        => 'Printer',
        'BLOCKLOCK'      => 'Blocklock',
        'SMARTKEY'       => 'Smartkey',
        'DEMODULE'       => 'DE module',
        'POWERSUPPLY'    => 'Power supply',
        'LSNGATEWAY'     => 'LSN gateway',
        'KEYPAD'         => 'Keypad',
        'OII'            => 'REST-API interface',
        'SUPERV'         => 'Supervised connection',
        'MAPCPU'         => 'Panel CPU'
    ];

    public const SubTypes = [
        'ONBOARD'        => 'onboard',
        'TAMPER'         => 'tamper',
        'LSNEXPANDER'    => 'LSN expander',
        'PIR'            => 'motion detector',
        'SEISMIC'        => 'seismic',
        'GLASSBREAK'     => 'glass break',
        'CONTACT'        => 'contact',
        'PANIC'          => 'panic',
        'UNIVERSAL'      => 'universal',
        'MCP'            => 'manual call point',
        'VIRTUAL'        => 'virtual',
        'O'              => 'optical',
        'OT'             => 'optical/thermal',
        'OC'             => 'optical/chemical',
        'OTC'            => 'optical/thermal/chemical',
        'T'              => 'thermal',
        'CONTROL'        => 'control',
        'LED'            => 'LED',
        'SIREN'          => 'siren',
        'STROBE'         => 'strobe',
        'KPSPEAKER'      => 'keypad speaker',
        'LOOP'           => 'loop',
        'STUB'           => 'stub',
        'STATIC'         => 'static',
        'DYNAMIC'        => 'dynamic',
        'VIRTUALSTATIC'  => 'virtual static',
        'VIRTUALDYNAMIC' => 'virtual dynamic',
        'AT2000'         => 'AT2000',
        'AT3000'         => 'AT3000',
        'BIS'            => 'BIS',
        'IPC'            => 'IP communicator',
    ];

    /** Typen des Konfigurators, die keine Geräte aus /config sind. */
    public const Area = 'AREA';
    public const ControlPanelArea = 'CONTROLPANELAREA';
    public const InternalProgram = 'INTERNALPROGRAM';
    public const Panel = 'PANEL';

    /**
     * Zerlegt einen Typ aus /config in [Typ, Subtyp].
     */
    public static function Split(string $Type): array
    {
        $Parts = explode('.', $Type, 2);
        return [strtoupper($Parts[0]), strtoupper($Parts[1] ?? '')];
    }
}

/**
 * Hilfsfunktionen für Vorfälle (Incidents).
 */
class Incident
{
    public const Self = '@self';
    public const IncType = 'incType';
    public const Time = 'time';
    public const HandlingState = 'handlingState';
    public const HandlingRequired = 'handlingRequired';
    public const TriggeredBy = 'triggeredBy';
    public const RelatesTo = 'relatesTo';
    public const Silenced = 'silenced';
    public const Counter = 'counter';
    /** false = interner Vorfall (z. B. Alarm eines intern scharfen Internprogramms), true = extern (Weiterleitung). */
    public const ExtInc = 'extInc';
    public const LabelInternal = 'internal';

    public const TypeAlarm = 'Alarm';
    public const TypeTrouble = 'Trouble';

    public const UrlPrefix = '/inc/';

    /**
     * true, wenn die Ressource ein Vorfall ist (nach @self oder @type).
     */
    public static function IsIncident(array $Resource): bool
    {
        if (isset($Resource[self::Self]) && (strpos((string) $Resource[self::Self], self::UrlPrefix) === 0)) {
            return true;
        }
        foreach ((array) ($Resource[Resource::Type] ?? []) as $Type) {
            if (strpos((string) $Type, Resource::TypeIncident) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * SIIDs (ohne Schrägstrich) aller Instanzen, die ein Vorfall betrifft: Bereiche aus relatesTo und das auslösende Gerät.
     *
     * @return string[]
     */
    public static function Targets(array $Incident): array
    {
        $Targets = [];
        foreach ((array) ($Incident[self::RelatesTo] ?? []) as $Url) {
            $Targets[] = self::UrlToSIID((string) $Url);
        }
        if (!empty($Incident[self::TriggeredBy])) {
            $Targets[] = self::UrlToSIID((string) $Incident[self::TriggeredBy]);
        }
        return array_values(array_unique(array_filter($Targets)));
    }

    /**
     * Zerlegt incType ([Typ].[Kategorie].[Subkategorie]) in seine Teile.
     *
     * @return string[] [Typ, Kategorie, Subkategorie], fehlende Teile leer.
     */
    public static function SplitType(string $IncType): array
    {
        $Parts = explode('.', $IncType, 3);
        return [$Parts[0] ?? '', $Parts[1] ?? '', $Parts[2] ?? ''];
    }

    public static function IsAlarm(array $Incident): bool
    {
        return self::SplitType((string) ($Incident[self::IncType] ?? ''))[0] == self::TypeAlarm;
    }

    public static function IsTrouble(array $Incident): bool
    {
        return self::SplitType((string) ($Incident[self::IncType] ?? ''))[0] == self::TypeTrouble;
    }

    /**
     * Wandelt eine Ressourcen-URL (/1.1.Area.2.3) in die SIID (1.1.Area.2.3).
     */
    public static function UrlToSIID(string $Url): string
    {
        return ltrim(trim($Url), '/');
    }
}

/**
 * Klartext der Antwort auf ARMINGINFO bzw. IPARMINGINFO (ohne Symcon-Abhängigkeit, per Unit-Test geprüft).
 */
class ArmingInfoText
{
    /** Gründe mit Liste von Ressourcen-URLs: Schlüssel => englische Beschriftung */
    public const ListReasons = [
        'bypassableFaultedDevices'           => 'Bypassable faulted devices',
        'nonBypassableFaultedDevices'        => 'Non-bypassable faulted devices',
        'tooManyFaultedDevices'              => 'Too many faulted devices',
        'devicesBypassedTooManyTimes'        => 'Devices bypassed too many times',
        'systemWideDevicesFaulted'           => 'System wide devices faulted',
        'relatedAreasNotReadyToArm'          => 'Related areas not ready to arm',
        'relatedAreasMustBeArmedFirst'       => 'Related areas must be armed first',
        'relatedAreasNotReadyToDisarm'       => 'Related areas not ready to disarm',
        'relatedAreasMustBeDisarmedFirst'    => 'Related areas must be disarmed first',
        'virtualOutputsOffPreventsDisarming' => 'Virtual outputs off prevent disarming',
        'deviceList'                         => 'Devices preventing activation'
    ];

    /** Gründe als Wahrheitswert: Schlüssel => englische Beschriftung */
    public const FlagReasons = [
        'tooManyBypassedDevices'              => 'Too many bypassed devices',
        'pendingIncidentsInArea'              => 'Pending incidents in area',
        'areaInWalktest'                      => 'Area in walktest',
        'activeBlockingTimePreventsDisarming' => 'Active blocking time prevents disarming'
    ];

    /** Verschachtelte Objekte der ArmingInfo, in dieser Reihenfolge ausgewertet */
    public const Groups = ['whyNotReadyToArm', 'whyNotReadyToForceArm', 'whyNotReadyToDisarm'];

    /** Feld der ArmingInfo: Zwangsscharf möglich */
    public const ReadyToForceArm = 'readyToForceArm';

    /** Werte des Puffers ReadyToForceArm im Bereich */
    public const ForceArmUnknown = -1;
    public const ForceArmNo = 0;
    public const ForceArmYes = 1;

    /** Beschriftungen der lokal ermittelten Gründe (Ersatz, wenn die Zentrale ARMINGINFO nicht beantwortet) */
    public const LocalPrefix = 'Determined from the device states (panel gave no arming info)';
    public const LocalActiveDevices = 'Devices not in normal state';
    public const LocalUnknown = 'Reasons could not be determined';
    /** Anzeige statt SIID, wenn /config den Namen (noch) nicht liefert: SIIDs gehören nicht in die Visualisierung. */
    public const UnknownDevice = 'Unknown device';
    public const LocalLabels = [self::LocalPrefix, self::LocalActiveDevices, self::LocalUnknown, self::UnknownDevice];

    /** Systemressourcen ohne Eintrag in /config: Erkennung im SIID => englische Beschriftung */
    public const SystemNames = [
        'MapCPU' => 'Panel CPU'
    ];

    /**
     * Baut den Klartext, z. B. "Überbrückbare gestörte Melder: Fenster Küche, Melder 1; Bereich im Gehtest".
     *
     * @param array $Info Antwort auf ARMINGINFO oder IPARMINGINFO.
     * @param array $Names SIID => ['name' => …] (aus /config) zum Auflösen der URLs.
     * @param callable $Translate Übersetzungsfunktion für die Beschriftungen.
     * @return string Leer, wenn keine Gründe vorliegen.
     */
    public static function Build(array $Info, array $Names, callable $Translate): string
    {
        $Parts = [];
        $Sources = [$Info];
        foreach (self::Groups as $Group) {
            if (isset($Info[$Group]) && is_array($Info[$Group])) {
                $Sources[] = $Info[$Group];
            }
        }
        foreach ($Sources as $Source) {
            foreach (self::ListReasons as $Key => $Label) {
                if (empty($Source[$Key]) || !is_array($Source[$Key])) {
                    continue;
                }
                $Items = [];
                foreach ($Source[$Key] as $Url) {
                    $Items[] = self::ResolveName($Names, Incident::UrlToSIID((string) $Url), $Translate);
                }
                $Parts[] = $Translate($Label) . ': ' . implode(', ', $Items);
            }
            foreach (self::FlagReasons as $Key => $Label) {
                if (!empty($Source[$Key]) && !is_array($Source[$Key])) {
                    $Parts[] = $Translate($Label);
                }
            }
        }
        return implode('; ', array_unique($Parts));
    }

    /**
     * Name zu einer SIID; die Zentrale liefert SIIDs in ArmingInfo teils in anderer Schreibweise (1.1.point.1.1).
     * Systemressourcen ohne Konfigurationseintrag (z. B. 1.1.MapCPU.31001.1) erhalten eine feste Beschriftung.
     *
     * @param callable|null $Translate Übersetzung der festen Beschriftungen.
     */
    public static function ResolveName(array $Names, string $SIID, ?callable $Translate = null): string
    {
        if (isset($Names[$SIID]['name']) && ($Names[$SIID]['name'] != '')) {
            return $Names[$SIID]['name'];
        }
        foreach ($Names as $Key => $Entry) {
            if ((strcasecmp((string) $Key, $SIID) == 0) && !empty($Entry['name'])) {
                return $Entry['name'];
            }
        }
        foreach (self::SystemNames as $Needle => $Label) {
            if (stripos($SIID, '.' . $Needle . '.') !== false) {
                return $Translate ? $Translate($Label) : $Label;
            }
        }
        return $Translate ? $Translate(self::UnknownDevice) : self::UnknownDevice;
    }

    /**
     * Ersatz für ARMINGINFO aus den Gerätezuständen im Zwischenspeicher des IO (MAP5000 1.4.0295 beantwortet
     * ARMINGINFO bei normalen Bereichen nicht): gestörte Geräte des Bereichs (abschaltbar / nicht abschaltbar),
     * Melder nicht im Ruhezustand, systemweit gestörte Geräte des Zentralenbereichs, offene Vorfälle.
     * Gesperrte und abgeschaltete Geräte zählen nicht.
     *
     * @param string $AreaSIID SIID des Bereichs.
     * @param array $Names Zuordnung aus NamesFromConfig (mit 'devices' je Bereich und 'bypassable' je Gerät).
     * @param callable $State Liefert zur SIID die Ressource aus dem Zwischenspeicher oder null.
     * @param array $Incidents Offene Vorfälle des Bereichs.
     * @param callable $Translate Übersetzungsfunktion.
     */
    public static function LocalReasons(string $AreaSIID, array $Names, callable $State, array $Incidents, callable $Translate): string
    {
        $Faulted = ['Bypassable faulted devices' => [], 'Non-bypassable faulted devices' => [], 'System wide devices faulted' => []];
        $Active = [];
        foreach ($Names as $SIID => $Entry) {
            if (($Entry['type'] ?? '') != DeviceTypes::Area) {
                continue;
            }
            $Own = ((string) $SIID == $AreaSIID);
            $System = (stripos((string) $SIID, 'ControlPanelArea') !== false);
            if (!$Own && !$System) {
                continue;
            }
            foreach ((array) ($Entry['devices'] ?? []) as $Device) {
                $Resource = $State((string) $Device);
                if (!is_array($Resource) || !empty($Resource[Variables::Bypassed]) || (isset($Resource[Variables::Enabled]) && !$Resource[Variables::Enabled])) {
                    continue;
                }
                $Name = self::ResolveName($Names, (string) $Device, $Translate);
                if ((($Resource[Variables::OpState] ?? 'OK') != 'OK') || !empty($Resource[Variables::Incs])) {
                    if (!$Own) {
                        $Faulted['System wide devices faulted'][] = $Name;
                    } elseif (!empty($Names[$Device]['bypassable'])) {
                        $Faulted['Bypassable faulted devices'][] = $Name;
                    } else {
                        $Faulted['Non-bypassable faulted devices'][] = $Name;
                    }
                } elseif ($Own && !empty($Resource[Variables::Active]) && in_array(DeviceTypes::Split((string) ($Names[$Device]['type'] ?? ''))[0], ['POINT', 'FIREDETECTOR'], true)) {
                    $Active[] = $Name;
                }
            }
        }
        $Parts = [];
        foreach ($Faulted as $Label => $Items) {
            if (count($Items)) {
                $Parts[] = $Translate($Label) . ': ' . implode(', ', array_unique($Items));
            }
        }
        if (count($Active)) {
            $Parts[] = $Translate(self::LocalActiveDevices) . ': ' . implode(', ', array_unique($Active));
        }
        if (count($Incidents)) {
            $Parts[] = $Translate('Pending incidents in area');
        }
        if (!count($Parts)) {
            $Parts[] = $Translate(self::LocalUnknown);
        }
        return $Translate(self::LocalPrefix) . ': ' . implode('; ', $Parts);
    }

    /**
     * Zuordnung SIID => ['name', 'type'] aus /config (Bereiche mit 'devices', Internprogramme, Geräte mit 'bypassable').
     */
    public static function NamesFromConfig(array $Config): array
    {
        $Names = [];
        foreach ((array) ($Config['areaConfiguration'] ?? []) as $Area) {
            if (isset($Area['siid'])) {
                $Names[(string) $Area['siid']] = ['name' => (string) ($Area['name'] ?? ''), 'type' => DeviceTypes::Area, 'devices' => array_map('strval', (array) ($Area['deviceList'] ?? []))];
            }
        }
        foreach ((array) ($Config['internalProgramsConfiguration'] ?? []) as $Program) {
            if (isset($Program['siid'])) {
                $Names[(string) $Program['siid']] = ['name' => (string) ($Program['name'] ?? ''), 'type' => DeviceTypes::InternalProgram];
            }
        }
        foreach ((array) ($Config['deviceConfiguration'] ?? []) as $Device) {
            if (isset($Device['siid'])) {
                $Names[(string) $Device['siid']] = ['name' => (string) ($Device['name'] ?? ''), 'type' => (string) ($Device['type'] ?? ''), 'bypassable' => !empty($Device['bypassable'])];
            }
        }
        return $Names;
    }
}

/**
 * Ableitung der logischen Zustände aus den Rohdaten (ohne Symcon-Abhängigkeit, per Unit-Test geprüft).
 */
class LogicalState
{
    /**
     * Logischer Zustand eines Bereichs.
     *
     * Priorität: Alarm, Eintrittsverzögerung, Scharf, Austrittsverzögerung, Störung, Unscharf (bereit / nicht bereit).
     *
     * @param array $Area Ressource IN.area.1 (armed, transitionalState, readyToArm).
     * @param bool $Alarm Mindestens ein Vorfall vom Typ Alarm betrifft den Bereich.
     * @param bool $Trouble Mindestens ein Vorfall vom Typ Trouble betrifft den Bereich.
     */
    public static function Area(array $Area, bool $Alarm, bool $Trouble): int
    {
        $Armed = (bool) ($Area[Variables::Armed] ?? false);
        $Transitional = (string) ($Area[Variables::TransitionalState] ?? '');
        if ($Alarm) {
            return AreaState::Alarm;
        }
        if ($Transitional == 'INENTRYDELAY') {
            return AreaState::EntryDelay;
        }
        if ($Armed) {
            return AreaState::Armed;
        }
        if ($Transitional == 'INEXITDELAY') {
            return AreaState::ExitDelay;
        }
        if ($Trouble) {
            return AreaState::Trouble;
        }
        if ((bool) ($Area[Variables::ReadyToArm] ?? true)) {
            return AreaState::Disarmed;
        }
        return AreaState::DisarmedNotReady;
    }

    /**
     * Logischer Zustand eines Geräts.
     *
     * Priorität: Alarm, Störung (opState ≠ OK oder Vorfall Trouble), Gesperrt (disabled), Abgeschaltet (bypassed), Gehtest, Aktiv, Normal.
     *
     * @param array $Device Ressource eines Geräts (opState, enabled, bypassed, walktest, active, on).
     */
    public static function Device(array $Device, bool $Alarm, bool $Trouble): int
    {
        if ($Alarm) {
            return DeviceState::Alarm;
        }
        $OpState = (string) ($Device[Variables::OpState] ?? 'OK');
        if ($Trouble || (($OpState != '') && ($OpState != 'OK'))) {
            return DeviceState::Trouble;
        }
        if (array_key_exists(Variables::Enabled, $Device) && !$Device[Variables::Enabled]) {
            return DeviceState::Disabled;
        }
        if (!empty($Device[Variables::Bypassed])) {
            return DeviceState::Bypassed;
        }
        $Walktest = (string) ($Device[Variables::Walktest] ?? 'NONE');
        if (($Walktest != '') && ($Walktest != 'NONE')) {
            return DeviceState::Walktest;
        }
        if (!empty($Device[Variables::Active]) || !empty($Device[Variables::On])) {
            return DeviceState::Active;
        }
        return DeviceState::Normal;
    }

    /**
     * Betriebsart eines Geräts aus den Flags; Gesperrt (disabled) hat Vorrang vor Abgeschaltet (bypassed), Deaktiviert (Bedienteil) vor beidem nicht.
     */
    public static function DeviceMode(array $Device): int
    {
        if (array_key_exists(Variables::Enabled, $Device) && !$Device[Variables::Enabled]) {
            return DeviceMode::Disabled;
        }
        if (array_key_exists(Variables::Activated, $Device) && !$Device[Variables::Activated]) {
            return DeviceMode::Deactivated;
        }
        if (!empty($Device[Variables::Bypassed])) {
            return DeviceMode::Bypassed;
        }
        return DeviceMode::Normal;
    }

    /**
     * Kommandos (@cmd), um von der aktuellen Betriebsart in die gewünschte zu wechseln, in Sendereihenfolge.
     *
     * @return string[]
     */
    public static function DeviceModeCommands(array $Device, int $Target): array
    {
        $Commands = [];
        $Enabled = !array_key_exists(Variables::Enabled, $Device) || (bool) $Device[Variables::Enabled];
        $Activated = !array_key_exists(Variables::Activated, $Device) || (bool) $Device[Variables::Activated];
        $Bypassed = !empty($Device[Variables::Bypassed]);
        // zuerst alles aufheben, was im Ziel nicht gewünscht ist
        if ($Bypassed && ($Target != DeviceMode::Bypassed)) {
            $Commands[] = Command::Unbypass;
        }
        if (!$Enabled && ($Target != DeviceMode::Disabled)) {
            $Commands[] = Command::Enable;
        }
        if (!$Activated && ($Target != DeviceMode::Deactivated)) {
            $Commands[] = Command::Activate;
        }
        switch ($Target) {
            case DeviceMode::Bypassed:
                if (!$Bypassed) {
                    $Commands[] = Command::Bypass;
                }
                break;
            case DeviceMode::Disabled:
                if ($Enabled) {
                    $Commands[] = Command::Disable;
                }
                break;
            case DeviceMode::Deactivated:
                if ($Activated) {
                    $Commands[] = Command::Deactivate;
                }
                break;
        }
        return $Commands;
    }

    /**
     * Testmodus eines Bereichs aus walktest (URL oder leer) und motionDetectorTestActive.
     */
    public static function AreaTestMode(array $Area): int
    {
        if (!empty($Area[Variables::Walktest])) {
            return AreaTestMode::Walktest;
        }
        if (!empty($Area[Variables::MotionDetectorTestActive])) {
            return AreaTestMode::MotionDetectorTest;
        }
        return AreaTestMode::None;
    }

    /**
     * Wandelt einen OII-Zeitstempel (RFC 3339) in Unix-Zeit, 0 bei Fehler.
     */
    public static function TimestampToUnix(string $Timestamp): int
    {
        if ($Timestamp == '') {
            return 0;
        }
        $Time = strtotime($Timestamp);
        return ($Time === false) ? 0 : $Time;
    }
}
