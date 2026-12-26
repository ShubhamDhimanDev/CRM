import { LogRow } from '@/components/automation/admin/log-row';
import type { AutomationLogRow } from '@/types';

type Props = { steps: AutomationLogRow[]; timezone: string; locale: string };

/** What the automation rules will still do for a deal, the next step first. */
export function ScheduledStepsPanel({ steps, timezone, locale }: Props) {
    const timeFormat = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    });

    return (
        <ul className="space-y-2">
            {steps.map((step) => (
                <LogRow key={step.id} row={step} timeFormat={timeFormat} />
            ))}
        </ul>
    );
}
