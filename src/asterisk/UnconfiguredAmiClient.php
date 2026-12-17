<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class UnconfiguredAmiClient implements AmiClient
{
    public function ping(): bool
    {
        return false;
    }

    public function registrations(): array
    {
        return [];
    }

    public function outboundRegistrations(): ?array
    {
        return null;
    }

    public function endpointContacts(): array
    {
        return [];
    }

    public function setCustomDeviceState(string $device, string $state): void
    {
    }

    public function databasePut(string $family, string $key, string $value): void
    {
    }

    public function databaseDel(string $family, string $key): void
    {
    }

    public function destroyPjsipObjects(array $objects): void
    {
    }

    public function moveVoicemail(string $mailbox, string $context, string $fromFolder, string $messageId, string $toFolder): void
    {
    }

    public function removeVoicemail(string $mailbox, string $context, string $folder, string $messageId): void
    {
    }

    public function reloadGeneratedConfig(bool $reloadPjsip = true, bool $reloadPjsipModule = false): void
    {
    }

    public function sendOutboundRegisters(array $registrationIds): void
    {
    }

    public function runBatch(callable $work): void
    {
        $work();
    }

    public function reloadDialplan(): void
    {
    }

    public function queueAction(string $action, array $fields): bool
    {
        return false;
    }

    public function conferenceAction(string $action, array $fields): bool
    {
        return false;
    }

    public function conferenceList(string $conference): array
    {
        return [];
    }

    public function endpointStates(): array
    {
        return [];
    }

    public function originateApplication(array $fields): bool
    {
        return false;
    }

    public function originateDialplan(array $fields): bool
    {
        return false;
    }

    public function redirect(string $channel, string $context, string $exten, string $priority = '1'): bool
    {
        return false;
    }

    public function setVar(string $channel, string $variable, string $value): bool
    {
        return false;
    }

    public function parkedCalls(): array
    {
        return [];
    }

    public function coreShowChannels(): array
    {
        return [];
    }

    public function databaseTree(string $family): array
    {
        return [];
    }

    public function action(string $action, array $fields): bool
    {
        return false;
    }
}
