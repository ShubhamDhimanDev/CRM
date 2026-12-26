/** The characters of the GSM 7-bit alphabet; the second set takes two places. */
const GSM_CHARACTERS = new Set(
    '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà',
);
const GSM_EXTENDED_CHARACTERS = new Set('\f^{}\\[~]|€');

export type SmsLength = {
    characters: number;
    /** How many SMS the provider sends and charges. */
    segments: number;
    /** Characters outside the GSM alphabet, which make every SMS shorter. */
    unusual: string[];
};

/** How a text splits into SMS, the way phones put it together again. */
export function smsLength(text: string): SmsLength {
    const characters = Array.from(text);
    const unusual = characters.filter(
        (character) =>
            !GSM_CHARACTERS.has(character) &&
            !GSM_EXTENDED_CHARACTERS.has(character),
    );
    const isGsm = unusual.length === 0;
    const sizes = characters.map((character) =>
        isGsm
            ? Number(GSM_EXTENDED_CHARACTERS.has(character)) + 1
            : character.length,
    );
    const total = sizes.reduce((sum, size) => sum + size, 0);
    const [alone, inParts] = isGsm ? [160, 153] : [70, 67];
    let segments = total === 0 ? 0 : 1;

    if (total > alone) {
        let used = 0;

        for (const size of sizes) {
            // A character is never split over two SMS.
            if (used + size > inParts) {
                segments += 1;
                used = 0;
            }

            used += size;
        }
    }

    return {
        characters: characters.length,
        segments,
        unusual: [...new Set(unusual)],
    };
}
