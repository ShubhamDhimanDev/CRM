import { Braces } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import { FormField } from '@/components/admin/form-field';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';
import type { MergeFieldGroup } from '@/types';

type Props = {
    id: string;
    label: string;
    description?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
    mergeFields: MergeFieldGroup[];
    isMultiline?: boolean;
    isReadOnly: boolean;
};

/**
 * A text with merge tags. The menu puts a tag where the cursor is and takes
 * the focus back there.
 */
export function MergeTextField({
    id,
    label,
    description,
    error,
    value,
    onChange,
    mergeFields,
    isMultiline = false,
    isReadOnly,
}: Props) {
    const control = useRef<HTMLInputElement | HTMLTextAreaElement>(null);
    /** Until then the browser has no cursor, and a tag goes to the end. */
    const hadFocus = useRef(false);
    const caret = useRef<number | null>(null);

    function insert(tag: string) {
        const start = hadFocus.current
            ? (control.current?.selectionStart ?? value.length)
            : value.length;
        const end = hadFocus.current
            ? (control.current?.selectionEnd ?? start)
            : start;

        hadFocus.current = true;
        caret.current = start + tag.length;
        onChange(value.slice(0, start) + tag + value.slice(end));
    }

    const props = {
        ...controlProps(id, error),
        value,
        readOnly: isReadOnly,
        onFocus: () => {
            hadFocus.current = true;
        },
    };

    return (
        <FormField
            id={id}
            label={label}
            description={description}
            error={error}
        >
            {isMultiline ? (
                <Textarea
                    {...props}
                    ref={(element) => {
                        control.current = element;
                    }}
                    onChange={(event) => onChange(event.target.value)}
                    className="min-h-64"
                />
            ) : (
                <Input
                    {...props}
                    ref={(element) => {
                        control.current = element;
                    }}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="justify-self-start"
                        disabled={isReadOnly}
                    >
                        <Braces aria-hidden="true" />
                        Insert a field
                        <span className="sr-only"> into {label}</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="start"
                    className="max-h-(--radix-dropdown-menu-content-available-height) overflow-y-auto"
                    onCloseAutoFocus={(event) => {
                        if (caret.current === null) {
                            return;
                        }

                        event.preventDefault();
                        control.current?.focus();
                        control.current?.setSelectionRange(
                            caret.current,
                            caret.current,
                        );
                        caret.current = null;
                    }}
                >
                    {mergeFields.map((group) => (
                        <DropdownMenuGroup
                            key={group.label}
                            aria-label={group.label}
                        >
                            <DropdownMenuLabel>{group.label}</DropdownMenuLabel>
                            {group.fields.map((field) => (
                                <DropdownMenuItem
                                    key={field.tag}
                                    onSelect={() => insert(field.tag)}
                                >
                                    {field.label}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuGroup>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </FormField>
    );
}
