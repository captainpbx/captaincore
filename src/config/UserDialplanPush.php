<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

/**
 * Push compiled dialplan into Asterisk without Sync & Apply and without
 * asterisk.config.apply. Used for portal user settings that must take effect
 * on the next call. Does not reload PJSIP (devices stay registered).
 */
interface UserDialplanPush
{
    public function push(): bool;
}
