<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000DeviceBase.php';

/**
 * Zentrale (IN.panel.1) einer MAP5000: Failsafe, Errichtermodus, Konfigurationsstand,
 * Firmware, Seriennummer, Neustart.
 *
 * Die SIID ist fest ("panel"), es gibt je IO genau eine Zentrale.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 */
class MAP5000Panel extends MAP5000DeviceBase
{
    protected const HasIncidents = false;

    /**
     * Startet die Zentrale neu.
     *
     * @param bool $PersistData true: gespeicherte Daten behalten, false: alle persistierten Daten löschen.
     * @return bool true, wenn die Zentrale das Kommando angenommen hat.
     */
    public function Restart(bool $PersistData): bool
    {
        return $this->SendCommand([
            \MAP5000\Resource::Cmd               => \MAP5000\Command::Restart,
            \MAP5000\Command::RestartPersistData => $PersistData
        ]) !== false;
    }

    protected function GetSIID(): string
    {
        return \MAP5000\Resource::PanelSIID;
    }

    protected static function VariableDefinitions(): array
    {
        return \MAP5000\Variables::Panel();
    }

    protected function DeviceRequestAction(string $Ident, mixed $Value): bool
    {
        if ($Ident == 'Restart') {
            $this->Restart(true);
            return true;
        }
        return false;
    }

    protected function DecodeResource(array $Resource): void
    {
        // lastRestartReason ist ein Objekt (value, description, time) -> lesbarer Text
        if (isset($Resource[\MAP5000\Variables::LastRestartReason]) && is_array($Resource[\MAP5000\Variables::LastRestartReason])) {
            $Reason = $Resource[\MAP5000\Variables::LastRestartReason];
            $Text = (string) ($Reason['description'] ?? $Reason['value'] ?? '');
            $Time = \MAP5000\LogicalState::TimestampToUnix((string) ($Reason['time'] ?? ''));
            if ($Time > 0) {
                $Text .= ' (' . date('d.m.Y H:i:s', $Time) . ')';
            }
            $Resource[\MAP5000\Variables::LastRestartReason] = $Text;
        }
        // Speicher- und CPU-Statistik nicht als Variablen abbilden
        unset($Resource['meminfo'], $Resource['cpuUsage']);
        parent::DecodeResource($Resource);
    }
}
