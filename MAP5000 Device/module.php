<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000DeviceBase.php';

/**
 * Gerät (IN.dev.1 und abgeleitete Typen) einer MAP5000: Melder, Ausgänge, Bedienteile,
 * Netzteile, Batterien, LSN-Komponenten, Schlösser, überwachte Verbindungen usw.
 *
 * Welche Variablen entstehen, bestimmen die Felder, die die Zentrale für das Gerät liefert.
 * Die Rohflags enabled, bypassed und activated gehen in der Steuervariable Betriebsart auf.
 *
 * @package       MAP5000
 * @author        Michael Tröger <micha@nall-chan.net>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 *
 * @property string $DeviceKind Geräteart aus @type der Ressource (\MAP5000\Variables::KindOutput für Ausgänge), bestimmt die Beschriftung des Zustands.
 */
class MAP5000Device extends MAP5000DeviceBase
{
    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->DeviceKind = \MAP5000\Variables::KindDevice;
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        $this->DeviceKind = \MAP5000\Variables::KindDevice;
        //Never delete this line!
        parent::ApplyChanges();
    }

    /**
     * Interne Funktion des SDK.
     *
     * Diagnose und Firmware-Version nur anbieten, wenn die Geräteart das Kommando kennt
     * (die Zentrale antwortet sonst mit 403).
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $Supported = [
            'Diagnose'        => $this->HasResourceType([\MAP5000\Resource::TypeWalktest]),
            'FirmwareVersion' => $this->HasResourceType(\MAP5000\Resource::TypesWithFirmware)
        ];
        foreach ($Form['actions'] as $Index => $Action) {
            if (!isset($Action['items'])) {
                continue;
            }
            $Form['actions'][$Index]['items'] = array_values(array_filter(
                $Action['items'],
                fn (array $Item): bool => $Supported[$Item['name'] ?? ''] ?? true
            ));
            if (count($Form['actions'][$Index]['items']) == 0) {
                unset($Form['actions'][$Index]);
            }
        }
        $Form['actions'] = array_values($Form['actions']);
        return json_encode($Form);
    }

    /**
     * Entsperrt das Gerät (API ENABLE): Zustandsänderungen werden wieder ausgewertet.
     */
    public function Enable(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Enable]) !== false;
    }

    /**
     * Sperrt das Gerät (Bosch „Sperren“, API DISABLE): Zustandsänderungen werden ignoriert, z. B. bei Defekt.
     */
    public function Disable(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Disable]) !== false;
    }

    /**
     * Schaltet das Gerät ab (Bosch „Abschalten“, API BYPASS): nur nicht abschaltbare Vorfälle werden noch gemeldet.
     */
    public function Bypass(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Bypass]) !== false;
    }

    /**
     * Hebt das Abschalten auf (API UNBYPASS).
     */
    public function Unbypass(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Unbypass]) !== false;
    }

    /**
     * Schaltet einen Ausgang.
     *
     * @param bool $State true = ein (Muster laut RPS), false = aus.
     */
    public function SwitchOutput(bool $State): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => $State ? \MAP5000\Command::On : \MAP5000\Command::Off]) !== false;
    }

    /**
     * Aktiviert ein Bedienteil.
     */
    public function Activate(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Activate]) !== false;
    }

    /**
     * Deaktiviert ein Bedienteil (Anzeige und LEDs aus, keine Bedienung möglich).
     */
    public function Deactivate(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Deactivate]) !== false;
    }

    /**
     * Stellt die Betriebsart ein und sendet dafür die nötige Folge von Kommandos
     * (z. B. von Abgeschaltet nach Gesperrt: UNBYPASS, DISABLE).
     *
     * @param int $Mode 0 Normal, 1 Abgeschaltet (BYPASS), 2 Gesperrt (DISABLE), 3 Deaktiviert (nur Bedienteil).
     * @return bool true, wenn die Zentrale alle Kommandos angenommen hat.
     */
    public function SetMode(int $Mode): bool
    {
        if (!in_array($Mode, [\MAP5000\DeviceMode::Normal, \MAP5000\DeviceMode::Bypassed, \MAP5000\DeviceMode::Disabled, \MAP5000\DeviceMode::Deactivated], true)) {
            echo $this->Translate('Invalid operating mode.') . PHP_EOL;
            return false;
        }
        $Resource = $this->Multi_Resource;
        if (($Mode == \MAP5000\DeviceMode::Bypassed) && !array_key_exists(\MAP5000\Variables::Bypassed, $Resource)) {
            echo $this->Translate('This device cannot be bypassed.') . PHP_EOL;
            return false;
        }
        if (($Mode == \MAP5000\DeviceMode::Deactivated) && !array_key_exists(\MAP5000\Variables::Activated, $Resource)) {
            echo $this->Translate('This device cannot be deactivated.') . PHP_EOL;
            return false;
        }
        foreach (\MAP5000\LogicalState::DeviceModeCommands($Resource, $Mode) as $Command) {
            if ($this->SendCommand([\MAP5000\Resource::Cmd => $Command]) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Quittiert alle offenen Vorfälle, die dieses Gerät ausgelöst hat.
     *
     * @return bool true, wenn die Zentrale alle Kommandos angenommen hat.
     */
    public function HandleIncidents(): bool
    {
        return $this->SendIncidentCommandToOwn(\MAP5000\Command::Handle);
    }

    /**
     * Schaltet die Signalgeber aller offenen Vorfälle stumm, die dieses Gerät ausgelöst hat.
     */
    public function SilenceIncidents(): bool
    {
        return $this->SendIncidentCommandToOwn(\MAP5000\Command::Silence);
    }

    /**
     * Liest Diagnosedaten eines gehtestfähigen Geräts.
     *
     * @return array|false Felder daysSinceLastActivity, lastWalktestDate, walktestRecommended oder false bei Fehler.
     */
    public function Diagnose(): array|false
    {
        $Result = $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Diagnose]);
        if (!is_array($Result)) {
            if ($Result === true) {
                echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            }
            return false;
        }
        return $Result;
    }

    /**
     * Liest die Firmware-Version (Bedienteil, LSN-Gateway, Netzteil, DE-Modul).
     *
     * @return string|false Version im Format MAJOR.MINOR.MICRO oder false bei Fehler.
     */
    public function GetFirmwareVersion(): string|false
    {
        $Result = $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::FirmwareVersion]);
        if (!is_array($Result) || !isset($Result[\MAP5000\Variables::FirmwareVersion])) {
            if ($Result !== false) {
                echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            }
            return false;
        }
        return (string) $Result[\MAP5000\Variables::FirmwareVersion];
    }

    protected static function VariableDefinitions(): array
    {
        return \MAP5000\Variables::Device();
    }

    /**
     * Prüft, ob @type der letzten Ressource einen der Typ-Präfixe enthält (z. B. IN.walkT für IN.walkT.1).
     *
     * @param string[] $Types
     */
    protected function HasResourceType(array $Types): bool
    {
        foreach ((array) ($this->Multi_Resource[\MAP5000\Resource::Type] ?? []) as $Type) {
            foreach ($Types as $Prefix) {
                if (strpos((string) $Type, $Prefix . '.') === 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Rohflags, die nur in der Betriebsart aufgehen.
     */
    protected static function IgnoredKeys(): array
    {
        return array_merge(parent::IgnoredKeys(), [\MAP5000\Variables::Enabled, \MAP5000\Variables::Bypassed, \MAP5000\Variables::Activated]);
    }

    protected function DeviceRequestAction(string $Ident, mixed $Value): bool
    {
        switch ($Ident) {
            case \MAP5000\Variables::Mode:
                $this->SetMode((int) $Value);
                return true;
            case \MAP5000\Variables::On:
                $this->SwitchOutput((bool) $Value);
                return true;
        }
        return false;
    }

    /**
     * Zustand und Betriebsart entstehen erst mit der ersten Ressource: Beschriftung und Optionen hängen von
     * Geräteart (@type) und gelieferten Flags ab.
     */
    protected function MaintainStateVariables(): void
    {
        $Definitions = static::VariableDefinitions();
        foreach ($this->FixedIncidentIdents() as $Ident) {
            $this->MaintainDefinedVariable($Ident, $Definitions[$Ident]);
        }
    }

    protected function DecodeResource(array $Resource): void
    {
        foreach ((array) ($Resource[\MAP5000\Resource::Type] ?? []) as $Type) {
            if (strpos((string) $Type, \MAP5000\Resource::TypeOutput) === 0) {
                $this->DeviceKind = \MAP5000\Variables::KindOutput;
            }
        }
        parent::DecodeResource($Resource);
    }

    protected function UpdateLogicalState(): void
    {
        $Resource = $this->Multi_Resource;
        [$Alarm, $Trouble] = $this->IncidentFlags();
        $State = \MAP5000\LogicalState::Device($Resource, $Alarm, $Trouble);
        $this->UpdateVariable(\MAP5000\Variables::State, \MAP5000\Variables::DeviceStateDefinition((string) $this->DeviceKind), $State);
        if (array_key_exists(\MAP5000\Variables::Enabled, $Resource) || array_key_exists(\MAP5000\Variables::Bypassed, $Resource) || array_key_exists(\MAP5000\Variables::Activated, $Resource)) {
            $Definition = \MAP5000\Variables::DeviceModeDefinition(array_key_exists(\MAP5000\Variables::Bypassed, $Resource), array_key_exists(\MAP5000\Variables::Activated, $Resource));
            $this->UpdateVariable(\MAP5000\Variables::Mode, $Definition, \MAP5000\LogicalState::DeviceMode($Resource));
        }
    }
}
