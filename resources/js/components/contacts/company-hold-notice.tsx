import { CircleAlert } from 'lucide-react';

/** Says that a company is on hold, and why. */
export function CompanyHoldNotice({ reason }: { reason: string | null }) {
    return (
        <p className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <CircleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <span className="min-w-0 break-words">
                This company is on hold{reason ? `: ${reason}` : '.'}
            </span>
        </p>
    );
}
