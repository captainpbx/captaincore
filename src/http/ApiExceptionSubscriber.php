<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Database\Exception\CrossTenantAccessException;
use CaptainPbx\CaptainCore\Database\Exception\MissingTenantContextException;
use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\I18n\Catalog;
use CaptainPbx\CaptainCore\Security\AccessDeniedException;
use CaptainPbx\CaptainCore\Security\AuthenticationException;
use CaptainPbx\CaptainCore\Security\CsrfRejectedException;
use CaptainPbx\CaptainCore\Security\RateLimitedException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Catalog $i18n,
        private readonly bool $debug = false,
    ) {
    }
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 16]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        if ($e instanceof NotFoundHttpException) {
            $event->setResponse(new JsonResponse([
                'error' => 'not_found',
                'message' => $this->i18n->trans('error.notFound'),
            ], 404));

            return;
        }
        if ($e instanceof MethodNotAllowedHttpException) {
            $event->setResponse(new JsonResponse([
                'error' => 'method_not_allowed',
                'message' => 'This action is not available here.',
            ], 405, $e->getHeaders()));

            return;
        }
        if ($e instanceof CsrfRejectedException) {
            $event->setResponse(new JsonResponse([
                'error' => 'csrf',
                'message' => $this->i18n->trans('error.csrf'),
            ], 403));

            return;
        }
        if ($e instanceof RateLimitedException) {
            $event->setResponse(new JsonResponse([
                'error' => 'rate_limited',
                'message' => $this->i18n->trans('error.rateLimited'),
            ], 429));

            return;
        }
        if ($e instanceof AuthenticationException) {
            $message = $e->getMessage();
            $error = $message === 'token_expired' ? 'token_expired' : 'unauthenticated';
            $display = match (true) {
                $message === 'token_expired',
                $message === '' ,
                $message === 'Authentication required' => $this->i18n->trans('error.unauthenticated'),
                default => $message,
            };
            $event->setResponse(new JsonResponse([
                'error' => $error,
                'message' => $display,
            ], 401));

            return;
        }
        if ($e instanceof AccessDeniedException) {
            $event->setResponse(new JsonResponse([
                'error' => 'forbidden',
                'permission' => $e->permission,
                'message' => $this->i18n->trans('error.forbidden'),
            ], 403));

            return;
        }
        if ($e instanceof NotFoundException) {
            $event->setResponse(new JsonResponse([
                'error' => 'not_found',
                'message' => $this->i18n->trans('error.notFound'),
            ], 404));

            return;
        }
        if ($e instanceof ConflictException) {
            $detail = trim($e->getMessage());
            $event->setResponse(new JsonResponse([
                'error' => 'conflict',
                'message' => $detail !== '' ? $detail : $this->i18n->trans('error.conflict'),
            ], 409));

            return;
        }
        if ($e instanceof MissingTenantContextException) {
            $event->setResponse(new JsonResponse([
                'error' => 'tenant_required',
                'message' => $this->i18n->trans('error.tenantRequired'),
            ], 409));

            return;
        }
        if ($e instanceof CrossTenantAccessException) {
            $event->setResponse(new JsonResponse([
                'error' => 'forbidden',
                'message' => $this->i18n->trans('error.forbidden'),
            ], 403));

            return;
        }
        if ($e instanceof ValidationException) {
            $fields = $e->errors();
            $first = '';
            $translated = [];
            foreach ($fields as $name => $codes) {
                $out = [];
                if (!is_array($codes)) {
                    $translated[$name] = $codes;
                    continue;
                }
                foreach ($codes as $code) {
                    if (!is_string($code)) {
                        $out[] = $code;
                        continue;
                    }
                    if ($first === '') {
                        $first = $code;
                    }
                    $out[] = $this->validationMessage($code);
                }
                $translated[$name] = $out;
            }
            // fields carries readable text; codes keeps the raw values so screens can still branch on them.
            $event->setResponse(new JsonResponse([
                'error' => 'validation',
                'fields' => $translated,
                'codes' => $fields,
                'message' => $this->validationMessage($first),
            ], 422));

            return;
        }

        // Unhandled API errors: always JSON (never HTML) so SPA can surface the real cause.
        $payload = [
            'error' => 'server_error',
            'message' => $this->debug
                ? $e->getMessage()
                : $this->i18n->trans('error.server'),
        ];
        if ($this->debug) {
            $payload['exception'] = $e::class;
            $payload['file'] = $e->getFile();
            $payload['line'] = $e->getLine();
            $payload['trace'] = array_values(array_filter(
                array_map(
                    static fn (array $frame): string => sprintf(
                        '%s%s%s(%s)',
                        $frame['class'] ?? '',
                        isset($frame['class'], $frame['function']) ? ($frame['type'] ?? '::') : '',
                        $frame['function'] ?? '',
                        isset($frame['file'])
                            ? basename((string) $frame['file']) . ':' . ($frame['line'] ?? '?')
                            : '',
                    ),
                    array_slice($e->getTrace(), 0, 40),
                ),
                static fn (string $line): bool => $line !== '()',
            ));
        }
        $event->setResponse(new JsonResponse($payload, 500));
    }

    private function validationMessage(string $code): string
    {
        if ($code === '') {
            return $this->i18n->trans('error.validation');
        }
        if (str_contains($code, ' ')) {
            return $code;
        }
        $key = 'validation.' . $code;
        $domains = array_values(array_unique(['captaincore', ...array_keys($this->i18n->catalogs())]));
        foreach ($domains as $domain) {
            $translated = $this->i18n->trans($key, [], $domain);
            if ($translated !== $key) {
                return $translated;
            }
        }

        return $this->i18n->trans('error.validation');
    }
}
