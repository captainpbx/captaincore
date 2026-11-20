<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\I18n\Catalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class I18nController
{
    public function __construct(
        private readonly Catalog $catalog,
    ) {
    }

    #[Route('/api/v1/framework/i18n', name: 'captain_framework_i18n', methods: ['GET'])]
    public function get(): JsonResponse
    {
        $locale = $this->catalog->currentLocale();
        $appliance = $this->catalog->applianceLocale();

        return new JsonResponse([
            'locale' => $locale,
            'appliance_locale' => $appliance,
            'source' => $this->catalog->usingUserOverride() ? 'user' : 'appliance',
            'dir' => $this->catalog->dir($locale),
            'locales' => $this->catalog->locales(),
            'catalogs' => $this->catalog->catalogs($locale),
        ]);
    }
}
