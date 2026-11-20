<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use CaptainPbx\CaptainCore\Security\AuthSession;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Screens shipped as a separate bundle by a module (frontend/dist/plugin.js, optional plugin.css),
 * loaded by the admin app at run time. Used by modules that are not built into the app itself,
 * such as add-on modules kept in a separate folder. Only enabled modules are listed, and only to signed-in users.
 */
final class ModuleFrontendController
{
    private const FILES = [
        'plugin.js' => 'text/javascript; charset=utf-8',
        'plugin.css' => 'text/css; charset=utf-8',
    ];

    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly ModuleManager $modules,
        private readonly AuthSession $session,
    ) {
    }

    #[Route('/api/v1/captaincore/module-frontends', name: 'captaincore_module_frontends', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->session->requireIdentity();
        $out = [];
        foreach ($this->catalog->implemented() as $manifest) {
            $script = $manifest->path . '/frontend/dist/plugin.js';
            if (!is_file($script) || !$this->enabled($manifest->id, $manifest->core)) {
                continue;
            }
            $style = $manifest->path . '/frontend/dist/plugin.css';
            $out[] = [
                'id' => $manifest->id,
                'version' => $manifest->version,
                'script' => $this->url($manifest->id, 'plugin.js', $script),
                'style' => is_file($style) ? $this->url($manifest->id, 'plugin.css', $style) : null,
            ];
        }

        return new JsonResponse(['modules' => $out]);
    }

    #[Route('/api/v1/captaincore/module-frontends/{id}/{file}', name: 'captaincore_module_frontend_file', methods: ['GET'], requirements: ['id' => '[a-z][a-z0-9-]*', 'file' => 'plugin\.(js|css)'])]
    public function file(Request $request, string $id, string $file): Response
    {
        $this->session->requireIdentity();
        if (!isset(self::FILES[$file])) {
            throw new NotFoundException('Not found');
        }
        $manifest = null;
        foreach ($this->catalog->implemented() as $m) {
            if ($m->id === $id) {
                $manifest = $m;
                break;
            }
        }
        if ($manifest === null || !$this->enabled($manifest->id, $manifest->core)) {
            throw new NotFoundException('Not found');
        }
        $path = $manifest->path . '/frontend/dist/' . $file;
        if (!is_file($path)) {
            throw new NotFoundException('Not found');
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => self::FILES[$file]]);
        $response->setPrivate();
        $response->setMaxAge(86400);
        $response->setAutoEtag();
        $response->isNotModified($request);

        return $response;
    }

    private function enabled(string $id, bool $core): bool
    {
        return $core || in_array($id, ModuleManager::ALWAYS_ON, true) || $this->modules->isEnabled($id);
    }

    private function url(string $id, string $file, string $path): string
    {
        return '/api/v1/captaincore/module-frontends/' . $id . '/' . $file . '?v=' . substr(hash_file('sha256', $path) ?: '', 0, 12);
    }
}
