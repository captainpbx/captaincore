<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\I18n\Catalog as I18nCatalog;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use CaptainPbx\CaptainCore\Security\Authorizer;
use CaptainPbx\CaptainCore\Security\Identity;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;

/**
 * Builds the signed-in sidebar. Platform tools only in SYSTEM; tenant tools only with a tenant.
 */
final class NavBuilder
{
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly ModuleManager $modules,
        private readonly Authorizer $authorizer,
        private readonly CurrentTenant $current,
        private readonly I18nCatalog $i18n,
    ) {
    }

    /**
     * @param 'system'|'tenant'|null $viewOverride after tenant select, request attribute may still be stale
     * @return array{view: string, categories: list<array<string, mixed>>, items: list<array<string, mixed>>}
     */
    public function build(Identity $identity, ?string $viewOverride = null): array
    {
        $view = $viewOverride ?? ($this->current->context()->isTenant() ? 'tenant' : 'system');
        if (!in_array($view, ['system', 'tenant'], true)) {
            $view = 'system';
        }

        $categories = [];
        foreach ($this->catalog->all() as $manifest) {
            foreach ($manifest->menuCategories as $cat) {
                $cat['label'] = $this->label('nav.category.' . $cat['id'], 'core', $cat['label']);
                $categories[$cat['id']] = $cat;
            }
        }
        uasort($categories, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        $items = [];
        foreach ($this->catalog->implemented() as $manifest) {
            if (!$manifest->core && !in_array($manifest->id, ModuleManager::ALWAYS_ON, true) && !$this->modules->isEnabled($manifest->id)) {
                continue;
            }
            foreach ($manifest->menu as $item) {
                if ($item->hidden) {
                    continue;
                }
                if ($item->scope === 'platform' && $view !== 'system') {
                    continue;
                }
                if ($item->scope === 'tenant' && $view !== 'tenant') {
                    continue;
                }
                if ($this->authorizer->cannot($identity, $item->permission)) {
                    continue;
                }
                if ($item->id === 'systemwatch' && $view === 'tenant') {
                    $label = $this->label('nav.systemwatch_tenant', $manifest->id, 'Watch');
                } else {
                    $label = $this->label('nav.' . $item->id, $manifest->id, $item->label);
                }
                $items[] = [
                    'id' => $item->id,
                    'label' => $label,
                    'category' => $item->category,
                    'scope' => $item->scope,
                    'order' => $item->order,
                    'path' => $item->path,
                    'permission' => $item->permission,
                    'module' => $manifest->id,
                ];
            }
        }
        usort($items, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return [
            'view' => $view,
            'categories' => array_values($categories),
            'items' => $items,
        ];
    }

    private function label(string $key, string $domain, string $fallback): string
    {
        $translated = $this->i18n->trans($key, [], $domain);

        return $translated === $key ? $fallback : $translated;
    }
}
