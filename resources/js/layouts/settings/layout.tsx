import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { show as showMailbox } from '@/actions/App/Modules/Communications/Http/Controllers/MailboxController';
import Heading from '@/components/heading';
import { PageTransition } from '@/components/page-transition';
import { PillNav } from '@/components/pill-nav';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editNotifications } from '@/routes/notifications/preferences';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

/** Shown only to users who may connect a mailbox (`ConnectMailbox`). */
const mailboxItem: NavItem = {
    title: 'Mailbox',
    href: showMailbox(),
    icon: null,
};

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
    {
        title: 'Notifications',
        href: editNotifications(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { component, props } = usePage();
    const { auth } = props;
    const items = auth.permissions?.includes('communications.mailbox.connect')
        ? [...sidebarNavItems, mailboxItem]
        : sidebarNavItems;

    const active = items.find(({ href }) => isCurrentOrParentUrl(href));

    return (
        <div className="px-4 py-5 md:px-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <PillNav
                label="Settings"
                items={items}
                current={active?.href ?? null}
                className="mb-6"
            />

            <PageTransition id={component} skipsFirst className="max-w-3xl">
                <section className="space-y-10 panel p-5 md:p-8">
                    {children}
                </section>
            </PageTransition>
        </div>
    );
}
