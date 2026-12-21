const REQUIRED_CHARACTERS: Record<string, string> = {
    lower: 'a lower case letter',
    upper: 'an upper case letter',
    digit: 'a number',
    special: 'a symbol',
};

/**
 * Says in words what the `passwordRules` prop asks for. The server builds
 * that string from its own password rules, in the format password managers
 * read, for example "minlength: 12; required: lower; required: digit;".
 */
export function describePasswordRules(passwordRules: string): string {
    const rules = passwordRules
        .split(';')
        .map((rule) => rule.split(':').map((part) => part.trim()));

    const minimum = rules.find(([name]) => name === 'minlength')?.[1];
    const characters = rules
        .filter(([name]) => name === 'required')
        .map(([, kind]) => REQUIRED_CHARACTERS[kind])
        .filter(Boolean);

    const parts = [
        ...(minimum ? [`at least ${minimum} characters`] : []),
        ...characters,
    ];

    if (parts.length === 0) {
        return '';
    }

    return `Use ${new Intl.ListFormat('en').format(parts)}.`;
}
