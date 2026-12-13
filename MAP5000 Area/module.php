<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000DeviceBase.php';
require_once dirname(__DIR__) . '/libs/MAP5000Tile.php';

/**
 * Bereich (IN.area.1) einer MAP5000.
 *
 * Scharf/Unscharf, Testmodus (Gehtest, Bewegungsmeldertest), Gong-Modus, Signalgebertest, die Gründe fehlender
 * Schaltbereitschaft sowie die Vorfälle (Alarme, Störungen) des Bereichs. Eigene Kachel für die Kachel-Visualisierung.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.1
 *
 * @property array $Multi_Names Namen aus /config (SIID => ['name', 'type']) für Kachel und Gründe; wird nur in eigenen Threads vom IO geholt.
 * @property int $NamesRetry Verbleibende Versuche, die Gerätenamen nach dem Aktivwerden des IO nachzuladen.
 * @property int $ReadyToForceArm Zwangsscharf möglich laut letzter ARMINGINFO-Antwort (\MAP5000\ArmingInfoText::ForceArmUnknown/No/Yes); steuert die Schaltfläche der Kachel.
 */
class MAP5000Area extends MAP5000DeviceBase
{
    use MAP5000Tile;

    /** Ident der Kachel-Aktion Zwangsscharf. */
    private const ActionForceArm = 'ForceArm';

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyBoolean(\MAP5000\Property::Area_AutoArmingInfo, false);
        $this->Multi_Names = [];
        $this->NamesRetry = 0;
        $this->ReadyToForceArm = \MAP5000\ArmingInfoText::ForceArmUnknown;
        $this->RegisterTimer(\MAP5000\Timer::Area_Names, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::Area_RefreshNames . '",true);');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        $this->Multi_Names = [];
        $this->NamesRetry = 0;
        $this->ReadyToForceArm = \MAP5000\ArmingInfoText::ForceArmUnknown;
        //Never delete this line!
        parent::ApplyChanges();
        $this->RegisterTile();
        if ((IPS_GetKernelRunlevel() == KR_READY) && ($this->GetSIID() != '')) {
            $this->RefreshNames();
        }
    }

    /**
     * Schaltet den Bereich scharf (ohne Austrittsverzögerung, ohne Überbrücken gestörter Melder).
     *
     * @return bool true, wenn die Zentrale das Kommando angenommen hat.
     */
    public function Arm(): bool
    {
        return $this->ArmEx(false, \MAP5000\Command::ExitDelayZero);
    }

    /**
     * Schaltet den Bereich scharf.
     *
     * @param bool $BypassOffNormalDevices true: alle nicht im Ruhezustand befindlichen Melder vor dem Scharfschalten übergehen (Zwangsscharf, Bosch „Übergehen“).
     * @param string $ExitDelay ZERO (ohne Verzögerung), USERDEFAULT (Standard des Benutzers) oder EXTENDED (verlängerte Austrittszeit des Bereichs).
     * @return bool true, wenn die Zentrale das Kommando angenommen hat.
     */
    public function ArmEx(bool $BypassOffNormalDevices, string $ExitDelay): bool
    {
        $ExitDelay = strtoupper($ExitDelay);
        if (!in_array($ExitDelay, \MAP5000\Command::ExitDelays, true)) {
            echo sprintf($this->Translate('Invalid exit delay. Allowed: %s'), implode(', ', \MAP5000\Command::ExitDelays)) . PHP_EOL;
            return false;
        }
        return $this->SendCommand([
            \MAP5000\Resource::Cmd                      => \MAP5000\Command::Arm,
            \MAP5000\Command::ArmBypassOffNormalDevices => $BypassOffNormalDevices,
            \MAP5000\Command::ArmExitDelay              => $ExitDelay
        ]) !== false;
    }

    /**
     * Schaltet den Bereich unscharf.
     */
    public function Disarm(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Disarm]) !== false;
    }

    /**
     * Startet den Gehtest für den Bereich.
     *
     * @param bool $SeismicOnly true: nur seismische Melder testen.
     * @return string|false URL des Gehtests (z. B. /walktest/1) oder false bei Fehler.
     */
    public function StartWalktest(bool $SeismicOnly): string|false
    {
        $Result = $this->SendCommand([
            \MAP5000\Resource::Cmd                   => \MAP5000\Command::StartWalktest,
            \MAP5000\Command::WalktestIncludedPoints => $SeismicOnly ? \MAP5000\Command::WalktestSeismicOnly : \MAP5000\Command::WalktestAll
        ]);
        if ($Result === false) {
            return false;
        }
        return is_array($Result) ? (string) ($Result[\MAP5000\Variables::Walktest] ?? '') : '';
    }

    /**
     * Beendet den Gehtest des Bereichs.
     */
    public function StopWalktest(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::StopWalktest]) !== false;
    }

    /**
     * Startet den Bewegungsmeldertest.
     */
    public function StartMotionDetectorTest(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::StartMotionDetectorTest]) !== false;
    }

    /**
     * Beendet den Bewegungsmeldertest.
     */
    public function StopMotionDetectorTest(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::StopMotionDetectorTest]) !== false;
    }

    /**
     * Stellt den Testmodus ein und beendet dabei einen anderen laufenden Test.
     *
     * @param int $Mode 0 keiner, 1 Gehtest (alle Melder), 2 Bewegungsmeldertest.
     * @return bool true, wenn die Zentrale die Kommandos angenommen hat.
     */
    public function SetTestMode(int $Mode): bool
    {
        $Current = \MAP5000\LogicalState::AreaTestMode($this->Multi_Resource);
        if ($Current == $Mode) {
            return true;
        }
        if (($Current == \MAP5000\AreaTestMode::Walktest) && !$this->StopWalktest()) {
            return false;
        }
        if (($Current == \MAP5000\AreaTestMode::MotionDetectorTest) && !$this->StopMotionDetectorTest()) {
            return false;
        }
        switch ($Mode) {
            case \MAP5000\AreaTestMode::None:
                return true;
            case \MAP5000\AreaTestMode::Walktest:
                return $this->StartWalktest(false) !== false;
            case \MAP5000\AreaTestMode::MotionDetectorTest:
                return $this->StartMotionDetectorTest();
        }
        echo $this->Translate('Invalid test mode.') . PHP_EOL;
        return false;
    }

    /**
     * Schaltet den Gong-Modus ein (nicht für den Zentralenbereich).
     */
    public function StartChimeMode(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::StartChimeMode]) !== false;
    }

    /**
     * Schaltet den Gong-Modus aus.
     */
    public function StopChimeMode(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::StopChimeMode]) !== false;
    }

    /**
     * Startet den Signalgebertest (Signalgeber des Bereichs für die in RPS konfigurierte Zeit).
     */
    public function BellTest(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::BellTest]) !== false;
    }

    /**
     * Liefert die Gründe, warum der Bereich nicht scharf- bzw. unscharfschaltbereit ist (Rohdaten).
     *
     * @return array|false Struktur ArmingInfo der REST-API (armed, readyToArm, readyToForceArm, readyToDisarm,
     *                     whyNotReadyToArm, whyNotReadyToForceArm, whyNotReadyToDisarm) oder false bei Fehler.
     */
    public function GetArmingInfo(): array|false
    {
        $Result = $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::ArmingInfo]);
        if (!is_array($Result)) {
            if ($Result === true) {
                echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            }
            return false;
        }
        return $Result;
    }

    /**
     * Fragt die Gründe fehlender Schaltbereitschaft ab und schreibt sie als Klartext mit den
     * Gerätenamen aus der Konfiguration der Zentrale in die Variable "Gründe nicht schaltbereit".
     *
     * @return string|false Der Text (leer, wenn der Bereich schaltbereit ist) oder false bei Fehler.
     */
    public function UpdateArmingInfo(): string|false
    {
        $Result = $this->SendRequest(\MAP5000\HTTP::POST, '/' . $this->GetSIID(), json_encode([\MAP5000\Resource::Cmd => \MAP5000\Command::ArmingInfo], JSON_UNESCAPED_SLASHES));
        if ($Result === false) {
            return false;
        }
        $Translate = fn (string $Label): string => $this->Translate($Label);
        $Names = $this->RefreshNames();
        $Code = (int) ($Result[\MAP5000\IOResult::HttpCode] ?? 0);
        $Info = ($Code == 200) ? json_decode((string) ($Result[\MAP5000\IOResult::Body] ?? ''), true) : null;
        // Zwangsscharf nur anbieten, wenn die Zentrale es laut ARMINGINFO ausführen würde (sonst hängt die Firmware 1.4.0295)
        $this->ReadyToForceArm = is_array($Info)
            ? (!empty($Info[\MAP5000\ArmingInfoText::ReadyToForceArm]) ? \MAP5000\ArmingInfoText::ForceArmYes : \MAP5000\ArmingInfoText::ForceArmNo)
            : \MAP5000\ArmingInfoText::ForceArmUnknown;
        if (is_array($Info)) {
            $Text = \MAP5000\ArmingInfoText::Build($Info, $Names, $Translate);
        } elseif (!empty($this->Multi_Resource[\MAP5000\Variables::ReadyToArm])) {
            $Text = '';
        } else {
            // Firmware 1.4.0295 beantwortet ARMINGINFO bei normalen Bereichen nicht (Zeitüberschreitung, danach 503):
            // Gründe aus den Gerätezuständen im Zwischenspeicher des IO ableiten
            $this->SendDebug('ArmingInfo', 'no answer from panel (' . $Code . '), using device states', 0);
            $Text = \MAP5000\ArmingInfoText::LocalReasons(
                $this->GetSIID(),
                $Names,
                fn (string $SIID): ?array => $this->LocalResource($SIID),
                $this->Multi_Incidents,
                $Translate
            );
        }
        $this->UpdateVariable(\MAP5000\Variables::ArmingInfo, static::VariableDefinitions()[\MAP5000\Variables::ArmingInfo], $Text);
        $this->PushTile();
        return $Text;
    }

    /**
     * Quittiert alle offenen Vorfälle des Bereichs.
     */
    public function HandleIncidents(): bool
    {
        return $this->SendIncidentCommand(\MAP5000\Command::Handle);
    }

    /**
     * Schaltet die Signalgeber aller offenen Vorfälle des Bereichs stumm.
     */
    public function SilenceIncidents(): bool
    {
        return $this->SendIncidentCommand(\MAP5000\Command::Silence);
    }

    /**
     * Quittiert einen einzelnen Vorfall dieses Bereichs.
     *
     * @param string $URL URL des Vorfalls (/inc/<Bereich>/<ID>), z. B. aus der Kachel oder dem Vorfall-Puffer.
     */
    public function HandleIncident(string $URL): bool
    {
        return $this->SendOwnIncidentCommand($URL, \MAP5000\Command::Handle);
    }

    /**
     * Schaltet die Signalgeber eines einzelnen Vorfalls dieses Bereichs stumm.
     *
     * @param string $URL URL des Vorfalls (/inc/<Bereich>/<ID>).
     */
    public function SilenceIncident(string $URL): bool
    {
        return $this->SendOwnIncidentCommand($URL, \MAP5000\Command::Silence);
    }

    protected static function VariableDefinitions(): array
    {
        return \MAP5000\Variables::Area();
    }

    /**
     * Rohfelder, die nur im Testmodus aufgehen.
     */
    protected static function IgnoredKeys(): array
    {
        return array_merge(parent::IgnoredKeys(), [\MAP5000\Variables::Walktest, \MAP5000\Variables::MotionDetectorTestActive]);
    }

    /**
     * Daten der Kachel: Statusvariablen (Beschreibung mit Farbe/Symbol), offene Vorfälle mit Gerätenamen, Gründe.
     */
    protected function GetTileData(): array
    {
        $Data = [];
        foreach ([
            'state'         => \MAP5000\Variables::State,
            'armed'         => \MAP5000\Variables::Armed,
            'readyToArm'    => \MAP5000\Variables::ReadyToArm,
            'readyToDisarm' => \MAP5000\Variables::ReadyToDisarm,
            'oiiArmable'    => \MAP5000\Variables::OiiArmable,
            'bypassed'      => \MAP5000\Variables::NumberOfBypassedDevices,
            'testMode'      => \MAP5000\Variables::TestMode,
            'chime'         => \MAP5000\Variables::ChimeModeActive,
            'reasons'       => \MAP5000\Variables::ArmingInfo
        ] as $Key => $Ident) {
            $Data[$Key] = $this->TileVariable($Ident);
        }
        // Alarm und Störung aus den Vorfällen (die Variablen gibt es nur mit DetailVariables)
        [$Alarm, $Trouble] = $this->IncidentFlags();
        $Data['alarm'] = $this->TileFlag(\MAP5000\Variables::Alarm, $Alarm, 'Alarm', 'No alarm', 'bell');
        $Data['trouble'] = $this->TileFlag(\MAP5000\Variables::Trouble, $Trouble, 'Trouble', 'No trouble', 'triangle-exclamation');
        // Zwangsscharf: true/false laut letzter ARMINGINFO-Antwort, null = unbekannt (Schaltfläche gesperrt)
        $ReadyToForceArm = (int) $this->ReadyToForceArm;
        $Data['readyToForceArm'] = ($ReadyToForceArm == \MAP5000\ArmingInfoText::ForceArmUnknown) ? null : ($ReadyToForceArm == \MAP5000\ArmingInfoText::ForceArmYes);
        $Data['incidents'] = [];
        $Incidents = $this->Multi_Incidents;
        if (count($Incidents)) {
            // Namen nur aus dem eigenen Puffer: GetTileData läuft auch im Thread des IO (ReceiveData -> PushTile),
            // ein Aufruf zurück in den IO wäre dort ein Deadlock
            $Names = $this->Multi_Names;
            // jüngster Vorfall zuerst
            uasort($Incidents, fn (array $a, array $b): int => strcmp($b[\MAP5000\Incident::Time], $a[\MAP5000\Incident::Time]));
            foreach ($Incidents as $Url => $Incident) {
                $Device = \MAP5000\Incident::UrlToSIID($Incident[\MAP5000\Incident::TriggeredBy]);
                $Time = \MAP5000\LogicalState::TimestampToUnix($Incident[\MAP5000\Incident::Time]);
                $Type = \MAP5000\Incident::SplitType($Incident[\MAP5000\Incident::IncType]);
                $Data['incidents'][] = [
                    'url'     => (string) $Url,
                    'text'    => $this->IncidentText($Incident),
                    'device'  => ($Device != '') ? \MAP5000\ArmingInfoText::ResolveName($Names, $Device, fn (string $Label): string => $this->Translate($Label)) : '',
                    'time'    => ($Time > 0) ? date('d.m. H:i', $Time) : '',
                    'alarm'   => $Type[0] == \MAP5000\Incident::TypeAlarm,
                    'tamper'  => stripos($Type[2], 'Tamper') !== false,
                    'handled' => $Incident[\MAP5000\Incident::HandlingState] == 'HANDLED'
                ];
            }
        }
        return $Data;
    }

    protected function GetTileTextKeys(): array
    {
        return ['No data', 'Arm', 'Force arm', 'Force arm? All faulted devices will be bypassed.', 'Disarm', 'Incidents', 'Handle', 'Silence', 'Handle all', 'Silence all', 'No incidents', 'handled', 'Reasons', 'Update', 'No obstacles known', 'Test modes', 'None', 'Walktest', 'Motion detector test'];
    }

    protected function DeviceRequestAction(string $Ident, mixed $Value): bool
    {
        if ($this->ProcessTileAction($Ident, $Value)) {
            return true;
        }
        switch ($Ident) {
            case self::ActionForceArm:
                $this->ArmEx(true, \MAP5000\Command::ExitDelayZero);
                return true;
            case \MAP5000\Variables::Armed:
                if ((bool) $Value) {
                    $this->Arm();
                } else {
                    $this->Disarm();
                }
                return true;
            case \MAP5000\Variables::TestMode:
                $this->SetTestMode((int) $Value);
                return true;
            case \MAP5000\Variables::ChimeModeActive:
                if ((bool) $Value) {
                    $this->StartChimeMode();
                } else {
                    $this->StopChimeMode();
                }
                return true;
            case \MAP5000\Action::Area_UpdateArmingInfo:
                $this->UpdateArmingInfo();
                return true;
            case \MAP5000\Action::Area_RefreshNames:
                $this->RefreshNamesLater();
                return true;
            case 'HandleIncidents':
                $this->HandleIncidents();
                return true;
            case 'SilenceIncidents':
                $this->SilenceIncidents();
                return true;
            case 'HandleIncident':
                $this->HandleIncident((string) $Value);
                return true;
            case 'SilenceIncident':
                $this->SilenceIncident((string) $Value);
                return true;
            case 'BellTest':
                $this->BellTest();
                return true;
        }
        return false;
    }

    /**
     * Wertet die Ressource aus und fragt bei aktivierter Option die Gründe nach, sobald sich die
     * Schaltbereitschaft ändert. Die Abfrage läuft entkoppelt im Timer, nicht im Thread des IO.
     */
    protected function DecodeResource(array $Resource): void
    {
        $Old = $this->Multi_Resource;
        parent::DecodeResource($Resource);
        $New = $this->Multi_Resource;
        $Keys = [\MAP5000\Variables::Armed, \MAP5000\Variables::ReadyToArm, \MAP5000\Variables::ReadyToDisarm];
        $Changed = false;
        foreach ($Keys as $Key) {
            if (($Old[$Key] ?? null) !== ($New[$Key] ?? null)) {
                $Changed = true;
            }
        }
        if (!$Changed) {
            return;
        }
        if (!$this->NeedsArmingInfo($New)) {
            if ($this->FindIDForIdent(\MAP5000\Variables::ArmingInfo) > 0) {
                $this->UpdateVariable(\MAP5000\Variables::ArmingInfo, static::VariableDefinitions()[\MAP5000\Variables::ArmingInfo], '');
            }
            return;
        }
        if ($this->ReadPropertyBoolean(\MAP5000\Property::Area_AutoArmingInfo)) {
            $this->RegisterOnceTimer(\MAP5000\Timer::Area_ArmingInfo, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::Area_UpdateArmingInfo . '",true);');
        }
    }

    protected function UpdateLogicalState(): void
    {
        $Resource = $this->Multi_Resource;
        [$Alarm, $Trouble] = $this->IncidentFlags();
        $Definitions = static::VariableDefinitions();
        $this->UpdateVariable(\MAP5000\Variables::State, $Definitions[\MAP5000\Variables::State], \MAP5000\LogicalState::Area($Resource, $Alarm, $Trouble));
        if (array_key_exists(\MAP5000\Variables::Walktest, $Resource) || array_key_exists(\MAP5000\Variables::MotionDetectorTestActive, $Resource)) {
            $this->UpdateVariable(\MAP5000\Variables::TestMode, $Definitions[\MAP5000\Variables::TestMode], \MAP5000\LogicalState::AreaTestMode($Resource));
        }
        $this->PushTile();
    }

    /**
     * Beim Aktivwerden des IO fehlen die Namen oft noch (der IO liest /config erst nach dem Abonnieren):
     * dann über den Timer nachladen, nicht aus dem Thread des IO.
     */
    protected function IOChangeState(int $State): void
    {
        parent::IOChangeState($State);
        if (($State == IS_ACTIVE) && (count($this->Multi_Names) == 0) && ($this->GetSIID() != '')) {
            $this->NamesRetry = 5;
            $this->SetTimerInterval(\MAP5000\Timer::Area_Names, 5000);
        }
    }

    /**
     * Timer-Aktion: Namen aus dem IO holen, bei leerem Ergebnis bis zu fünfmal alle 15 s wiederholen.
     */
    private function RefreshNamesLater(): void
    {
        $this->SetTimerInterval(\MAP5000\Timer::Area_Names, 0);
        if ($this->HasActiveParent() && (count($this->RefreshNames()) > 0)) {
            $this->PushTile();
            return;
        }
        $Retry = (int) $this->NamesRetry - 1;
        $this->NamesRetry = $Retry;
        if ($Retry > 0) {
            $this->SetTimerInterval(\MAP5000\Timer::Area_Names, 15000);
        }
    }

    /**
     * Prüft, ob die URL zu einem Vorfall dieses Bereichs gehört, und sendet das Kommando.
     */
    private function SendOwnIncidentCommand(string $URL, string $Command): bool
    {
        $URL = trim($URL);
        if (strpos($URL, \MAP5000\Incident::UrlPrefix . $this->GetSIID() . '/') !== 0) {
            echo $this->Translate('The incident does not belong to this area.') . PHP_EOL;
            return false;
        }
        return $this->SendIncidentCommandTo($URL, $Command);
    }

    /**
     * Beschreibung eines Wahrheitswerts für die Kachel im Format von TileVariable.
     * Gibt es die Statusvariable (DetailVariables), gilt die Farbe ihrer Darstellung; sonst keine Farbe (-1),
     * dann verwendet die Kachel die Zustandsfarbe (Fehlerfarbe der Visualisierung bzw. Ereignis).
     */
    private function TileFlag(string $Ident, bool $Value, string $CaptionTrue, string $CaptionFalse, string $Icon): array
    {
        $Variable = $this->TileVariable($Ident);
        return [
            'id'     => 0,
            'ident'  => '',
            'name'   => $this->Translate($CaptionTrue),
            'value'  => $Value,
            'text'   => $this->Translate($Value ? $CaptionTrue : $CaptionFalse),
            'action' => false,
            'color'  => (($Variable !== null) && ($Variable['value'] === $Value)) ? $Variable['color'] : -1,
            'icon'   => $Icon
        ];
    }

    /**
     * Ressource eines anderen Geräts aus dem Zwischenspeicher des IO (keine Anfrage an die Zentrale).
     */
    private function LocalResource(string $SIID): ?array
    {
        $Result = $this->SendRequest(\MAP5000\FlowToParent::LocalState, '/' . $SIID);
        return (is_array($Result) && is_array($Result[\MAP5000\IOResult::Resource] ?? null)) ? $Result[\MAP5000\IOResult::Resource] : null;
    }

    /**
     * Holt die Namen aller Geräte und Bereiche aus dem Zwischenspeicher des IO (nur aus eigenen Threads aufrufen).
     *
     * @return array SIID => ['name', 'type']
     */
    private function RefreshNames(): array
    {
        $Config = $this->SendRequest(\MAP5000\FlowToParent::LocalConfig, \MAP5000\Resource::Config);
        if (is_array($Config) && isset($Config[\MAP5000\IOResult::Config]) && is_array($Config[\MAP5000\IOResult::Config]) && count($Config[\MAP5000\IOResult::Config])) {
            $this->Multi_Names = $Config[\MAP5000\IOResult::Config];
        }
        return $this->Multi_Names;
    }

    /**
     * true, wenn der Bereich im aktuellen Zustand nicht geschaltet werden kann (Gründe sind von Interesse).
     */
    private function NeedsArmingInfo(array $Area): bool
    {
        $Armed = (bool) ($Area[\MAP5000\Variables::Armed] ?? false);
        if ($Armed) {
            return array_key_exists(\MAP5000\Variables::ReadyToDisarm, $Area) && !$Area[\MAP5000\Variables::ReadyToDisarm];
        }
        return array_key_exists(\MAP5000\Variables::ReadyToArm, $Area) && !$Area[\MAP5000\Variables::ReadyToArm];
    }

    /**
     * Sendet HANDLE oder SILENCE an alle Vorfälle des Bereichs (/inc?url=/inc/<Bereich>/*).
     */
    private function SendIncidentCommand(string $Command): bool
    {
        $URI = \MAP5000\Resource::Incidents . '?url=' . \MAP5000\Incident::UrlPrefix . $this->GetSIID() . '/*';
        $Result = $this->SendRequest(\MAP5000\HTTP::POST, $URI, json_encode([\MAP5000\Resource::Cmd => $Command]));
        return $this->CheckResult($Result) !== false;
    }
}
