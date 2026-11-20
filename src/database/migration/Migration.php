<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

use CaptainPbx\CaptainCore\Database\Schema\Schema;

interface Migration
{
    public function module(): string;

    public function version(): string;

    public function description(): string;

    public function up(Schema $schema): void;
}
