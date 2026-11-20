<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Validation;

use CaptainPbx\CaptainCore\Database\Ulid;

/**
 * Service-boundary validation. Database constraints are not a substitute.
 */
final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, list<string>> $rules
     */
    public function assert(array $data, array $rules): void
    {
        $errors = [];
        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            foreach ($fieldRules as $rule) {
                if ($rule === 'required' && ($value === null || $value === '')) {
                    $errors[$field][] = 'required';
                }
                if ($rule === 'string' && $value !== null && $value !== '' && !is_string($value)) {
                    $errors[$field][] = 'string';
                }
                if ($rule === 'ulid' && $value !== null && $value !== '' && !Ulid::isValid((string) $value)) {
                    $errors[$field][] = 'ulid';
                }
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
