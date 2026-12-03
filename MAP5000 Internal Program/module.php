<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000DeviceBase.php';

/**
 * Internprogramm (IN.internalProgram.1) einer MAP5000.
 *
 * Alarme eines Internprogramms meldet die Zentrale am Bereich, nicht am Internprogramm;
 * deshalb hat dieses Modul keine Vorfall-Variablen.
 *
 * @package       MAP5000
 * @author        Michael Tröger <micha@nall-chan.net>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 */
class MAP5000InternalProgram extends MAP5000DeviceBase
{
    protected const HasIncidents = false;

    /**
     * Aktiviert das Internprogramm.
     */
    public function Activate(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Activate]) !== false;
    }

    /**
     * Deaktiviert das Internprogramm.
     */
    public function Deactivate(): bool
    {
        return $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::Deactivate]) !== false;
    }

    /**
     * Liefert, ob das Internprogramm aktiviert werden kann und welche Geräte es verhindern.
     *
     * @return array|false Felder activated, canBeActivated, deviceList (URLs) oder false bei Fehler.
     */
    public function GetArmingInfo(): array|false
    {
        $Result = $this->SendCommand([\MAP5000\Resource::Cmd => \MAP5000\Command::IPArmingInfo]);
        if (!is_array($Result)) {
            if ($Result === true) {
                echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            }
            return false;
        }
        return $Result;
    }

    protected static function VariableDefinitions(): array
    {
        return \MAP5000\Variables::InternalProgram();
    }

    protected function DeviceRequestAction(string $Ident, mixed $Value): bool
    {
        if ($Ident == \MAP5000\Variables::Active) {
            if ((bool) $Value) {
                $this->Activate();
            } else {
                $this->Deactivate();
            }
            return true;
        }
        return false;
    }
}
