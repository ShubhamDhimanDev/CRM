import { Link } from '@inertiajs/react';
import { ArrowUpRight, Check } from 'lucide-react';
import { index } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { formatTime } from '@/lib/format-time';
import type { ScheduledTask } from '@/types';

/** The track has room for a few; the tasks page has them all. */
const SHOWN = 4;

type Props = { schedule: { now: string; schedule: ScheduledTask[] } };

/**
 * Today's timed tasks along a track in the top bar, with a mark where the
 * day is now. The last one that has passed stays, so the mark has a place.
 */
export function DaySchedule({ schedule: { now, schedule } }: Props) {
    const passed = schedule.filter(({ time }) => time < now).length;
    const start = Math.max(0, Math.min(passed - 1, schedule.length - SHOWN));
    const shown = schedule.slice(start, start + SHOWN);
    const hidden = schedule.length - shown.length;

    return (
        <div className="hidden min-w-0 flex-1 animate-rise-in items-center gap-1.5 lg:flex">
            <ol
                aria-label="Today's schedule"
                className="flex h-11 min-w-0 flex-1 items-center gap-1 overflow-hidden rounded-full bg-brand-accent px-1.5 text-sm text-brand-accent-foreground"
            >
                {shown.map(({ id, title, time }, position) => (
                    <li
                        key={id}
                        className="flex min-w-0 flex-1 items-center gap-2 max-xl:nth-[n+4]:hidden"
                    >
                        {start + position === passed && <NowMark now={now} />}
                        <span className="flex h-8 min-w-0 flex-1 items-center gap-2 rounded-full bg-card pr-3 pl-1 text-card-foreground">
                            <span className="flex h-6 shrink-0 items-center gap-1 rounded-full bg-muted px-2 text-xs whitespace-nowrap tabular-nums">
                                {time < now && (
                                    <Check
                                        aria-hidden="true"
                                        className="size-3"
                                    />
                                )}
                                <time dateTime={time}>{formatTime(time)}</time>
                            </span>
                            <span className="truncate">{title}</span>
                        </span>
                    </li>
                ))}
                {passed >= start + shown.length && (
                    <li className="shrink-0">
                        <NowMark now={now} />
                    </li>
                )}
            </ol>
            <Link
                href={index()}
                aria-label={
                    hidden > 0 ? `My tasks, ${hidden} more today` : 'My tasks'
                }
                className="flex size-10 shrink-0 items-center justify-center rounded-full bg-topbar-chip outline-none hover:bg-topbar-chip/70 focus-visible:ring-[3px] focus-visible:ring-ring/60"
            >
                <ArrowUpRight aria-hidden="true" className="size-4" />
            </Link>
        </div>
    );
}

function NowMark({ now }: { now: string }) {
    return (
        <span className="flex h-7 shrink-0 items-center rounded-full bg-topbar px-2.5 text-xs font-medium whitespace-nowrap text-topbar-foreground tabular-nums">
            <span className="sr-only">Now: </span>
            {formatTime(now)}
        </span>
    );
}
