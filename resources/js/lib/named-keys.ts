/** An entry of a settings list: records store the key, people see the label. */
type NamedKey = { key: string; label: string };

/** A row of such a list in a form; the key of a new one is made on saving. */
export type NamedKeyRow<TEntry extends NamedKey> = Omit<TEntry, 'key'> & {
    /** Stays with the row while it moves. */
    id: string;
    key: string | null;
};

export function namedKeyRows<TEntry extends NamedKey>(
    entries: TEntry[],
): NamedKeyRow<TEntry>[] {
    return entries.map((entry) => ({ ...entry, id: entry.key }));
}

/** "Site visit" as "site_visit"; `fallback` when no plain letter is left. */
function keyOf(label: string, fallback: string): string {
    const key = label
        .normalize('NFKD')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^[^a-z]+|_+$/g, '')
        .slice(0, 24)
        .replace(/_+$/, '');

    return key === '' ? fallback : key;
}

/**
 * The rows as the server takes them. A key never changes once it is saved; a
 * new one is made from the label, with a number when it is taken.
 */
export function namedKeyEntries<TEntry extends NamedKey>(
    rows: NamedKeyRow<TEntry>[],
    fallback: string,
): Record<string, unknown>[] {
    const taken = new Set(rows.flatMap(({ key }) => (key ? [key] : [])));

    return rows.map(({ id: _id, key: saved, ...entry }) => {
        if (saved) {
            return { ...entry, key: saved };
        }

        const base = keyOf(entry.label, fallback);
        let key = base;

        for (let number = 2; taken.has(key); number++) {
            key = `${base}_${number}`;
        }

        taken.add(key);

        return { ...entry, key };
    });
}
