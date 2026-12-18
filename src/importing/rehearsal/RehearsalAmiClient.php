<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Asterisk\AmiClient;
use CaptainPbx\CaptainCore\Importing\Rehearsal;

/** Reads go through. Anything that changes the live phone system is held back during a rehearsal. */
final class RehearsalAmiClient implements AmiClient
{
    public function __construct(
        private readonly AmiClient $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function ping(): bool
    {
        return $this->inner->ping();
    }

    public function registrations(): array
    {
        return $this->inner->registrations();
    }

    public function outboundRegistrations(): ?array
    {
        return $this->inner->outboundRegistrations();
    }

    public function endpointContacts(): array
    {
        return $this->inner->endpointContacts();
    }

    public function setCustomDeviceState(string $device, string $state): void
    {
        if (!$this->held('device_state ' . $device)) {
            $this->inner->setCustomDeviceState($device, $state);
        }
    }

    public function databasePut(string $family, string $key, string $value): void
    {
        if (!$this->held('database_put ' . $family)) {
            $this->inner->databasePut($family, $key, $value);
        }
    }

    public function databaseDel(string $family, string $key): void
    {
        if (!$this->held('database_del ' . $family)) {
            $this->inner->databaseDel($family, $key);
        }
    }

    public function databaseTree(string $family): array
    {
        return $this->inner->databaseTree($family);
    }

    public function queueAction(string $action, array $fields): bool
    {
        return $this->held('queue ' . $action) ? true : $this->inner->queueAction($action, $fields);
    }

    public function conferenceAction(string $action, array $fields): bool
    {
        return $this->held('conference ' . $action) ? true : $this->inner->conferenceAction($action, $fields);
    }

    public function conferenceList(string $conference): array
    {
        return $this->inner->conferenceList($conference);
    }

    public function endpointStates(): array
    {
        return $this->inner->endpointStates();
    }

    public function originateApplication(array $fields): bool
    {
        return $this->held('originate') ? false : $this->inner->originateApplication($fields);
    }

    public function originateDialplan(array $fields): bool
    {
        return $this->held('originate') ? false : $this->inner->originateDialplan($fields);
    }

    public function redirect(string $channel, string $context, string $exten, string $priority = '1'): bool
    {
        return $this->held('redirect') ? false : $this->inner->redirect($channel, $context, $exten, $priority);
    }

    public function action(string $action, array $fields): bool
    {
        return $this->held('action ' . $action) ? true : $this->inner->action($action, $fields);
    }

    public function setVar(string $channel, string $variable, string $value): bool
    {
        return $this->held('set_var') ? true : $this->inner->setVar($channel, $variable, $value);
    }

    public function destroyPjsipObjects(array $objects): void
    {
        if (!$this->held('destroy_pjsip')) {
            $this->inner->destroyPjsipObjects($objects);
        }
    }

    public function moveVoicemail(string $mailbox, string $context, string $fromFolder, string $messageId, string $toFolder): void
    {
        if (!$this->held('move_voicemail')) {
            $this->inner->moveVoicemail($mailbox, $context, $fromFolder, $messageId, $toFolder);
        }
    }

    public function removeVoicemail(string $mailbox, string $context, string $folder, string $messageId): void
    {
        if (!$this->held('remove_voicemail')) {
            $this->inner->removeVoicemail($mailbox, $context, $folder, $messageId);
        }
    }

    public function reloadGeneratedConfig(bool $reloadPjsip = true, bool $reloadPjsipModule = false): void
    {
        if (!$this->held('reload')) {
            $this->inner->reloadGeneratedConfig($reloadPjsip, $reloadPjsipModule);
        }
    }

    public function sendOutboundRegisters(array $registrationIds): void
    {
        if (!$this->held('register')) {
            $this->inner->sendOutboundRegisters($registrationIds);
        }
    }

    public function runBatch(callable $work): void
    {
        if ($this->rehearsal->active()) {
            $work($this);

            return;
        }
        $this->inner->runBatch($work);
    }

    public function reloadDialplan(): void
    {
        if (!$this->held('reload_dialplan')) {
            $this->inner->reloadDialplan();
        }
    }

    public function parkedCalls(): array
    {
        return $this->inner->parkedCalls();
    }

    public function coreShowChannels(): array
    {
        return $this->inner->coreShowChannels();
    }

    private function held(string $what): bool
    {
        if (!$this->rehearsal->active()) {
            return false;
        }
        $this->rehearsal->hold('phone_system', $what);

        return true;
    }
}
