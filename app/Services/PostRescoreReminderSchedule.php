<?php

namespace App\Services;

use Carbon\Carbon;
use InvalidArgumentException;

class PostRescoreReminderSchedule
{
    public const FIRE_HOUR_UTC = 14;

    public const FIRE_MINUTE_UTC = 0;

    public const DEFAULTS = [
        'frequency' => 'biweekly',
        'growth_start_month' => 4,
        'growth_end_month' => 8,
        'hard_antler_month' => 9,
        'hard_antler_day' => 15,
    ];

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     * @return array{fire_at:Carbon,kind:string}
     */
    public function nextEvent(array $config, ?Carbon $after = null): array
    {
        $config = $this->normalize($config);
        $after = ($after ?: now('UTC'))->copy()->utc();

        $growth = $this->nextGrowthAt($config, $after);
        $hardAntler = $this->nextHardAntlerAt($config, $after);

        if ($growth && (!$hardAntler || $growth->lte($hardAntler))) {
            return [
                'fire_at' => $growth,
                'kind' => 'growth',
            ];
        }

        return [
            'fire_at' => $hardAntler,
            'kind' => 'hard_antler',
        ];
    }

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     * @return array<int, array{fire_at:string,kind:string}>
     */
    public function preview(array $config, int $limit = 8, ?Carbon $after = null): array
    {
        $config = $this->normalize($config);
        $cursor = ($after ?: now('UTC'))->copy()->utc();
        $events = [];

        for ($i = 0; $i < $limit; $i++) {
            $event = $this->nextEvent($config, $cursor);
            $events[] = [
                'fire_at' => $event['fire_at']->toIso8601String(),
                'kind' => $event['kind'],
            ];
            $cursor = $event['fire_at']->copy();
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}
     */
    public function normalize(array $config): array
    {
        $normalized = [
            'frequency' => (string) ($config['frequency'] ?? self::DEFAULTS['frequency']),
            'growth_start_month' => (int) ($config['growth_start_month'] ?? self::DEFAULTS['growth_start_month']),
            'growth_end_month' => (int) ($config['growth_end_month'] ?? self::DEFAULTS['growth_end_month']),
            'hard_antler_month' => (int) ($config['hard_antler_month'] ?? self::DEFAULTS['hard_antler_month']),
            'hard_antler_day' => (int) ($config['hard_antler_day'] ?? self::DEFAULTS['hard_antler_day']),
        ];

        $this->assertValid($normalized);

        return $normalized;
    }

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     */
    public function assertValid(array $config): void
    {
        if (!in_array($config['frequency'], ['weekly', 'biweekly', 'monthly'], true)) {
            throw new InvalidArgumentException('Frequency must be weekly, biweekly, or monthly');
        }

        foreach (['growth_start_month', 'growth_end_month', 'hard_antler_month'] as $field) {
            if ($config[$field] < 1 || $config[$field] > 12) {
                throw new InvalidArgumentException('Month must be between 1 and 12');
            }
        }

        if ($config['hard_antler_day'] < 1 || $config['hard_antler_day'] > 31) {
            throw new InvalidArgumentException('Hard-antler day must be between 1 and 31');
        }

        if ($this->isGrowthMonth($config['hard_antler_month'], $config['growth_start_month'], $config['growth_end_month'])) {
            throw new InvalidArgumentException('Hard-antler reminder must fall outside the selected growth months');
        }
    }

    public function isGrowthMonth(int $month, int $startMonth, int $endMonth): bool
    {
        if ($startMonth <= $endMonth) {
            return $month >= $startMonth && $month <= $endMonth;
        }

        return $month >= $startMonth || $month <= $endMonth;
    }

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     */
    protected function nextGrowthAt(array $config, Carbon $after): ?Carbon
    {
        $startYear = $after->year - 1;
        $endYear = $after->year + 2;

        for ($year = $startYear; $year <= $endYear; $year++) {
            foreach ($this->growthDatesForSeason($config, $year) as $date) {
                if ($date->gt($after)) {
                    return $date;
                }
            }
        }

        return null;
    }

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     */
    protected function nextHardAntlerAt(array $config, Carbon $after): Carbon
    {
        $candidate = $this->hardAntlerAtYear($config, $after->year);

        if ($candidate->lte($after)) {
            $candidate = $this->hardAntlerAtYear($config, $after->year + 1);
        }

        return $candidate;
    }

    /**
     * @param  array{frequency:string,growth_start_month:int,growth_end_month:int,hard_antler_month:int,hard_antler_day:int}  $config
     * @return array<int, Carbon>
     */
    protected function growthDatesForSeason(array $config, int $seasonStartYear): array
    {
        $start = Carbon::create(
            $seasonStartYear,
            $config['growth_start_month'],
            1,
            self::FIRE_HOUR_UTC,
            self::FIRE_MINUTE_UTC,
            0,
            'UTC'
        );

        $endYear = $config['growth_start_month'] <= $config['growth_end_month']
            ? $seasonStartYear
            : $seasonStartYear + 1;

        $end = Carbon::create(
            $endYear,
            $config['growth_end_month'],
            1,
            self::FIRE_HOUR_UTC,
            self::FIRE_MINUTE_UTC,
            0,
            'UTC'
        )->endOfMonth()->setTime(self::FIRE_HOUR_UTC, self::FIRE_MINUTE_UTC, 0);

        $dates = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            if ($this->isGrowthMonth((int) $cursor->month, $config['growth_start_month'], $config['growth_end_month'])) {
                $dates[] = $cursor->copy();
            }

            $cursor = $this->step($cursor, $config['frequency']);
        }

        return $dates;
    }

    /**
     * @param  array{hard_antler_month:int,hard_antler_day:int}  $config
     */
    protected function hardAntlerAtYear(array $config, int $year): Carbon
    {
        $day = min(
            $config['hard_antler_day'],
            Carbon::create($year, $config['hard_antler_month'], 1, 0, 0, 0, 'UTC')->daysInMonth
        );

        return Carbon::create(
            $year,
            $config['hard_antler_month'],
            $day,
            self::FIRE_HOUR_UTC,
            self::FIRE_MINUTE_UTC,
            0,
            'UTC'
        );
    }

    protected function step(Carbon $date, string $frequency): Carbon
    {
        $next = $date->copy();

        return match ($frequency) {
            'weekly' => $next->addDays(7),
            'monthly' => $next->addMonthNoOverflow()->setTime(self::FIRE_HOUR_UTC, self::FIRE_MINUTE_UTC, 0),
            default => $next->addDays(14),
        };
    }
}
