<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The window the insights charts cover, and how finely they are bucketed.
 *
 * A preset range is anchored on a date, today unless the page address says
 * otherwise, so the previous and next arrows move the whole window by its
 * own length. Nothing after today is shown, so the last bucket stops there.
 */
final readonly class InsightsPeriod
{
    public const array RANGES = ['this_month', 'last_month', '6m', 'ytd', '1y', '2y', 'custom'];

    public const array GRANULARITIES = ['day', 'week', 'month', 'year'];

    public const string DEFAULT_RANGE = '1y';

    private const int MAX_CUSTOM_YEARS = 10;

    private function __construct(
        public string $range,
        public string $by,
        private CarbonImmutable $anchor,
        public CarbonImmutable $from,
        private CarbonImmutable $end,
        public CarbonImmutable $to,
        private CarbonImmutable $today,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public static function fromQuery(array $query, ?CarbonImmutable $today = null): self
    {
        $today ??= CarbonImmutable::today();
        $range = self::pick($query['range'] ?? null, self::RANGES) ?? self::DEFAULT_RANGE;
        $by = self::pick($query['by'] ?? null, self::GRANULARITIES);

        if ($range === 'custom') {
            $from = self::date($query['from'] ?? null);
            $to = self::date($query['to'] ?? null);

            if ($from === null || $to === null || $from->greaterThan($today)) {
                $range = self::DEFAULT_RANGE;
            } else {
                if ($from->greaterThan($to)) {
                    [$from, $to] = [$to, $from];
                }

                if ($from->lessThan($to->subYears(self::MAX_CUSTOM_YEARS))) {
                    $from = $to->subYears(self::MAX_CUSTOM_YEARS);
                }

                return new self($range, $by ?? self::defaultGranularity($from, $to), $to, $from, $to, $to->min($today), $today);
            }
        }

        $anchor = self::date($query['date'] ?? null) ?? $today;

        if ($anchor->greaterThan($today)) {
            $anchor = $today;
        }

        [$from, $end] = self::window($range, $anchor, $today);

        return new self($range, $by ?? self::defaultGranularity($from, $end), $anchor, $from, $end, $end->min($today), $today);
    }

    /**
     * @return array{
     *     range: string,
     *     by: string,
     *     from: string,
     *     to: string,
     *     label: string,
     *     query: array<string, string>,
     *     previous: array<string, string>,
     *     next: array<string, string>|null
     * }
     */
    public function toArray(): array
    {
        return [
            'range' => $this->range,
            'by' => $this->by,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'label' => $this->label(),
            'query' => $this->query(),
            'previous' => $this->previousQuery(),
            'next' => $this->nextQuery(),
        ];
    }

    /**
     * Buckets from the first day to the last, each cut to the window.
     *
     * @return list<array{key: string, start: CarbonImmutable, end: CarbonImmutable, label: string, short_label: string}>
     */
    public function buckets(): array
    {
        $buckets = [];
        $cursor = $this->bucketStart($this->from);
        $index = 0;

        while ($cursor->lessThanOrEqualTo($this->to)) {
            $next = $this->bucketNext($cursor);
            $buckets[] = [
                'key' => $this->bucketKey($cursor),
                'start' => $cursor->max($this->from),
                'end' => $next->subDay()->min($this->to),
                'label' => $this->bucketLabel($cursor),
                'short_label' => $this->bucketShortLabel($cursor, $index),
            ];
            $cursor = $next;
            $index++;
        }

        return $buckets;
    }

    /**
     * The bucket a day falls into, matching the keys from buckets().
     */
    public function bucketKey(CarbonImmutable $date): string
    {
        return match ($this->by) {
            'day' => $date->toDateString(),
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
            'month' => $date->format('Y-m'),
            default => $date->format('Y'),
        };
    }

    public function label(): string
    {
        $from = $this->from;
        $end = $this->range === 'custom' ? $this->to : $this->end;
        $wholeMonths = $from->day === 1 && $end->isLastOfMonth();

        if (in_array($this->range, ['ytd', 'custom'], true) && $wholeMonths && $from->month === 1 && $end->month === 12 && $from->year === $end->year) {
            return $from->format('Y');
        }

        if ($wholeMonths) {
            if ($from->format('Y-m') === $end->format('Y-m')) {
                return $from->format('F Y');
            }

            return $from->year === $end->year
                ? $from->format('M').' – '.$end->format('M Y')
                : $from->format('M Y').' – '.$end->format('M Y');
        }

        if ($from->isSameDay($end)) {
            return $from->format('M j, Y');
        }

        return $from->year === $end->year
            ? $from->format('M j').' – '.$end->format('M j, Y')
            : $from->format('M j, Y').' – '.$end->format('M j, Y');
    }

    /**
     * @return array<string, string>
     */
    private function query(): array
    {
        if ($this->range === 'custom') {
            return $this->customQuery($this->from, $this->end);
        }

        return $this->presetQuery($this->anchor);
    }

    /**
     * @return array<string, string>
     */
    private function previousQuery(): array
    {
        if ($this->range === 'custom') {
            $days = (int) $this->from->diffInDays($this->end) + 1;

            return $this->customQuery($this->from->subDays($days), $this->from->subDay());
        }

        return $this->presetQuery($this->shift(-1));
    }

    /**
     * @return array<string, string>|null
     */
    private function nextQuery(): ?array
    {
        if ($this->range === 'custom') {
            if ($this->end->greaterThanOrEqualTo($this->today)) {
                return null;
            }

            $days = (int) $this->from->diffInDays($this->end) + 1;

            return $this->customQuery($this->end->addDay(), $this->end->addDays($days));
        }

        $anchor = $this->shift(1)->min($this->today);
        [$from] = self::window($this->range, $anchor, $this->today);

        return $from->greaterThan($this->from) ? $this->presetQuery($anchor) : null;
    }

    private function shift(int $direction): CarbonImmutable
    {
        if ($this->range === 'ytd') {
            return $this->anchor->addYearsNoOverflow($direction)->endOfYear()->startOfDay();
        }

        $months = match ($this->range) {
            '6m' => 6,
            '1y' => 12,
            '2y' => 24,
            default => 1,
        };

        return $this->anchor->startOfMonth()->addMonthsNoOverflow($direction * $months);
    }

    /**
     * @return array<string, string>
     */
    private function presetQuery(CarbonImmutable $anchor): array
    {
        $query = ['range' => $this->range];

        if (! $anchor->isSameDay($this->today)) {
            $query['date'] = $anchor->toDateString();
        }

        $query['by'] = $this->by;

        return $query;
    }

    /**
     * @return array<string, string>
     */
    private function customQuery(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'range' => 'custom',
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'by' => $this->by,
        ];
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private static function window(string $range, CarbonImmutable $anchor, CarbonImmutable $today): array
    {
        $month = $anchor->startOfMonth();

        return match ($range) {
            'this_month' => [$month, $month->endOfMonth()->startOfDay()],
            'last_month' => [$month->subMonthNoOverflow(), $month->subDay()],
            '6m' => [$month->subMonthsNoOverflow(5), $month->endOfMonth()->startOfDay()],
            '2y' => [$month->subMonthsNoOverflow(23), $month->endOfMonth()->startOfDay()],
            'ytd' => [
                $anchor->startOfYear(),
                $anchor->year === $today->year ? $anchor : $anchor->endOfYear()->startOfDay(),
            ],
            default => [$month->subMonthsNoOverflow(11), $month->endOfMonth()->startOfDay()],
        };
    }

    /**
     * Days for a month or less, weeks up to about half a year, months beyond.
     */
    private static function defaultGranularity(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $days = (int) $from->diffInDays($to) + 1;

        return match (true) {
            $days <= 31 => 'day',
            $days <= 186 => 'week',
            $days <= 366 * 5 => 'month',
            default => 'year',
        };
    }

    private function bucketStart(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this->by) {
            'day' => $date,
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $date->startOfMonth(),
            default => $date->startOfYear(),
        };
    }

    private function bucketNext(CarbonImmutable $start): CarbonImmutable
    {
        return match ($this->by) {
            'day' => $start->addDay(),
            'week' => $start->addWeek(),
            'month' => $start->addMonthNoOverflow(),
            default => $start->addYear(),
        };
    }

    private function bucketLabel(CarbonImmutable $start): string
    {
        return match ($this->by) {
            'day' => $start->format('F j, Y'),
            'week' => 'Week of '.$start->format('F j, Y'),
            'month' => $start->format('F Y'),
            default => $start->format('Y'),
        };
    }

    private function bucketShortLabel(CarbonImmutable $start, int $index): string
    {
        return match ($this->by) {
            'day', 'week' => $start->format('M j'),
            'month' => $start->format($index === 0 || $start->month === 1 ? 'M Y' : 'M'),
            default => $start->format('Y'),
        };
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }
}
