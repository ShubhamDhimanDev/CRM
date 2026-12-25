import { useTypedSearch } from '@/hooks/use-typed-search';
import type { SearchStatus } from '@/hooks/use-typed-search';
import { search as searchRoute } from '@/routes/platform';
import type { SearchGroup } from '@/types';

export type UseQuickSearchReturn = {
    text: string;
    /** The results of the last answered search, while a newer one runs too. */
    groups: SearchGroup[];
    status: SearchStatus;
    search: (text: string) => void;
};

/**
 * Searches while the user types (DES-0007): every record type, or only the
 * one named, such as `contacts.contact`.
 */
export function useQuickSearch(only?: string): UseQuickSearchReturn {
    const { response, ...search } = useTypedSearch<{ groups: SearchGroup[] }>(
        (term) => searchRoute({ query: { term, only } }),
    );

    return { ...search, groups: response?.groups ?? [] };
}
