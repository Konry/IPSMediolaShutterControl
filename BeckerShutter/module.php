<?php

declare(strict_types=1);

class BeckerShutter extends IPSModule
{
    private const GATEWAY = '{F1ED2164-E224-4BBC-8CBB-24AF1C6B0666}';
    private const TX = '{8A8F5D5B-0B60-434F-86E8-F732BE452D80}';

    // Values of the control variable, same as Symcon's ~ShutterMoveStop
    private const OPEN = 0;
    private const STOP = 2;
    private const CLOSE = 4;

    // Value of the preset variable when the shutter is not at a preset
    private const NO_PRESET = 0;

    public function Create()
    {
        parent::Create();
        $this->ConnectParent(self::GATEWAY);
        $this->RegisterPropertyString('Address', '');
        $this->RegisterPropertyBoolean('ReverseDirection', false);
        $this->RegisterPropertyFloat('TimeClose', 0);
        $this->RegisterPropertyFloat('TimeOpen', 0);
        $this->RegisterPropertyString('Presets', json_encode([
            ['Name' => $this->Translate('Nearly closed'), 'Position' => 95],
            ['Name' => '80 %', 'Position' => 80],
            ['Name' => '30 %', 'Position' => 30],
        ]));
        $this->RegisterAttributeInteger('MoveFrom', 0);
        $this->RegisterAttributeInteger('MoveTo', 0);
        $this->RegisterAttributeInteger('MoveDirection', self::STOP);
        $this->RegisterAttributeFloat('MoveStart', 0);
        $this->RegisterAttributeInteger('CalibrationDirection', self::STOP);
        $this->RegisterAttributeFloat('CalibrationStart', 0);
        $this->RegisterAttributeFloat('CalibrationMark', 0);
        $this->RegisterTimer('MoveTimer', 0, 'BECKER_FinishMove($_IPS[\'TARGET\']);');
    }

    public function Destroy()
    {
        if (!IPS_InstanceExists($this->InstanceID)) {
            $profile = $this->PresetProfileName();
            if (IPS_VariableProfileExists($profile)) {
                IPS_DeleteVariableProfile($profile);
            }
        }
        parent::Destroy();
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterVariableInteger('Control', $this->Translate('Control'), $this->ControlProfile(), 1);
        $this->EnableAction('Control');
        $this->RegisterVariableInteger('Position', $this->Translate('Position'), $this->PositionProfile(), 2);
        $this->EnableAction('Position');
        $this->RegisterVariableInteger('Preset', $this->Translate('Preset'), $this->PresetProfile(), 3);
        $this->EnableAction('Preset');
        $this->SetStatus($this->Address() === null ? 201 : 102);
    }

