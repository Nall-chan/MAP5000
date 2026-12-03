<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000Class.php';
eval('declare(strict_types=1);namespace MAP5000IO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000IO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace MAP5000IO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

/**
 * Verbindung zur REST-API (ehemals OII) einer Bosch MAP5000.
 *
 * Meldet sich per HTTPS mit Digest-Authentifizierung an, abonniert Ereignisse (Long Poll),
 * hält einen Zwischenspeicher aller Ressourcen und Vorfälle und verteilt sie an die Instanzen.
 * Anfragen der Instanzen laufen nacheinander mit mindestens einer Sekunde Abstand, wie es
 * die REST-API-Dokumentation verlangt; nur der Long Poll läuft parallel dazu.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 *
 * @property string $Host Basis-URL (https://host[:port]) oder leer, wenn nicht verbunden.
 * @property string $SubscriptionURL URL der aktiven Subscription oder leer.
 * @property int $LeaseTime Von der Zentrale gewährte Lease-Zeit in Sekunden.
 * @property bool $RequestIsLocked Warteschlange belegt.
 * @property float $LastRequestEnd Zeitpunkt (microtime) der letzten Antwort für den Mindestabstand.
 * @property bool $RequestAllPending Nach dem Verbinden alle Zustände lesen (im Long-Poll-Thread).
 * @property int $LastSequence Letzte Sequenznummer der Ereignisse, -1 = unbekannt.
 * @property array $Multi_Resources Zwischenspeicher der Ressourcen (SIID => Ressource).
 * @property array $Multi_Incidents Zwischenspeicher der offenen Vorfälle (URL => Vorfall).
 * @property array $Multi_Config Konfiguration der Zentrale (SIID => ['name', 'type']) aus /config.
 * @property bool $ConfigPending /config (neu) lesen, im Long-Poll-Thread.
 * @property string $LastCfgUpdate Zeitstempel lastCfgUpdt der Zentrale, um Konfigurationsänderungen zu erkennen.
 * @property array $Multi_MainResources Ressourcen-URLs aus /desc (Typ => URL), z. B. IN.oii.1 => /1.1.System.15.1.
 */
class MAP5000IO extends IPSModuleStrict
{
    use \MAP5000IO\BufferHelper;
    use \MAP5000IO\DebugHelper;
    use \MAP5000IO\Semaphore;

    public const IS_NotReachable = IS_EBASE + 1;
    public const IS_Unauthorized = IS_EBASE + 2;
    public const IS_ConnectionLost = IS_EBASE + 3;
    public const IS_PanelFailSafe = IS_EBASE + 4;
    public const IS_WrongSerial = IS_EBASE + 5;

    /** Mindestabstand zwischen Antwort und nächster Anfrage in Millisekunden (REST-API-Doku: 1 s). */
    private const RequestSpacing = 1000;
    /** Maximale Wartezeit einer Anfrage auf die Warteschlange in Millisekunden. */
    private const RequestQueueTimeout = 5000;
    /** Zeitüberschreitung normaler Anfragen in Millisekunden (Garantie der Zentrale: 10 s, Listen bis 120 s). */
    private const RequestTimeout = 15000;
    private const ListRequestTimeout = 125000;
    /** Long Poll: Blockierzeit der Zentrale und Zeitüberschreitung der Anfrage. */
    private const LongPollMaxTime = 29;
    private const LongPollTimeout = 35000;
    /** Wächter: nach dieser Zeit ohne Rückkehr des Long Poll wird neu abonniert. */
    private const WatchdogInterval = 50000;
    /**
     * Verzögerung des Verbindungsaufbaus nach ApplyChanges in Millisekunden. Ein Wiederverbinden nach Fehlern
     * übernimmt Symcon (Event Control ruft bei Fehlerstatus ApplyChanges nach der eingestellten Strategie auf).
     */
    private const ConnectDelay = 1000;
    /** Gewünschte Subscription (Zentrale darf kürzen). */
    private const LeaseTimeRequested = 600;
    private const BufferSizeRequested = 640;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyBoolean(\MAP5000\Property::IO_Open, false);
        $this->RegisterPropertyString(\MAP5000\Property::IO_Host, '');
        $this->RegisterPropertyString(\MAP5000\Property::IO_SerialNumber, '');
        $this->RegisterPropertyString(\MAP5000\Property::IO_Username, '');
        $this->RegisterPropertyString(\MAP5000\Property::IO_Password, '');
        $this->RegisterAttributeString(\MAP5000\Attribute::IO_SubscriptionURL, '');
        $this->RegisterAttributeString(\MAP5000\Attribute::IO_AuthFailedHash, '');
        $this->RegisterTimer(\MAP5000\Timer::IO_Reconnect, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::IO_Reconnect . '",true);');
        $this->RegisterTimer(\MAP5000\Timer::IO_LongPollTimeout, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::IO_Resubscribe . '",true);');
        $this->ResetBuffers();
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
        }
        $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
    }

    /**
     * Interne Funktion des SDK.
     *
     * Meldet die Subscription ab, solange die Zugangsdaten noch lesbar sind. Fehler sind hier unkritisch.
     */
    public function Destroy(): void
    {
        try {
            $URL = $this->ReadAttributeString(\MAP5000\Attribute::IO_SubscriptionURL);
            if (($URL != '') && ($this->ReadPropertyString(\MAP5000\Property::IO_Host) != '')) {
                $this->Host = $this->BuildBaseURL();
                $this->ExecuteRequest($URL, \MAP5000\HTTP::DELETE, '', self::RequestTimeout);
            }
        } catch (\Throwable $e) {
            // Instanz wird gelöscht, nichts mehr zu melden
        }
        //Never delete this line!
        parent::Destroy();
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        if ($this->SubscriptionURL != '') {
            $this->Unsubscribe();
        }
        $this->SetTimerInterval(\MAP5000\Timer::IO_Reconnect, 0);
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        $this->ResetBuffers();
        $this->SetSummary($this->ReadPropertyString(\MAP5000\Property::IO_Host));
        //Never delete this line!
        parent::ApplyChanges();
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        if (!$this->ReadPropertyBoolean(\MAP5000\Property::IO_Open)) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        if ($this->ReadPropertyString(\MAP5000\Property::IO_Host) == '') {
            $this->SetStatus(IS_INACTIVE);
            echo $this->Translate('Host is missing.') . PHP_EOL;
            return;
        }
        $this->Host = $this->BuildBaseURL();
        // Event Control ruft bei Fehlerstatus ApplyChanges auf. Nach 401/403 darf das keinen neuen Anmeldeversuch
        // auslösen (wiederholte Fehlanmeldungen sperren den Benutzer), solange die Zugangsdaten unverändert sind.
        if ($this->ReadAttributeString(\MAP5000\Attribute::IO_AuthFailedHash) == $this->CredentialsHash()) {
            $this->SendDebug('Connect', 'credentials unchanged since last 401/403, no retry', 0);
            $this->SetStatus(self::IS_Unauthorized);
            return;
        }
        $this->WriteAttributeString(\MAP5000\Attribute::IO_AuthFailedHash, '');
        // Bis zur Verbindung nicht als aktiv melden (sonst bleibt ein alter Status 102 stehen)
        $this->SetStatus(IS_INACTIVE);
        // Verbindungsaufbau dauert (bis zu 4 Anfragen), daher nicht in ApplyChanges blockieren. Ein Once-Timer
        // aus ApplyChanges heraus wurde beim Modul-Reload nicht ausgeführt, daher ein normaler Timer.
        $this->SetTimerInterval(\MAP5000\Timer::IO_Reconnect, self::ConnectDelay);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->UnregisterMessage(0, IPS_KERNELSTARTED);
                $this->ApplyChanges();
                break;
            case IPS_KERNELSHUTDOWN:
                if ($this->SubscriptionURL != '') {
                    $this->Unsubscribe();
                }
                break;
        }
    }

    /**
     * Interne Funktion des SDK.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case \MAP5000\Action::IO_Connect:
            case \MAP5000\Action::IO_Reconnect:
                $this->Connect();
                return;
            case \MAP5000\Action::IO_PollLong:
                $this->PollLong();
                return;
            case \MAP5000\Action::IO_Resubscribe:
                $this->Resubscribe();
                return;
        }
        echo $this->Translate('Invalid Ident') . PHP_EOL;
    }

    /**
     * Interne Funktion des SDK.
     *
     * Beantwortet Anfragen der Instanzen. LocalState liefert den Zwischenspeicher ohne Anfrage an die Zentrale.
     *
     * @return string Serialisiertes Array (siehe \MAP5000\IOResult).
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (!is_array($Data) || !isset($Data[\MAP5000\FlowToParent::Method], $Data[\MAP5000\FlowToParent::URI])) {
            $this->SendDebug('Invalid ForwardData', $JSONString, 0);
            return serialize($this->ErrorResult($this->Translate('Invalid request.')));
        }
        $Method = (string) $Data[\MAP5000\FlowToParent::Method];
        $URI = (string) $Data[\MAP5000\FlowToParent::URI];
        if ($Method == \MAP5000\FlowToParent::LocalState) {
            return serialize($this->GetCachedState($URI));
        }
        if ($Method == \MAP5000\FlowToParent::LocalConfig) {
            $Config = $this->Multi_Config;
            return serialize([
                \MAP5000\IOResult::HttpCode => count($Config) ? 200 : 0,
                \MAP5000\IOResult::Body     => '',
                \MAP5000\IOResult::Config   => $Config
            ]);
        }
        if ($this->GetStatus() != IS_ACTIVE) {
            return serialize($this->ErrorResult($this->Translate('IO is not connected to the panel.')));
        }
        $Timeout = (($Method == \MAP5000\HTTP::GET) && (strpos($URI, '/', 1) === false) && (strpos($URI, '.') === false)) ? self::ListRequestTimeout : self::RequestTimeout;
        return serialize($this->SendRequest($URI, $Method, (string) ($Data[\MAP5000\FlowToParent::Payload] ?? ''), $Timeout));
    }

    /**
     * Prüft die Verbindung zur Zentrale und liefert deren Beschreibung (Modell, Firmware, Seriennummer).
     *
     * @return string Beschreibung der Zentrale; bei Fehler wird die Meldung ausgegeben und ein leerer String geliefert.
     */
    public function TestConnection(): string
    {
        if ($this->ReadPropertyString(\MAP5000\Property::IO_Host) == '') {
            echo $this->Translate('Host is missing.') . PHP_EOL;
            return '';
        }
        $Host = $this->Host;
        if ($Host == '') {
            $this->Host = $this->BuildBaseURL();
        }
        $Result = $this->SendRequest(\MAP5000\Resource::Description);
        if ($Host == '') {
            $this->Host = '';
        }
        $Description = $this->DecodeResult($Result);
        if ($Description === false) {
            return '';
        }
        // Zugangsdaten sind gültig: eine frühere Sperre nach 401/403 aufheben
        $this->WriteAttributeString(\MAP5000\Attribute::IO_AuthFailedHash, '');
        return sprintf(
            "%s: %s\n%s: %s\n%s: %s\n%s: %s",
            $this->Translate('Model'),
            (string) ($Description['modelName'] ?? ''),
            $this->Translate('Name'),
            (string) ($Description['friendlyName'] ?? ''),
            $this->Translate('Firmware version'),
            (string) ($Description['firmwareVersion'] ?? ''),
            $this->Translate('Serial number'),
            (string) ($Description['udn'] ?? '')
        );
    }

    /**
     * Setzt alle Laufzeitpuffer zurück.
     */
    private function ResetBuffers(): void
    {
        $this->Host = '';
        $this->SubscriptionURL = '';
        $this->LeaseTime = self::LeaseTimeRequested;
        $this->RequestIsLocked = false;
        $this->LastRequestEnd = 0.0;
        $this->RequestAllPending = false;
        $this->LastSequence = -1;
        $this->Multi_Resources = [];
        $this->Multi_Incidents = [];
        $this->Multi_Config = [];
        $this->ConfigPending = false;
        $this->LastCfgUpdate = '';
        $this->Multi_MainResources = [];
    }

    /**
     * URL einer Ressource laut /desc (mainResources); die Zentrale schreibt sie teils anders als die Spezifikation
     * (z. B. /1.1.System.15.1 statt /1.1.system.15.1).
     *
     * @param string $Type Ressourcentyp, z. B. IN.oii.1 oder IN.internalProgramList.1.
     * @param string $Default URL laut Spezifikation, wenn /desc den Typ nicht nennt.
     */
    private function ResourceURL(string $Type, string $Default): string
    {
        return (string) ($this->Multi_MainResources[$Type] ?? $Default);
    }

    /**
     * Merkt sich die Ressourcen-URLs aus /desc.
     */
    private function StoreMainResources(array $Description): void
    {
        $Map = [];
        foreach ((array) ($Description['mainResources'] ?? []) as $Entry) {
            if (!is_array($Entry) || empty($Entry['ref'])) {
                continue;
            }
            foreach ((array) ($Entry[\MAP5000\Resource::Type] ?? []) as $Type) {
                if ((string) $Type != 'OII.list.1') {
                    $Map[(string) $Type] = trim((string) $Entry['ref']);
                }
            }
        }
        $this->Multi_MainResources = $Map;
    }

    /**
     * Kennung der Zugangsdaten (Host, Benutzer, Passwort) für die Sperre nach 401/403.
     */
    private function CredentialsHash(): string
    {
        return md5(implode('|', [
            $this->ReadPropertyString(\MAP5000\Property::IO_Host),
            $this->ReadPropertyString(\MAP5000\Property::IO_Username),
            $this->ReadPropertyString(\MAP5000\Property::IO_Password)
        ]));
    }

    /**
     * Basis-URL aus der Eigenschaft Host (Schema und Port sind optional).
     */
    private function BuildBaseURL(): string
    {
        $Host = trim($this->ReadPropertyString(\MAP5000\Property::IO_Host));
        if (!preg_match('/^https?:\/\//i', $Host)) {
            $Host = 'https://' . $Host;
        }
        return rtrim($Host, '/');
    }

    /**
     * Baut die Verbindung auf: Beschreibung und Zustand der Zentrale lesen, Subscription anlegen.
     *
     * Läuft im Timer-Thread (Connect bzw. Reconnect).
     */
    private function Connect(): void
    {
        $this->SetTimerInterval(\MAP5000\Timer::IO_Reconnect, 0);
        if (($this->Host == '') || !$this->ReadPropertyBoolean(\MAP5000\Property::IO_Open)) {
            return;
        }
        // Nur ein Verbindungsaufbau zugleich: ein zweiter würde die frische Subscription des ersten löschen
        if (!$this->lock(\MAP5000\Locks::IO_Connect)) {
            $this->SendDebug('Connect', 'already running', 0);
            return;
        }
        try {
            $this->ConnectLocked();
        } finally {
            $this->unlock(\MAP5000\Locks::IO_Connect);
        }
    }

    /**
     * Verbindungsaufbau unter der Semaphore IO_Connect.
     */
    private function ConnectLocked(): void
    {
        if ($this->SubscriptionURL != '') {
            // bereits verbunden (z. B. Reconnect-Timer und ApplyChanges gleichzeitig)
            $this->SendDebug('Connect', 'already subscribed', 0);
            return;
        }
        $Result = $this->SendRequest(\MAP5000\Resource::Description);
        $Code = $Result[\MAP5000\IOResult::HttpCode];
        if (($Code == 401) || ($Code == 403)) {
            // kein automatischer neuer Versuch: wiederholte Fehlanmeldungen sperren den Benutzer (User Passcode Tamper)
            $this->WriteAttributeString(\MAP5000\Attribute::IO_AuthFailedHash, $this->CredentialsHash());
            $this->SetStatus(self::IS_Unauthorized);
            $this->LogMessage($this->Translate('Panel rejected the credentials. No automatic retry to avoid a lockout.'), KL_ERROR);
            return;
        }
        $Description = $this->DecodeResult($Result, true);
        if ($Description === false) {
            $this->SetStatus(self::IS_NotReachable);
            return;
        }
        $this->StoreMainResources($Description);
        $Serial = trim($this->ReadPropertyString(\MAP5000\Property::IO_SerialNumber));
        if (($Serial != '') && (($Description['udn'] ?? '') != $Serial)) {
            $this->SetStatus(self::IS_WrongSerial);
            $this->LogMessage(sprintf($this->Translate('Serial number of the panel (%s) does not match the configuration.'), (string) ($Description['udn'] ?? '')), KL_ERROR);
            return;
        }
        $Panel = $this->DecodeResult($this->SendRequest(\MAP5000\Resource::Panel), true);
        if ($Panel === false) {
            $this->SetStatus(self::IS_NotReachable);
            return;
        }
        $this->CacheResource(\MAP5000\Resource::PanelSIID, $Panel);
        $this->SetSummary((string) ($Description['modelName'] ?? '') . ' ' . $this->ReadPropertyString(\MAP5000\Property::IO_Host));
        if (!empty($Panel[\MAP5000\Variables::Failsafe])) {
            $this->SetStatus(self::IS_PanelFailSafe);
            $this->LogMessage($this->Translate('Panel is in failsafe mode.'), KL_ERROR);
            return;
        }
        // Subscription eines früheren Laufs (Neustart, Absturz) freigeben
        $OldURL = $this->ReadAttributeString(\MAP5000\Attribute::IO_SubscriptionURL);
        if ($OldURL != '') {
            $this->SendRequest($OldURL, \MAP5000\HTTP::DELETE);
            $this->WriteAttributeString(\MAP5000\Attribute::IO_SubscriptionURL, '');
        }
        $this->LastSequence = -1;
        $this->RequestAllPending = true;
        $this->ConfigPending = true;
        if (!$this->Subscribe()) {
            $this->SetStatus(self::IS_NotReachable);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Legt eine Subscription auf alle Ressourcen an und startet den Long Poll.
     */
    private function Subscribe(): bool
    {
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        $Payload = json_encode([
            \MAP5000\Resource::Cmd => \MAP5000\Command::Subscribe,
            'bufferSize'           => self::BufferSizeRequested,
            'leaseTime'            => self::LeaseTimeRequested,
            'subscriptions'        => [
                [
                    'eventType' => [\MAP5000\FlowToChildren::EventChanged, \MAP5000\FlowToChildren::EventCreated, \MAP5000\FlowToChildren::EventDeleted],
                    'urls'      => $this->SubscriptionURLs()
                ]
            ]
        ], JSON_UNESCAPED_SLASHES);
        $Result = $this->DecodeResult($this->SendRequest(\MAP5000\Resource::Subscriptions, \MAP5000\HTTP::POST, $Payload), true);
        if (($Result === false) || empty($Result['subscriptionURL'])) {
            $this->SendDebug('Subscribe failed', $Result, 0);
            return false;
        }
        $this->SendDebug('Subscribe', $Result, 0);
        $this->SubscriptionURL = (string) $Result['subscriptionURL'];
        $this->LeaseTime = max(10, (int) ($Result['leaseTime'] ?? self::LeaseTimeRequested));
        $this->WriteAttributeString(\MAP5000\Attribute::IO_SubscriptionURL, $this->SubscriptionURL);
        $this->RegisterOnceTimer(\MAP5000\Timer::IO_LongPoll, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::IO_PollLong . '",true);');
        return true;
    }

    /**
     * URLs für die Subscription: Liste laut Resource Model Kap. 4, Ressourcen mit abweichender Schreibweise aus /desc.
     *
     * @return string[]
     */
    private function SubscriptionURLs(): array
    {
        $URLs = [];
        foreach (\MAP5000\Resource::SubscribeAll as $URL) {
            switch ($URL) {
                case \MAP5000\Resource::OII:
                    $URL = $this->ResourceURL(\MAP5000\Resource::TypeOII, $URL);
                    break;
                case '/internalPrograms':
                    $URL = $this->ResourceURL(\MAP5000\Resource::TypeInternalProgramList, $URL);
                    break;
            }
            $URLs[] = $URL;
        }
        return array_values(array_unique($URLs));
    }

    /**
     * Meldet die Subscription ab.
     */
    private function Unsubscribe(): void
    {
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        $URL = $this->SubscriptionURL;
        $this->SubscriptionURL = '';
        if ($URL == '') {
            return;
        }
        $Result = $this->SendRequest($URL, \MAP5000\HTTP::DELETE);
        $this->SendDebug('Unsubscribe', $Result, 0);
        if ($Result[\MAP5000\IOResult::HttpCode] != 0) {
            $this->WriteAttributeString(\MAP5000\Attribute::IO_SubscriptionURL, '');
        }
    }

    /**
     * Wächter: Der Long Poll ist nicht rechtzeitig zurückgekehrt.
     *
     * Läuft der Thread noch (Semaphore belegt), bleibt alles wie es ist; sonst wird neu abonniert.
     */
    private function Resubscribe(): void
    {
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        if (!$this->lock(\MAP5000\Locks::IO_PollLong)) {
            $this->SendDebug('Watchdog', 'long poll still running', 0);
            return;
        }
        $this->unlock(\MAP5000\Locks::IO_PollLong);
        $this->SendDebug('Watchdog', 'long poll lost, resubscribe', 0);
        $this->LogMessage($this->Translate('Event polling stopped unexpectedly, subscribing again.'), KL_WARNING);
        if ($this->SubscriptionURL != '') {
            $this->Unsubscribe();
        }
        $this->RequestAllPending = true;
        if (!$this->Subscribe()) {
            $this->ConnectionLost();
        }
    }

    /**
     * Ein Durchlauf des Long Poll. Startet sich danach über einen Once-Timer selbst neu.
     */
    private function PollLong(): void
    {
        if (!$this->lock(\MAP5000\Locks::IO_PollLong)) {
            $this->SendDebug('PollLong', 'duplicate thread, exit', 0);
            return;
        }
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        $URL = $this->SubscriptionURL;
        if ($URL == '') {
            $this->unlock(\MAP5000\Locks::IO_PollLong);
            return;
        }
        if ($this->ConfigPending) {
            $this->RequestConfig();
        }
        if ($this->RequestAllPending) {
            // Zustände vor dem ersten Poll lesen; ein eigener Timer würde hinter den Poll-Timern warten
            $this->RequestAllPending = false;
            $this->RequestAll();
        }
        $MaxTime = min(self::LongPollMaxTime, max(5, intdiv($this->LeaseTime, 2)));
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, self::WatchdogInterval);
        $Payload = json_encode([
            \MAP5000\Resource::Cmd => \MAP5000\Command::FetchEvents,
            'minEvents'            => 1,
            'maxEvents'            => 100,
            'maxTime'              => $MaxTime
        ]);
        // Long Poll läuft laut REST-API-Doku parallel zu anderen Anfragen und daher an der Warteschlange vorbei
        $Result = $this->SendRequest($URL, \MAP5000\HTTP::POST, $Payload, self::LongPollTimeout, false);
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        if ($this->SubscriptionURL == '') {
            // ApplyChanges oder Shutdown haben inzwischen abgemeldet
            $this->unlock(\MAP5000\Locks::IO_PollLong);
            return;
        }
        $Code = $Result[\MAP5000\IOResult::HttpCode];
        $Data = ($Code == 200) ? json_decode($Result[\MAP5000\IOResult::Body], true) : null;
        if (!is_array($Data) || !isset($Data['evts']) || !is_array($Data['evts'])) {
            $this->unlock(\MAP5000\Locks::IO_PollLong);
            $this->SendDebug('PollLong failed', $Result, 0);
            if ($Code == 0) {
                $this->ConnectionLost();
                return;
            }
            // Subscription abgelaufen oder von der Zentrale verworfen: neu abonnieren und Zustände nachlesen
            $this->SubscriptionURL = '';
            $this->RequestAllPending = true;
            if (!$this->Subscribe()) {
                $this->ConnectionLost();
            }
            return;
        }
        try {
            $this->ProcessEvents($Data['evts']);
        } catch (\Throwable $th) {
            $this->LogMessage($th->getMessage(), KL_ERROR);
        }
        $this->unlock(\MAP5000\Locks::IO_PollLong);
        if ((IPS_GetKernelRunlevel() == KR_READY) && ($this->SubscriptionURL != '')) {
            $this->RegisterOnceTimer(\MAP5000\Timer::IO_LongPoll, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \MAP5000\Action::IO_PollLong . '",true);');
        }
    }

    /**
     * Verbindung verloren: Status setzen und Wiederverbinden planen.
     */
    private function ConnectionLost(): void
    {
        $this->SetTimerInterval(\MAP5000\Timer::IO_LongPollTimeout, 0);
        $this->SubscriptionURL = '';
        if ($this->GetStatus() == IS_ACTIVE) {
            $this->LogMessage($this->Translate('Connection to panel lost.'), KL_ERROR);
        }
        // Wiederverbinden übernimmt Event Control (ApplyChanges nach Strategie)
        $this->SetStatus(self::IS_ConnectionLost);
    }

    /**
     * Wertet die Ereignisse eines Long Poll aus und prüft die Sequenznummern auf Lücken.
     */
    private function ProcessEvents(array $Events): void
    {
        $this->SendDebug('Events', count($Events), 0);
        foreach ($Events as $Event) {
            if (!is_array($Event) || !isset($Event['evt']) || !is_array($Event['evt'])) {
                continue;
            }
            $this->CheckSequence((string) ($Event['id'] ?? ''));
            $Type = (string) ($Event['type'] ?? \MAP5000\FlowToChildren::EventChanged);
            $this->Distribute($Type, $Event['evt']);
        }
    }

    /**
     * Erkennt verlorene Ereignisse (Ringpuffer der Zentrale übergelaufen) und liest dann alle Zustände neu.
     *
     * @param string $Id Ereignis-ID im Format <PanelEventID>.<Sequenz 0-65535>.
     */
    private function CheckSequence(string $Id): void
    {
        $Pos = strrpos($Id, '.');
        if ($Pos === false) {
            return;
        }
        $Sequence = (int) substr($Id, $Pos + 1);
        $Last = $this->LastSequence;
        $this->LastSequence = $Sequence;
        if ($Last < 0) {
            return;
        }
        $Expected = ($Last + 1) % 65536;
        if ($Sequence != $Expected) {
            $this->LogMessage(sprintf($this->Translate('Events lost (expected %d, got %d), reading all states.'), $Expected, $Sequence), KL_WARNING);
            $this->RequestAllPending = true;
        }
    }

    /**
     * Legt eine Ressource im Zwischenspeicher ab und sendet sie an die zuständige Instanz.
     *
     * Vorfälle gehen an alle betroffenen Bereiche und das auslösende Gerät.
     *
     * @param string $Type CHANGED, CREATED, DELETED oder STATE.
     */
    private function Distribute(string $Type, array $Resource): void
    {
        $Self = (string) ($Resource[\MAP5000\Resource::Self] ?? '');
        if ($Self == '') {
            return;
        }
        if (\MAP5000\Incident::IsIncident($Resource)) {
            $this->CacheIncident($Self, $Resource, $Type != \MAP5000\FlowToChildren::EventDeleted);
            foreach (\MAP5000\Incident::Targets($Resource) as $SIID) {
                $this->SendToChildren($SIID, $Type, \MAP5000\FlowToChildren::Incident, $Resource);
            }
            return;
        }
        if (strpos($Self, '/walktest/') === 0) {
            // Gehtest-Ressourcen haben keine Instanz; der Bereich meldet den Gehtest selbst
            return;
        }
        $SIID = \MAP5000\Incident::UrlToSIID($Self);
        if (($SIID == \MAP5000\Resource::PanelSIID) && isset($Resource[\MAP5000\Variables::LastCfgUpdate])) {
            // Konfiguration in RPS geändert: Namen und Typen neu lesen
            $CfgUpdate = (string) $Resource[\MAP5000\Variables::LastCfgUpdate];
            if (($this->LastCfgUpdate != '') && ($CfgUpdate != $this->LastCfgUpdate)) {
                $this->ConfigPending = true;
            }
            $this->LastCfgUpdate = $CfgUpdate;
        }
        if ($Type == \MAP5000\FlowToChildren::EventDeleted) {
            $this->CacheResource($SIID, null);
        } else {
            $this->CacheResource($SIID, $Resource);
        }
        $this->SendToChildren($SIID, $Type, \MAP5000\FlowToChildren::Resource, $Resource);
    }

    /**
     * Liest nach dem Verbinden alle Zustände (Zentrale, Bereiche, Geräte, Internprogramme, Vorfälle)
     * und verteilt sie als STATE an die Instanzen. Läuft im Long-Poll-Thread, nacheinander über die Warteschlange.
     */
    private function RequestAll(): void
    {
        $this->SendDebug('RequestAll', 'start', 0);
        $Panel = $this->DecodeResult($this->SendRequest(\MAP5000\Resource::Panel), true);
        if (is_array($Panel)) {
            $Panel[\MAP5000\Resource::Self] = '/' . \MAP5000\Resource::PanelSIID;
            $this->Distribute(\MAP5000\FlowToChildren::EventState, $Panel);
        }
        $Lists = [
            \MAP5000\Resource::Areas,
            \MAP5000\Resource::Devices,
            $this->ResourceURL(\MAP5000\Resource::TypeInternalProgramList, \MAP5000\Resource::InternalPrograms),
            \MAP5000\Resource::SupervisedConnections
        ];
        foreach ($Lists as $List) {
            $Result = $this->DecodeResult($this->SendRequest($List, \MAP5000\HTTP::GET, '', self::ListRequestTimeout), true);
            if (!is_array($Result) || !isset($Result['list']) || !is_array($Result['list'])) {
                continue;
            }
            foreach ($Result['list'] as $Resource) {
                if (is_array($Resource)) {
                    $this->Distribute(\MAP5000\FlowToChildren::EventState, $Resource);
                }
            }
        }
        $OII = $this->DecodeResult($this->SendRequest($this->ResourceURL(\MAP5000\Resource::TypeOII, \MAP5000\Resource::OII)), true);
        if (is_array($OII)) {
            $this->Distribute(\MAP5000\FlowToChildren::EventState, $OII);
        }
        $Result = $this->DecodeResult($this->SendRequest(\MAP5000\Resource::Incidents, \MAP5000\HTTP::GET, '', self::ListRequestTimeout), true);
        if (is_array($Result) && isset($Result['list']) && is_array($Result['list'])) {
            // Vorfälle, die inzwischen weg sind, bei den Instanzen löschen
            $Old = $this->Multi_Incidents;
            $New = [];
            foreach ($Result['list'] as $Incident) {
                if (is_array($Incident) && isset($Incident[\MAP5000\Resource::Self])) {
                    $New[(string) $Incident[\MAP5000\Resource::Self]] = $Incident;
                }
            }
            foreach (array_diff_key($Old, $New) as $Incident) {
                $this->Distribute(\MAP5000\FlowToChildren::EventDeleted, $Incident);
            }
            foreach ($New as $Incident) {
                $this->Distribute(\MAP5000\FlowToChildren::EventState, $Incident);
            }
        }
        $this->SendDebug('RequestAll', 'done', 0);
    }

    /**
     * Liest /config und legt Namen und Typen aller Bereiche, Internprogramme und Geräte im Zwischenspeicher ab.
     */
    private function RequestConfig(): void
    {
        $Config = $this->DecodeResult($this->SendRequest(\MAP5000\Resource::Config, \MAP5000\HTTP::GET, '', self::ListRequestTimeout), true);
        if (!is_array($Config)) {
            return;
        }
        $this->StoreConfig($Config);
    }

    /**
     * Übernimmt eine /config-Antwort in den Zwischenspeicher.
     */
    private function StoreConfig(array $Config): void
    {
        $Names = \MAP5000\ArmingInfoText::NamesFromConfig($Config);
        $this->SendDebug('Config', count($Names) . ' entries', 0);
        if (!$this->lock(\MAP5000\Locks::IO_Cache)) {
            return;
        }
        $this->Multi_Config = $Names;
        $this->ConfigPending = false;
        $this->unlock(\MAP5000\Locks::IO_Cache);
    }

    /**
     * Sendet Daten an die Instanz mit der SIID.
     */
    private function SendToChildren(string $SIID, string $Event, string $Key, array $Data): void
    {
        $this->SendDataToChildren(json_encode([
            \MAP5000\FlowToChildren::DataID => \MAP5000\GUID::SendToChildren,
            \MAP5000\FlowToChildren::SIID   => $SIID,
            \MAP5000\FlowToChildren::Event  => $Event,
            $Key                            => $Data
        ], JSON_UNESCAPED_SLASHES));
    }

    /**
     * Zwischenspeicher: Ressource ablegen (null = entfernen).
     */
    private function CacheResource(string $SIID, ?array $Resource): void
    {
        if (!$this->lock(\MAP5000\Locks::IO_Cache)) {
            return;
        }
        $Resources = $this->Multi_Resources;
        if ($Resource === null) {
            unset($Resources[$SIID]);
        } else {
            $Resources[$SIID] = $Resource;
        }
        $this->Multi_Resources = $Resources;
        $this->unlock(\MAP5000\Locks::IO_Cache);
    }

    /**
     * Zwischenspeicher: Vorfall ablegen oder entfernen.
     */
    private function CacheIncident(string $URL, array $Incident, bool $Keep): void
    {
        if (!$this->lock(\MAP5000\Locks::IO_Cache)) {
            return;
        }
        $Incidents = $this->Multi_Incidents;
        if ($Keep) {
            $Incidents[$URL] = $Incident;
        } else {
            unset($Incidents[$URL]);
        }
        $this->Multi_Incidents = $Incidents;
        $this->unlock(\MAP5000\Locks::IO_Cache);
    }

    /**
     * Antwort auf LocalState: Ressource der SIID und alle Vorfälle, die sie betreffen.
     */
    private function GetCachedState(string $URI): array
    {
        $SIID = \MAP5000\Incident::UrlToSIID($URI);
        $Resource = $this->Multi_Resources[$SIID] ?? null;
        $Incidents = [];
        foreach ($this->Multi_Incidents as $URL => $Incident) {
            if (in_array($SIID, \MAP5000\Incident::Targets($Incident), true)) {
                $Incidents[$URL] = $Incident;
            }
        }
        return [
            \MAP5000\IOResult::HttpCode  => ($Resource === null) ? 0 : 200,
            \MAP5000\IOResult::Body      => '',
            \MAP5000\IOResult::Resource  => $Resource,
            \MAP5000\IOResult::Incidents => $Incidents
        ];
    }

    private function ErrorResult(string $Message): array
    {
        return [
            \MAP5000\IOResult::HttpCode => 0,
            \MAP5000\IOResult::Body     => '',
            \MAP5000\IOResult::Error    => $Message
        ];
    }

    /**
     * Dekodiert den JSON-Body einer erfolgreichen Antwort.
     *
     * @param bool $Quiet true: Fehler nur ins Debug (interne Abfragen), sonst Meldung an den Aufrufer.
     * @return array|false Dekodierte Antwort oder false.
     */
    private function DecodeResult(array $Result, bool $Quiet = false): array|false
    {
        $Code = $Result[\MAP5000\IOResult::HttpCode];
        if (($Code < 200) || ($Code >= 300)) {
            $Message = $Result[\MAP5000\IOResult::Error] ?? sprintf($this->Translate('HTTP error %d'), $Code);
            if ($Code == 401) {
                $Message = $this->Translate('Unauthorized');
            }
            if ($Quiet) {
                $this->SendDebug('Request failed', $Message, 0);
            } else {
                echo $Message . PHP_EOL;
            }
            return false;
        }
        $Data = json_decode($Result[\MAP5000\IOResult::Body], true);
        if (!is_array($Data)) {
            if (!$Quiet) {
                echo $this->Translate('Invalid response from panel.') . PHP_EOL;
            }
            return false;
        }
        return $Data;
    }

    /**
     * Sendet eine Anfrage an die Zentrale.
     *
     * Alle Anfragen außer dem Long Poll laufen nacheinander (Warteschlange) mit mindestens
     * RequestSpacing Abstand zur vorherigen Antwort. Die Sperre wird im finally immer freigegeben.
     *
     * @param string $RequestURL Pfad, z. B. /areas.
     * @param string $Method HTTP-Methode.
     * @param string $Payload JSON-Body oder leer.
     * @param int $Timeout Zeitüberschreitung in Millisekunden.
     * @param bool $Queued false: ohne Warteschlange (nur Long Poll).
     * @return array IOResult: HttpCode (0 bei Transportfehler), Body, ggf. Error.
     */
    private function SendRequest(string $RequestURL, string $Method = \MAP5000\HTTP::GET, string $Payload = '', int $Timeout = self::RequestTimeout, bool $Queued = true): array
    {
        if ($this->Host == '') {
            return $this->ErrorResult($this->Translate('IO is not connected to the panel.'));
        }
        if ($Queued && !$this->EnterRequestQueue()) {
            $this->SendDebug('Request queue', 'timeout ' . $RequestURL, 0);
            return $this->ErrorResult($this->Translate('Panel busy, request aborted.'));
        }
        try {
            return $this->ExecuteRequest($RequestURL, $Method, $Payload, $Timeout);
        } catch (\Throwable $e) {
            $this->SendDebug('Request exception', $e->getMessage(), 0);
            return $this->ErrorResult(sprintf($this->Translate('Request failed: %s'), $e->getMessage()));
        } finally {
            if ($Queued) {
                $this->LastRequestEnd = microtime(true);
                $this->LeaveRequestQueue();
            }
        }
    }

    /**
     * Belegt die Warteschlange und wartet den Mindestabstand zur letzten Antwort ab.
     */
    private function EnterRequestQueue(): bool
    {
        $Start = microtime(true);
        while (true) {
            if ($this->lock(\MAP5000\Locks::IO_SendRequest)) {
                $Free = !$this->RequestIsLocked;
                if ($Free) {
                    $this->RequestIsLocked = true;
                }
                $this->unlock(\MAP5000\Locks::IO_SendRequest);
                if ($Free) {
                    $Wait = (int) ((($this->LastRequestEnd + self::RequestSpacing / 1000) - microtime(true)) * 1000000);
                    if ($Wait > 0) {
                        usleep(min($Wait, self::RequestSpacing * 1000));
                    }
                    return true;
                }
            }
            if (((microtime(true) - $Start) * 1000) >= self::RequestQueueTimeout) {
                return false;
            }
            usleep(20000);
        }
    }

    /**
     * Gibt die Warteschlange frei.
     */
    private function LeaveRequestQueue(): void
    {
        $Locked = $this->lock(\MAP5000\Locks::IO_SendRequest);
        $this->RequestIsLocked = false;
        if ($Locked) {
            $this->unlock(\MAP5000\Locks::IO_SendRequest);
        }
    }

    /**
     * Führt eine Anfrage mit cURL aus (HTTPS, Digest-Authentifizierung, selbstsigniertes Zertifikat der Zentrale).
     */
    private function ExecuteRequest(string $RequestURL, string $Method, string $Payload, int $Timeout): array
    {
        $URL = $this->Host . $RequestURL;
        $this->SendDebug('Request ' . $Method . ':' . $_IPS['THREAD'], $URL, 0);
        if ($Payload != '') {
            $this->SendDebug('Request Payload:' . $_IPS['THREAD'], $Payload, 0);
        }
        $ch = curl_init($URL);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $Method);
        if ($Payload != '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $Payload);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json, text/plain',
            'User-Agent: Symcon MAP5000 Library by Nall-chan'
        ]);
        // Jede Zentrale hat ein eigenes selbstsigniertes Zertifikat, Prüfung gegen eine CA ist nicht möglich
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_DIGEST);
        curl_setopt($ch, CURLOPT_USERNAME, $this->ReadPropertyString(\MAP5000\Property::IO_Username));
        curl_setopt($ch, CURLOPT_PASSWORD, $this->ReadPropertyString(\MAP5000\Property::IO_Password));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 5000);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $Timeout);
        curl_setopt($ch, CURLOPT_TCP_KEEPALIVE, 1);
        $Response = curl_exec($ch);
        $HttpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ErrNo = curl_errno($ch);
        $Error = curl_error($ch);
        if (($Response === false) || ($HttpCode == 0)) {
            $this->SendDebug('Request Error:' . $_IPS['THREAD'], $ErrNo . ' ' . $Error, 0);
            return $this->ErrorResult(sprintf($this->Translate('Panel not reachable: %s'), $Error != '' ? $Error : (string) $ErrNo));
        }
        $Body = (string) $Response;
        $this->SendDebug('Response ' . $HttpCode . ':' . $_IPS['THREAD'], $Body, 0);
        return [
            \MAP5000\IOResult::HttpCode => $HttpCode,
            \MAP5000\IOResult::Body     => $Body
        ];
    }
}
