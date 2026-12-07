<?php

namespace Tests\Unit;

use App\Http\Middleware\IsOperator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class IsOperatorTest extends TestCase
{
    public function test_mensa_admin_is_allowed(): void
    {
        Auth::shouldReceive('user')->once()->andReturn((object) [
            'mensa_admin' => true,
            'service_user' => false,
        ]);

        $response = (new IsOperator())->handle(
            Request::create('/'),
            fn () => response('allowed')
        );

        $this->assertSame('allowed', $response->getContent());
    }

    public function test_service_user_is_allowed_from_a_whitelisted_ip(): void
    {
        config()->set('mensa.service_users.whitelisted_ips', ['203.0.113.10']);

        Auth::shouldReceive('user')->once()->andReturn((object) [
            'mensa_admin' => false,
            'service_user' => true,
        ]);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
        ]);

        $response = (new IsOperator())->handle(
            $request,
            fn () => response('allowed')
        );

        $this->assertSame('allowed', $response->getContent());
    }

    public function test_service_user_is_denied_from_a_non_whitelisted_ip(): void
    {
        config()->set('mensa.service_users.whitelisted_ips', ['203.0.113.10']);

        Auth::shouldReceive('user')->once()->andReturn((object) [
            'mensa_admin' => false,
            'service_user' => true,
        ]);
        Auth::shouldReceive('logout')->once();

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.11',
        ]);
        $request->setLaravelSession(app('session')->driver());

        $this->expectException(HttpException::class);

        (new IsOperator())->handle(
            $request,
            fn () => response('should not be reached')
        );
    }

    public function test_regular_user_is_denied(): void
    {
        Auth::shouldReceive('user')->once()->andReturn((object) [
            'mensa_admin' => false,
            'service_user' => false,
        ]);

        $this->expectException(HttpException::class);

        (new IsOperator())->handle(
            Request::create('/'),
            fn () => response('should not be reached')
        );
    }
}
