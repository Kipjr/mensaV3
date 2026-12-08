<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class ApiV1RoutesTest extends TestCase
{
    public function test_protected_user_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_public_api_routes_are_registered(): void
    {
        $this->getJson('/api/v1/faqs')->assertOk();
        $this->getJson('/api/v1/mensae')->assertOk();
    }
}
