import { usePage } from '@inertiajs/react';
import type { InstallCurrency } from '@/types';

/** The install's currency from the shared `currency` prop; null until it is set. */
export function useCurrency(): InstallCurrency | null {
    return usePage().props.currency ?? null;
}
