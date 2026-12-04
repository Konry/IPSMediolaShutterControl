<?php

declare(strict_types=1);

class MediolaGateway extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyString('Password', '');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }
        if (trim($this->ReadPropertyString('Host')) === '') {
            $this->SetStatus(104);
            return;
        }
        $this->SetStatus($this->Request('GetSI') === null ? 201 : 102);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        }
    }

    public function ForwardData($JSONString)
    {
        $data = json_decode($JSONString, true);
        if (!is_array($data) || !isset($data['Type'], $data['Payload'])) {
            return '';
        }
        $result = $this->Request('SendSC', ['type' => $data['Type'], 'data' => $data['Payload']]);
        return $result === null ? '' : 'OK';
    }

    public function TestConnection(): void
    {
        $info = $this->Request('GetSI');
        if (!is_array($info)) {
            $this->SetStatus(201);
            echo $this->Translate('No connection. Check host and password.');
            return;
        }
        $this->SetStatus(102);
        $shutters = [];
        foreach ($this->GetDevices() as $device) {
            if (($device['type'] ?? '') === 'BK') {
                $shutters[] = $device['adr'] ?? '?';
            }
        }
        echo $this->Translate('Connected, firmware') . ' ' . ($info['FWV'] ?? '?') . "\n"
            . $this->Translate('Becker shutters') . ': '
            . (count($shutters) > 0 ? implode(', ', $shutters) : $this->Translate('none'));
    }

    public function GetDevices(): array
    {
        $states = $this->Request('GetStates');
        return is_array($states) ? $states : [];
    }

    /** Returns the XC_SUC part of the reply, or null if the gateway refused or did not answer. */
    private function Request(string $function, array $parameters = [])
    {
        $host = trim($this->ReadPropertyString('Host'));
        if ($host === '') {
            return null;
        }
        $query = http_build_query(
            array_merge(['auth' => $this->ReadPropertyString('Password'), 'XC_FNC' => $function], $parameters),
            '',
            '&',
            PHP_QUERY_RFC3986
        );
        $reply = @Sys_GetURLContentEx('http://' . $host . '/cmd?' . $query, ['Timeout' => 5000]);
        if (!is_string($reply) || $reply === '') {
            $this->SendDebug($function, 'no answer', 0);
            return null;
        }
        $this->SendDebug($function, $reply, 0);
        $json = json_decode($reply, true);
        if (!is_array($json)) {
            return strpos($reply, 'XC_SUC') !== false ? true : null;
        }
        if (!array_key_exists('XC_SUC', $json)) {
            return null;
        }
        return $json['XC_SUC'] ?? true;
    }
}
