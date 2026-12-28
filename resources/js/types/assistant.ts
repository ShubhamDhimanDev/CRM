/** One Claude the user connected. */
export type AssistantConnection = {
    id: string;
    name: string;
    connectedAt: string | null;
    renewedAt: string | null;
};
