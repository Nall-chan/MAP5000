<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/MAP5000Class.php';
eval('declare(strict_types=1);namespace MAP5000Configurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

/**
 * Konfigurator: liest die Konfiguration der Zentrale (/config) und legt Instanzen für
 * Zentrale, Bereiche, Internprogramme und Geräte an.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class MAP5000Configurator extends IPSModuleStrict
{
    use \MAP5000Configurator\DebugHelper;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->SetReceiveDataFilter('.*"nothingtoreceive":.*');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        // Beim Modul-Reload sind IO und Konfigurator ggf. noch nicht vollständig erstellt
        $Instance = @IPS_GetInstance($this->InstanceID);
        $ParentID = is_array($Instance) ? (int) $Instance['ConnectionID'] : 0;
        $Host = ($ParentID > 0) ? @IPS_GetProperty($ParentID, \MAP5000\Property::IO_Host) : '';
        $this->SetSummary(is_string($Host) ? $Host : '');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if ($this->GetStatus() == IS_CREATING) {
            return json_encode($Form);
        }
        if (!$this->HasActiveParent()) {
            $Form['actions'][0]['visible'] = true;
            $Form['actions'][0]['caption'] = $this->Translate('The IO instance is not connected to the panel.');
            return json_encode($Form);
        }
        $Config = $this->GetConfig();
        if ($Config === false) {
            $Form['actions'][0]['visible'] = true;
            $Form['actions'][0]['caption'] = $this->Translate('Could not read the configuration from the panel.');
            return json_encode($Form);
        }
        $Form['actions'][1]['values'] = $this->BuildValues($Config);
        return json_encode($Form);
    }

    /**
     * Liest /config über den IO.
     *
     * @return array|false Konfiguration oder false bei Fehler.
     */
    private function GetConfig(): array|false
    {
        $JSON = json_encode([
            \MAP5000\FlowToParent::DataID  => \MAP5000\GUID::SendToIO,
            \MAP5000\FlowToParent::Method  => \MAP5000\HTTP::GET,
            \MAP5000\FlowToParent::URI     => \MAP5000\Resource::Config,
            \MAP5000\FlowToParent::Payload => ''
        ]);
        $ResultString = @$this->SendDataToParent($JSON);
        $Result = is_string($ResultString) ? @unserialize($ResultString) : false;
        if (!is_array($Result)) {
            return false;
        }
        if (($Result[\MAP5000\IOResult::HttpCode] ?? 0) != 200) {
            $this->SendDebug('Config failed', $Result, 0);
            return false;
        }
        $Config = json_decode((string) $Result[\MAP5000\IOResult::Body], true);
        return is_array($Config) ? $Config : false;
    }

    /**
     * Baut die Baumliste des Konfigurators: Zentrale, Bereiche mit ihren Geräten, Internprogramme,
     * Geräte ohne Bereich sowie vorhandene Instanzen, die die Zentrale nicht mehr kennt.
     */
    private function BuildValues(array $Config): array
    {
        $Instances = $this->GetChildInstances();
        $Values = [];
        $Id = 0;

        // Zentrale
        $Panel = $this->FindInstance($Instances, \MAP5000\Resource::PanelSIID);
        $Values[] = $this->BuildRow(++$Id, 0, \MAP5000\Resource::PanelSIID, $this->Translate('Panel'), $this->Translate('Panel'), \MAP5000\GUID::Panel, $Panel, false);
        $Assigned = [];

        // Bereiche mit ihren Geräten
        $Devices = [];
        foreach ((array) ($Config['deviceConfiguration'] ?? []) as $Device) {
            if (isset($Device['siid'])) {
                $Devices[(string) $Device['siid']] = $Device;
            }
        }
        foreach ((array) ($Config['areaConfiguration'] ?? []) as $Area) {
            if (!isset($Area['siid'])) {
                continue;
            }
            $SIID = (string) $Area['siid'];
            $Instance = $this->FindInstance($Instances, $SIID);
            $IsCPA = stripos($SIID, 'ControlPanelArea') !== false;
            $AreaId = ++$Id;
            $Values[] = $this->BuildRow($AreaId, 0, $SIID, (string) ($Area['name'] ?? $SIID), $this->Translate($IsCPA ? 'Control panel area' : 'Area'), \MAP5000\GUID::Area, $Instance, true);
            foreach ((array) ($Area['deviceList'] ?? []) as $DeviceSIID) {
                $DeviceSIID = (string) $DeviceSIID;
                if (!isset($Devices[$DeviceSIID])) {
                    continue;
                }
                $Assigned[$DeviceSIID] = true;
                $Values[] = $this->BuildDeviceRow(++$Id, $AreaId, $Devices[$DeviceSIID], $this->FindInstance($Instances, $DeviceSIID));
            }
        }

        // Internprogramme
        foreach ((array) ($Config['internalProgramsConfiguration'] ?? []) as $Program) {
            if (!isset($Program['siid'])) {
                continue;
            }
            $SIID = (string) $Program['siid'];
            $Values[] = $this->BuildRow(++$Id, 0, $SIID, (string) ($Program['name'] ?? $SIID), $this->Translate('Internal program'), \MAP5000\GUID::InternalProgram, $this->FindInstance($Instances, $SIID), true);
        }

        // Geräte ohne Bereich (Systemkomponenten)
        foreach ($Devices as $SIID => $Device) {
            if (isset($Assigned[$SIID])) {
                continue;
            }
            $Values[] = $this->BuildDeviceRow(++$Id, 0, $Device, $this->FindInstance($Instances, $SIID));
        }

        // Instanzen, die die Zentrale nicht (mehr) kennt
        foreach ($Instances as $InstanceID => $Instance) {
            if (!empty($Instance['used'])) {
                continue;
            }
            $Values[] = [
                'id'         => ++$Id,
                'SIID'       => $Instance['SIID'],
                'name'       => IPS_GetName($InstanceID),
                'type'       => $this->Translate('Unknown'),
                'instanceID' => $InstanceID
            ];
        }
        return $Values;
    }

    /**
     * Zeile eines Geräts aus deviceConfiguration.
     */
    private function BuildDeviceRow(int $Id, int $ParentId, array $Device, ?array $Instance): array
    {
        $SIID = (string) $Device['siid'];
        return $this->BuildRow($Id, $ParentId, $SIID, (string) ($Device['name'] ?? $SIID), $this->TranslateType((string) ($Device['type'] ?? '')), \MAP5000\GUID::Device, $Instance, true);
    }

    /**
     * Zeile des Konfigurators mit create-Anweisung, wenn noch keine Instanz existiert.
     *
     * @param array|null $Instance Vorhandene Instanz ['InstanceID', 'ModuleID'] oder null.
     */
    private function BuildRow(int $Id, int $ParentId, string $SIID, string $Name, string $Type, string $ModuleID, ?array $Instance, bool $WithSIID): array
    {
        $Row = [
            'id'         => $Id,
            'SIID'       => $SIID,
            'name'       => $Name,
            'type'       => $Type,
            'instanceID' => 0
        ];
        if ($ParentId > 0) {
            $Row['parent'] = $ParentId;
        }
        // create auch bei vorhandenen Instanzen: weiß = passt, grün = anzulegen; rot nur für Instanzen ohne create (verwaist)
        $Row['create'] = [
            'moduleID'      => $ModuleID,
            'name'          => $Name,
            'configuration' => $WithSIID ? [\MAP5000\Property::SIID => $SIID] : new stdClass()
        ];
        if ($Instance !== null) {
            $Row['instanceID'] = $Instance['InstanceID'];
            $Row['name'] = IPS_GetName($Instance['InstanceID']);
        }
        return $Row;
    }

    /**
     * Beschriftung eines Gerätetyps (TYP.SUBTYP) aus /config.
     */
    private function TranslateType(string $Type): string
    {
        [$Main, $Sub] = \MAP5000\DeviceTypes::Split($Type);
        $Text = isset(\MAP5000\DeviceTypes::Types[$Main]) ? $this->Translate(\MAP5000\DeviceTypes::Types[$Main]) : $Main;
        if ($Sub != '') {
            $Text .= ' (' . (isset(\MAP5000\DeviceTypes::SubTypes[$Sub]) ? $this->Translate(\MAP5000\DeviceTypes::SubTypes[$Sub]) : $Sub) . ')';
        }
        return $Text;
    }

    /**
     * Alle Instanzen der Kind-Module am selben IO: InstanceID => ['SIID', 'ModuleID', 'InstanceID', 'used'].
     */
    private function GetChildInstances(): array
    {
        $ParentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $List = [];
        foreach (\MAP5000\GUID::ChildModules as $ModuleID) {
            foreach (IPS_GetInstanceListByModuleID($ModuleID) as $InstanceID) {
                if (IPS_GetInstance($InstanceID)['ConnectionID'] != $ParentID) {
                    continue;
                }
                $SIID = ($ModuleID == \MAP5000\GUID::Panel) ? \MAP5000\Resource::PanelSIID : \MAP5000\Incident::UrlToSIID((string) IPS_GetProperty($InstanceID, \MAP5000\Property::SIID));
                $List[$InstanceID] = [
                    'InstanceID' => $InstanceID,
                    'ModuleID'   => $ModuleID,
                    'SIID'       => $SIID,
                    'used'       => false
                ];
            }
        }
        return $List;
    }

    /**
     * Sucht die Instanz zu einer SIID und markiert sie als zugeordnet.
     */
    private function FindInstance(array &$Instances, string $SIID): ?array
    {
        foreach ($Instances as $InstanceID => $Instance) {
            if (!$Instance['used'] && ($Instance['SIID'] == $SIID)) {
                $Instances[$InstanceID]['used'] = true;
                return $Instance;
            }
        }
        return null;
    }
}
