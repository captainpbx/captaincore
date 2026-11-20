<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/** Push MariaDB feature state (CFA / BH override) into Asterisk AstDB after Apply. */
interface FeatureStateRehydrate
{
    public function rehydrateIntoAsterisk(): void;
}
