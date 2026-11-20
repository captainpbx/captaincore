<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

use CaptainPbx\CaptainCore\Config\ConfigFragment;
use CaptainPbx\CaptainCore\Config\ConfigProvider;

final class DialplanManager implements ConfigProvider
{
    /** @param iterable<DialplanProvider> $providers */
    public function __construct(
        private readonly iterable $providers,
    ) {
    }

    public function fragments(): array
    {
        $body = "; CaptainPBX generated dialplan — do not edit\n\n";
        foreach ($this->providers as $provider) {
            foreach ($provider->fragments() as $fragment) {
                $body .= $fragment->contents . "\n";
            }
        }

        return [new ConfigFragment('extensions_captain.conf', $body, 'framework')];
    }
}
