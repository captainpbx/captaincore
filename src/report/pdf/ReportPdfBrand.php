<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Report\Pdf;

/**
 * Branding for standard report PDFs (header logo/name, footer copyright).
 */
final class ReportPdfBrand
{
    public function __construct(
        public readonly string $productName = 'CaptainPBX',
        public readonly ?string $logoPath = null,
        public readonly string $confidentialLine = 'Confidential - for authorized use only.',
        public readonly ?\DateTimeImmutable $generatedAt = null,
    ) {
    }

    public static function fromSettings(string $productName, ?string $logoPath): self
    {
        $name = trim($productName);
        if ($name === '') {
            $name = 'CaptainPBX';
        }
        $logo = $logoPath !== null && trim($logoPath) !== '' ? trim($logoPath) : 'brand/logo-lockup.png';

        return new self($name, $logo);
    }

    public function generatedAt(): \DateTimeImmutable
    {
        return $this->generatedAt ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
