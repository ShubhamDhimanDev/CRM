import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { NewDealDialog } from '@/components/pipelines/deals/new-deal-dialog';
import { Button } from '@/components/ui/button';

type Props = Omit<
    ComponentProps<typeof NewDealDialog>,
    'onClose' | 'onReturnFocus'
>;

/** Opens the form for a new deal; show it to users who may add deals. */
export function NewDealButton(props: Props) {
    const [isOpen, setIsOpen] = useState(false);
    const button = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Button ref={button} onClick={() => setIsOpen(true)}>
                <Plus aria-hidden="true" />
                Add {props.labels.singular.toLowerCase()}
            </Button>
            {isOpen && (
                <NewDealDialog
                    {...props}
                    onClose={() => setIsOpen(false)}
                    onReturnFocus={() => button.current?.focus()}
                />
            )}
        </>
    );
}
