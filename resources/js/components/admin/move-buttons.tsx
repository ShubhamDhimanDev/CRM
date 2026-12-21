import { ArrowDown, ArrowUp } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';

type Props = {
    /** What moves, for screen readers: "Move Colour up". */
    label: string;
    position: number;
    count: number;
    /** Called with the new position. */
    onMove: (position: number) => void;
};

/**
 * Moves a row up or down in a list. Give the row a `key` that moves with it:
 * the browser drops the focus of a row that changes place, so the pressed
 * button takes it back. At the ends the buttons stay focusable.
 */
export function MoveButtons({ label, position, count, onMove }: Props) {
    const pressed = useRef<HTMLButtonElement | null>(null);

    useEffect(() => {
        pressed.current?.focus();
        pressed.current = null;
    }, [position]);

    return (
        <div className="flex shrink-0">
            {[
                { direction: 'up', target: position - 1, Icon: ArrowUp },
                { direction: 'down', target: position + 1, Icon: ArrowDown },
            ].map(({ direction, target, Icon }) => {
                const isPossible = target >= 0 && target < count;

                return (
                    <Button
                        key={direction}
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8 aria-disabled:opacity-40"
                        aria-label={`Move ${label} ${direction}`}
                        aria-disabled={!isPossible}
                        onClick={(event) => {
                            if (isPossible) {
                                pressed.current = event.currentTarget;
                                onMove(target);
                            }
                        }}
                    >
                        <Icon aria-hidden="true" />
                    </Button>
                );
            })}
        </div>
    );
}
