import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    reply,
    templates as templatesRoute,
} from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { chat as draftAnswer } from '@/actions/App/Modules/Ai/Http/Controllers/ReplyDraftController';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { DraftReply } from '@/components/ai/draft-reply';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useLoaded } from '@/hooks/use-loaded';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { ChatDetails, ChatTemplatesResponse } from '@/types';

const until = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

/**
 * Answers a customer: any text while the app allows it, else one of the
 * templates Meta approved, if the app has them.
 */
export function ChatComposer({ chat }: { chat: ChatDetails }) {
    const [wantsTemplate, setWantsTemplate] = useState(false);

    if (!chat.isConnected) {
        return (
            <p className="text-sm text-muted-foreground">
                The account this chat was written to is not connected any more,
                so you cannot answer here.
            </p>
        );
    }

    if (chat.windowEndsAt === null && !chat.hasTemplates) {
        return (
            <p className="text-sm text-muted-foreground">
                The customer last wrote more than 24 hours ago. {chat.app} takes
                no answer until they write again. If you have their number or
                address, call or email them.
            </p>
        );
    }

    if (chat.windowEndsAt === null || wantsTemplate) {
        return (
            <TemplateForm
                chatId={chat.id}
                isOnlyWay={chat.windowEndsAt === null}
                onCancel={() => setWantsTemplate(false)}
            />
        );
    }

    return (
        <TextForm
            chatId={chat.id}
            textMax={chat.textMax ?? undefined}
            hasTemplates={chat.hasTemplates}
            windowEndsAt={chat.windowEndsAt}
            onWantsTemplate={() => setWantsTemplate(true)}
        />
    );
}

function TextForm({
    chatId,
    textMax,
    hasTemplates,
    windowEndsAt,
    onWantsTemplate,
}: {
    chatId: number;
    textMax: number | undefined;
    hasTemplates: boolean;
    windowEndsAt: string;
    onWantsTemplate: () => void;
}) {
    // The same key for every try, so a repeated click sends one message.
    const form = useForm(() => ({
        key: crypto.randomUUID() as string,
        text: '',
    }));
    const error =
        form.errors.text ??
        fieldError(form.errors, 'chat') ??
        fieldError(form.errors, 'key');

    function submit(event?: FormEvent) {
        event?.preventDefault();

        if (form.processing || form.data.text.trim() === '') {
            return;
        }

        form.submit(reply(chatId), {
            preserveScroll: true,
            preserveState: true,
            only: ['list', 'chat', 'errors'],
            onSuccess: () =>
                form.setData({ key: crypto.randomUUID(), text: '' }),
        });
    }

    return (
        <form onSubmit={submit} className="space-y-2">
            <Label htmlFor="chat-text" className="sr-only">
                Your message
            </Label>
            <Textarea
                {...controlProps('chat-text', error)}
                aria-describedby="chat-text-description chat-text-error"
                rows={3}
                maxLength={textMax}
                placeholder="Write a message"
                value={form.data.text}
                onChange={(event) => form.setData('text', event.target.value)}
                onKeyDown={(event) => {
                    if (
                        event.key === 'Enter' &&
                        (event.ctrlKey || event.metaKey)
                    ) {
                        submit();
                    }
                }}
            />
            <InputError id="chat-text-error" message={error} />
            <DraftReply
                route={draftAnswer(chatId)}
                text={form.data.text}
                onChange={(text) => form.setData('text', text)}
            />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p
                    id="chat-text-description"
                    className="text-xs text-muted-foreground"
                >
                    You can write freely until{' '}
                    {until.format(new Date(windowEndsAt))}.
                    {hasTemplates && ' Meta may charge for messages.'}
                </p>
                <div className="flex gap-2">
                    {hasTemplates && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={onWantsTemplate}
                        >
                            Use a template
                        </Button>
                    )}
                    <Button
                        type="submit"
                        disabled={
                            form.processing || form.data.text.trim() === ''
                        }
                    >
                        Send
                    </Button>
                </div>
            </div>
        </form>
    );
}

