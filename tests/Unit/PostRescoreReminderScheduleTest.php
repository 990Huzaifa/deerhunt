<?php

namespace Tests\Unit;

use App\Services\PostRescoreReminderSchedule;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PostRescoreReminderScheduleTest extends TestCase
{
    protected PostRescoreReminderSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schedule = new PostRescoreReminderSchedule();
    }

    public function test_next_event_before_season_is_growth_start(): void
    {
        $event = $this->schedule->nextEvent(
            PostRescoreReminderSchedule::DEFAULTS,
            Carbon::parse('2027-01-01 12:00:00', 'UTC')
        );

        $this->assertSame('growth', $event['kind']);
        $this->assertSame('2027-04-01 14:00:00', $event['fire_at']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_biweekly_growth_steps_by_fourteen_days(): void
    {
        $event = $this->schedule->nextEvent(
            PostRescoreReminderSchedule::DEFAULTS,
            Carbon::parse('2027-04-01 14:00:00', 'UTC')
        );

        $this->assertSame('growth', $event['kind']);
        $this->assertSame('2027-04-15 14:00:00', $event['fire_at']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_after_growth_season_next_event_is_hard_antler(): void
    {
        $event = $this->schedule->nextEvent(
            PostRescoreReminderSchedule::DEFAULTS,
            Carbon::parse('2027-08-31 15:00:00', 'UTC')
        );

        $this->assertSame('hard_antler', $event['kind']);
        $this->assertSame('2027-09-15 14:00:00', $event['fire_at']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_after_hard_antler_next_event_is_next_growth_season(): void
    {
        $event = $this->schedule->nextEvent(
            PostRescoreReminderSchedule::DEFAULTS,
            Carbon::parse('2027-09-15 14:00:00', 'UTC')
        );

        $this->assertSame('growth', $event['kind']);
        $this->assertSame('2028-04-01 14:00:00', $event['fire_at']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_hard_antler_cannot_fall_inside_growth_months(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->schedule->normalize([
            'frequency' => 'biweekly',
            'growth_start_month' => 4,
            'growth_end_month' => 8,
            'hard_antler_month' => 7,
            'hard_antler_day' => 15,
        ]);
    }
}
