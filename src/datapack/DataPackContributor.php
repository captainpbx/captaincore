<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

interface DataPackContributor
{
    public function id(): string;

    public function label(): string;

    /** Lower runs first on import/restore. */
    public function priority(): int;

    /** @return list<string> */
    public function capabilities(): array;

    public function estimate(ExportOptions $options): DataPackEstimate;

    public function export(PackSink $sink, ExportOptions $options): void;

    public function import(PackSource $source, ImportOptions $options): DataPackImportReport;

    public function verify(PackSource $source): DataPackVerifyReport;
}
