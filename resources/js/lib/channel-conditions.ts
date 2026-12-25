import type { ChannelConditions, ListOption } from '@/types';

/** The conditions of a channel rule in words, such as "utm_medium is cpc". */
export function describeConditions(
    conditions: ChannelConditions,
    sourceTypes: ListOption[],
): string[] {
    const lists: [string, string[] | undefined][] = [
        ['Click ID', conditions.click_ids],
        ['utm_medium is', conditions.utm_medium],
        ['utm_source is', conditions.utm_source],
        ['Came from', conditions.referrer_domains],
        [
            'Source is',
            conditions.source_types?.map(
                (type) =>
                    sourceTypes.find(({ value }) => value === type)?.label ??
                    type,
            ),
        ],
    ];
    const described = lists.flatMap(([label, values]) =>
        values && values.length > 0 ? [`${label} ${values.join(', ')}`] : [],
    );

    if (conditions.has_referrer !== undefined) {
        described.push(
            conditions.has_referrer
                ? 'Came from another website'
                : 'Did not come from another website',
        );
    }

    if (conditions.has_utm !== undefined) {
        described.push(
            conditions.has_utm ? 'Has campaign tags' : 'No campaign tags',
        );
    }

    return described;
}
