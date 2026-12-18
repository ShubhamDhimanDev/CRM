import { usePage } from '@inertiajs/react';
import type { Brand } from '@/types';

/**
 * The install's brand from the shared `brand` prop (TASK-0022): name,
 * image URLs and colours. Never hard-code a brand value; read it here.
 */
export function useBrand(): Brand {
    return usePage().props.brand;
}
