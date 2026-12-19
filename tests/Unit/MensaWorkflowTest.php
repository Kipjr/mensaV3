<?php

namespace Tests\Unit;

use App\Models\Mensa;
use Carbon\Carbon;
use Tests\TestCase;

class MensaWorkflowTest extends TestCase
{
    public function test_calendar_event_uses_ninety_minute_duration_and_server_location(): void
    {
        config()->set('app.timezone', 'Europe/Amsterdam');

        $mensa = new Mensa();
        $mensa->forceFill([
            'public_id' => '8a1a1b22-9f2d-4c3f-8b2a-0a6d9d3e2f11',
            'title' => 'Test Mensa',
            'date' => Carbon::parse('2026-12-19 18:30:00', 'Europe/Amsterdam'),
            'location' => 'Test kitchen',
            'description' => 'Test description',
        ]);

        parse_str(parse_url($mensa->calendarUrl(), PHP_URL_QUERY), $query);

        $this->assertSame('20261219T183000/20261219T200000', $query['dates']);
        $this->assertSame('Europe/Amsterdam', $query['ctz']);
        $this->assertSame('Test kitchen', $query['location']);
        $this->assertSame('Test Mensa', $query['text']);
        $this->assertStringContainsString('Test description', $query['details']);
    }

    public function test_calendar_event_uses_exclusive_end_date_for_all_day_events(): void
    {
        $mensa = new Mensa();
        $mensa->forceFill([
            'public_id' => '8a1a1b22-9f2d-4c3f-8b2a-0a6d9d3e2f11',
            'title' => 'All-day Mensa',
            'date' => Carbon::parse('2026-12-19 00:00:00', 'Europe/Amsterdam'),
            'all_day' => true,
        ]);

        parse_str(parse_url($mensa->calendarUrl(), PHP_URL_QUERY), $query);

        $this->assertSame('20261219/20261220', $query['dates']);
    }

    public function test_cancelled_mensa_is_closed_for_registration(): void
    {
        $mensa = new Mensa();
        $mensa->forceFill([
            'cancelled' => true,
            'closing_time' => Carbon::now()->addDay(),
            'closed' => false,
        ]);

        $this->assertTrue($mensa->isClosed());
    }
}
