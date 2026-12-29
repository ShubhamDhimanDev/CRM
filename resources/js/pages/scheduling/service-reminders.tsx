import { Head, router } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Scheduling/Http/Controllers/ServiceReminderController';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import { FilterPills } from '@/components/filter-pills';
import Heading from '@/components/heading';
import { ServiceReminderList } from '@/components/scheduling/service-reminder-list';
import type { ServiceRemindersPageProps } from '@/types';

const lists: { value: ServiceRemindersPageProps['show']; label: string }[] = [
    { value: 'due', label: 'Due soon' },
    { value: 'later', label: 'Later' },
    { value: 'closed', label: 'Closed' },
];

/** The next services of the customers a user looks after (DES-0028). */
export default function ServiceReminders({
    show,
    dueWithinDays,
    reminders,
}: ServiceRemindersPageProps) {
    const empty = {
        due: `Nothing is due within ${dueWithinDays} days`,
        later: 'Nothing is planned for later',
        closed: 'No reminder was closed yet',
    }[show];

    return (
        <>
            <Head title="Service reminders" />
            <div className="w-full max-w-5xl space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Service reminders"
                    description={`What is due for its next service, with everything overdue or due within ${dueWithinDays} days first.`}
                />
                <FilterPills
                    label="Which reminders"
                    options={lists}
                    value={show}
                    onChange={(value) =>
                        router.get(
                            index({ query: { show: value } }),
                            {},
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                />
                {reminders.data.length === 0 ? (
                    <EmptyState
                        title={empty}
                        description="After a job the next service is planned by itself. You can also add one on the page of a contact."
                    />
                ) : (
                    <ServiceReminderList
                        reminders={reminders.data}
                        showsContact
                    />
                )}
                <CursorPagination
                    page={reminders}
                    label="Pages of service reminders"
                    newerLabel="Previous"
                    olderLabel="Next"
                />
            </div>
        </>
    );
}

ServiceReminders.layout = {
    breadcrumbs: [{ title: 'Service reminders', href: index() }],
};
