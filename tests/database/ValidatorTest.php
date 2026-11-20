<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\Database\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRejectsInvalidPayloadAtServiceBoundary(): void
    {
        $validator = new Validator();
        $this->expectException(ValidationException::class);
        $validator->assert(
            ['name' => ''],
            ['name' => ['required', 'string'], 'id' => ['required', 'ulid']],
        );
    }

    public function testAcceptsValidPayload(): void
    {
        $validator = new Validator();
        $validator->assert(
            ['name' => 'Demo', 'id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
            ['name' => ['required', 'string'], 'id' => ['required', 'ulid']],
        );
        $this->addToAssertionCount(1);
    }
}
