import { useHttp } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { audience as audienceRoute } from '@/actions/App/Modules/Communications/Http/Controllers/Admin/EmailCampaignController';
import type { FilterQuery } from '@/lib/list-state';
import { filterQuery } from '@/lib/list-state';
import type {
    ActiveListFilter,
    CampaignAudience,
    MessageChannel,
} from '@/types';

/** Who gets a campaign, counted again whenever its filters change. */
export function useCampaignAudience(
    initial: CampaignAudience,
    channel: MessageChannel,
) {
    const [audience, setAudience] = useState(initial);
    const [status, setStatus] = useState<'current' | 'counting' | 'failed'>(
        'current',
    );
    const request = useHttp<Record<string, never>, CampaignAudience>({});
    const latest = useRef(0);

    function count(filters: ActiveListFilter[]) {
        const number = ++latest.current;
        const query: { channel: MessageChannel; filters: FilterQuery[] } = {
            channel,
            filters: filters.map(filterQuery),
        };

        setStatus('counting');
        request.transform(() => query);
        request
            .submit(audienceRoute(), {
                onSuccess: (found) => {
                    // An older, slower answer must not replace a newer one.
                    if (latest.current === number) {
                        setAudience(found);
                        setStatus('current');
                    }
                },
                onError: () => {
                    if (latest.current === number) {
                        setStatus('failed');
                    }
                },
            })
            .catch(() => {
                if (latest.current === number) {
                    setStatus('failed');
                }
            });
    }

    return { audience, status, count };
}
