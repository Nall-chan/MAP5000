<?php

declare(strict_types=1);

require_once __DIR__ . '/MAP5000Class.php';
eval('declare(strict_types=1);namespace MAP5000Device {?>' . file_get_contents(__DIR__ . '/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000Device {?>' . file_get_contents(__DIR__ . '/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000Device {?>' . file_get_contents(__DIR__ . '/helper/VariableHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000Device {?>' . file_get_contents(__DIR__ . '/helper/SemaphoreHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000Device {?>' . file_get_contents(__DIR__ . '/helper/ParentIOHelper.php') . '}');

/**
 * Basisklasse aller Instanzen unterhalb des MAP5000 IO (Zentrale, Bereich, Internprogramm, Gerät).
 *
 * Empfängt die eigene Ressource und die zugehörigen Vorfälle (Alarme, Störungen) vom IO,
 * pflegt die Statusvariablen nach einer Definitionstabelle und sendet Kommandos über den IO.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @method void SetValueBoolean(string $Ident, bool $value)
 * @method void SetValueFloat(string $Ident, float $value)
 * @method void SetValueInteger(string $Ident, int $value)
 * @method void SetValueString(string $Ident, string $value)
 * @method int FindIDForIdent(string $Ident)
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 * @method int IORegisterParent()
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 *
 * @property int $ParentID
 * @property array $Multi_Resource Letzte bekannte Ressource (Schlüssel => Rohwert).
 * @property array $Multi_Incidents Offene Vorfälle (URL => [incType, time, state]).
 * @property array $Multi_Maintained Idents, deren Variable in diesem Instanzlauf schon per MaintainVariable geprüft wurde.
 */
abstract class MAP5000DeviceBase extends IPSModuleStrict
{
    use \MAP5000Device\BufferHelper;
    use \MAP5000Device\DebugHelper;
    use \MAP5000Device\VariableHelper;
    use \MAP5000Device\Semaphore;
    use \MAP5000Device\InstanceStatus {
        \MAP5000Device\InstanceStatus::MessageSink as IOMessageSink;
        \MAP5000Device\InstanceStatus::RegisterParent as IORegisterParent;
        \MAP5000Device\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Instanzstatus: keine SIID konfiguriert. */
    public const IS_NoSIID = IS_EBASE + 1;

    /** true: Das Modul wertet Vorfälle (Alarme, Störungen) aus. */
    protected const HasIncidents = true;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyString(\MAP5000\Property::SIID, '');
        if (static::HasIncidents) {
            $this->RegisterPropertyBoolean(\MAP5000\Property::DetailVariables, false);
        }
        $this->ParentID = 0;
        $this->Multi_Resource = [];
        $this->Multi_Incidents = [];
        $this->Multi_Maintained = [];
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
        $this->Multi_Resource = [];
        $this->Multi_Incidents = [];
        $this->Multi_Maintained = [];
        $SIID = $this->GetSIID();
        if ($SIID == '') {
            $this->SetReceiveDataFilter('.*"nothingtoreceive":.*');
            $this->SetStatus(self::IS_NoSIID);
            return;
        }
        $this->SetReceiveDataFilter('.*"' . \MAP5000\FlowToChildren::SIID . '":"' . preg_quote($SIID, '/') . '".*');
        $this->SetSummary($SIID);
        $this->MaintainStateVariables();
        $this->RemoveDetailVariables();
        $this->IORegisterParent();
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        if ($this->HasActiveParent()) {
            $this->SetStatus(IS_ACTIVE);
            $this->RequestLocalState();
        } else {
            $this->SetStatus(IS_INACTIVE);
        }
    }

    /**
     * Interne Funktion des SDK.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        if ($this->DeviceRequestAction($Ident, $Value)) {
            return;
        }
        echo $this->Translate('Invalid Ident') . PHP_EOL;
    }

    /**
     * Interne Funktion des SDK.
     *
     * Empfängt die eigene Ressource bzw. einen Vorfall vom IO.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (!is_array($Data)) {
            return '';
        }
        $Event = (string) ($Data[\MAP5000\FlowToChildren::Event] ?? \MAP5000\FlowToChildren::EventChanged);
        if (isset($Data[\MAP5000\FlowToChildren::Resource]) && is_array($Data[\MAP5000\FlowToChildren::Resource])) {
            $this->SendDebug('Receive ' . $Event, $Data[\MAP5000\FlowToChildren::Resource], 0);
            $this->DecodeResource($Data[\MAP5000\FlowToChildren::Resource]);
        }
        if (static::HasIncidents && isset($Data[\MAP5000\FlowToChildren::Incident]) && is_array($Data[\MAP5000\FlowToChildren::Incident])) {
            $this->SendDebug('Incident ' . $Event, $Data[\MAP5000\FlowToChildren::Incident], 0);
            $this->DecodeIncident($Event, $Data[\MAP5000\FlowToChildren::Incident]);
        }
        return '';
    }

    /**
     * Liest den aktuellen Zustand und aktualisiert die Statusvariablen.
     *
     * Zuerst aus dem Zwischenspeicher des IO (keine Anfrage an die Zentrale); liegt dort nichts,
     * wird die Ressource direkt von der Zentrale gelesen.
     *
     * @return bool true bei Erfolg.
     */
    public function RequestState(): bool
    {
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return false;
        }
        if ($this->RequestLocalState()) {
            return true;
        }
        $Resource = $this->SendGet();
        if ($Resource === false) {
            return false;
        }
        $this->DecodeResource($Resource);
        return true;
    }

    /**
     * Liest den Zustand nur aus dem Zwischenspeicher des IO (keine Anfrage an die Zentrale).
     *
     * Nach dem Verbinden liefert der IO alle Zustände von sich aus; viele Instanzen dürfen dann nicht
     * gleichzeitig eigene Anfragen stellen, sonst blockieren sie die Warteschlange des IO und die PHP-Threads.
     *
     * @return bool true, wenn der IO die Ressource kannte.
     */
    protected function RequestLocalState(): bool
    {
        $Result = $this->SendRequest(\MAP5000\FlowToParent::LocalState, '/' . $this->GetSIID());
        if (!is_array($Result) || !isset($Result[\MAP5000\IOResult::Resource]) || !is_array($Result[\MAP5000\IOResult::Resource])) {
            return false;
        }
        $this->SendDebug('LocalState', $Result, 0);
        if (static::HasIncidents) {
            $this->ReplaceIncidents((array) ($Result[\MAP5000\IOResult::Incidents] ?? []));
        }
        $this->DecodeResource($Result[\MAP5000\IOResult::Resource]);
        return true;
    }

    /**
     * Variablendefinitionen des Moduls (siehe \MAP5000\Variables).
     */
    abstract protected static function VariableDefinitions(): array;

    /**
     * Bearbeitet die Idents des Moduls aus RequestAction.
     *
     * @return bool true, wenn der Ident bekannt war.
     */
    abstract protected function DeviceRequestAction(string $Ident, mixed $Value): bool;

    /**
     * Schlüssel der Ressource ohne eigene Variable, die nur in Multi_Resource landen (z. B. Rohflags für Steuervariablen).
     *
     * @return string[]
     */
    protected static function IgnoredKeys(): array
    {
        // @type bleibt im Puffer (Geräteart, unterstützte Kommandos), incs kommen über die Vorfallverteilung des IO
        return [\MAP5000\Resource::Type, \MAP5000\Variables::Incs];
    }

    /**
     * SIID der Instanz ohne führenden Schrägstrich.
     */
    protected function GetSIID(): string
    {
        return \MAP5000\Incident::UrlToSIID($this->ReadPropertyString(\MAP5000\Property::SIID));
    }

    /**
     * Wird aufgerufen, wenn sich der Status des IO ändert.
     */
    protected function IOChangeState(int $State): void
    {
        if ($this->GetSIID() == '') {
            return;
        }
        if ($State == IS_ACTIVE) {
            // Keine Anfrage an den IO: Er verteilt nach dem Verbinden alle Zustände selbst (RequestAll).
            // Ein Aufruf in den IO aus diesem Thread, während der IO gerade an diese Instanz ausliefert,
            // ließe beide Instanzen aufeinander warten (Deadlock, PHP-Threads laufen voll).
            $this->SetStatus(IS_ACTIVE);
        } else {
            $this->SetStatus(IS_INACTIVE);
        }
    }

    /**
     * true, wenn der Nutzer die einzelnen Statusvariablen (Alarm, Störung, Betriebszustand) zusätzlich
     * zum logischen Zustand haben will (Eigenschaft DetailVariables, Standard aus).
     */
    protected function DetailVariablesWanted(): bool
    {
        return static::HasIncidents && $this->ReadPropertyBoolean(\MAP5000\Property::DetailVariables);
    }

    /**
     * Idents der Vorfall-Variablen, die immer angelegt werden (Alarm und Störung nur mit DetailVariables).
     *
     * @return string[]
     */
    protected function FixedIncidentIdents(): array
    {
        if (!static::HasIncidents) {
            return [];
        }
        $Idents = array_keys(\MAP5000\Variables::Incidents(0));
        return $this->DetailVariablesWanted() ? $Idents : array_values(array_diff($Idents, \MAP5000\Variables::DetailIdents));
    }

    /**
     * Entfernt die einzelnen Statusvariablen, wenn der Nutzer die Eigenschaft DetailVariables abgewählt hat.
     */
    protected function RemoveDetailVariables(): void
    {
        if (!static::HasIncidents || $this->DetailVariablesWanted()) {
            return;
        }
        foreach (\MAP5000\Variables::DetailIdents as $Ident) {
            if (@$this->GetIDForIdent($Ident)) {
                $this->UnregisterVariable($Ident);
            }
        }
    }

    /**
     * Legt die Variablen an, die unabhängig von den Daten der Zentrale immer vorhanden sind
     * (logischer Zustand und Vorfälle). Alle anderen Variablen entstehen mit dem ersten Wert.
     */
    protected function MaintainStateVariables(): void
    {
        $Definitions = static::VariableDefinitions();
        $Fixed = array_merge([\MAP5000\Variables::State], $this->FixedIncidentIdents());
        foreach ($Fixed as $Ident) {
            if (isset($Definitions[$Ident])) {
                $this->MaintainDefinedVariable($Ident, $Definitions[$Ident]);
            }
        }
    }

    /**
     * Wertet die Ressource der Instanz aus und schreibt alle bekannten Schlüssel in Statusvariablen.
     */
    protected function DecodeResource(array $Resource): void
    {
        $Definitions = static::VariableDefinitions();
        $Known = $this->Multi_Resource;
        $Detail = $this->DetailVariablesWanted();
        foreach ($Resource as $Key => $Value) {
            if ($Key == \MAP5000\Resource::Self) {
                continue;
            }
            $Known[$Key] = $Value;
            if (!$Detail && in_array($Key, \MAP5000\Variables::DetailIdents, true)) {
                continue; // geht im logischen Zustand auf
            }
            if (!isset($Definitions[$Key])) {
                if (!in_array($Key, static::IgnoredKeys(), true)) {
                    $this->SendDebug('Unhandled key', $Key . ' = ' . json_encode($Value), 0);
                }
                continue;
            }
            $this->UpdateVariable($Key, $Definitions[$Key], $Value);
        }
        $this->Multi_Resource = $Known;
        $this->UpdateLogicalState();
    }

    /**
     * Schreibt einen Rohwert in die Variable des Ident und legt sie bei Bedarf an.
     */
    protected function UpdateVariable(string $Ident, array $Definition, mixed $Value): void
    {
        $Value = $this->ConvertValue($Definition, $Value);
        if ($Value === null) {
            return;
        }
        if (!$this->MaintainDefinedVariable($Ident, $Definition)) {
            return;
        }
        switch ($Definition[\MAP5000\Definition::Type]) {
            case VARIABLETYPE_BOOLEAN:
                $this->SetValueBoolean($Ident, (bool) $Value);
                break;
            case VARIABLETYPE_INTEGER:
                $this->SetValueInteger($Ident, (int) $Value);
                break;
            case VARIABLETYPE_FLOAT:
                $this->SetValueFloat($Ident, (float) $Value);
                break;
            case VARIABLETYPE_STRING:
                $this->SetValueString($Ident, is_scalar($Value) ? (string) $Value : json_encode($Value));
                break;
        }
    }

    /**
     * Wandelt einen Rohwert der REST-API nach der Definition (Map, Convert).
     *
     * @return mixed Gewandelter Wert oder null, wenn der Wert nicht abbildbar ist.
     */
    protected function ConvertValue(array $Definition, mixed $Value): mixed
    {
        if (isset($Definition[\MAP5000\Definition::Map])) {
            $Key = (string) $Value;
            if (!array_key_exists($Key, $Definition[\MAP5000\Definition::Map])) {
                $this->SendDebug('Unknown value', $Key, 0);
                return null;
            }
            return $Definition[\MAP5000\Definition::Map][$Key];
        }
        switch ($Definition[\MAP5000\Definition::Convert] ?? '') {
            case \MAP5000\Definition::ConvertNotEmpty:
                return is_string($Value) ? ($Value != '') : (bool) $Value;
            case \MAP5000\Definition::ConvertDateTime:
                return \MAP5000\LogicalState::TimestampToUnix((string) $Value);
        }
        if (is_array($Value) && ($Definition[\MAP5000\Definition::Type] != VARIABLETYPE_STRING)) {
            return null;
        }
        return $Value;
    }

    /**
     * Legt eine Variable nach Definition an, wenn sie noch fehlt.
     *
     * @return bool true, wenn die Variable vorhanden ist.
     */
    protected function MaintainDefinedVariable(string $Ident, array $Definition): bool
    {
        // Einmal je Instanzlauf: MaintainVariable zieht bei vorhandener Variable die Standard-Darstellung nach,
        // Name und Position bleiben beim Nutzer (SDK), bei anderem Typ wird die Variable neu angelegt.
        $Maintained = $this->Multi_Maintained;
        if (isset($Maintained[$Ident])) {
            return true;
        }
        $Maintained[$Ident] = true;
        $this->Multi_Maintained = $Maintained;
        $Presentation = $this->TranslatePresentation($Definition[\MAP5000\Definition::Presentation]);
        $this->MaintainVariable(
            $Ident,
            $this->Translate($Definition[\MAP5000\Definition::Name]),
            $Definition[\MAP5000\Definition::Type],
            $Presentation,
            $Definition[\MAP5000\Definition::Position] ?? 0,
            true
        );
        if (!empty($Definition[\MAP5000\Definition::Action])) {
            $this->EnableAction($Ident);
        }
        return true;
    }

    /**
     * Übersetzt Beschriftungen einer Darstellung und kodiert OPTIONS als JSON, wie Symcon es erwartet.
     */
    protected function TranslatePresentation(array $Presentation): array
    {
        foreach (['PREFIX', 'SUFFIX'] as $Key) {
            if (isset($Presentation[$Key]) && ($Presentation[$Key] != '')) {
                $Presentation[$Key] = $this->Translate($Presentation[$Key]);
            }
        }
        if (isset($Presentation['OPTIONS'])) {
            $Options = $Presentation['OPTIONS'];
            foreach ($Options as &$Option) {
                $Option['Caption'] = $this->Translate($Option['Caption']);
            }
            $Presentation['OPTIONS'] = json_encode($Options);
        }
        if (isset($Presentation['INTERVALS'])) {
            $Intervals = $Presentation['INTERVALS'];
            foreach ($Intervals as &$Interval) {
                if (!empty($Interval['ConstantValue'])) {
                    $Interval['ConstantValue'] = $this->Translate($Interval['ConstantValue']);
                }
            }
            $Presentation['INTERVALS'] = json_encode($Intervals);
        }
        return $Presentation;
    }

    /**
     * Berechnet den logischen Zustand neu. Module ohne logischen Zustand lassen die Methode leer.
     */
    protected function UpdateLogicalState(): void
    {
    }

    /**
     * Verarbeitet ein Vorfall-Ereignis des IO.
     */
    protected function DecodeIncident(string $Event, array $Incident): void
    {
        $Url = (string) ($Incident[\MAP5000\Incident::Self] ?? '');
        if ($Url == '') {
            return;
        }
        if (!$this->lock(\MAP5000\Locks::Incidents)) {
            return;
        }
        $Incidents = $this->Multi_Incidents;
        if ($Event == \MAP5000\FlowToChildren::EventDeleted) {
            unset($Incidents[$Url]);
        } else {
            $Incidents[$Url] = $this->CompactIncident($Incident);
        }
        $this->Multi_Incidents = $Incidents;
        $this->unlock(\MAP5000\Locks::Incidents);
        $this->UpdateIncidentVariables();
        $this->UpdateLogicalState();
    }

    /**
     * Ersetzt alle Vorfälle (nach einer Zustandsabfrage über den IO).
     *
     * @param array $Incidents URL => Vorfall-Ressource.
     */
    protected function ReplaceIncidents(array $Incidents): void
    {
        $List = [];
        foreach ($Incidents as $Url => $Incident) {
            if (is_array($Incident)) {
                $List[(string) $Url] = $this->CompactIncident($Incident);
            }
        }
        $this->Multi_Incidents = $List;
        $this->UpdateIncidentVariables();
    }

    /**
     * Reduziert einen Vorfall auf die Felder, die die Instanz braucht.
     */
    protected function CompactIncident(array $Incident): array
    {
        return [
            \MAP5000\Incident::IncType       => (string) ($Incident[\MAP5000\Incident::IncType] ?? ''),
            \MAP5000\Incident::Time          => (string) ($Incident[\MAP5000\Incident::Time] ?? ''),
            \MAP5000\Incident::HandlingState => (string) ($Incident[\MAP5000\Incident::HandlingState]['state'] ?? ''),
            \MAP5000\Incident::TriggeredBy   => (string) ($Incident[\MAP5000\Incident::TriggeredBy] ?? ''),
            \MAP5000\Incident::ExtInc        => (bool) ($Incident[\MAP5000\Incident::ExtInc] ?? true)
        ];
    }

    /**
     * Liefert, ob offene Vorfälle vom Typ Alarm bzw. Störung vorliegen.
     *
     * @return bool[] [Alarm, Störung]
     */
    protected function IncidentFlags(): array
    {
        $Alarm = false;
        $Trouble = false;
        foreach ($this->Multi_Incidents as $Incident) {
            $Type = \MAP5000\Incident::SplitType($Incident[\MAP5000\Incident::IncType])[0];
            if ($Type == \MAP5000\Incident::TypeAlarm) {
                $Alarm = true;
            } elseif ($Type == \MAP5000\Incident::TypeTrouble) {
                $Trouble = true;
            }
        }
        return [$Alarm, $Trouble];
    }

    /**
     * Schreibt Alarm, Störung, Anzahl und letzten Vorfall.
     */
    protected function UpdateIncidentVariables(): void
    {
        $Definitions = static::VariableDefinitions();
        if (!isset($Definitions[\MAP5000\Variables::Alarm])) {
            return;
        }
        [$Alarm, $Trouble] = $this->IncidentFlags();
        $Incidents = $this->Multi_Incidents;
        if ($this->DetailVariablesWanted()) {
            $this->UpdateVariable(\MAP5000\Variables::Alarm, $Definitions[\MAP5000\Variables::Alarm], $Alarm);
            $this->UpdateVariable(\MAP5000\Variables::Trouble, $Definitions[\MAP5000\Variables::Trouble], $Trouble);
        }
        $this->UpdateVariable(\MAP5000\Variables::IncidentCount, $Definitions[\MAP5000\Variables::IncidentCount], count($Incidents));
        if (count($Incidents)) {
            // der jüngste Vorfall nach Zeitstempel
            uasort($Incidents, function (array $a, array $b): int
            {
                return strcmp($a[\MAP5000\Incident::Time], $b[\MAP5000\Incident::Time]);
            });
            $Last = array_pop($Incidents);
            $this->UpdateVariable(\MAP5000\Variables::LastIncident, $Definitions[\MAP5000\Variables::LastIncident], $this->FormatIncident($Last));
        }
    }

    /**
     * Lesbarer Text eines Vorfalls, z. B. "Alarm, Einbruch, Allgemein (01.12.2026 12:00:00)".
     */
    protected function FormatIncident(array $Incident): string
    {
        $Text = $this->IncidentText($Incident);
        $Time = \MAP5000\LogicalState::TimestampToUnix($Incident[\MAP5000\Incident::Time]);
        if ($Time > 0) {
            $Text .= ' (' . date('d.m.Y H:i:s', $Time) . ')';
        }
        return $Text;
    }

    /**
     * Übersetzt die drei Teile eines incType einzeln.
     */
    protected function TranslateIncidentType(string $IncType): string
    {
        $Parts = array_filter(\MAP5000\Incident::SplitType($IncType), fn ($Part) => $Part != '');
        return implode(', ', array_map(fn ($Part) => $this->Translate($Part), $Parts));
    }

    /**
     * Liest die eigene Ressource direkt von der Zentrale.
     *
     * @return array|false Ressource oder false bei Fehler (Meldung wurde ausgegeben).
     */
    protected function SendGet(): array|false
    {
        $Result = $this->SendRequest(\MAP5000\HTTP::GET, '/' . $this->GetSIID());
        $Body = $this->CheckResult($Result);
        if ($Body === false) {
            return false;
        }
        $Resource = json_decode((string) $Body, true);
        if (!is_array($Resource)) {
            echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            return false;
        }
        return $Resource;
    }

    /**
     * Sendet ein Kommando (@cmd) an die eigene Ressource.
     *
     * Die Zentrale bestätigt Kommandos mit 202; ob sie wirkten, zeigen erst die folgenden Ereignisse.
     *
     * @param array $Command Kommando mit @cmd und Parametern.
     * @return bool|array true bei Annahme, dekodierte Antwort bei Kommandos mit Rückgabe (z. B. ARMINGINFO), false bei Fehler.
     */
    protected function SendCommand(array $Command): bool|array
    {
        $Result = $this->SendRequest(\MAP5000\HTTP::POST, '/' . $this->GetSIID(), json_encode($Command, JSON_UNESCAPED_SLASHES));
        $Body = $this->CheckResult($Result);
        if ($Body === false) {
            return false;
        }
        if ($Body === '') {
            return true;
        }
        $Decoded = json_decode($Body, true);
        return is_array($Decoded) ? $Decoded : true;
    }

    /**
     * Prüft die Antwort des IO und gibt Fehler an den Aufrufer aus.
     *
     * @return string|false Antworttext ('' bei 202/204) oder false bei Fehler.
     */
    protected function CheckResult(array|false $Result): string|false
    {
        if ($Result === false) {
            return false;
        }
        $Code = (int) ($Result[\MAP5000\IOResult::HttpCode] ?? 0);
        $Body = (string) ($Result[\MAP5000\IOResult::Body] ?? '');
        switch (true) {
            case $Code == 0:
                echo ($Result[\MAP5000\IOResult::Error] ?? $this->Translate('Panel not reachable.')) . PHP_EOL;
                return false;
            case ($Code >= 200) && ($Code < 300):
                return $Body;
            case $Code == 401:
                echo $this->Translate('Unauthorized') . PHP_EOL;
                return false;
            case $Code == 403:
                echo $this->Translate('The panel rejected the command (403). Possible reasons: the device does not support this command, the cause of the incident is still present (e.g. cover open), the panel allows no control via REST-API (read-only mode) or the user lacks the permission.') . PHP_EOL;
                return false;
            case $Code == 404:
                echo $this->Translate('Resource not found on panel.') . PHP_EOL;
                return false;
            case $Code == 409:
                echo $this->Translate(trim($Body) != '' ? trim($Body) : 'Conflict') . PHP_EOL;
                return false;
            case $Code == 503:
                // Klartext der Zentrale (z. B. „Another arm query is in progress“) übersetzt weitergeben
                echo $this->Translate(trim($Body) != '' ? trim($Body) : 'Panel busy, try again later.') . PHP_EOL;
                return false;
            default:
                echo sprintf($this->Translate('HTTP error %d'), $Code) . PHP_EOL;
                return false;
        }
    }

    /**
     * Klartext eines Vorfalls (Typ, Kategorie, Unterkategorie), interne Vorfälle mit Zusatz „(intern)“.
     */
    protected function IncidentText(array $Incident): string
    {
        $Text = $this->TranslateIncidentType((string) ($Incident[\MAP5000\Incident::IncType] ?? ''));
        if (array_key_exists(\MAP5000\Incident::ExtInc, $Incident) && !$Incident[\MAP5000\Incident::ExtInc]) {
            $Text .= ' (' . $this->Translate(\MAP5000\Incident::LabelInternal) . ')';
        }
        return $Text;
    }

    /**
     * Sendet HANDLE oder SILENCE an einen einzelnen Vorfall (URL /inc/<Bereich>/<ID>).
     */
    protected function SendIncidentCommandTo(string $Url, string $Command): bool
    {
        $Result = $this->SendRequest(\MAP5000\HTTP::POST, $Url, json_encode([\MAP5000\Resource::Cmd => $Command]));
        return $this->CheckResult($Result) !== false;
    }

    /**
     * Sendet HANDLE oder SILENCE an alle Vorfälle im eigenen Puffer (beim Gerät: die von ihm ausgelösten).
     *
     * @return bool true, wenn die Zentrale alle Kommandos angenommen hat (ohne Vorfälle: true).
     */
    protected function SendIncidentCommandToOwn(string $Command): bool
    {
        $Ok = true;
        foreach (array_keys($this->Multi_Incidents) as $Url) {
            if (!$this->SendIncidentCommandTo((string) $Url, $Command)) {
                $Ok = false;
            }
        }
        return $Ok;
    }

    /**
     * Sendet eine Anfrage über den IO.
     *
     * @param string $Method HTTP-Methode oder LocalState.
     * @param string $URI Pfad auf der Zentrale.
     * @return array|false Antwort des IO (IOResult) oder false ohne aktiven IO.
     */
    protected function SendRequest(string $Method, string $URI, string $Payload = ''): array|false
    {
        // Zwischenspeicher des IO ist auch ohne Verbindung zur Zentrale lesbar
        $Local = in_array($Method, [\MAP5000\FlowToParent::LocalState, \MAP5000\FlowToParent::LocalConfig], true);
        if (!$Local && !$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return false;
        }
        $this->SendDebug('Send ' . $Method, $URI . ' ' . $Payload, 0);
        $JSON = json_encode([
            \MAP5000\FlowToParent::DataID  => \MAP5000\GUID::SendToIO,
            \MAP5000\FlowToParent::Method  => $Method,
            \MAP5000\FlowToParent::URI     => $URI,
            \MAP5000\FlowToParent::Payload => $Payload
        ], JSON_UNESCAPED_SLASHES);
        $ResultString = @$this->SendDataToParent($JSON);
        if (!is_string($ResultString) || ($ResultString == '')) {
            $this->SendDebug('Result', 'NULL', 0);
            return [\MAP5000\IOResult::HttpCode => 0, \MAP5000\IOResult::Body => '', \MAP5000\IOResult::Error => $this->Translate('No answer from IO.')];
        }
        $Result = @unserialize($ResultString);
        if (!is_array($Result)) {
            return [\MAP5000\IOResult::HttpCode => 0, \MAP5000\IOResult::Body => '', \MAP5000\IOResult::Error => $this->Translate('No answer from IO.')];
        }
        $this->SendDebug('Result', $Result, 0);
        return $Result;
    }
}
