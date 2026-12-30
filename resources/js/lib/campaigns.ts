import type { CampaignStatus } from '@/types';

/** The look of the badge that names the state of a campaign. */
export function campaignBadge(
    status: CampaignStatus,
): 'default' | 'secondary' | 'outline' {
    if (status === 'sending') {
        return 'default';
    }

    return status === 'draft' ? 'outline' : 'secondary';
}

/** A moment on the clock of the business, whose timezone campaigns use. */
export function formatMoment(moment: string, timezone: string): string {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(new Date(moment));
}

export function customers(count: number): string {
    return count === 1 ? '1 customer' : `${count.toLocaleString()} customers`;
}

/** How long the emails take at the pace of the settings. */
export function sendingTime(emails: number, emailsPerHour: number): string {
    const minutes = Math.max(1, Math.ceil((emails / emailsPerHour) * 60));

    if (minutes < 60) {
        return minutes === 1 ? 'about a minute' : `about ${minutes} minutes`;
    }

    const hours = Math.ceil(minutes / 60);

    return hours === 1 ? 'about an hour' : `about ${hours} hours`;
}
