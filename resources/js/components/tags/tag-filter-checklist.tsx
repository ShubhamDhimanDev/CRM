import { useEffect, useEffectEvent, useState } from 'react';
import { OptionChecklist } from '@/components/option-checklist';
import { useTagSuggestions } from '@/hooks/use-tag-suggestions';
import type { ListOption } from '@/types';

type Props = {
    label: string;
    /** The names of the tags already in the filter. */
    knownTags: ListOption[];
    /** Tag ids. */
    value: string[];
    onChange: (value: string[]) => void;
};

/**
 * The tags of a filter. An install can have thousands, so they are found on
 * the server; the chosen ones always stay in sight.
 */
export function TagFilterChecklist({
    label,
    knownTags,
    value,
    onChange,
}: Props) {
    const { tags, search } = useTagSuggestions();
    const [chosen, setChosen] = useState(
        knownTags.filter((tag) => value.includes(tag.value)),
    );
    const showFirstTags = useEffectEvent(() => search(''));

    useEffect(() => showFirstTags(), []);

    const found = tags
        .map(({ id, name }) => ({ value: String(id), label: name }))
        .filter((tag) => !chosen.some((other) => other.value === tag.value));
    const options = [...chosen, ...found];

    return (
        <OptionChecklist
            options={options}
            label={label}
            value={value}
            onChange={(next) => {
                setChosen(
                    options.filter(
                        (option) =>
                            next.includes(option.value) ||
                            chosen.includes(option),
                    ),
                );
                onChange(next);
            }}
            onSearch={search}
        />
    );
}
