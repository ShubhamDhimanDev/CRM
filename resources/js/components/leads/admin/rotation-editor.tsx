import { X } from 'lucide-react';
import { MoveButtons } from '@/components/admin/move-buttons';
import { SelectField } from '@/components/admin/select-field';
import { Button } from '@/components/ui/button';
import { optionNames, optionsWith } from '@/lib/assignment-options';
import { moveItem } from '@/lib/move-item';
import type { AssignmentOption } from '@/types';

type Props = {
    people: AssignmentOption[];
    /** User ids in the order they take turns. */
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
};

/** The users who take turns: who, and in which order. */
export function RotationEditor({ people, value, onChange, error }: Props) {
    const names = optionNames(people, value, 'deactivated');
    const others = optionsWith(people, []).filter(
        (person) => !value.includes(person.value),
    );

    return (
        <div className="grid gap-3">
            {value.length > 0 && (
                <ol className="space-y-1" aria-label="Users who take turns">
                    {value.map((userId, position) => (
                        <li
                            key={userId}
                            className="flex items-center gap-2 rounded-full border border-input py-0.5 pr-0.5 pl-3.5 text-sm"
                        >
                            <span className="min-w-0 flex-1 break-words">
                                {position + 1}. {names[position]}
                            </span>
                            {value.length > 1 && (
                                <MoveButtons
                                    label={names[position]}
                                    position={position}
                                    count={value.length}
                                    onMove={(target) =>
                                        onChange(
                                            moveItem(value, position, target),
                                        )
                                    }
                                />
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-8 shrink-0"
                                aria-label={`Remove ${names[position]}`}
                                onClick={() =>
                                    onChange(
                                        value.filter(
                                            (chosen) => chosen !== userId,
                                        ),
                                    )
                                }
                            >
                                <X aria-hidden="true" />
                            </Button>
                        </li>
                    ))}
                </ol>
            )}
            <SelectField
                id="rule-users"
                label="Add a user"
                description="Each new lead goes to the next user in this order. Deactivated users are skipped."
                options={others}
                value={null}
                onChange={(userId) => {
                    if (userId !== null) {
                        onChange([...value, userId]);
                    }
                }}
                placeholder={
                    others.length > 0 ? 'Choose a user' : 'Everybody is added'
                }
                error={error}
            />
        </div>
    );
}
