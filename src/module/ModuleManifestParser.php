<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

use InvalidArgumentException;
use JsonException;

final class ModuleManifestParser
{
    public function parseFile(string $moduleJsonPath): ModuleManifest
    {
        if (!is_file($moduleJsonPath)) {
            throw new InvalidArgumentException('module.json not found: ' . $moduleJsonPath);
        }

        $raw = file_get_contents($moduleJsonPath);
        if ($raw === false) {
            throw new InvalidArgumentException('Unable to read ' . $moduleJsonPath);
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Invalid JSON in ' . $moduleJsonPath, 0, $e);
        }

        if (!is_array($data)) {
            throw new InvalidArgumentException('module.json must be an object: ' . $moduleJsonPath);
        }

        foreach (['id', 'name', 'version', 'description', 'implemented', 'core', 'depends', 'permissions', 'api', 'menu'] as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException($moduleJsonPath . ' missing key ' . $key);
            }
        }

        if (!is_array($data['api']) || !isset($data['api']['prefix']) || !is_string($data['api']['prefix'])) {
            throw new InvalidArgumentException($moduleJsonPath . ' api.prefix is required');
        }

        $menu = [];
        if (!is_array($data['menu'])) {
            throw new InvalidArgumentException($moduleJsonPath . ' menu must be an array');
        }
        foreach ($data['menu'] as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException($moduleJsonPath . ' menu item must be an object');
            }
            foreach (['id', 'label', 'category', 'order', 'path', 'permission'] as $menuKey) {
                if (!array_key_exists($menuKey, $item)) {
                    throw new InvalidArgumentException($moduleJsonPath . ' menu item missing ' . $menuKey);
                }
            }
            $scope = (string) ($item['scope'] ?? 'both');
            if (!in_array($scope, ['platform', 'tenant', 'both'], true)) {
                throw new InvalidArgumentException($moduleJsonPath . ' invalid scope');
            }
            $menu[] = new ModuleMenuItem(
                (string) $item['id'],
                (string) $item['label'],
                (string) $item['category'],
                (int) $item['order'],
                (string) $item['path'],
                (string) $item['permission'],
                $scope,
                (bool) ($item['hidden'] ?? false),
            );
        }

        $categories = [];
        if (isset($data['menuCategories']) && is_array($data['menuCategories'])) {
            foreach ($data['menuCategories'] as $cat) {
                if (!is_array($cat) || !isset($cat['id'], $cat['label'], $cat['order'])) {
                    throw new InvalidArgumentException($moduleJsonPath . ' invalid menuCategories entry');
                }
                $categories[] = [
                    'id' => (string) $cat['id'],
                    'label' => (string) $cat['label'],
                    'order' => (int) $cat['order'],
                ];
            }
        }

        $depends = $data['depends'];
        $permissions = $data['permissions'];
        if (!is_array($depends) || !is_array($permissions)) {
            throw new InvalidArgumentException($moduleJsonPath . ' depends/permissions must be arrays');
        }

        /** @var list<string> $dependsList */
        $dependsList = array_values(array_map(strval(...), $depends));
        /** @var list<string> $permissionsList */
        $permissionsList = array_values(array_map(strval(...), $permissions));

        return new ModuleManifest(
            (string) $data['id'],
            (string) $data['name'],
            (string) $data['version'],
            (string) $data['description'],
            (bool) $data['implemented'],
            (bool) $data['core'],
            $dependsList,
            $permissionsList,
            (string) $data['api']['prefix'],
            $menu,
            dirname($moduleJsonPath),
            $categories,
            !array_key_exists('preinstall', $data) || (bool) $data['preinstall'],
        );
    }
}
