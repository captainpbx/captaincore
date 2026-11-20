<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\OpenApi;

use CaptainPbx\CaptainCore\Http\NotFoundException;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Yaml\Yaml;

/**
 * Merges installed modules' docs/openapi.yaml into one OpenAPI 3.1 document.
 */
final class OpenApiAggregator
{
    public function __construct(
        private readonly string $modulesDirectory,
        private readonly ModuleCatalog $catalog,
        private readonly ModuleManager $modules,
    ) {
    }

    /**
     * @return list<array{id: string, name: string, title: string}>
     */
    public function catalog(): array
    {
        $out = [];
        foreach ($this->fragmentModuleIds() as $id) {
            $manifest = $this->catalog->get($id);
            $frag = $this->loadFragment($id);
            $out[] = [
                'id' => $id,
                'name' => $manifest->name,
                'title' => (string) ($frag['info']['title'] ?? $manifest->name . ' API'),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function bundle(?string $moduleId = null): array
    {
        if ($moduleId !== null && $moduleId !== '') {
            if (!preg_match('/^[a-z][a-z0-9_-]*$/', $moduleId)) {
                throw new NotFoundException('Unknown API docs module');
            }
            if (!in_array($moduleId, $this->fragmentModuleIds(), true)) {
                throw new NotFoundException('API docs not available for module: ' . $moduleId);
            }

            return $this->normalizeDocument($this->loadFragment($moduleId), $moduleId);
        }

        $doc = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'CaptainPBX Developer API',
                'version' => '1.0.0',
                'description' => 'Aggregated REST API for installed modules. Authenticate with Authorization: Bearer <access_jwt> from tenant API tokens.',
            ],
            'tags' => [],
            'paths' => [],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'JWT',
                        'description' => 'Short-lived access JWT from API tokens / refresh.',
                    ],
                ],
                'schemas' => [
                    'ErrorResponse' => [
                        'type' => 'object',
                        'required' => ['error'],
                        'properties' => [
                            'error' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'permission' => ['type' => 'string'],
                            'fields' => ['type' => 'object', 'additionalProperties' => true],
                        ],
                    ],
                    'Ulid' => [
                        'type' => 'string',
                        'pattern' => '^[0-9A-HJKMNP-TV-Z]{26}$',
                    ],
                ],
            ],
            'security' => [['bearerAuth' => []]],
        ];

        foreach ($this->fragmentModuleIds() as $id) {
            $frag = $this->loadFragment($id);
            foreach ($frag['tags'] ?? [] as $tag) {
                if (!is_array($tag) || !isset($tag['name'])) {
                    continue;
                }
                $doc['tags'][] = $tag;
            }
            foreach ($frag['paths'] ?? [] as $path => $item) {
                if (!is_string($path) || !is_array($item)) {
                    continue;
                }
                if (!isset($doc['paths'][$path])) {
                    $doc['paths'][$path] = $item;
                    continue;
                }
                $doc['paths'][$path] = array_replace($doc['paths'][$path], $item);
            }
            foreach (($frag['components']['schemas'] ?? []) as $name => $schema) {
                if (!isset($doc['components']['schemas'][$name])) {
                    $doc['components']['schemas'][$name] = $schema;
                }
            }
            // OpenAPI 3.1 "webhooks": requests a module sends to the integrator's own address.
            foreach (($frag['webhooks'] ?? []) as $name => $item) {
                if (is_string($name) && is_array($item) && !isset($doc['webhooks'][$name])) {
                    $doc['webhooks'][$name] = $item;
                }
            }
        }

        return $doc;
    }

    /**
     * @return list<string>
     */
    public function fragmentModuleIds(): array
    {
        $ids = [];
        foreach ($this->catalog->implemented() as $manifest) {
            $id = $manifest->id;
            if (!$this->modules->isApiOpen($id)) {
                continue;
            }
            if ($this->fragmentPath($id) === null) {
                continue;
            }
            $ids[] = $id;
        }
        sort($ids);

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFragment(string $moduleId): array
    {
        $path = $this->fragmentPath($moduleId);
        if ($path === null) {
            throw new NotFoundException('OpenAPI fragment missing for ' . $moduleId);
        }
        $parsed = Yaml::parseFile($path);
        if (!is_array($parsed)) {
            throw new NotFoundException('Invalid OpenAPI fragment for ' . $moduleId);
        }

        // Optional sibling fragments (e.g. sounds/docs/prompts-openapi.yaml).
        $dir = dirname($path);
        foreach (glob($dir . '/*openapi*.yaml') ?: [] as $extra) {
            if ($extra === $path || !is_file($extra)) {
                continue;
            }
            $more = Yaml::parseFile($extra);
            if (!is_array($more)) {
                continue;
            }
            foreach ($more['tags'] ?? [] as $tag) {
                if (is_array($tag) && isset($tag['name'])) {
                    $parsed['tags'][] = $tag;
                }
            }
            foreach ($more['paths'] ?? [] as $p => $item) {
                if (is_string($p) && is_array($item)) {
                    $parsed['paths'][$p] = isset($parsed['paths'][$p]) && is_array($parsed['paths'][$p])
                        ? array_replace($parsed['paths'][$p], $item)
                        : $item;
                }
            }
            foreach (($more['components']['schemas'] ?? []) as $name => $schema) {
                if (!isset($parsed['components']['schemas'][$name])) {
                    $parsed['components']['schemas'][$name] = $schema;
                }
            }
        }

        return $parsed;
    }

    private function fragmentPath(string $moduleId): ?string
    {
        $path = rtrim($this->modulesDirectory, '/') . '/' . $moduleId . '/docs/openapi.yaml';

        return is_file($path) ? $path : null;
    }

    /**
     * @param array<string, mixed> $frag
     * @return array<string, mixed>
     */
    private function normalizeDocument(array $frag, string $moduleId): array
    {
        if (!isset($frag['openapi'])) {
            $frag['openapi'] = '3.1.0';
        }
        if (!isset($frag['info']) || !is_array($frag['info'])) {
            $frag['info'] = ['title' => $moduleId . ' API', 'version' => '1.0.0'];
        }
        $frag['info']['x-captain-module'] = $moduleId;

        return $frag;
    }
}
