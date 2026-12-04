<?php

declare(strict_types=1);

class MediolaConfigurator extends IPSModule
{
    private const GATEWAY = '{F1ED2164-E224-4BBC-8CBB-24AF1C6B0666}';
    private const SHUTTER = '{5E66464A-B147-40B7-8E38-004740B4AD42}';

    public function Create()
    {
        parent::Create();
        $this->ConnectParent(self::GATEWAY);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
    }

    public function ReceiveData($JSONString)
    {
        return '';
    }

    public function GetConfigurationForm()
    {
        $existing = [];
        foreach (IPS_GetInstanceListByModuleID(self::SHUTTER) as $id) {
            $existing[strtoupper(trim((string) IPS_GetProperty($id, 'Address')))] = $id;
        }

        $values = [];
        $gateway = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $devices = $gateway > 0 ? MEDIOLA_GetDevices($gateway) : [];
        foreach ($devices as $device) {
            if (($device['type'] ?? '') !== 'BK' || !isset($device['adr'])) {
                continue;
            }
            $address = strtoupper($device['adr']);
            $id = $existing[$address] ?? 0;
            unset($existing[$address]);
            $values[] = [
                'Address'    => $address,
                'name'       => $id > 0 ? IPS_GetName($id) : $this->Translate('Shutter') . ' ' . $address,
                'instanceID' => $id,
                'create'     => [
                    'moduleID'      => self::SHUTTER,
                    'configuration' => ['Address' => $address],
                ],
            ];
        }
        // Instances whose address the gateway no longer knows
        foreach ($existing as $address => $id) {
            $values[] = [
                'Address'    => $address,
                'name'       => IPS_GetName($id),
                'instanceID' => $id,
            ];
        }

        return json_encode([
            'elements' => [],
            'actions'  => [
                [
                    'type'     => 'Configurator',
                    'name'     => 'Shutters',
                    'caption'  => $this->Translate('Becker shutters'),
                    'rowCount' => 10,
                    'add'      => false,
                    'delete'   => true,
                    'columns'  => [
                        ['caption' => $this->Translate('Address'), 'name' => 'Address', 'width' => '120px'],
                        ['caption' => $this->Translate('Name'), 'name' => 'name', 'width' => 'auto'],
                    ],
                    'values'   => $values,
                ],
            ],
        ]);
    }
}