    public function ReceiveData($JSONString)
    {
        return '';
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'Control':
                switch ((int) $Value) {
                    case self::OPEN:
                        $this->Open();
                        break;
                    case self::CLOSE:
                        $this->Close();
                        break;
                    default:
                        $this->Stop();
                }
                break;
            case 'Position':
                $this->MoveTo((int) $Value);
                break;
            case 'Preset':
                $this->MoveToPreset((int) $Value);
                break;
            default:
                throw new Exception('Invalid ident ' . $Ident);
        }
    }

    public function Open(): bool
    {
        return $this->Move(0, self::NO_PRESET);
    }

    public function Close(): bool
    {
        return $this->Move(100, self::NO_PRESET);
    }

    /** 0 = open, 100 = closed. Positions in between need both run times. */
    public function MoveTo(int $Position): bool
    {
        return $this->Move(max(0, min(100, $Position)), self::NO_PRESET);
    }

    /** Preset number as listed in the form, starting at 1. */
    public function MoveToPreset(int $Preset): bool
    {
        $presets = $this->Presets();
        if (!isset($presets[$Preset])) {
            return false;
        }
        return $this->Move($presets[$Preset]['Position'], $Preset);
    }

    public function Stop(): bool
    {
        $this->SetTimerInterval('MoveTimer', 0);
        $this->WriteAttributeFloat('CalibrationStart', 0);
        $position = $this->CurrentPosition();
        $this->WriteAttributeFloat('MoveStart', 0);
        if (!$this->Send(self::STOP)) {
            return false;
        }
        $this->SetValue('Control', self::STOP);
        $this->SetValue('Position', $position);
        $this->SetValue('Preset', self::NO_PRESET);
        return true;
    }

    /** Called by the timer when the estimated run time is over. */
    public function FinishMove(): void
    {
        $this->SetTimerInterval('MoveTimer', 0);
        $target = $this->ReadAttributeInteger('MoveTo');
        if ($target > 0 && $target < 100) {
            $this->Send(self::STOP);
            $this->SetValue('Control', self::STOP);
        }
        $this->WriteAttributeFloat('MoveStart', 0);
        $this->SetValue('Position', $target);
    }

    /** Starts a run time measurement. Closing starts fully open, opening starts fully closed. */
    public function CalibrateStart(bool $Closing): bool
    {
        $this->SetTimerInterval('MoveTimer', 0);
        $this->WriteAttributeFloat('MoveStart', 0);
        $direction = $Closing ? self::CLOSE : self::OPEN;
        if (!$this->Send($direction)) {
            return false;
        }
        $this->SetValue('Control', $direction);
        $this->SetValue('Preset', self::NO_PRESET);
        $this->WriteAttributeInteger('CalibrationDirection', $direction);
        $this->WriteAttributeFloat('CalibrationMark', 0);
        $this->WriteAttributeFloat('CalibrationStart', microtime(true));
        return true;
    }

    /** During the closing measurement: the bottom bar touches the sill, gaps still open. */
    public function CalibrateMark(): void
    {
        $start = $this->ReadAttributeFloat('CalibrationStart');
        if ($start <= 0 || $this->ReadAttributeInteger('CalibrationDirection') !== self::CLOSE) {
            echo $this->Translate('Start the closing measurement first.');
            return;
        }
        $this->WriteAttributeFloat('CalibrationMark', microtime(true) - $start);
    }

    /** The shutter has stopped at its end position: store the measured run time. */
    public function CalibrateEnd(): void
    {
        $start = $this->ReadAttributeFloat('CalibrationStart');
        if ($start <= 0) {
            echo $this->Translate('Start a measurement first.');
            return;
        }
        $seconds = round(microtime(true) - $start, 1);
        $closing = $this->ReadAttributeInteger('CalibrationDirection') === self::CLOSE;
        $this->WriteAttributeFloat('CalibrationStart', 0);

        IPS_SetProperty($this->InstanceID, $closing ? 'TimeClose' : 'TimeOpen', $seconds);
        $message = sprintf($this->Translate($closing ? 'Closing time: %s s' : 'Opening time: %s s'), $seconds);
        $mark = $this->ReadAttributeFloat('CalibrationMark');
        if ($closing && $mark > 0 && $mark < $seconds) {
            $position = (int) round($mark / $seconds * 100);
            IPS_SetProperty($this->InstanceID, 'Presets', json_encode($this->PresetsWithNearlyClosed($position)));
            $message .= "\n" . sprintf($this->Translate('Nearly closed: %d %%'), $position);
        }
        IPS_ApplyChanges($this->InstanceID);
        $this->SetValue('Position', $closing ? 100 : 0);
        $this->ReloadForm();
        echo $message;
    }

    private function Move(int $target, int $preset): bool
    {
        if ($target > 0 && $target < 100
            && ($this->ReadPropertyFloat('TimeClose') <= 0 || $this->ReadPropertyFloat('TimeOpen') <= 0)) {
            $this->LogMessage($this->Translate('Enter both run times for intermediate positions.'), KL_WARNING);
            return false;
        }
        if (!$this->StartMove($target)) {
            return false;
        }
        $this->SetValue('Preset', $preset);
        return true;
    }

    private function StartMove(int $target): bool
    {
        $this->WriteAttributeFloat('CalibrationStart', 0);
        $moving = $this->ReadAttributeFloat('MoveStart') > 0;
        $from = $this->CurrentPosition();
        $this->SetTimerInterval('MoveTimer', 0);

        if ($target === 100) {
            $direction = self::CLOSE;
        } elseif ($target === 0) {
            $direction = self::OPEN;
        } elseif ($target === $from) {
            if ($moving) {
                return $this->Stop();
            }
            return true;
        } else {
            $direction = $target > $from ? self::CLOSE : self::OPEN;
        }

        // Reverse while running: stop first, the motor needs a moment
        if ($moving && $direction !== $this->ReadAttributeInteger('MoveDirection')) {
            $this->Send(self::STOP);
            IPS_Sleep(700);
        }
        if (!$this->Send($direction)) {
            $this->WriteAttributeFloat('MoveStart', 0);
            return false;
        }
        $this->SetValue('Control', $direction);

        $fullTime = $this->ReadPropertyFloat($direction === self::CLOSE ? 'TimeClose' : 'TimeOpen');
        if ($fullTime <= 0) {
            // Without run times the position simply jumps to the end
            $this->WriteAttributeFloat('MoveStart', 0);
            $this->SetValue('Position', $target);
            return true;
        }
        $this->WriteAttributeInteger('MoveFrom', $from);
        $this->WriteAttributeInteger('MoveTo', $target);
        $this->WriteAttributeInteger('MoveDirection', $direction);
        $this->WriteAttributeFloat('MoveStart', microtime(true));
        $seconds = abs($target - $from) / 100 * $fullTime;
        $this->SetTimerInterval('MoveTimer', max(1, (int) round($seconds * 1000)));
        return true;
    }

    /** Estimated position, also while the shutter is running. */
    private function CurrentPosition(): int
    {
        $start = $this->ReadAttributeFloat('MoveStart');
        if ($start <= 0) {
            return (int) $this->GetValue('Position');
        }
        $direction = $this->ReadAttributeInteger('MoveDirection');
        $fullTime = $this->ReadPropertyFloat($direction === self::CLOSE ? 'TimeClose' : 'TimeOpen');
        if ($fullTime <= 0) {
            return (int) $this->GetValue('Position');
        }
        $from = $this->ReadAttributeInteger('MoveFrom');
        $to = $this->ReadAttributeInteger('MoveTo');
        $moved = (microtime(true) - $start) / $fullTime * 100;
        $position = $direction === self::CLOSE ? min($to, $from + $moved) : max($to, $from - $moved);
        return (int) round(max(0, min(100, $position)));
    }

    private function Send(int $command): bool
    {
        $address = $this->Address();
        if ($address === null) {
            $this->LogMessage($this->Translate('Address missing.'), KL_ERROR);
            return false;
        }
        if (!$this->HasActiveParent()) {
            $this->LogMessage($this->Translate('Gateway not connected.'), KL_ERROR);
            return false;
        }
        // Direction codes as seen on Becker receivers paired via Mediola; ReverseDirection swaps them
        $up = '01';
        $down = '00';
        if ($this->ReadPropertyBoolean('ReverseDirection')) {
            [$up, $down] = [$down, $up];
        }
        $codes = [self::OPEN => $up, self::STOP => '02', self::CLOSE => $down];
        $reply = $this->SendDataToParent(json_encode([
            'DataID'  => self::TX,
            'Type'    => 'BK',
            'Payload' => '0101' . $address . $codes[$command],
        ]));
        if ($reply !== 'OK') {
            $this->LogMessage($this->Translate('Gateway did not confirm the command.'), KL_WARNING);
            return false;
        }
        return true;
    }

    private function Address(): ?string
    {
        $address = strtoupper(trim($this->ReadPropertyString('Address')));
        return preg_match('/^[0-9A-F]{6}$/', $address) === 1 ? $address : null;
    }

    /** Presets from the form, numbered from 1. */
    private function Presets(): array
    {
        $result = [];
        $list = json_decode($this->ReadPropertyString('Presets'), true);
        foreach (is_array($list) ? $list : [] as $preset) {
            if (!is_array($preset) || !isset($preset['Name'], $preset['Position']) || trim((string) $preset['Name']) === '') {
                continue;
            }
            $result[count($result) + 1] = [
                'Name'     => trim((string) $preset['Name']),
                'Position' => max(0, min(100, (int) $preset['Position'])),
            ];
        }
        return $result;
    }

    private function PresetsWithNearlyClosed(int $position): array
    {
        $name = $this->Translate('Nearly closed');
        $list = array_values($this->Presets());
        foreach ($list as $index => $preset) {
            if ($preset['Name'] === $name) {
                $list[$index]['Position'] = $position;
                return $list;
            }
        }
        array_unshift($list, ['Name' => $name, 'Position' => $position]);
        return $list;
    }

    private function PresetProfileName(): string
    {
        return 'BeckerShutter.Preset.' . $this->InstanceID;
    }

    private function PresetProfile(): string
    {
        $name = $this->PresetProfileName();
        if (!IPS_VariableProfileExists($name)) {
            IPS_CreateVariableProfile($name, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileIcon($name, 'Shutter');
        }
        foreach (IPS_GetVariableProfile($name)['Associations'] as $association) {
            IPS_SetVariableProfileAssociation($name, $association['Value'], '', '', -1);
        }
        IPS_SetVariableProfileAssociation($name, self::NO_PRESET, '-', '', -1);
        foreach ($this->Presets() as $number => $preset) {
            IPS_SetVariableProfileAssociation($name, $number, $preset['Name'] . ' (' . $preset['Position'] . ' %)', '', -1);
        }
        return $name;
    }

    private function ControlProfile(): string
    {
        if ($this->IntegerProfileExists('~ShutterMoveStop')) {
            return '~ShutterMoveStop';
        }
        $name = 'BeckerShutter.Control';
        if (!IPS_VariableProfileExists($name)) {
            IPS_CreateVariableProfile($name, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileIcon($name, 'Shutter');
            IPS_SetVariableProfileAssociation($name, self::OPEN, $this->Translate('Open'), 'HollowArrowUp', -1);
            IPS_SetVariableProfileAssociation($name, self::STOP, $this->Translate('Stop'), 'Close', -1);
            IPS_SetVariableProfileAssociation($name, self::CLOSE, $this->Translate('Close'), 'HollowArrowDown', -1);
        }
        return $name;
    }

    private function PositionProfile(): string
    {
        if ($this->IntegerProfileExists('~ShutterPosition.100')) {
            return '~ShutterPosition.100';
        }
        $name = 'BeckerShutter.Position';
        if (!IPS_VariableProfileExists($name)) {
            IPS_CreateVariableProfile($name, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileIcon($name, 'Shutter');
            IPS_SetVariableProfileValues($name, 0, 100, 10);
            IPS_SetVariableProfileText($name, '', ' %');
        }
        return $name;
    }

    private function IntegerProfileExists(string $name): bool
    {
        return IPS_VariableProfileExists($name)
            && IPS_GetVariableProfile($name)['ProfileType'] === VARIABLETYPE_INTEGER;
    }
}
