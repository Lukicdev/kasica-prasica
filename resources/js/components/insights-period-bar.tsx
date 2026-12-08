import { Link, router } from '@inertiajs/react';
import { format, isValid, parse } from 'date-fns';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { useState } from 'react';
import type { DateRange } from 'react-day-picker';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index as insights } from '@/routes/insights';
import type {
    InsightsGranularity,
    InsightsPeriod,
    InsightsPeriodQuery,
    InsightsRange,
} from '@/types/insights';

const ranges: { value: InsightsRange; label: string }[] = [
    { value: 'this_month', label: 'This Month' },
    { value: 'last_month', label: 'Last Month' },
    { value: '6m', label: '6M' },
    { value: 'ytd', label: 'YTD' },
    { value: '1y', label: '1Y' },
    { value: '2y', label: '2Y' },
];

const granularities: { value: InsightsGranularity; label: string }[] = [
    { value: 'day', label: 'Day' },
    { value: 'week', label: 'Week' },
    { value: 'month', label: 'Month' },
    { value: 'year', label: 'Year' },
];

const activeItem =
    'data-[state=on]:bg-primary data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-primary/90';

function visit(query: InsightsPeriodQuery): void {
    router.visit(insights({ query }).url, {
        preserveScroll: true,
        preserveState: true,
    });
}

function parseDate(value: string): Date | undefined {
    const date = parse(value, 'yyyy-MM-dd', new Date());

    return isValid(date) ? date : undefined;
}

export function InsightsPeriodBar({ period }: { period: InsightsPeriod }) {
    const [customOpen, setCustomOpen] = useState(false);

    return (
        <div
            className="flex flex-wrap items-center gap-2"
            data-test="insights-period"
        >
            <Popover open={customOpen} onOpenChange={setCustomOpen}>
                <PopoverAnchor asChild>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={period.range}
                        aria-label="Period"
                        className="flex-wrap bg-background dark:bg-input/30"
                        onValueChange={(next) => {
                            if (next === 'custom') {
                                setCustomOpen(true);

                                return;
                            }

                            if (next && next !== period.range) {
                                // Leave out the granularity so the server
                                // picks the one that suits the new range.
                                visit({ range: next });
                            }
                        }}
                    >
                        {ranges.map((range) => (
                            <ToggleGroupItem
                                key={range.value}
                                value={range.value}
                                className={`px-3 ${activeItem}`}
                                data-test={`range-${range.value}`}
                            >
                                {range.label}
                            </ToggleGroupItem>
                        ))}
                        <ToggleGroupItem
                            value="custom"
                            className={`px-3 ${activeItem}`}
                            data-test="range-custom"
                            onClick={() => {
                                if (period.range === 'custom') {
                                    setCustomOpen(true);
                                }
                            }}
                        >
                            Custom range
                        </ToggleGroupItem>
                    </ToggleGroup>
                </PopoverAnchor>
                <PopoverContent className="w-auto p-0" align="end">
                    {customOpen ? (
                        <CustomRange
                            period={period}
                            onApply={(from, to) => {
                                setCustomOpen(false);
                                visit({ range: 'custom', from, to });
                            }}
                            onCancel={() => setCustomOpen(false)}
                        />
                    ) : null}
                </PopoverContent>
            </Popover>

            <nav
                aria-label="Period navigation"
                className="inline-flex w-fit items-center gap-1 rounded-md border border-input bg-background p-0.5 shadow-xs dark:bg-input/30"
            >
                <Button asChild variant="ghost" size="icon" className="size-8">
                    <Link
                        href={insights({ query: period.previous })}
                        preserveScroll
                        preserveState
                        aria-label="Previous period"
                        data-test="previous-period"
                    >
                        <ChevronLeftIcon />
                    </Link>
                </Button>
                <span
                    className="min-w-36 px-2 text-center text-sm font-semibold tabular-nums"
                    data-test="period-label"
                >
                    {period.label}
                </span>
                {period.next ? (
                    <Button
                        asChild
                        variant="ghost"
                        size="icon"
                        className="size-8"
                    >
                        <Link
                            href={insights({ query: period.next })}
                            preserveScroll
                            preserveState
                            aria-label="Next period"
                            data-test="next-period"
                        >
                            <ChevronRightIcon />
                        </Link>
                    </Button>
                ) : (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        disabled
                        aria-label="Next period"
                        data-test="next-period"
                    >
                        <ChevronRightIcon />
                    </Button>
                )}
            </nav>

            <ToggleGroup
                type="single"
                variant="outline"
                value={period.by}
                aria-label="Group by"
                className="bg-background dark:bg-input/30"
                onValueChange={(next) => {
                    if (next && next !== period.by) {
                        visit({ ...period.query, by: next });
                    }
                }}
            >
                {granularities.map((granularity) => (
                    <ToggleGroupItem
                        key={granularity.value}
                        value={granularity.value}
                        aria-label={granularity.label}
                        title={granularity.label}
                        className={`w-9 ${activeItem}`}
                        data-test={`by-${granularity.value}`}
                    >
                        {granularity.label[0]}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
        </div>
    );
}

function CustomRange({
    period,
    onApply,
    onCancel,
}: {
    period: InsightsPeriod;
    onApply: (from: string, to: string) => void;
    onCancel: () => void;
}) {
    const today = new Date();
    const [range, setRange] = useState<DateRange | undefined>(() =>
        period.range === 'custom'
            ? { from: parseDate(period.from), to: parseDate(period.to) }
            : undefined,
    );

    return (
        <div className="flex flex-col">
            <Calendar
                mode="range"
                numberOfMonths={2}
                selected={range}
                onSelect={setRange}
                defaultMonth={range?.from ?? parseDate(period.from)}
                endMonth={today}
                disabled={{ after: today }}
            />
            <div className="flex items-center justify-between gap-2 border-t p-3">
                <span className="text-sm text-muted-foreground">
                    {range?.from
                        ? `${format(range.from, 'MMM d, yyyy')} – ${
                              range.to ? format(range.to, 'MMM d, yyyy') : '…'
                          }`
                        : 'Pick a start and end date'}
                </span>
                <div className="flex gap-2">
                    <Button variant="ghost" size="sm" onClick={onCancel}>
                        Cancel
                    </Button>
                    <Button
                        size="sm"
                        disabled={!range?.from}
                        data-test="apply-custom-range"
                        onClick={() => {
                            if (range?.from) {
                                onApply(
                                    format(range.from, 'yyyy-MM-dd'),
                                    format(
                                        range.to ?? range.from,
                                        'yyyy-MM-dd',
                                    ),
                                );
                            }
                        }}
                    >
                        Apply
                    </Button>
                </div>
            </div>
        </div>
    );
}
