<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

enum ImportMode: string
{
    case CreateOnly = 'create_only';
    case MergeEmpty = 'merge_empty';
    case Replace = 'replace';
    case Skip = 'skip';
}
