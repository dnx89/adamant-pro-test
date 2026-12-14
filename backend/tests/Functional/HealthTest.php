<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\DatabaseTestCase;

final class HealthTest extends DatabaseTestCase
{
    public function testApplicationAnswersHealthCheck(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'ok'], json_decode((string) $this->client->getResponse()->getContent(), true));
    }
}