function TemplateForm({
    chatId,
    isOnlyWay,
    onCancel,
}: {
    chatId: number;
    isOnlyWay: boolean;
    onCancel: () => void;
}) {
    const { data, hasFailed, load } = useLoaded<ChatTemplatesResponse>(
        templatesRoute(chatId),
    );
    const [chosen, setChosen] = useState<string | null>(null);
    const form = useForm<{ key: string; values: string[] }>(() => ({
        key: crypto.randomUUID(),
        values: [],
    }));
    const idOf = (template: { name: string; language: string }) =>
        `${template.language}:${template.name}`;
    const template = data?.templates.find((option) => idOf(option) === chosen);
    const text = template?.body.replaceAll(
        /\{\{(\d+)\}\}/g,
        (place, number: string) =>
            form.data.values[Number(number) - 1] || place,
    );

    function choose(value: string | null) {
        const next = data?.templates.find((option) => idOf(option) === value);

        setChosen(value);
        form.clearErrors();
        form.setData(
            'values',
            Array.from({ length: next?.valueCount ?? 0 }, () => ''),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!template) {
            return;
        }

        form.transform((values) => ({
            ...values,
            template: { name: template.name, language: template.language },
        }));
        form.submit(reply(chatId), {
            preserveScroll: true,
            preserveState: true,
            only: ['list', 'chat', 'errors'],
            onSuccess: () => {
                setChosen(null);
                form.setData({ key: crypto.randomUUID(), values: [] });
                onCancel();
            },
        });
    }

    const problem = hasFailed
        ? 'The templates could not be loaded.'
        : data?.problem;

    return (
        <form onSubmit={submit} className="space-y-4">
            <p className="text-sm text-muted-foreground">
                {isOnlyWay &&
                    'The customer last wrote more than 24 hours ago. WhatsApp then only allows a template that Meta approved. '}
                Meta charges for each template message.
            </p>
            {problem ? (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    {problem}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={load}
                    >
                        Try again
                    </Button>
                </div>
            ) : data?.templates.length === 0 ? (
                <p className="text-sm">
                    There is no approved template yet. Create one in the
                    WhatsApp Manager at Meta.
                </p>
            ) : (
                <SelectField
                    id="chat-template"
                    label="Template"
                    options={(data?.templates ?? []).map((option) => ({
                        value: idOf(option),
                        label: `${option.name.replaceAll('_', ' ')} (${option.language})`,
                    }))}
                    value={chosen}
                    onChange={choose}
                    emptyLabel={
                        data ? 'Choose a template' : 'Loading the templates'
                    }
                    error={
                        fieldError(form.errors, 'template') ??
                        fieldError(form.errors, 'chat') ??
                        fieldError(form.errors, 'values')
                    }
                />
            )}
            {template && (
                <>
                    {form.data.values.map((value, index) => {
                        const id = `chat-value-${index}`;
                        const error = fieldError(
                            form.errors,
                            `values.${index}`,
                        );

                        return (
                            <FormField
                                key={index}
                                id={id}
                                label={`Text for {{${index + 1}}}`}
                                error={error}
                            >
                                <Input
                                    {...controlProps(id, error)}
                                    value={value}
                                    maxLength={1000}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'values',
                                            form.data.values.map((old, place) =>
                                                place === index
                                                    ? event.target.value
                                                    : old,
                                            ),
                                        )
                                    }
                                />
                            </FormField>
                        );
                    })}
                    <p className="rounded-lg bg-well p-3 text-sm break-words whitespace-pre-wrap">
                        {text}
                    </p>
                </>
            )}
            <div className="flex justify-end gap-2">
                {!isOnlyWay && (
                    <Button type="button" variant="ghost" onClick={onCancel}>
                        Write freely
                    </Button>
                )}
                <Button type="submit" disabled={!template || form.processing}>
                    Send the template
                </Button>
            </div>
        </form>
    );
}
