import type { LucideIcon } from 'lucide-react';
import {
    Bell,
    Blocks,
    Circle,
    Contact,
    History,
    Inbox,
    Kanban,
    LayoutGrid,
    ListChecks,
    Plug,
    Receipt,
    Settings,
    Shield,
    TextCursorInput,
    Users,
    Workflow,
} from 'lucide-react';

/**
 * The icon map for server-built navigation (DES-0002 "Navigation
 * registry"): items name a Lucide icon in kebab-case. Add an entry here when
 * a module registers an item with a new icon; unknown names fall back to a
 * neutral icon instead of breaking the menu.
 */
const icons: Record<string, LucideIcon> = {
    bell: Bell,
    blocks: Blocks,
    contact: Contact,
    history: History,
    inbox: Inbox,
    kanban: Kanban,
    'layout-grid': LayoutGrid,
    'list-checks': ListChecks,
    plug: Plug,
    receipt: Receipt,
    settings: Settings,
    shield: Shield,
    'text-cursor-input': TextCursorInput,
    users: Users,
    workflow: Workflow,
};

export function iconFor(name: string): LucideIcon {
    return icons[name] ?? Circle;
}
