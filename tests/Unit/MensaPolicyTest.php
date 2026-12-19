<?php

namespace Tests\Unit;

use App\Models\Mensa;
use App\Models\User;
use App\Policies\MensaPolicy;
use Illuminate\Http\Request;
use Tests\TestCase;

class MensaPolicyTest extends TestCase
{
    public function test_service_user_cannot_view_dinner_from_non_whitelisted_ip(): void
    {
        config()->set('mensa.service_users.whitelisted_ips', ['203.0.113.10']);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.11',
        ]);
        $this->app->instance('request', $request);

        $user = new User();
        $user->service_user = true;
        $user->mensa_admin = false;
        $user->service_key = 'bar_soos';

        $mensa = new Mensa();
        $mensa->setRelation('users', collect());

        $this->assertFalse((new MensaPolicy())->softEdit($user, $mensa));
    }

    public function test_service_user_can_view_dinner_from_whitelisted_ip(): void
    {
        config()->set('mensa.service_users.whitelisted_ips', ['203.0.113.10']);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
        ]);
        $this->app->instance('request', $request);

        $user = new User();
        $user->service_user = true;
        $user->mensa_admin = false;
        $user->service_key = 'bar_soos';

        $mensa = new Mensa();
        $mensa->setRelation('users', collect());

        $this->assertTrue((new MensaPolicy())->softEdit($user, $mensa));
    }
}
